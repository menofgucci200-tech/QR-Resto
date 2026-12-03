<?php

namespace App\Livewire\Manager;

use App\Enums\OrderStatus;
use App\Enums\PaymentType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts::staff')]
#[Title('Tableau de bord · QR Resto')]
class Dashboard extends Component
{
    public const PERIODS = ['today' => 'Aujourd’hui', 'yesterday' => 'Hier', '7d' => '7 jours', '30d' => '30 jours'];

    #[Url(as: 'periode')]
    public string $period = 'today';

    /** Jour choisi dans le calendrier (période « day »). */
    #[Url(as: 'jour')]
    public ?string $date = null;

    public function mount(): void
    {
        if ($this->period !== 'day' && ! isset(self::PERIODS[$this->period])) {
            $this->period = 'today';
        }
        if ($this->period === 'day' && ! $this->validDate($this->date)) {
            $this->period = 'today';
        }
    }

    public function setPeriod(string $period): void
    {
        if (isset(self::PERIODS[$period])) {
            $this->period = $period;
            $this->date = null;
        }
    }

    public function updatedDate(): void
    {
        if (! $this->validDate($this->date)) {
            $this->setPeriod('today');

            return;
        }
        $day = CarbonImmutable::parse($this->date);
        $this->period = $day->isToday() ? 'today' : ($day->isYesterday() ? 'yesterday' : 'day');
        if ($this->period !== 'day') {
            $this->date = null;
        }
    }

    private function validDate(?string $date): bool
    {
        return $date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false && $date <= now()->toDateString();
    }

    /**
     * Période affichée et période de comparaison.
     * Un seul jour se compare au même jour de la semaine précédente (les jours de la semaine se ressemblent davantage qu'hier) ;
     * 7 ou 30 jours se comparent aux 7 ou 30 jours d'avant. Si la période contient aujourd'hui, la comparaison s'arrête
     * à la même heure (sinon une journée entamée paraît toujours en baisse).
     *
     * @return array{from: CarbonImmutable, to: CarbonImmutable, days: int, prevFrom: CarbonImmutable, prevTo: CarbonImmutable, prevCutoff: ?CarbonImmutable, label: string, compareLabel: string}
     */
    #[Computed]
    public function range(): array
    {
        $today = CarbonImmutable::today();
        [$from, $to] = match ($this->period) {
            'yesterday' => [$today->subDay(), $today->subDay()],
            '7d' => [$today->subDays(6), $today],
            '30d' => [$today->subDays(29), $today],
            'day' => [CarbonImmutable::parse($this->date)->startOfDay(), CarbonImmutable::parse($this->date)->startOfDay()],
            default => [$today, $today],
        };
        $days = (int) $from->diffInDays($to) + 1;
        $shift = $days === 1 ? 7 : $days;
        $includesToday = $to->isSameDay($today);

        return [
            'from' => $from,
            'to' => $to,
            'days' => $days,
            'prevFrom' => $from->subDays($shift),
            'prevTo' => $to->subDays($shift),
            'prevCutoff' => $includesToday ? CarbonImmutable::now()->subDays($shift) : null,
            'label' => match (true) {
                $this->period === 'today' => 'Aujourd’hui',
                $this->period === 'yesterday' => 'Hier',
                $days === 1 => ucfirst($from->translatedFormat('l j F')),
                default => $days.' derniers jours',
            },
            'compareLabel' => $days === 1
                ? 'vs '.$from->subDays(7)->translatedFormat('l').' dernier'.($includesToday ? ' à la même heure' : '')
                : "vs les $days jours précédents",
        ];
    }

    private static function paid(Builder $query): Builder
    {
        return $query->whereIn('status', [OrderStatus::Paid, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Served]);
    }

    /** Commandes encaissées de la période. */
    #[Computed]
    public function orders(): Collection
    {
        $r = $this->range;

        return self::paid(Order::query())
            ->whereDate('business_date', '>=', $r['from'])->whereDate('business_date', '<=', $r['to'])
            ->with(['paidPaymentMethod', 'paidBy'])
            ->get(['id', 'business_date', 'created_at', 'total', 'paid_payment_method_id', 'paid_by_user_id', 'status']);
    }

    /** Commandes encaissées de la période de comparaison. */
    #[Computed]
    public function previousOrders(): Collection
    {
        $r = $this->range;

        return self::paid(Order::query())
            ->whereDate('business_date', '>=', $r['prevFrom'])->whereDate('business_date', '<=', $r['prevTo'])
            ->get(['id', 'business_date', 'created_at', 'total']);
    }

    /** Chiffres clés et évolution par rapport à la période de comparaison (null : rien à comparer). */
    #[Computed]
    public function kpis(): array
    {
        $r = $this->range;
        $prev = $r['prevCutoff'] ? $this->previousOrders->filter(fn ($o) => $o->created_at->lte($r['prevCutoff'])) : $this->previousOrders;
        $lostQuery = fn ($from, $to) => Order::whereIn('status', [OrderStatus::Cancelled, OrderStatus::Expired])
            ->whereDate('business_date', '>=', $from)->whereDate('business_date', '<=', $to);
        $lost = $lostQuery($r['from'], $r['to'])->count();
        $prevLost = $lostQuery($r['prevFrom'], $r['prevTo'])->when($r['prevCutoff'], fn ($q, $cutoff) => $q->where('created_at', '<=', $cutoff))->count();

        $figures = fn (Collection $orders, int $lost) => [
            'revenue' => (int) $orders->sum('total'),
            'count' => $orders->count(),
            'average' => $orders->count() ? intdiv((int) $orders->sum('total'), $orders->count()) : 0,
            'lost' => $lost,
        ];
        $now = $figures($this->orders, $lost);
        $before = $figures($prev, $prevLost);

        $delta = fn (int $a, int $b) => $b > 0 ? (int) round(($a - $b) * 100 / $b) : null;

        return [
            ['key' => 'revenue', 'label' => 'Chiffre d’affaires encaissé', 'value' => $now['revenue'], 'money' => true, 'delta' => $delta($now['revenue'], $before['revenue']), 'upIsGood' => true],
            ['key' => 'count', 'label' => 'Commandes payées', 'value' => $now['count'], 'money' => false, 'delta' => $delta($now['count'], $before['count']), 'upIsGood' => true],
            ['key' => 'average', 'label' => 'Panier moyen', 'value' => $now['average'], 'money' => true, 'delta' => $delta($now['average'], $before['average']), 'upIsGood' => true],
            ['key' => 'lost', 'label' => 'Annulées ou expirées', 'value' => $now['lost'], 'money' => false, 'delta' => $delta($now['lost'], $before['lost']), 'upIsGood' => false],
        ];
    }

    /**
     * Courbe des ventes : par heure pour un jour (avec le jour de comparaison en gris), par jour sinon.
     *
     * @return array{mode: string, labels: list<string>, current: list<int>, counts: list<int>, previous: ?list<int>, currentLabel: string, previousLabel: ?string, nowIndex: ?int}
     */
    #[Computed]
    public function series(): array
    {
        $r = $this->range;

        if ($r['days'] === 1) {
            $hourOf = fn ($o) => (int) $o->created_at->format('G');
            $hours = $this->orders->map($hourOf)->merge($this->previousOrders->map($hourOf));
            $first = min(8, $hours->min() ?? 8);
            $last = max(22, $hours->max() ?? 22);
            $range = range($first, $last);
            $sum = fn (Collection $orders) => array_map(fn ($h) => (int) $orders->filter(fn ($o) => $hourOf($o) === $h)->sum('total'), $range);
            $current = $sum($this->orders);
            $nowIndex = null;
            if ($this->period === 'today') {
                // Pas de courbe à zéro dans le futur : la courbe s'arrête à l'heure en cours.
                $nowIndex = max(0, min(count($range) - 1, now()->hour - $first));
                $current = array_slice($current, 0, $nowIndex + 1);
            }

            return [
                'mode' => 'hours',
                'labels' => array_map(fn ($h) => $h.'h', $range),
                'current' => $current,
                'counts' => array_map(fn ($h) => $this->orders->filter(fn ($o) => $hourOf($o) === $h)->count(), array_slice($range, 0, count($current))),
                'previous' => $sum($this->previousOrders),
                'currentLabel' => $r['label'],
                'previousLabel' => ucfirst($r['prevFrom']->translatedFormat('l j F')),
                'nowIndex' => $nowIndex,
            ];
        }

        $byDay = $this->orders->groupBy(fn ($o) => $o->business_date->toDateString());
        $days = collect(range(0, $r['days'] - 1))->map(fn ($i) => $r['from']->addDays($i));

        return [
            'mode' => 'days',
            'labels' => $days->map(fn ($d) => $r['days'] > 7 ? $d->translatedFormat('j/m') : ucfirst($d->translatedFormat('D j')))->all(),
            'current' => $days->map(fn ($d) => (int) ($byDay[$d->toDateString()] ?? collect())->sum('total'))->all(),
            'counts' => $days->map(fn ($d) => ($byDay[$d->toDateString()] ?? collect())->count())->all(),
            'previous' => null,
            'currentLabel' => $r['label'],
            'previousLabel' => null,
            'nowIndex' => null,
        ];
    }

    /** Ventes par moyen de paiement, dans l'ordre fixe des moyens (chaque moyen garde sa couleur et sa place). */
    #[Computed]
    public function byMethod(): Collection
    {
        $total = max(1, (int) $this->orders->sum('total'));

        return $this->orders->filter(fn ($o) => $o->paidPaymentMethod)
            ->groupBy(fn ($o) => $o->paidPaymentMethod->type->value)
            ->map(function ($group, $type) use ($total) {
                $type = PaymentType::from($type);

                return [
                    'label' => $type->shortLabel(),
                    'logo' => $type->logoUrl(),
                    'color' => $type->chartColor(),
                    'count' => $group->count(),
                    'total' => (int) $group->sum('total'),
                    'share' => round($group->sum('total') * 100 / $total, 1),
                    'order' => array_search($type, PaymentType::cases(), true),
                ];
            })->sortBy('order')->values();
    }

    /** Montants encaissés par chaque serveur (à lui réclamer en fin de service). */
    #[Computed]
    public function byWaiter(): Collection
    {
        return $this->orders->groupBy(fn ($o) => $o->paidBy?->name ?? 'Non attribué')
            ->map(fn ($g, $name) => ['name' => $name, 'count' => $g->count(), 'total' => (int) $g->sum('total')])
            ->sortByDesc('total')->values();
    }

    #[Computed]
    public function topProducts(): Collection
    {
        return OrderItem::query()
            ->whereIn('order_id', $this->orders->pluck('id'))
            ->selectRaw('name, SUM(quantity) as qty, SUM(quantity * unit_price) as total')
            ->groupBy('name')->orderByDesc('qty')->orderBy('name')->limit(6)->get();
    }

    /** Plats suivis en stock presque épuisés. */
    #[Computed]
    public function lowStock(): Collection
    {
        return Product::whereNotNull('stock')->where('stock', '<=', 5)->orderBy('stock')->get();
    }

    public function render()
    {
        return view('livewire.manager.dashboard');
    }
}
