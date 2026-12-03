<?php

namespace App\Livewire\Client;

use App\Enums\OrderStatus;
use App\Exceptions\OrderException;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Seat;
use App\Services\OrderService;
use App\Support\ClientToken;
use App\Support\MenuCache;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Menu extends Component
{
    #[Locked]
    public string $token;

    #[Locked]
    public string $clientToken;

    public string $step = 'menu'; // menu | checkout

    /** Catégorie affichée (une page par catégorie) ; changée côté navigateur, transmise à la requête suivante. */
    public ?int $category = null;

    public ?int $paymentMethodId = null;
    public ?int $cashTendered = null;

    public ?string $error = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->clientToken = ClientToken::get();
        abort_unless($this->seat, 404);
        $wanted = (int) request()->query('cat');
        $this->category = $this->categories->firstWhere('id', $wanted)?->id ?? $this->categories->first()?->id;
    }

    #[Computed]
    public function seat(): ?Seat
    {
        return MenuCache::seat($this->token);
    }

    #[Computed]
    public function categories()
    {
        // En cache : la base peut être sur un autre serveur (voir MenuCache).
        return MenuCache::remember($this->seat->establishment_id, 'catalogue', function () {
            $categories = $this->seat->establishment->categories()->withoutGlobalScopes()
                ->where('establishment_id', $this->seat->establishment_id)
                ->with(['products' => fn ($q) => $q->withoutGlobalScopes()->with('optionGroups.options')])
                ->get()
                ->filter(fn ($c) => $c->products->isNotEmpty())
                ->values();
            // Chaque plat connaît sa catégorie (disponibilité) sans nouvelle requête.
            foreach ($categories as $category) {
                $category->products->each->setRelation('category', $category->withoutRelations());
            }

            return $categories;
        });
    }

    /** Tous les plats du menu, par identifiant. */
    #[Computed]
    public function catalogue()
    {
        return $this->categories->flatMap->products->keyBy('id');
    }

    #[Computed]
    public function paymentMethods()
    {
        return MenuCache::remember($this->seat->establishment_id, 'payments', fn () => PaymentMethod::withoutGlobalScopes()
            ->where('establishment_id', $this->seat->establishment_id)
            ->where('active', true)->orderBy('id')->get());
    }

    /** Données du menu pour la fiche plat et la galerie, affichées sans aller-retour serveur. */
    #[Computed]
    public function menuData(): array
    {
        return $this->catalogue->map(fn (Product $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'description' => $p->description,
            'price' => $p->price,
            'old' => $p->discountPercent() ? $p->old_price : null,
            'discount' => $p->discountPercent(),
            'photos' => $p->photoUrls(),
            'orderable' => $p->isOrderable(),
            'badge' => ! ($p->category?->active ?? true) ? 'Indisponible pour le moment'
                : (! $p->available ? 'Indisponible' : (! $p->inStock() ? 'Épuisé' : null)),
            'low' => $p->lowStock(),
            'groups' => $p->optionGroups->map(fn ($g) => [
                'id' => $g->id,
                'name' => $g->name,
                'min' => $g->min_choices,
                'max' => $g->max_choices,
                'options' => $g->options->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'extra' => $o->extra_price])->values()->all(),
            ])->values()->all(),
        ])->all();
    }

    /** Commandes encore en cours de ce client à cette place. */
    #[Computed]
    public function activeOrdersCount(): int
    {
        if (! MenuCache::clientMayHaveOrders($this->clientToken)) {
            return 0; // jamais commandé depuis ce téléphone : inutile d'interroger la base
        }

        return Order::withoutGlobalScopes()->where('seat_id', $this->seat->id)
            ->where('client_token', $this->clientToken)
            ->whereIn('status', OrderStatus::active())->count();
    }

    // ---------- Panier (en session, pour survivre à un rechargement) ----------

    private function cartKey(): string
    {
        return 'cart.'.$this->seat->id;
    }

    private function rawCart(): array
    {
        return session($this->cartKey(), []);
    }

    private function saveCart(array $cart): void
    {
        session([$this->cartKey() => array_values($cart)]);
        unset($this->cart);
    }

    #[Computed]
    public function cart()
    {
        $products = $this->catalogue;
        $wanted = [];
        foreach ($this->rawCart() as $line) {
            $wanted[$line['product_id']] = ($wanted[$line['product_id']] ?? 0) + $line['quantity'];
        }

        return collect($this->rawCart())->map(function ($line) use ($products, $wanted) {
            $product = $products->get($line['product_id']);
            if (! $product) {
                return null;
            }
            $options = $product->optionGroups->flatMap->options->whereIn('id', $line['option_ids']);

            return (object) [
                'key' => $line['key'],
                'name' => $product->name,
                'available' => $product->isOrderable(),
                // Plus demandé que le stock restant (toutes lignes du panier confondues)
                'short' => $product->tracksStock() && $wanted[$product->id] > $product->stock ? $product->stock : null,
                'product_id' => $product->id,
                'options' => $options->pluck('name')->implode(', '),
                'note' => $line['note'],
                'quantity' => $line['quantity'],
                'unit_price' => $product->price + $options->sum('extra_price'),
            ];
        })->filter()->values();
    }

    #[Computed]
    public function cartTotal(): int
    {
        return $this->cart->sum(fn ($l) => $l->unit_price * $l->quantity);
    }

    #[Computed]
    public function cartCount(): int
    {
        return $this->cart->sum('quantity');
    }

    /**
     * Ajout au panier depuis la fiche plat (gérée dans le navigateur) : tout est revérifié ici.
     *
     * @param  list<int>  $optionIds
     * @return array{ok: bool, error?: string, count?: int}
     */
    public function addToCart(int $productId, array $optionIds = [], int $quantity = 1, ?string $note = null): array
    {
        $product = $this->catalogue->get($productId);
        if (! $product?->isOrderable()) {
            return ['ok' => false, 'error' => 'Ce plat n’est plus disponible.'];
        }

        $optionIds = array_values(array_unique(array_map('intval', $optionIds)));
        $chosen = [];
        foreach ($product->optionGroups as $group) {
            $ids = array_values(array_intersect($group->options->pluck('id')->all(), $optionIds));
            if (count($ids) < $group->min_choices) {
                return ['ok' => false, 'error' => "Choisissez « {$group->name} »."];
            }
            if ($group->max_choices > 0 && count($ids) > $group->max_choices) {
                return ['ok' => false, 'error' => "« {$group->name} » : {$group->max_choices} choix au maximum."];
            }
            array_push($chosen, ...$ids);
        }

        $quantity = max(1, min(50, $quantity));
        if ($product->tracksStock()) {
            $inCart = collect($this->rawCart())->where('product_id', $product->id)->sum('quantity');
            if ($inCart + $quantity > $product->stock) {
                $left = max(0, $product->stock - $inCart);

                return ['ok' => false, 'error' => $left > 0
                    ? "Il ne reste que {$left} portion(s) disponible(s)."
                    : 'Vous avez déjà tout le stock restant dans votre panier.'];
            }
        }

        $cart = $this->rawCart();
        $cart[] = [
            'key' => Str::random(8),
            'product_id' => $product->id,
            'option_ids' => $chosen,
            'quantity' => $quantity,
            'note' => mb_substr(trim((string) $note), 0, 150) ?: null,
        ];
        $this->saveCart($cart);

        return ['ok' => true, 'count' => $this->cartCount];
    }

    public function changeQuantity(string $key, int $delta): void
    {
        $this->error = null;
        if ($delta > 0) {
            $line = $this->cart->firstWhere('key', $key);
            $product = $line ? $this->catalogue->get($line->product_id) : null;
            $inCart = $this->cart->where('product_id', $line?->product_id)->sum('quantity');
            if ($product?->tracksStock() && $inCart + $delta > $product->stock) {
                $this->error = "Il ne reste que {$product->stock} « {$product->name} ».";

                return;
            }
        }
        $cart = collect($this->rawCart())->map(function ($line) use ($key, $delta) {
            if ($line['key'] === $key) {
                $line['quantity'] += $delta;
            }

            return $line;
        })->filter(fn ($l) => $l['quantity'] > 0)->all();
        $this->saveCart($cart);
        if ($this->cartCount === 0) {
            $this->step = 'menu';
        }
    }

    public function goToCheckout(): void
    {
        $this->error = null;
        if ($this->cartCount > 0) {
            $this->step = 'checkout';
            $this->paymentMethodId ??= $this->paymentMethods->first()?->id;
        }
    }

    public function placeOrder(OrderService $orders)
    {
        $this->error = null;
        $isCash = $this->paymentMethods->firstWhere('id', $this->paymentMethodId)?->type?->value === 'cash';

        try {
            $orders->place(
                $this->seat,
                $this->rawCart(),
                $this->paymentMethodId,
                $isCash ? $this->cashTendered : null,
                $this->clientToken,
            );
        } catch (OrderException $e) {
            $this->error = $e->getMessage();

            return null;
        }

        session()->forget($this->cartKey());
        MenuCache::markClientHasOrders($this->clientToken);

        return $this->redirectRoute('client.orders', ['token' => $this->token]);
    }

    public function render()
    {
        return view('livewire.client.menu')->title($this->seat->establishment->name)
            ->layoutData(['brand' => $this->seat->establishment]);
    }
}
