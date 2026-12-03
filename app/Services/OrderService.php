<?php

namespace App\Services;

use App\Enums\AssignmentMode;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Exceptions\OrderException;
use App\Models\ActivityLog;
use App\Models\Establishment;
use App\Models\Option;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Seat;
use App\Models\ServiceAssignment;
use App\Models\User;
use App\Support\MenuCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Toutes les règles de gestion d'une commande (cahier des charges, section 7).
 * Les écrans n'écrivent jamais un statut directement : ils passent par ce service.
 */
class OrderService
{
    /** Nombre maximum de commandes non payées en même temps pour une place. */
    public const MAX_UNPAID_PER_SEAT = 2;

    /** Le serveur est relancé après ce nombre de minutes sans encaissement. */
    public const REMINDER_MINUTES = 10;

    /**
     * Crée une commande depuis le panier d'un client.
     *
     * @param  list<array{product_id:int, option_ids?:list<int>, quantity:int, note?:?string}>  $lines
     */
    public function place(Seat $seat, array $lines, ?int $paymentMethodId, ?int $cashTendered, string $clientToken): Order
    {
        $seat->loadMissing('diningTable', 'establishment');
        $establishment = $seat->establishment;

        if (! $establishment->acceptsOrders()) {
            throw new OrderException('L’établissement ne prend pas de commandes en ce moment.');
        }
        if (! $seat->active || ! $seat->diningTable->active) {
            throw new OrderException('Ce QR code n’est plus actif. Demandez à un serveur.');
        }
        if ($lines === []) {
            throw new OrderException('Votre panier est vide.');
        }

        $unpaid = Order::withoutGlobalScopes()->where('seat_id', $seat->id)
            ->where('status', OrderStatus::PendingPayment)->count();
        if ($unpaid >= self::MAX_UNPAID_PER_SEAT) {
            throw new OrderException('Vous avez déjà des commandes en attente de paiement. Attendez le serveur avant d’en passer une autre.');
        }

        $paymentMethod = $paymentMethodId
            ? PaymentMethod::withoutGlobalScopes()->where('establishment_id', $establishment->id)
                ->where('active', true)->find($paymentMethodId)
            : null;
        if (! $paymentMethod) {
            throw new OrderException('Choisissez un moyen de paiement.');
        }

        $items = $this->buildItems($establishment, $lines);

        return DB::transaction(function () use ($seat, $establishment, $items, $paymentMethod, $cashTendered, $clientToken) {
            $this->reserveStock($items);

            $today = now()->toDateString();
            $number = (int) Order::withoutGlobalScopes()
                ->where('establishment_id', $establishment->id)
                ->whereDate('business_date', $today)
                ->lockForUpdate()
                ->max('number') + 1;

            $service = $establishment->currentService;

            $order = Order::withoutGlobalScopes()->create([
                'establishment_id' => $establishment->id,
                'seat_id' => $seat->id,
                'dining_table_id' => $seat->dining_table_id,
                'service_id' => $service?->id,
                'business_date' => $today,
                'number' => $number,
                'status' => OrderStatus::PendingPayment,
                'total' => collect($items)->sum(fn ($i) => $i['unit_price'] * $i['quantity']),
                'chosen_payment_method_id' => $paymentMethod->id,
                'cash_tendered' => $cashTendered ?: null,
                'assigned_user_id' => $this->waiterForTable($establishment, $service?->id, $seat->dining_table_id),
                'client_token' => $clientToken,
            ]);

            $order->items()->createMany($items);

            return $order;
        });
    }

    /**
     * Recalcule les prix depuis la base : on ne fait jamais confiance aux montants envoyés par le navigateur.
     *
     * @return list<array<string, mixed>>
     */
    private function buildItems(Establishment $establishment, array $lines): array
    {
        $items = [];

        foreach ($lines as $line) {
            $product = Product::withoutGlobalScopes()
                ->where('establishment_id', $establishment->id)
                ->with(['optionGroups.options', 'category' => fn ($q) => $q->withoutGlobalScopes()])
                ->find($line['product_id']);

            if (! $product || ! $product->isOrderable()) {
                throw new OrderException(($product?->name ?? 'Un produit').' n’est plus disponible.');
            }

            $quantity = max(1, min(50, (int) $line['quantity']));
            $optionIds = array_map('intval', $line['option_ids'] ?? []);
            $chosen = [];

            foreach ($product->optionGroups as $group) {
                /** @var \Illuminate\Support\Collection<int, Option> $picked */
                $picked = $group->options->whereIn('id', $optionIds);
                if ($picked->count() < $group->min_choices) {
                    throw new OrderException("Choisissez « {$group->name} » pour {$product->name}.");
                }
                if ($group->max_choices > 0 && $picked->count() > $group->max_choices) {
                    throw new OrderException("Trop de choix pour « {$group->name} ».");
                }
                foreach ($picked as $option) {
                    $chosen[] = ['group' => $group->name, 'name' => $option->name, 'extra_price' => $option->extra_price];
                }
            }

            $items[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'unit_price' => $product->price + array_sum(array_column($chosen, 'extra_price')),
                'quantity' => $quantity,
                'options' => $chosen,
                'note' => isset($line['note']) ? mb_substr(trim((string) $line['note']), 0, 150) ?: null : null,
            ];
        }

        return $items;
    }

    /**
     * Réserve le stock dès la commande, pour ne jamais vendre plus que ce qui reste.
     * Le stock revient si la commande est annulée avant préparation ou expire.
     */
    private function reserveStock(array $items): void
    {
        $quantities = [];
        foreach ($items as $item) {
            $quantities[$item['product_id']] = ($quantities[$item['product_id']] ?? 0) + $item['quantity'];
        }

        $products = Product::withoutGlobalScopes()->whereIn('id', array_keys($quantities))
            ->whereNotNull('stock')->lockForUpdate()->get();

        foreach ($products as $product) {
            $wanted = $quantities[$product->id];
            if ($product->stock < $wanted) {
                throw new OrderException($product->stock > 0
                    ? "Il ne reste que {$product->stock} « {$product->name} »."
                    : "« {$product->name} » est épuisé.");
            }
            $product->decrement('stock', $wanted);
        }
    }

    private function restoreStock(Order $order, ?OrderItem $only = null): void
    {
        $items = $only ? collect([$only]) : $order->items()->get();
        foreach ($items as $item) {
            if ($item->product_id) {
                Product::withoutGlobalScopes()->whereKey($item->product_id)->whereNotNull('stock')->increment('stock', $item->quantity);
            }
        }
        MenuCache::bump($order->establishment_id); // stock rendu : le menu doit le refléter
    }

    /** Mode « par table » : le serveur attribué à cette table pour le service en cours. */
    private function waiterForTable(Establishment $establishment, ?int $serviceId, int $tableId): ?int
    {
        if ($establishment->assignment_mode !== AssignmentMode::Table || ! $serviceId) {
            return null;
        }

        return ServiceAssignment::withoutGlobalScopes()
            ->where('service_id', $serviceId)
            ->where('dining_table_id', $tableId)
            ->value('user_id');
    }

    /** « Je m'en occupe » : le serveur prend une commande libre. */
    public function claim(Order $order, User $user): void
    {
        DB::transaction(function () use ($order, $user) {
            $fresh = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status->isFinal()) {
                throw new OrderException('Cette commande est terminée.');
            }
            if ($fresh->assigned_user_id && $fresh->assigned_user_id !== $user->id) {
                throw new OrderException('Un autre serveur s’en occupe déjà.');
            }
            $fresh->update(['assigned_user_id' => $user->id]);
        });
        $order->refresh();
    }

    /** Le serveur a encaissé : la commande part en cuisine. */
    public function markPaid(Order $order, User $user, int $paymentMethodId): void
    {
        $this->assertStatus($order, OrderStatus::PendingPayment, 'Seule une commande en attente de paiement peut être encaissée.');

        $method = PaymentMethod::where('establishment_id', $order->establishment_id)->findOrFail($paymentMethodId);

        $updated = Order::whereKey($order->id)->where('status', OrderStatus::PendingPayment)->update([
            'status' => OrderStatus::Paid->value,
            'paid_payment_method_id' => $method->id,
            'paid_by_user_id' => $user->id,
            'assigned_user_id' => $order->assigned_user_id ?? $user->id,
            'paid_at' => now(),
        ]);
        if (! $updated) {
            throw new OrderException('Cette commande vient de changer d’état. Rafraîchissez l’écran.');
        }
        $order->refresh();
    }

    public function startPreparing(Order $order): void
    {
        $this->assertStatus($order, OrderStatus::Paid, 'Cette commande n’est pas à préparer.');
        $order->update(['status' => OrderStatus::Preparing, 'preparing_at' => now()]);
    }

    public function markReady(Order $order): void
    {
        if (! in_array($order->status, [OrderStatus::Paid, OrderStatus::Preparing], true)) {
            throw new OrderException('Cette commande n’est pas en préparation.');
        }
        $order->update([
            'status' => OrderStatus::Ready,
            'preparing_at' => $order->preparing_at ?? now(),
            'ready_at' => now(),
        ]);
    }

    public function markServed(Order $order): void
    {
        $this->assertStatus($order, OrderStatus::Ready, 'Cette commande n’est pas prête.');
        $order->update(['status' => OrderStatus::Served, 'served_at' => now()]);
    }

    /** Annulation par le client (avant paiement, avec son jeton de navigateur). */
    public function cancelByClient(Order $order, string $clientToken): void
    {
        if (! hash_equals($order->client_token, $clientToken)) {
            throw new OrderException('Vous ne pouvez pas annuler cette commande.');
        }
        $this->assertStatus($order, OrderStatus::PendingPayment, 'La commande est déjà payée : adressez-vous au serveur.');
        $order->update(['status' => OrderStatus::Cancelled, 'cancel_reason' => 'Annulée par le client', 'cancelled_at' => now()]);
        $this->restoreStock($order);
    }

    /** Annulation par le personnel : avant paiement pour tous, après paiement pour le gérant seulement. */
    public function cancelByStaff(Order $order, User $user, string $reason): void
    {
        if ($order->status->isFinal()) {
            throw new OrderException('Cette commande est déjà terminée.');
        }
        if ($order->status !== OrderStatus::PendingPayment && ! $user->hasRole(Role::Manager)) {
            throw new OrderException('Seul le gérant peut annuler une commande déjà payée.');
        }
        if (trim($reason) === '') {
            throw new OrderException('Indiquez un motif d’annulation.');
        }

        $wasPaid = $order->status !== OrderStatus::PendingPayment;
        // Plats pas encore cuisinés : ils reviennent en stock.
        $restock = in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::Paid], true);
        $order->update([
            'status' => OrderStatus::Cancelled,
            'cancel_reason' => $reason,
            'cancelled_by_user_id' => $user->id,
            'cancelled_at' => now(),
        ]);
        if ($restock) {
            $this->restoreStock($order);
        }

        ActivityLog::record($wasPaid ? 'order.cancelled_after_payment' : 'order.cancelled', $order, ['reason' => $reason, 'total' => $order->total]);
    }

    /** Retirer un produit épuisé avant encaissement ; le total est recalculé. */
    public function removeItem(Order $order, OrderItem $item): void
    {
        $this->assertStatus($order, OrderStatus::PendingPayment, 'On ne peut retirer un produit qu’avant l’encaissement.');
        if ($item->order_id !== $order->id) {
            throw new OrderException('Ce produit n’appartient pas à la commande.');
        }
        if ($order->items()->count() <= 1) {
            throw new OrderException('C’est le dernier produit : annulez plutôt la commande.');
        }

        $this->restoreStock($order, $item);
        $item->delete();
        $order->recalculateTotal();
        $order->save();
        ActivityLog::record('order.item_removed', $order, ['item' => $item->name, 'quantity' => $item->quantity]);
    }

    /**
     * Filet de sécurité sans tâche CRON (hébergement mutualisé) : les écrans qui se rafraîchissent
     * déclenchent l'expiration, au plus une fois par minute pour tout le site.
     */
    public function expireOverdueThrottled(): void
    {
        if (Cache::add('orders:expire-overdue', true, 60)) {
            $this->expireOverdue();
        }
    }

    /** Passe à « expirée » les commandes non payées trop anciennes. Retourne le nombre traité. */
    public function expireOverdue(): int
    {
        $count = 0;

        Establishment::query()->each(function (Establishment $establishment) use (&$count) {
            $overdue = Order::withoutGlobalScopes()
                ->where('establishment_id', $establishment->id)
                ->where('status', OrderStatus::PendingPayment)
                ->where('created_at', '<=', now()->subMinutes($establishment->expiration_minutes))
                ->get();

            foreach ($overdue as $order) {
                // Mise à jour conditionnelle : si le serveur encaisse au même moment, il gagne.
                $expired = Order::withoutGlobalScopes()->whereKey($order->id)
                    ->where('status', OrderStatus::PendingPayment)
                    ->update(['status' => OrderStatus::Expired->value, 'expired_at' => now()]);
                if ($expired) {
                    $this->restoreStock($order);
                    $count++;
                }
            }
        });

        return $count;
    }

    private function assertStatus(Order $order, OrderStatus $expected, string $message): void
    {
        $order->refresh();
        if ($order->status !== $expected) {
            throw new OrderException($message);
        }
    }
}
