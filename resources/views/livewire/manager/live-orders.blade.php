@php
    use App\Enums\OrderStatus;
    use App\Livewire\Manager\LiveOrders;
    $counts = $this->counts;
    $shown = $this->shown;
    $steps = OrderStatus::active();
    $chip = [
        'all' => 'bg-white text-gray-900',
        'pay' => 'bg-amber-400 text-amber-950',
        'kitchen' => 'bg-indigo-400 text-indigo-950',
        'ready' => 'bg-green-400 text-green-950',
        'late' => 'bg-red-500 text-white',
    ];
    $accent = ['pay' => 'bg-amber-400', 'kitchen' => 'bg-indigo-500', 'ready' => 'bg-green-500'];
@endphp
<section wire:poll.4s.keep-alive="refresh" x-data="liveTitle" data-count="{{ $counts['all'] }}"
         class="animate-fade-up relative overflow-clip rounded-3xl bg-gray-900 p-4 text-white shadow-xl shadow-gray-900/10 sm:p-5">
    {{-- Halo discret derrière l'en-tête --}}
    <div class="pointer-events-none absolute -top-24 -right-16 h-56 w-56 rounded-full bg-brand-600/30 blur-3xl" aria-hidden="true"></div>

    <div class="relative flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <span class="relative flex h-3 w-3">
                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-red-400 opacity-75"></span>
                <span class="relative inline-flex h-3 w-3 rounded-full bg-red-500"></span>
            </span>
            <h2 class="text-lg font-extrabold tracking-tight">En direct</h2>
            <span wire:key="live-total-{{ $counts['all'] }}" class="count-pop rounded-full bg-white/10 px-2.5 py-0.5 text-sm font-bold tabular-nums">{{ $counts['all'] }} en cours</span>
        </div>
        <a href="{{ route('waiter.board') }}" wire:navigate class="group flex items-center gap-1 rounded-full bg-white/10 px-3 py-1.5 text-sm font-semibold transition hover:bg-white/20">
            Gérer les commandes <span class="transition-transform group-hover:translate-x-0.5">→</span>
        </a>
    </div>

    {{-- Résumé par étape, qui sert aussi de filtre --}}
    <div class="relative -mx-4 mt-4 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:px-0" role="group" aria-label="Filtrer les commandes">
        @foreach (LiveOrders::FILTERS as $key => $label)
            @php $on = $filter === $key; $n = $counts[$key]; @endphp
            <button type="button" wire:click="setFilter('{{ $key }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                    class="flex shrink-0 items-center gap-2 rounded-full px-3 py-1.5 text-sm font-semibold transition active:scale-95
                           {{ $on ? $chip[$key].' shadow-lg' : 'bg-white/5 text-white/80 hover:bg-white/10' }}
                           {{ $key === 'late' && $n > 0 && ! $on ? 'text-red-300 ring-1 ring-red-500/60' : '' }}
                           {{ $n === 0 && $key !== 'all' && ! $on ? 'opacity-50' : '' }}">
                @if ($key !== 'all' && ! $on)<span class="h-2 w-2 rounded-full {{ $key === 'late' ? 'bg-red-500' : $accent[$key] }}"></span>@endif
                {{ $label }}
                <span wire:key="chip-{{ $key }}-{{ $n }}" class="count-pop tabular-nums {{ $on ? 'opacity-70' : 'text-white/50' }}">{{ $n }}</span>
            </button>
        @endforeach
    </div>

    {{-- Les commandes : en ligne défilante sur téléphone, en grille sur ordinateur --}}
    <div class="relative -mx-4 mt-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 pb-2 [scrollbar-width:none] sm:mx-0 sm:grid sm:grid-cols-2 sm:overflow-visible sm:px-0 sm:pb-0 lg:grid-cols-3 2xl:grid-cols-4">
        @forelse ($shown as $order)
            @php
                $stage = LiveOrders::stage($order);
                $late = LiveOrders::isLate($order);
                $age = $order->ageInMinutes();
                $isNew = $age < LiveOrders::NEW_MINUTES;
                $step = array_search($order->status, $steps, true);
                $items = $order->items;
            @endphp
            <a href="{{ route('waiter.board') }}" wire:navigate wire:key="live-{{ $order->id }}"
               class="live-card group relative flex w-[78%] shrink-0 snap-start flex-col overflow-hidden rounded-2xl bg-white p-4 pl-5 text-gray-900 shadow-sm transition duration-300 hover:-translate-y-0.5 hover:shadow-xl sm:w-auto
                      {{ $late ? 'late-ring' : '' }} {{ $isNew ? 'new-ring' : '' }}">
                <span class="absolute inset-y-0 left-0 w-1.5 {{ $late ? 'bg-red-500' : $accent[$stage] }}" aria-hidden="true"></span>

                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="text-xl font-extrabold tracking-tight">{{ $order->code() }}</span>
                            @if ($isNew)
                                <span class="rounded-full bg-brand-600 px-2 py-0.5 text-[10px] font-bold tracking-wide text-white uppercase">Nouvelle</span>
                            @endif
                        </div>
                        <div class="truncate text-sm font-medium text-gray-500">{{ $order->seatLabel() }}</div>
                    </div>
                    <div class="text-right">
                        <div class="text-lg leading-none font-bold tabular-nums {{ $late ? 'text-red-600' : 'text-gray-900' }}"
                             wire:ignore x-data="elapsed" data-since="{{ $order->created_at->timestamp }}">{{ $age < 1 ? '< 1 min' : $age.' min' }}</div>
                        <div class="mt-0.5 text-[11px] font-medium {{ $late ? 'text-red-500' : 'text-gray-400' }}">{{ $late ? 'en retard' : 'd’attente' }}</div>
                    </div>
                </div>

                <span class="mt-3 inline-flex self-start rounded-full px-2 py-0.5 text-xs font-semibold {{ $order->status->badge() }}">{{ $order->status->label() }}</span>

                {{-- Avancement : paiement → cuisine → préparation → prête --}}
                <div class="mt-2.5 flex gap-1" aria-hidden="true">
                    @foreach ($steps as $n => $s)
                        <span class="h-1.5 flex-1 rounded-full transition-colors duration-500 {{ $n <= $step ? ($stage === 'ready' ? 'bg-green-500' : ($late ? 'bg-red-500' : 'bg-brand-500')) : 'bg-gray-100' }}"></span>
                    @endforeach
                </div>

                <ul class="mt-3 flex-1 space-y-0.5 text-sm">
                    @foreach ($items->take(3) as $item)
                        <li class="truncate"><span class="font-semibold tabular-nums">{{ $item->quantity }}×</span> {{ $item->name }}</li>
                    @endforeach
                    @if ($items->count() > 3)
                        <li class="text-xs text-gray-400">+ {{ $items->count() - 3 }} autre{{ $items->count() > 4 ? 's' : '' }}</li>
                    @endif
                </ul>

                <div class="mt-3 flex items-center justify-between border-t border-gray-100 pt-3 text-sm">
                    <span class="flex min-w-0 items-center gap-1.5 text-gray-500">
                        @if ($order->assignedUser)
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-gray-900 text-[9px] font-bold text-white">{{ \App\Support\Initials::of($order->assignedUser->name) }}</span>
                            <span class="truncate">{{ $order->assignedUser->name }}</span>
                        @else
                            <span class="truncate italic">Aucun serveur</span>
                        @endif
                    </span>
                    <span class="font-bold tabular-nums">@fcfa($order->total)</span>
                </div>
            </a>
        @empty
            <div class="col-span-full w-full rounded-2xl border border-dashed border-white/20 py-10 text-center">
                <div class="text-3xl" aria-hidden="true">{{ $filter === 'all' ? '🍽️' : '✓' }}</div>
                <p class="mt-2 text-sm font-semibold">{{ $filter === 'all' ? 'Aucune commande en cours' : 'Rien dans « '.LiveOrders::FILTERS[$filter].' »' }}</p>
                <p class="mt-0.5 text-sm text-white/50">{{ $filter === 'all' ? 'Les nouvelles commandes apparaissent ici dès qu’un client commande.' : 'Les autres commandes sont dans « Toutes ».' }}</p>
            </div>
        @endforelse
    </div>
</section>
