<?php

namespace App\Livewire\Manager;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::staff')]
#[Title('Tableau de bord · QR Resto')]
class Dashboard extends Component
{
    public string $date;

    public function mount(): void
    {
        $this->date = now()->toDateString();
    }

    /** Commandes encaissées (payées, en cuisine, prêtes ou servies) du jour choisi. */
    private function paidOrders()
    {
        return Order::whereDate('business_date', $this->date)
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Served]);
    }

    #[Computed]
    public function stats(): array
    {
        $orders = $this->paidOrders()->with(['paidPaymentMethod', 'paidBy'])->get();
        $lost = Order::whereDate('business_date', $this->date)->whereIn('status', [OrderStatus::Cancelled, OrderStatus::Expired])->count();

        return [
            'revenue' => $orders->sum('total'),
            'count' => $orders->count(),
            'average' => $orders->count() ? intdiv($orders->sum('total'), $orders->count()) : 0,
            'lost' => $lost,
            'byMethod' => $orders->groupBy(fn ($o) => $o->paidPaymentMethod?->label() ?? '—')
                ->map(fn ($g) => ['count' => $g->count(), 'total' => $g->sum('total')])->sortByDesc('total'),
            'byWaiter' => $orders->groupBy(fn ($o) => $o->paidBy?->name ?? '—')
                ->map(fn ($g) => ['count' => $g->count(), 'total' => $g->sum('total')])->sortByDesc('total'),
        ];
    }

    #[Computed]
    public function topProducts()
    {
        return OrderItem::query()
            ->whereIn('order_id', $this->paidOrders()->select('id'))
            ->selectRaw('name, SUM(quantity) as qty, SUM(quantity * unit_price) as total')
            ->groupBy('name')->orderByDesc('qty')->limit(8)->get();
    }

    /** Plats suivis en stock presque épuisés. */
    #[Computed]
    public function lowStock()
    {
        return \App\Models\Product::whereNotNull('stock')->where('stock', '<=', 5)->orderBy('stock')->get();
    }

    #[Computed]
    public function liveOrders()
    {
        return Order::active()->with(['diningTable', 'seat', 'assignedUser'])->oldest()->get();
    }

    public function render()
    {
        return view('livewire.manager.dashboard');
    }
}
