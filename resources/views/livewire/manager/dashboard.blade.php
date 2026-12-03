@php
    $r = $this->range;
    $series = $this->series;
    $methods = $this->byMethod;
    $waiters = $this->byWaiter;
    $top = $this->topProducts;
    $hasSales = $this->orders->isNotEmpty();
    $topMax = max(1, (int) $top->max('qty'));
    $waiterMax = max(1, (int) $waiters->max('total'));
@endphp
<div wire:poll.20s class="space-y-6">
    {{-- Barre de chargement pendant un changement de période --}}
    <div wire:loading.delay wire:target="setPeriod,date" class="fixed inset-x-0 top-0 z-50 h-0.5 overflow-hidden bg-brand-100">
        <div class="loading-bar h-full w-1/3 bg-brand-600"></div>
    </div>

    <h1 class="animate-fade-up text-2xl font-extrabold tracking-tight">Tableau de bord</h1>

    {{-- Le cœur de l’activité : les commandes en cours, rafraîchies toutes les 4 secondes --}}
    <livewire:manager.live-orders :key="'live-orders'" />

    {{-- Chiffres et période --}}
    <div class="flex flex-wrap items-end justify-between gap-4 pt-2">
        <div class="animate-fade-up">
            <h2 class="text-lg font-bold tracking-tight">Chiffres</h2>
            <p class="mt-0.5 flex items-center gap-2 text-sm text-gray-500">
                <span class="relative flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-green-400 opacity-75"></span><span class="relative inline-flex h-2 w-2 rounded-full bg-green-500"></span></span>
                {{ $r['label'] }} · à jour à {{ now()->format('H:i') }}
            </p>
        </div>
        <div class="animate-fade-up flex flex-wrap items-center gap-2" style="animation-delay: 60ms">
            <div x-data="segmented" class="relative flex rounded-2xl bg-gray-200/70 p-1" role="group" aria-label="Période">
                <span x-ref="pill" class="segment-pill absolute top-1 bottom-1 rounded-xl bg-white shadow-sm" :style="pill" x-cloak></span>
                @foreach (\App\Livewire\Manager\Dashboard::PERIODS as $key => $label)
                    <button type="button" wire:click="setPeriod('{{ $key }}')" @click="moveTo($el)" aria-pressed="{{ $period === $key ? 'true' : 'false' }}"
                            class="relative z-10 rounded-xl px-3 py-1.5 text-sm font-semibold transition-colors duration-200 {{ $period === $key ? 'text-gray-900' : 'text-gray-500 hover:text-gray-800' }}">{{ $label }}</button>
                @endforeach
            </div>
            <label class="relative flex cursor-pointer items-center gap-2 rounded-2xl border px-3 py-1.5 text-sm font-semibold transition {{ $period === 'day' ? 'border-brand-300 bg-brand-50 text-brand-700' : 'border-gray-200 bg-white text-gray-600 hover:border-gray-300' }}">
                @include('partials.nav-icon', ['name' => 'manager.service', 'class' => 'h-4 w-4'])
                <span>{{ $period === 'day' ? $r['from']->translatedFormat('j M Y') : 'Autre jour' }}</span>
                <input type="date" wire:model.live="date" max="{{ now()->toDateString() }}" class="absolute inset-0 cursor-pointer opacity-0" aria-label="Choisir un jour">
            </label>
        </div>
    </div>

    <div wire:loading.class="opacity-60" wire:target="setPeriod,date" class="space-y-6 transition-opacity duration-200">
        {{-- Chiffres clés --}}
        <div class="grid grid-cols-2 gap-3 lg:gap-4 xl:grid-cols-4">
            @foreach ($this->kpis as $i => $kpi)
                @php
                    $good = $kpi['delta'] === null || $kpi['delta'] === 0 ? null : (($kpi['delta'] > 0) === $kpi['upIsGood']);
                @endphp
                <div wire:key="kpi-{{ $kpi['key'] }}" style="--i: {{ $i }}" class="card-in kpi-card group relative overflow-hidden rounded-2xl border border-gray-200 bg-white p-4 shadow-sm transition duration-300 hover:-translate-y-0.5 hover:shadow-md lg:p-5">
                    <div class="text-xs font-medium text-gray-500 lg:text-sm">{{ $kpi['label'] }}</div>
                    <div x-data="countUp" data-value="{{ $kpi['value'] }}" class="mt-1.5 flex flex-wrap items-baseline gap-x-1.5 text-2xl font-extrabold tracking-tight tabular-nums lg:text-3xl">
                        <span wire:ignore x-ref="out">{{ number_format($kpi['value'], 0, ',', ' ') }}</span>
                        @if ($kpi['money'])<span class="text-sm font-bold text-gray-400">FCFA</span>@endif
                    </div>
                    <div class="mt-2 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs">
                        @if ($kpi['delta'] === null)
                            <span class="text-gray-400">Pas de comparaison</span>
                        @else
                            <span class="inline-flex items-center gap-0.5 rounded-full px-1.5 py-0.5 font-semibold {{ $good === null ? 'bg-gray-100 text-gray-600' : ($good ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700') }}">
                                <svg viewBox="0 0 12 12" class="h-3 w-3 {{ $kpi['delta'] < 0 ? 'rotate-180' : '' }} {{ $kpi['delta'] === 0 ? 'hidden' : '' }}" fill="currentColor" aria-hidden="true"><path d="M6 2l4 5H2z"/></svg>
                                {{ $kpi['delta'] > 0 ? '+' : '' }}{{ $kpi['delta'] }} %
                            </span>
                            <span class="text-gray-400">{{ $r['compareLabel'] }}</span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <div class="grid gap-4 xl:grid-cols-3">
            {{-- Courbe des ventes --}}
            <section style="--i: 4" class="card-in rounded-2xl border border-gray-200 bg-white p-4 shadow-sm lg:p-5 xl:col-span-2">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 class="font-bold">Ventes {{ $series['mode'] === 'hours' ? 'heure par heure' : 'jour par jour' }}</h2>
                        <p class="text-xs text-gray-500">Montants encaissés{{ $series['mode'] === 'hours' ? ', selon l’heure de la commande' : '' }}</p>
                    </div>
                    @if ($series['previous'])
                        <div class="flex flex-wrap items-center gap-3 text-xs text-gray-600">
                            <span class="flex items-center gap-1.5"><span class="h-0.5 w-4 rounded-full bg-brand-600"></span>{{ $series['currentLabel'] }}</span>
                            <span class="flex items-center gap-1.5"><span class="h-0.5 w-4 rounded-full bg-gray-300"></span>{{ $series['previousLabel'] }}</span>
                        </div>
                    @endif
                </div>
                <div x-data="salesChart" data-series='@json($series)' class="relative mt-3">
                    <div wire:ignore x-ref="canvas" class="h-56 w-full lg:h-64"></div>
                    <div x-show="tip" x-cloak class="chart-tip pointer-events-none absolute top-0 z-10 whitespace-nowrap rounded-xl bg-gray-900 px-3 py-2 text-xs text-white shadow-xl" :style="tip && `left:${tip.x}px; transform: translateX(${tip.flip ? 'calc(-100% - 12px)' : '12px'})`">
                        <div class="font-semibold" x-text="tip?.label"></div>
                        <div class="mt-0.5 flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-brand-500"></span><span x-text="tip?.value"></span></div>
                        <div class="text-white/60" x-text="tip?.count"></div>
                        <template x-if="tip?.previous"><div class="mt-0.5 flex items-center gap-1.5 text-white/70"><span class="h-2 w-2 rounded-full bg-gray-400"></span><span x-text="tip.previous"></span></div></template>
                    </div>
                </div>
                @unless ($hasSales)
                    <p class="mt-2 text-center text-sm text-gray-400">Aucune vente encaissée sur cette période.</p>
                @endunless
            </section>

            {{-- Moyens de paiement --}}
            <section style="--i: 5" class="card-in flex flex-col rounded-2xl border border-gray-200 bg-white p-4 shadow-sm lg:p-5">
                <h2 class="font-bold">Moyens de paiement</h2>
                <p class="text-xs text-gray-500">Part du chiffre d’affaires</p>
                @if ($methods->isNotEmpty())
                    <div class="mt-4 flex h-7 gap-0.5 overflow-hidden rounded-lg" role="img" aria-label="{{ $methods->map(fn ($m) => $m['label'].' '.$m['share'].' %')->implode(', ') }}">
                        @foreach ($methods as $i => $m)
                            <div wire:key="seg-{{ $m['label'] }}" class="grow-x group relative flex items-center overflow-hidden rounded-md transition-all duration-700 ease-out" style="width: {{ $m['share'] }}%; background: {{ $m['color'] }}; --i: {{ $i }}" title="{{ $m['label'] }} : {{ $m['share'] }} %">
                                @if ($m['share'] >= 15)<span class="pl-2 text-[11px] font-bold whitespace-nowrap {{ in_array($m['color'], ['#eda100', '#1baf7a', '#e87ba4']) ? 'text-gray-900' : 'text-white' }}">{{ round($m['share']) }} %</span>@endif
                            </div>
                        @endforeach
                    </div>
                    <ul class="mt-4 flex-1 space-y-1">
                        @foreach ($methods as $m)
                            <li wire:key="pm-{{ $m['label'] }}" class="flex items-center gap-3 rounded-xl px-2 py-1.5 transition hover:bg-gray-50">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background: {{ $m['color'] }}"></span>
                                <img src="{{ $m['logo'] }}" alt="" class="h-7 w-7 shrink-0 rounded-md object-contain">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-medium">{{ $m['label'] }}</span>
                                    <span class="block text-xs text-gray-400">{{ $m['count'] }} commande{{ $m['count'] > 1 ? 's' : '' }} · {{ round($m['share']) }} %</span>
                                </span>
                                <span class="shrink-0 text-right text-sm font-semibold whitespace-nowrap tabular-nums">@fcfa($m['total'])</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="flex flex-1 items-center justify-center py-8 text-sm text-gray-400">Aucune vente.</div>
                @endif
            </section>
        </div>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            {{-- Meilleures ventes --}}
            <section style="--i: 6" class="card-in rounded-2xl border border-gray-200 bg-white p-4 shadow-sm lg:p-5">
                <h2 class="font-bold">Plats les plus vendus</h2>
                <p class="text-xs text-gray-500">En nombre de portions</p>
                <ol class="mt-3 space-y-3">
                    @forelse ($top as $i => $p)
                        <li wire:key="top-{{ $p->name }}">
                            <div class="flex items-baseline gap-2 text-sm">
                                <span class="w-4 shrink-0 text-xs font-bold text-gray-400">{{ $i + 1 }}</span>
                                <span class="min-w-0 flex-1 truncate font-medium">{{ $p->name }}</span>
                                <span class="text-xs text-gray-500 tabular-nums">@fcfa($p->total)</span>
                            </div>
                            <div class="mt-1 ml-6 flex items-center gap-2">
                                <div class="h-2 flex-1 overflow-hidden rounded-full bg-gray-100">
                                    <div class="grow-x h-full rounded-full bg-brand-500 transition-all duration-700 ease-out" style="width: {{ round($p->qty * 100 / $topMax) }}%; --i: {{ $i }}"></div>
                                </div>
                                <span class="w-8 text-right text-xs font-semibold tabular-nums">{{ $p->qty }}</span>
                            </div>
                        </li>
                    @empty
                        <li class="py-8 text-center text-sm text-gray-400">Aucune vente.</li>
                    @endforelse
                </ol>
            </section>

            {{-- Serveurs --}}
            <section style="--i: 7" class="card-in rounded-2xl border border-gray-200 bg-white p-4 shadow-sm lg:p-5">
                <h2 class="font-bold">À remettre par serveur</h2>
                <p class="text-xs text-gray-500">Encaissé par chacun sur la période</p>
                <ul class="mt-3 space-y-2">
                    @forelse ($waiters as $i => $w)
                        @php $wi = \App\Support\Initials::of($w['name']); @endphp
                        <li wire:key="w-{{ $w['name'] }}" class="flex items-center gap-3 rounded-xl p-2 transition hover:bg-gray-50">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-700">{{ $wi }}</div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-baseline justify-between gap-2">
                                    <span class="truncate text-sm font-medium">{{ $w['name'] }}</span>
                                    <span class="text-sm font-semibold tabular-nums">@fcfa($w['total'])</span>
                                </div>
                                <div class="mt-1 flex items-center gap-2">
                                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-gray-100">
                                        <div class="grow-x h-full rounded-full bg-gray-400 transition-all duration-700 ease-out" style="width: {{ round($w['total'] * 100 / $waiterMax) }}%; --i: {{ $i }}"></div>
                                    </div>
                                    <span class="text-xs text-gray-400">{{ $w['count'] }} cde{{ $w['count'] > 1 ? 's' : '' }}</span>
                                </div>
                            </div>
                        </li>
                    @empty
                        <li class="py-8 text-center text-sm text-gray-400">Aucune vente.</li>
                    @endforelse
                </ul>
            </section>

            {{-- Stock --}}
            <section style="--i: 8" class="card-in rounded-2xl border p-4 shadow-sm md:col-span-2 lg:p-5 xl:col-span-1 {{ $this->lowStock->isNotEmpty() ? 'border-amber-200 bg-amber-50/60' : 'border-gray-200 bg-white' }}">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-bold {{ $this->lowStock->isNotEmpty() ? 'text-amber-900' : '' }}">Stock</h2>
                    <a href="{{ route('manager.menu') }}" wire:navigate class="link text-sm font-medium text-brand-700">Gérer →</a>
                </div>
                @if ($this->lowStock->isNotEmpty())
                    <p class="text-xs text-amber-800">{{ $this->lowStock->count() }} plat{{ $this->lowStock->count() > 1 ? 's' : '' }} presque épuisé{{ $this->lowStock->count() > 1 ? 's' : '' }}</p>
                    <ul class="mt-3 space-y-1.5">
                        @foreach ($this->lowStock->take(7) as $p)
                            <li wire:key="stock-{{ $p->id }}" class="flex items-center justify-between gap-2 rounded-xl bg-white/80 px-3 py-2 text-sm">
                                <span class="truncate">{{ $p->name }}</span>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-bold {{ $p->stock === 0 ? 'badge-wiggle bg-red-100 text-red-700' : 'bg-amber-100 text-amber-800' }}">{{ $p->stock === 0 ? 'Rupture' : $p->stock.' restant'.($p->stock > 1 ? 's' : '') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="flex items-center gap-3 py-6 text-sm text-gray-500">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-green-50 text-green-600">✓</span>
                        Aucun plat en rupture ni presque épuisé.
                    </div>
                @endif
            </section>
        </div>
    </div>

</div>
