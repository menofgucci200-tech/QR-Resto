@php
    $seat = $this->seat;
    $establishment = $seat->establishment;
    $open = $establishment->acceptsOrders();
    $closedMessage = $open ? null : $establishment->closedMessage();
    $schedule = $establishment->schedule();
@endphp
<div class="mx-auto min-h-screen max-w-lg bg-white pb-28">
    {{-- En-tête --}}
    <header class="relative overflow-hidden bg-brand-600 px-4 pb-4 text-white {{ $establishment->coverUrl() ? 'pt-24' : 'pt-5' }}">
        @if ($establishment->coverUrl())
            <img src="{{ $establishment->coverUrl() }}" alt="" class="absolute inset-0 h-full w-full object-cover">
            <div class="absolute inset-0 bg-linear-to-t from-brand-700/95 via-brand-700/70 to-brand-700/20"></div>
        @endif
        <div class="relative flex items-start justify-between gap-3">
            <div class="flex min-w-0 items-center gap-3">
                @if ($establishment->logoUrl())
                    <img src="{{ $establishment->logoUrl() }}" alt="{{ $establishment->name }}" class="h-14 w-14 shrink-0 rounded-2xl bg-white object-contain p-1 shadow-md">
                @endif
                <div class="min-w-0">
                    <h1 class="text-xl font-bold leading-tight">{{ $establishment->name }}</h1>
                    @if ($establishment->tagline)<p class="text-sm text-white/90">{{ $establishment->tagline }}</p>@endif
                    @if ($establishment->address)<p class="text-xs text-white/75">{{ $establishment->address }}</p>@endif
                </div>
            </div>
            <span class="shrink-0 rounded-full bg-white/20 px-3 py-1 text-sm font-semibold backdrop-blur">{{ $seat->label() }}</span>
        </div>
        @if ($this->activeOrdersCount > 0)
            <a href="{{ route('client.orders', $token) }}" wire:navigate class="relative mt-3 flex items-center justify-between rounded-xl bg-white/15 px-3 py-2 text-sm font-medium">
                <span>Suivre mes commandes en cours ({{ $this->activeOrdersCount }})</span><span>→</span>
            </a>
        @endif
    </header>

    @if (! $open)
        <div class="m-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <div class="font-semibold">{{ $closedMessage }}</div>
            <div>Vous pouvez consulter le menu.</div>
        </div>
    @endif
    @php $upcoming = $schedule->upcomingExceptions(now(), 14); @endphp
    @if ($schedule->isRestricted() || $upcoming->isNotEmpty())
        <details class="mx-4 mt-3 rounded-xl border border-gray-100 px-4 py-2 text-sm">
            <summary class="font-medium text-gray-700">Horaires d’ouverture</summary>
            <div class="mt-2 space-y-1">
                @foreach ($schedule->weekSummary() as $day => $hours)
                    <div class="flex justify-between gap-3 {{ $day === now()->dayOfWeekIso ? 'font-semibold' : '' }}">
                        <span class="capitalize">{{ \App\Support\OpeningSchedule::DAYS[$day] }}</span>
                        <span class="text-right {{ $hours ? '' : 'text-gray-400' }}">{{ $hours ?: 'Fermé' }}</span>
                    </div>
                @endforeach
                @if ($upcoming->isNotEmpty())<div class="pt-1 text-xs font-semibold uppercase tracking-wide text-gray-400">Exceptions</div>@endif
                @foreach ($upcoming as $exception)
                    <div class="flex justify-between gap-3 {{ $exception->isClosed() ? 'text-red-600' : 'text-green-700' }}">
                        <span class="first-letter:uppercase">{{ \App\Support\OpeningSchedule::dateLabel($exception->date) }}@if ($exception->label) · {{ $exception->label }}@endif</span>
                        <span class="text-right">{{ $exception->isClosed() ? 'Fermé' : \App\Support\OpeningSchedule::slotLabel($exception->opens_at, $exception->closes_at) }}</span>
                    </div>
                @endforeach
            </div>
        </details>
    @endif

    @if ($step === 'menu')
        {{-- Onglets des catégories --}}
        <nav class="sticky top-0 z-10 flex gap-2 overflow-x-auto border-b border-gray-100 bg-white px-4 py-3">
            @foreach ($this->categories as $category)
                <a href="#cat-{{ $category->id }}" class="whitespace-nowrap rounded-full bg-gray-100 px-3 py-1.5 text-sm font-medium text-gray-700 transition hover:bg-brand-50 hover:text-brand-700 active:scale-95">{{ $category->name }}</a>
            @endforeach
        </nav>

        @if ($flash)
            <div wire:key="flash-{{ md5($flash.microtime()) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 2000)" x-show="show" x-transition
                 class="fixed inset-x-0 top-4 z-50 mx-auto w-fit rounded-full bg-gray-900 px-4 py-2 text-sm text-white shadow-lg">✓ {{ $flash }}</div>
        @endif

        @foreach ($this->categories as $category)
            <section id="cat-{{ $category->id }}" class="scroll-mt-16 px-4 pt-5 {{ $category->active ? '' : 'opacity-60' }}">
                <h2 class="mb-2 flex items-center gap-2 text-lg font-bold">{{ $category->name }}
                    @unless ($category->active)<span class="rounded bg-gray-200 px-2 py-0.5 text-xs font-medium text-gray-600">Indisponible pour le moment</span>@endunless
                </h2>
                <div class="divide-y divide-gray-100">
                    @foreach ($category->products as $product)
                        @php
                            $orderable = $category->active && $product->available && $product->inStock();
                            $badge = ! $product->available ? 'Indisponible' : (! $product->inStock() ? 'Épuisé' : null);
                        @endphp
                        <button type="button" wire:key="p-{{ $product->id }}" wire:click="openProduct({{ $product->id }})" @disabled(! $orderable || ! $open)
                                class="group -mx-2 flex w-[calc(100%+1rem)] items-center gap-3 rounded-xl px-2 py-3 text-left transition-colors enabled:hover:bg-orange-50/60 {{ $orderable ? '' : 'opacity-50' }}">
                            @if ($product->photoUrl())
                                <img src="{{ $product->photoUrl() }}" alt="" loading="lazy" class="h-16 w-16 shrink-0 rounded-xl object-cover transition duration-300 group-enabled:group-hover:scale-105">
                            @endif
                            <div class="min-w-0 flex-1">
                                <div class="font-semibold">{{ $product->name }}</div>
                                @if ($product->description)<div class="line-clamp-2 text-sm text-gray-500">{{ $product->description }}</div>@endif
                                <div class="mt-1 text-sm font-semibold text-brand-700">
                                    @fcfa($product->price)
                                    @if ($badge && $category->active)<span class="ml-2 rounded bg-gray-200 px-1.5 py-0.5 text-xs font-medium text-gray-600">{{ $badge }}</span>@endif
                                    @if ($orderable && $product->lowStock())<span class="ml-2 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800">Plus que {{ $product->lowStock() }}</span>@endif
                                </div>
                            </div>
                            @if ($orderable && $open)
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xl font-bold text-brand-700 transition duration-200 group-hover:scale-110 group-hover:bg-brand-600 group-hover:text-white group-active:scale-95">+</span>
                            @endif
                        </button>
                    @endforeach
                </div>
            </section>
        @endforeach

        {{-- Barre panier --}}
        @if ($this->cartCount > 0)
            <div class="animate-sheet-up fixed inset-x-0 bottom-0 z-20 mx-auto max-w-lg border-t border-gray-100 bg-white p-3">
                <button wire:click="goToCheckout" class="btn-primary w-full justify-between! py-3.5! text-base">
                    <span class="rounded-lg bg-white/20 px-2 py-0.5">{{ $this->cartCount }}</span>
                    <span>Voir mon panier</span>
                    <span>@fcfa($this->cartTotal)</span>
                </button>
            </div>
        @endif
    @else
        {{-- Récapitulatif et paiement --}}
        <div class="px-4 pt-4">
            <button wire:click="$set('step', 'menu')" class="link mb-3 text-sm font-medium text-brand-700">← Continuer mes achats</button>
            <h2 class="mb-3 text-lg font-bold">Ma commande</h2>

            <div class="divide-y divide-gray-100 rounded-2xl border border-gray-200">
                @foreach ($this->cart as $line)
                    <div wire:key="l-{{ $line->key }}" class="flex items-center gap-3 p-3">
                        <div class="min-w-0 flex-1">
                            <div class="font-medium">{{ $line->name }}</div>
                            @if ($line->options)<div class="text-xs text-gray-500">{{ $line->options }}</div>@endif
                            @if ($line->note)<div class="text-xs italic text-gray-500">« {{ $line->note }} »</div>@endif
                            @unless ($line->available)<div class="text-xs font-medium text-red-600">Plus disponible : retirez-le</div>@endunless
                            @if ($line->available && $line->short !== null)<div class="text-xs font-medium text-red-600">Il n’en reste que {{ $line->short }} : réduisez la quantité</div>@endif
                            <div class="text-sm font-semibold">@fcfa($line->unit_price * $line->quantity)</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <button wire:click="changeQuantity('{{ $line->key }}', -1)" class="h-8 w-8 rounded-full border border-gray-300 transition hover:border-brand-500 hover:bg-brand-50 active:scale-90 text-lg">−</button>
                            <span class="w-5 text-center font-semibold">{{ $line->quantity }}</span>
                            <button wire:click="changeQuantity('{{ $line->key }}', 1)" class="h-8 w-8 rounded-full border border-gray-300 transition hover:border-brand-500 hover:bg-brand-50 active:scale-90 text-lg">+</button>
                        </div>
                    </div>
                @endforeach
                <div class="flex justify-between p-3 text-base font-bold">
                    <span>Total</span><span>@fcfa($this->cartTotal)</span>
                </div>
            </div>

            <h3 class="mt-6 mb-2 font-bold">Comment allez-vous payer ?</h3>
            <div class="space-y-2">
                @foreach ($this->paymentMethods as $method)
                    <label wire:key="pm-{{ $method->id }}" class="flex cursor-pointer items-center gap-3 rounded-xl border p-3 transition {{ $paymentMethodId === $method->id ? 'border-brand-500 bg-brand-50' : 'border-gray-200 hover:bg-gray-50' }}">
                        <input type="radio" wire:model.live="paymentMethodId" value="{{ $method->id }}" class="accent-brand-600">
                        <x-payment-logo :type="$method->type" class="h-10 w-10" />
                        <span class="min-w-0">
                            <span class="block font-medium">{{ $method->label() }}</span>
                            @if ($method->instructions)<span class="block text-xs text-gray-500">{{ $method->instructions }}</span>@endif
                        </span>
                    </label>
                @endforeach
            </div>

            @if ($this->paymentMethods->firstWhere('id', $paymentMethodId)?->type?->value === 'cash')
                @php
                    $total = $this->cartTotal;
                    $bills = collect([1000, 2000, 5000, 10000, 20000])->filter(fn ($b) => $b > $total)->take(3);
                @endphp
                <div class="mt-4">
                    <label class="label">Avec quel billet ? (pour que le serveur prépare la monnaie)</label>
                    <select wire:model="cashTendered" class="input">
                        <option value="">J’ai le montant exact</option>
                        @foreach ($bills as $bill)
                            <option value="{{ $bill }}">@fcfa($bill)</option>
                        @endforeach
                    </select>
                </div>
            @endif

            @if ($error)
                <div class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ $error }}</div>
            @endif

            <p class="mt-5 text-sm text-gray-600">Un serveur viendra à votre table pour encaisser. Votre commande part en cuisine dès que le paiement est validé.</p>

            <button wire:click="placeOrder" wire:loading.attr="disabled" @disabled(! $open) class="btn-primary mt-4 w-full py-3.5! text-base">
                <span wire:loading.remove wire:target="placeOrder">Envoyer la commande · @fcfa($this->cartTotal)</span>
                <span wire:loading wire:target="placeOrder">Envoi…</span>
            </button>
        </div>
    @endif

    {{-- Fiche produit --}}
    @if ($product = $this->product)
        @php
            $extras = $product->optionGroups->flatMap->options->whereIn('id', array_merge([], ...array_values($selected ?: [[]])))->sum('extra_price');
            $price = ($product->price + $extras) * max(1, $quantity);
        @endphp
        <div class="animate-fade-in fixed inset-0 z-40 flex items-end justify-center bg-black/40" wire:click.self="closeProduct">
            <div class="animate-sheet-up max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-white p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-bold">{{ $product->name }}</h3>
                        @if ($product->description)<p class="text-sm text-gray-500">{{ $product->description }}</p>@endif
                    </div>
                    <button wire:click="closeProduct" class="text-2xl leading-none text-gray-400 transition duration-200 hover:rotate-90 hover:text-gray-700" aria-label="Fermer">×</button>
                </div>

                @foreach ($product->optionGroups as $group)
                    <div class="mt-5" wire:key="g-{{ $group->id }}">
                        <div class="mb-2 flex items-center justify-between">
                            <span class="font-semibold">{{ $group->name }}</span>
                            <span class="text-xs {{ $group->isRequired() ? 'text-brand-700' : 'text-gray-500' }}">
                                {{ $group->isRequired() ? 'Obligatoire' : 'Facultatif' }}{{ $group->max_choices > 1 ? ' · '.$group->max_choices.' max' : '' }}
                            </span>
                        </div>
                        <div class="space-y-2">
                            @foreach ($group->options as $option)
                                @php $on = in_array($option->id, $selected[$group->id] ?? []); @endphp
                                <button type="button" wire:key="o-{{ $option->id }}" wire:click="toggleOption({{ $group->id }}, {{ $option->id }})"
                                        class="flex w-full items-center justify-between rounded-xl border px-3 py-2.5 text-left text-sm transition active:scale-[0.98] {{ $on ? 'border-brand-500 bg-brand-50 font-semibold' : 'border-gray-200 hover:border-brand-200 hover:bg-gray-50' }}">
                                    <span>{{ $on ? '●' : '○' }} {{ $option->name }}</span>
                                    @if ($option->extra_price)<span>+ @fcfa($option->extra_price)</span>@endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <div class="mt-5">
                    <label class="label">Une précision ? (facultatif)</label>
                    <input type="text" wire:model="note" maxlength="150" placeholder="Ex. : sans piment" class="input">
                </div>

                @if ($error)
                    <div class="mt-3 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-800">{{ $error }}</div>
                @endif

                <div class="mt-5 flex items-center gap-3">
                    <div class="flex items-center gap-2">
                        <button wire:click="$set('quantity', {{ max(1, $quantity - 1) }})" class="h-10 w-10 rounded-full border border-gray-300 transition hover:border-brand-500 hover:bg-brand-50 active:scale-90 text-xl">−</button>
                        <span class="w-6 text-center text-lg font-semibold">{{ $quantity }}</span>
                        <button wire:click="$set('quantity', {{ min(50, $quantity + 1) }})" class="h-10 w-10 rounded-full border border-gray-300 transition hover:border-brand-500 hover:bg-brand-50 active:scale-90 text-xl">+</button>
                    </div>
                    <button wire:click="addToCart" class="btn-primary flex-1 py-3!">Ajouter · @fcfa($price)</button>
                </div>
            </div>
        </div>
    @endif
</div>
