<?php

namespace App\Livewire\Manager;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Commandes en cours, en tête du tableau de bord : rafraîchies toutes les quelques secondes,
 * indépendamment des statistiques (plus lourdes et moins urgentes).
 */
class LiveOrders extends Component
{
    /** Commande en cours depuis plus longtemps que ça (et pas encore prête) : signalée en retard. */
    public const LATE_MINUTES = 15;

    /** Commande arrivée depuis moins longtemps que ça : signalée comme nouvelle. */
    public const NEW_MINUTES = 2;

    public const FILTERS = ['all' => 'Toutes', 'pay' => 'À encaisser', 'kitchen' => 'En cuisine', 'ready' => 'Prêtes', 'late' => 'En retard'];

    public string $filter = 'all';

    /** Commandes déjà vues, pour sonner seulement à l'arrivée d'une nouvelle. */
    public array $seen = [];

    public function mount(): void
    {
        $this->seen = $this->orders->pluck('id')->all();
    }

    /** Appelé par le rafraîchissement automatique. */
    public function refresh(): void
    {
        $ids = $this->orders->pluck('id')->all();
        if (array_diff($ids, $this->seen)) {
            $this->dispatch('alert');
        }
        $this->seen = $ids;
    }

    public function setFilter(string $filter): void
    {
        $this->filter = isset(self::FILTERS[$filter]) && $filter !== $this->filter ? $filter : 'all';
    }

    #[Computed]
    public function orders(): Collection
    {
        return Order::active()->with(['diningTable', 'seat', 'assignedUser', 'items'])->latest()->latest('id')->get(); // la plus récente en premier
    }

    public static function stage(Order $order): string
    {
        return match ($order->status) {
            OrderStatus::PendingPayment => 'pay',
            OrderStatus::Ready => 'ready',
            default => 'kitchen',
        };
    }

    public static function isLate(Order $order): bool
    {
        return $order->status !== OrderStatus::Ready && $order->ageInMinutes() >= self::LATE_MINUTES;
    }

    /** Nombre de commandes par filtre. */
    #[Computed]
    public function counts(): array
    {
        $orders = $this->orders;

        return [
            'all' => $orders->count(),
            'pay' => $orders->filter(fn ($o) => self::stage($o) === 'pay')->count(),
            'kitchen' => $orders->filter(fn ($o) => self::stage($o) === 'kitchen')->count(),
            'ready' => $orders->filter(fn ($o) => self::stage($o) === 'ready')->count(),
            'late' => $orders->filter(fn ($o) => self::isLate($o))->count(),
        ];
    }

    #[Computed]
    public function shown(): Collection
    {
        return match ($this->filter) {
            'all' => $this->orders,
            'late' => $this->orders->filter(fn ($o) => self::isLate($o)),
            default => $this->orders->filter(fn ($o) => self::stage($o) === $this->filter),
        };
    }

    public function render()
    {
        return view('livewire.manager.live-orders');
    }
}
