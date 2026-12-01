<?php

namespace App\Livewire\Client;

use App\Exceptions\OrderException;
use App\Models\Order;
use App\Models\Seat;
use App\Services\OrderService;
use App\Support\ClientToken;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Orders extends Component
{
    #[Locked]
    public string $token;

    #[Locked]
    public string $clientToken;

    public ?string $error = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->clientToken = ClientToken::get();
        abort_unless($this->seat, 404);
    }

    #[Computed]
    public function seat(): ?Seat
    {
        return Seat::withoutGlobalScopes()->with('diningTable', 'establishment')->where('token', $this->token)->first();
    }

    #[Computed]
    public function orders()
    {
        return Order::withoutGlobalScopes()
            ->with(['items', 'chosenPaymentMethod' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('seat_id', $this->seat->id)
            ->where('client_token', $this->clientToken)
            ->where('created_at', '>=', now()->subHours(8))
            ->latest()
            ->get();
    }

    public function cancel(int $orderId, OrderService $service): void
    {
        $order = $this->orders->firstWhere('id', $orderId);
        if (! $order) {
            return;
        }
        try {
            $service->cancelByClient($order, $this->clientToken);
            unset($this->orders);
        } catch (OrderException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        app(OrderService::class)->expireOverdueThrottled();

        return view('livewire.client.orders')->title('Mes commandes · '.$this->seat->establishment->name)
            ->layoutData(['brand' => $this->seat->establishment]);
    }
}
