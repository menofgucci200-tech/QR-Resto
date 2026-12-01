<?php

namespace App\Livewire\Waiter;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Exceptions\OrderException;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Services\OrderService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::staff')]
#[Title('Serveurs · QR Resto')]
class Board extends Component
{
    /** Commandes déjà vues, pour sonner seulement sur les nouvelles. */
    public array $seen = [];

    public ?int $payingOrderId = null;
    public ?int $payMethodId = null;

    public ?int $cancellingOrderId = null;
    public string $cancelReason = '';

    public ?string $error = null;

    public function mount(): void
    {
        $this->seen = $this->alertableIds();
    }

    private function isManager(): bool
    {
        return auth()->user()->hasRole(Role::Manager);
    }

    /** Commandes visibles : le gérant voit tout ; un serveur voit les siennes et les libres. */
    private function visible(): Builder
    {
        return Order::query()
            ->with(['items', 'diningTable', 'seat', 'assignedUser', 'chosenPaymentMethod'])
            ->when(! $this->isManager(), fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('assigned_user_id', auth()->id())
                ->orWhereNull('assigned_user_id')));
    }

    #[Computed]
    public function toCollect()
    {
        return $this->visible()->where('status', OrderStatus::PendingPayment)->oldest()->get();
    }

    #[Computed]
    public function ready()
    {
        return $this->visible()->where('status', OrderStatus::Ready)->oldest('ready_at')->get();
    }

    #[Computed]
    public function inKitchen()
    {
        return $this->visible()->whereIn('status', [OrderStatus::Paid, OrderStatus::Preparing])->oldest('paid_at')->get();
    }

    #[Computed]
    public function paymentMethods()
    {
        return PaymentMethod::where('active', true)->orderBy('id')->get();
    }

    private function alertableIds(): array
    {
        return $this->visible()->whereIn('status', [OrderStatus::PendingPayment, OrderStatus::Ready])
            ->get(['id', 'status'])->map(fn ($o) => $o->id.':'.$o->status->value)->all();
    }

    /** Appelé par le rafraîchissement automatique. */
    public function refresh(): void
    {
        $current = $this->alertableIds();
        if (array_diff($current, $this->seen)) {
            $this->dispatch('alert');
        }
        $this->seen = $current;
    }

    private function findOrder(int $id): Order
    {
        return $this->visible()->findOrFail($id);
    }

    private function run(callable $action): void
    {
        $this->error = null;
        try {
            $action();
        } catch (OrderException $e) {
            $this->error = $e->getMessage();
        }
        unset($this->toCollect, $this->ready, $this->inKitchen);
        $this->seen = $this->alertableIds();
    }

    public function claim(int $id, OrderService $service): void
    {
        $this->run(fn () => $service->claim($this->findOrder($id), auth()->user()));
    }

    public function startPayment(int $id): void
    {
        $order = $this->findOrder($id);
        $this->payingOrderId = $order->id;
        $this->payMethodId = $order->chosen_payment_method_id;
    }

    public function confirmPayment(OrderService $service): void
    {
        $this->run(function () use ($service) {
            if (! $this->payMethodId) {
                throw new OrderException('Choisissez le moyen de paiement utilisé.');
            }
            $service->markPaid($this->findOrder($this->payingOrderId), auth()->user(), $this->payMethodId);
            $this->payingOrderId = null;
        });
    }

    public function startCancel(int $id): void
    {
        $this->cancellingOrderId = $this->findOrder($id)->id;
        $this->cancelReason = '';
    }

    public function confirmCancel(OrderService $service): void
    {
        $this->run(function () use ($service) {
            $service->cancelByStaff($this->findOrder($this->cancellingOrderId), auth()->user(), $this->cancelReason);
            $this->cancellingOrderId = null;
        });
    }

    public function removeItem(int $orderId, int $itemId, OrderService $service): void
    {
        $this->run(function () use ($orderId, $itemId, $service) {
            $order = $this->findOrder($orderId);
            $service->removeItem($order, $order->items->firstWhere('id', $itemId) ?? throw new OrderException('Produit introuvable.'));
        });
    }

    public function serve(int $id, OrderService $service): void
    {
        $this->run(fn () => $service->markServed($this->findOrder($id)));
    }

    public function render()
    {
        app(OrderService::class)->expireOverdueThrottled();

        return view('livewire.waiter.board', [
            'reminderMinutes' => OrderService::REMINDER_MINUTES,
        ]);
    }
}
