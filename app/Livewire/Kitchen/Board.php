<?php

namespace App\Livewire\Kitchen;

use App\Enums\OrderStatus;
use App\Exceptions\OrderException;
use App\Models\Order;
use App\Services\OrderService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::staff')]
#[Title('Cuisine · QR Resto')]
class Board extends Component
{
    public array $seen = [];

    public ?string $error = null;

    public function mount(): void
    {
        $this->seen = $this->paidIds();
    }

    /** La cuisine ne voit que les commandes payées. */
    private function orders(OrderStatus ...$statuses)
    {
        return Order::with(['items', 'diningTable', 'seat'])->whereIn('status', $statuses);
    }

    #[Computed]
    public function toPrepare()
    {
        return $this->orders(OrderStatus::Paid)->oldest('paid_at')->get();
    }

    #[Computed]
    public function preparing()
    {
        return $this->orders(OrderStatus::Preparing)->oldest('paid_at')->get();
    }

    #[Computed]
    public function ready()
    {
        return $this->orders(OrderStatus::Ready)->where('ready_at', '>=', now()->subMinutes(30))->latest('ready_at')->get();
    }

    private function paidIds(): array
    {
        return $this->orders(OrderStatus::Paid)->pluck('id')->all();
    }

    public function refresh(): void
    {
        $current = $this->paidIds();
        if (array_diff($current, $this->seen)) {
            $this->dispatch('alert');
        }
        $this->seen = $current;
    }

    private function run(int $id, string $method, OrderService $service): void
    {
        $this->error = null;
        try {
            $service->{$method}(Order::findOrFail($id));
        } catch (OrderException $e) {
            $this->error = $e->getMessage();
        }
        unset($this->toPrepare, $this->preparing, $this->ready);
        $this->seen = $this->paidIds();
    }

    public function start(int $id, OrderService $service): void
    {
        $this->run($id, 'startPreparing', $service);
    }

    public function done(int $id, OrderService $service): void
    {
        $this->run($id, 'markReady', $service);
    }

    public function render()
    {
        app(OrderService::class)->expireOverdueThrottled();

        return view('livewire.kitchen.board');
    }
}
