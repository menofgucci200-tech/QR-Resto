@php
    $seat = $this->seat;
    $establishment = $seat->establishment;
    $open = $establishment->acceptsOrders();
    $closedMessage = $open ? null : $establishment->closedMessage();
    $schedule = $establishment->schedule();
@endphp
<div class="mx-auto min-h-screen max-w-2xl bg-gray-50 pb-32" x-data="qrMenu" data-category="{{ (int) $this->category }}">{{-- x-data fixe : s'il changeait à chaque réponse du serveur, le composant serait réinitialisé (page bloquée) --}}
    {{-- En-tête --}}
    <header class="relative overflow-hidden bg-brand-600 px-4 pb-5 text-white {{ $establishment->coverUrl() ? 'pt-28' : 'pt-6' }}">
        @if ($establishment->coverUrl())
            <img src="{{ $establishment->coverUrl() }}" alt="" class="animate-ken-burns absolute inset-0 h-full w-full object-cover">
            <div class="absolute inset-0 bg-linear-to-t from-brand-700/95 via-brand-700/70 to-brand-700/20"></div>
        @endif
        <div class="relative flex items-start justify-between gap-3">
            <div class="flex min-w-0 items-center gap-3">
                @if ($establishment->logoUrl())
                    <img src="{{ $establishment->logoUrl() }}" alt="{{ $establishment->name }}" class="animate-pop-in h-16 w-16 shrink-0 rounded-2xl bg-white object-contain p-1 shadow-xl ring-4 ring-white/30">
                @endif
                <div class="min-w-0">
                    <h1 class="animate-fade-up text-2xl font-extrabold leading-tight drop-shadow">{{ $establishment->name }}</h1>
                    @if ($establishment->tagline)<p class="animate-fade-up text-sm text-white/90" style="animation-delay: 80ms">{{ $establishment->tagline }}</p>@endif
                    @if ($establishment->address)<p class="animate-fade-up text-xs text-white/75" style="animation-delay: 140ms">{{ $establishment->address }}</p>@endif
                </div>
            </div>
            <span class="animate-pop-in shrink-0 rounded-full bg-white/20 px-3 py-1 text-sm font-semibold ring-1 ring-white/30 backdrop-blur" style="animation-delay: 200ms">{{ $seat->label() }}</span>
        </div>
        @if ($this->activeOrdersCount > 0)
            <a href="{{ route('client.orders', $token) }}" wire:navigate class="animate-fade-up relative mt-4 flex items-center justify-between rounded-2xl bg-white/15 px-4 py-2.5 text-sm font-semibold ring-1 ring-white/20 backdrop-blur transition hover:bg-white/25">
                <span>Suivre mes commandes en cours ({{ $this->activeOrdersCount }})</span><span>→</span>
            </a>
        @endif
    </header>

    @if (! $open)
        <div class="animate-fade-up m-4 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
            <div class="font-semibold">{{ $closedMessage }}</div>
            <div>Vous pouvez consulter le menu.</div>
        </div>
    @endif
    @php $upcoming = $schedule->upcomingExceptions(now(), 14); @endphp
    @if ($schedule->isRestricted() || $upcoming->isNotEmpty())
        <details class="mx-4 mt-3 rounded-2xl bg-white px-4 py-2.5 text-sm shadow-sm ring-1 ring-black/5">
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
        @php $categories = $this->categories; @endphp
        {{-- Onglets : une page par catégorie --}}
        <nav wire:ignore x-ref="tabs" class="sticky top-0 z-20 border-b border-gray-100 bg-white/90 backdrop-blur-md">
            <div class="no-scrollbar relative flex gap-1.5 overflow-x-auto px-4 py-3" x-ref="tabsScroll">
                <span class="tab-indicator pointer-events-none absolute top-3 bottom-3 rounded-full bg-brand-600 shadow-md shadow-brand-600/30"
                      :style="`transform: translateX(${indicator.left}px); width: ${indicator.width}px`"></span>
                @foreach ($categories as $i => $category)
                    <button type="button" data-cat="{{ $category->id }}" @click="show({{ $category->id }})"
                            class="relative z-10 whitespace-nowrap rounded-full px-4 py-1.5 text-sm font-semibold transition-colors duration-300 active:scale-95"
                            :class="active === {{ $category->id }} ? 'text-white' : 'text-gray-600 hover:text-brand-700'">
                        {{ $category->name }}
                    </button>
                @endforeach
            </div>
        </nav>

        {{-- Données de la fiche plat et de la galerie (mises à jour à chaque rendu) --}}
        <script type="application/json" id="menu-data">@json($this->menuData)</script>

        <div x-ref="feed" class="min-h-[60vh] overflow-x-hidden" @touchstart.passive="swipeStart($event)" @touchend.passive="swipeEnd($event)">
            @foreach ($categories as $index => $category)
                @php $cover = $category->products->first(fn ($p) => $p->photos)?->photoUrl('lg'); @endphp
                <section wire:key="cat-{{ $category->id }}" x-show="active === {{ $category->id }}" @if ($this->category !== $category->id) style="display: none" @endif
                         :class="direction > 0 ? 'animate-page-from-right' : 'animate-page-from-left'" class="px-4 pt-4">
                    {{-- Bandeau de la catégorie --}}
                    <div class="relative mb-4 h-28 overflow-hidden rounded-3xl bg-brand-600 text-white shadow-lg shadow-brand-600/20">
                        @if ($cover)
                            <img src="{{ $cover }}" alt="" class="animate-ken-burns absolute inset-0 h-full w-full object-cover">
                        @endif
                        <div class="absolute inset-0 bg-linear-to-r from-brand-700/95 via-brand-700/70 to-transparent"></div>
                        <div class="relative flex h-full flex-col justify-end p-4">
                            <div class="animate-fade-up text-xs font-semibold uppercase tracking-widest text-white/80">{{ $index + 1 }} / {{ $categories->count() }}</div>
                            <h2 class="animate-fade-up text-2xl font-extrabold leading-tight" style="animation-delay: 60ms">{{ $category->name }}</h2>
                            <div class="animate-fade-up text-sm text-white/85" style="animation-delay: 120ms">{{ $category->products->count() }} {{ $category->products->count() > 1 ? 'choix' : 'choix' }}
                                @unless ($category->active) · <span class="font-semibold">Indisponible pour le moment</span>@endunless</div>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ($category->products as $n => $product)
                            @php
                                $orderable = $product->isOrderable();
                                $photos = $product->photoUrls();
                                $badge = ! $category->active ? null : (! $product->available ? 'Indisponible' : (! $product->inStock() ? 'Épuisé' : null));
                            @endphp
                            <article wire:key="p-{{ $product->id }}" style="--i: {{ min($n, 10) }}"
                                     class="card-in group overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-black/5 transition duration-300 hover:-translate-y-0.5 hover:shadow-xl {{ $orderable ? '' : 'opacity-60 grayscale-[40%]' }}">
                                <button type="button" @click="gallery({{ $product->id }}, 0)" class="shimmer relative block aspect-[4/3] w-full overflow-hidden" aria-label="Voir les photos de {{ $product->name }}">
                                    @if ($photos)
                                        <img src="{{ $photos[0]['sm'] }}" alt="{{ $product->name }}" loading="{{ $n < 2 ? 'eager' : 'lazy' }}" decoding="async"
                                             class="h-full w-full object-cover transition duration-700 ease-out group-hover:scale-105">
                                    @else
                                        <span class="flex h-full w-full items-center justify-center bg-brand-50 text-4xl">🍽️</span>
                                    @endif
                                    <span class="absolute inset-x-0 bottom-0 h-16 bg-linear-to-t from-black/40 to-transparent"></span>
                                    @if ($product->discountPercent())
                                        <span class="badge-wiggle absolute left-3 top-3 rounded-full bg-red-600 px-2.5 py-1 text-xs font-extrabold text-white shadow-lg">−{{ $product->discountPercent() }} %</span>
                                    @endif
                                    @if (count($photos) > 1)
                                        <span class="absolute bottom-3 right-3 flex items-center gap-1 rounded-full bg-black/55 px-2 py-0.5 text-xs font-medium text-white backdrop-blur">
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="m21 17-5-5-8 8"/></svg>
                                            {{ count($photos) }}
                                        </span>
                                    @endif
                                    @if ($badge)
                                        <span class="absolute right-3 top-3 rounded-full bg-gray-900/80 px-2.5 py-1 text-xs font-semibold text-white">{{ $badge }}</span>
                                    @elseif ($orderable && $product->lowStock())
                                        <span class="absolute right-3 top-3 animate-pulse rounded-full bg-amber-400 px-2.5 py-1 text-xs font-bold text-amber-950">Plus que {{ $product->lowStock() }}</span>
                                    @endif
                                </button>
                                <div role="button" tabindex="0" @click="open({{ $product->id }})" @keydown.enter="open({{ $product->id }})" class="flex cursor-pointer items-end gap-3 p-4">
                                    <div class="min-w-0 flex-1">
                                        <h3 class="font-bold leading-snug">{{ $product->name }}</h3>
                                        @if ($product->description)<p class="mt-0.5 line-clamp-2 text-sm text-gray-500">{{ $product->description }}</p>@endif
                                        <div class="mt-2 flex items-baseline gap-2">
                                            <span class="text-lg font-extrabold text-brand-700">@fcfa($product->price)</span>
                                            @if ($product->discountPercent())<span class="text-sm text-gray-400 line-through">@fcfa($product->old_price)</span>@endif
                                        </div>
                                    </div>
                                    @if ($orderable && $open)
                                        <span class="add-btn flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-brand-600 text-2xl font-bold text-white shadow-lg shadow-brand-600/30 transition duration-200 group-hover:rotate-90 group-hover:scale-110 active:scale-90">+</span>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>

                    {{-- Catégorie suivante --}}
                    @if ($next = $categories->get($index + 1))
                        <button type="button" @click="show({{ $next->id }})"
                                class="group mt-6 flex w-full items-center justify-between rounded-2xl border border-dashed border-gray-200 px-4 py-4 text-left transition hover:border-brand-300 hover:bg-brand-50">
                            <span><span class="block text-xs uppercase tracking-wide text-gray-400">Ensuite</span><span class="font-bold text-gray-800">{{ $next->name }}</span></span>
                            <span class="text-2xl text-brand-600 transition-transform duration-300 group-hover:translate-x-1">→</span>
                        </button>
                    @endif
                </section>
            @endforeach
        </div>

        {{-- Barre panier --}}
        @if ($this->cartCount > 0)
            <div class="animate-sheet-up fixed inset-x-0 bottom-0 z-30 mx-auto max-w-2xl p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                <button wire:click="goToCheckout" x-ref="cartBar" class="btn-primary w-full justify-between! rounded-2xl! py-3.5! text-base shadow-2xl shadow-brand-600/40">
                    <span wire:key="cc-{{ $this->cartCount }}" class="animate-bump rounded-lg bg-white/20 px-2.5 py-0.5">{{ $this->cartCount }}</span>
                    <span>Voir mon panier</span>
                    <span wire:key="ct-{{ $this->cartTotal }}" class="animate-bump">@fcfa($this->cartTotal)</span>
                </button>
            </div>
        @endif
    @else
        {{-- Récapitulatif et paiement --}}
        <div class="animate-page-from-right px-4 pt-4">
            <button wire:click="$set('step', 'menu')" class="group mb-3 inline-flex items-center gap-1 text-sm font-semibold text-brand-700"><span class="transition-transform group-hover:-translate-x-1">←</span> Continuer mes achats</button>
            <h2 class="mb-3 text-2xl font-extrabold">Ma commande</h2>

            <div class="divide-y divide-gray-100 overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-black/5">
                @foreach ($this->cart as $n => $line)
                    @php $thumb = $this->catalogue->get($line->product_id)?->photoUrl(); @endphp
                    <div wire:key="l-{{ $line->key }}" class="card-in flex items-center gap-3 p-3" style="--i: {{ min($n, 8) }}">
                        @if ($thumb)<img src="{{ $thumb }}" alt="" class="h-16 w-16 shrink-0 rounded-2xl object-cover">@endif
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
                    <label wire:key="pm-{{ $method->id }}" style="--i: {{ $loop->index }}" class="card-in flex cursor-pointer items-center gap-3 rounded-2xl border-2 bg-white p-3 transition duration-200 active:scale-[0.99] {{ $paymentMethodId === $method->id ? 'border-brand-500 bg-brand-50 shadow-md' : 'border-transparent ring-1 ring-black/5 hover:ring-brand-200' }}">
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

            <button wire:click="placeOrder" wire:loading.attr="disabled" @disabled(! $open) class="btn-primary mt-4 w-full rounded-2xl! py-4! text-base shadow-xl shadow-brand-600/30">
                <span wire:loading.remove wire:target="placeOrder">Envoyer la commande · @fcfa($this->cartTotal)</span>
                <span wire:loading wire:target="placeOrder">Envoi…</span>
            </button>
        </div>
    @endif

    {{-- Couche interactive (fiche plat, galerie, notifications) : gérée par le navigateur, hors rendu serveur --}}
    <div wire:ignore>
        {{-- Fiche plat --}}
        <template x-if="product">
            <div class="fixed inset-0 z-40 flex items-end justify-center" @keydown.escape.window="!viewer && close()">
                <div class="animate-fade-in absolute inset-0 bg-black/50 backdrop-blur-[2px]" @click="close()"></div>
                <div x-ref="sheet" class="animate-sheet-up relative flex max-h-[92vh] w-full max-w-2xl flex-col overflow-hidden rounded-t-[2rem] bg-white shadow-2xl"
                     :style="drag ? `transform: translateY(${drag}px); transition: none` : ''">
                    <div class="absolute inset-x-0 top-0 z-10 flex justify-center pt-2" @touchstart.passive="dragStart($event)" @touchmove.passive="dragMove($event)" @touchend="dragEnd()">
                        <span class="h-1.5 w-12 rounded-full bg-white/80 shadow"></span>
                    </div>
                    <button type="button" @click="close()" class="absolute right-3 top-3 z-10 flex h-9 w-9 items-center justify-center rounded-full bg-black/50 text-xl text-white backdrop-blur transition duration-300 hover:rotate-90 hover:bg-black/70" aria-label="Fermer">×</button>

                    <div class="overflow-y-auto overscroll-contain">
                        {{-- Carrousel de photos --}}
                        <div class="relative bg-gray-100" @touchstart.passive="dragStart($event, true)" @touchmove.passive="dragMove($event)" @touchend="dragEnd()">
                            <div x-ref="carousel" @scroll.debounce.50ms="slide = Math.round($el.scrollLeft / $el.clientWidth)" class="no-scrollbar flex aspect-[4/3] snap-x snap-mandatory overflow-x-auto">
                                <template x-for="(photo, i) in product.photos" :key="photo.sm">
                                    <button type="button" @click="gallery(product.id, i)" class="relative h-full w-full shrink-0 snap-center overflow-hidden">
                                        <img :src="photo.sm" :alt="product.name" class="animate-zoom-in h-full w-full object-cover">
                                    </button>
                                </template>
                                <template x-if="!product.photos.length"><div class="flex h-full w-full items-center justify-center text-6xl">🍽️</div></template>
                            </div>
                            <template x-if="product.photos.length > 1">
                                <div class="absolute inset-x-0 bottom-3 flex justify-center gap-1.5">
                                    <template x-for="(photo, i) in product.photos" :key="'d' + i">
                                        <button type="button" @click="goTo(i)" class="h-2 rounded-full bg-white shadow transition-all duration-300" :class="slide === i ? 'w-6 opacity-100' : 'w-2 opacity-60'"></button>
                                    </template>
                                </div>
                            </template>
                            <span class="absolute bottom-3 left-3 rounded-full bg-black/55 px-2 py-0.5 text-xs text-white backdrop-blur">Touchez pour agrandir</span>
                            <template x-if="product.discount">
                                <span class="badge-wiggle absolute left-3 top-3 rounded-full bg-red-600 px-3 py-1 text-sm font-extrabold text-white shadow-lg" x-text="`−${product.discount} %`"></span>
                            </template>
                        </div>

                        <div class="p-5">
                            <h3 class="animate-fade-up text-2xl font-extrabold leading-tight" x-text="product.name"></h3>
                            <p class="animate-fade-up mt-1 text-gray-500" style="animation-delay: 50ms" x-show="product.description" x-text="product.description"></p>
                            <div class="animate-fade-up mt-2 flex items-baseline gap-2" style="animation-delay: 90ms">
                                <span class="text-xl font-extrabold text-brand-700" x-text="fcfa(product.price)"></span>
                                <span class="text-gray-400 line-through" x-show="product.old" x-text="fcfa(product.old)"></span>
                                <span class="ml-auto rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-800" x-show="product.orderable && product.low" x-text="`Plus que ${product.low}`"></span>
                            </div>
                            <div class="mt-3 rounded-2xl bg-gray-100 px-4 py-3 text-sm font-semibold text-gray-700" x-show="!product.orderable" x-text="product.badge || 'Indisponible'"></div>

                            <template x-for="(group, gi) in product.groups" :key="group.id">
                                <div class="animate-fade-up mt-6" :style="`animation-delay: ${120 + gi * 60}ms`">
                                    <div class="mb-2 flex items-center justify-between">
                                        <span class="font-bold" x-text="group.name"></span>
                                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold transition-colors"
                                              :class="group.min > 0 ? (groupOk(group) ? 'bg-green-100 text-green-800' : 'bg-brand-100 text-brand-700') : 'bg-gray-100 text-gray-500'"
                                              x-text="(group.min > 0 ? (groupOk(group) ? '✓ ' : '') + 'Obligatoire' : 'Facultatif') + (group.max > 1 ? ` · ${group.max} max` : '')"></span>
                                    </div>
                                    <div class="grid gap-2">
                                        <template x-for="option in group.options" :key="option.id">
                                            <button type="button" @click="toggle(group, option)"
                                                    class="flex items-center gap-3 rounded-2xl border-2 px-3.5 py-3 text-left text-sm transition duration-200 active:scale-[0.98]"
                                                    :class="isOn(option) ? 'border-brand-500 bg-brand-50 font-semibold shadow-sm' : 'border-gray-100 bg-gray-50 hover:border-brand-200'">
                                                <span class="flex h-5 w-5 shrink-0 items-center justify-center border-2 transition-all duration-200"
                                                      :class="[group.max === 1 ? 'rounded-full' : 'rounded-md', isOn(option) ? 'scale-110 border-brand-600 bg-brand-600 text-white' : 'border-gray-300 bg-white']">
                                                    <svg x-show="isOn(option)" class="h-3 w-3 animate-pop-in" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="4"><path d="m5 12 5 5 9-11"/></svg>
                                                </span>
                                                <span class="flex-1" x-text="option.name"></span>
                                                <span class="text-gray-500" x-show="option.extra" x-text="'+ ' + fcfa(option.extra)"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </template>

                            <div class="mt-6" x-show="product.orderable">
                                <label class="label">Une précision ? (facultatif)</label>
                                <input type="text" x-model="note" maxlength="150" placeholder="Ex. : sans piment" class="input">
                            </div>

                            <div class="animate-shake mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800" x-show="error" x-text="error" :key="error"></div>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 border-t border-gray-100 bg-white p-4 pb-[max(1rem,env(safe-area-inset-bottom))]" x-show="product.orderable">
                        <div class="flex items-center gap-1 rounded-full bg-gray-100 p-1">
                            <button type="button" @click="quantity = Math.max(1, quantity - 1)" class="h-10 w-10 rounded-full text-xl font-bold transition hover:bg-white active:scale-90" :disabled="quantity <= 1" :class="quantity <= 1 && 'opacity-40'">−</button>
                            <span class="w-7 text-center text-lg font-extrabold" x-text="quantity" :key="quantity" x-transition></span>
                            <button type="button" @click="quantity = Math.min(50, quantity + 1)" class="h-10 w-10 rounded-full text-xl font-bold transition hover:bg-white active:scale-90">+</button>
                        </div>
                        @if ($open)
                            <button type="button" @click="add($event)" :disabled="adding" class="btn-primary flex-1 rounded-full! py-3.5! text-base">
                                <span x-show="!adding">Ajouter · <span x-text="fcfa(total())"></span></span>
                                <span x-show="adding" class="flex items-center gap-2"><span class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white"></span> Ajout…</span>
                            </button>
                        @else
                            <div class="flex-1 rounded-full bg-gray-100 py-3.5 text-center text-sm font-semibold text-gray-500">Commandes fermées pour le moment</div>
                        @endif
                    </div>
                </div>
            </div>
        </template>

        {{-- Galerie plein écran --}}
        <template x-if="viewer">
            <div class="animate-fade-in fixed inset-0 z-50 flex flex-col bg-black" @keydown.escape.window="closeViewer()" @keydown.arrow-right.window="viewerGo(viewer.index + 1)" @keydown.arrow-left.window="viewerGo(viewer.index - 1)">
                <div class="flex items-center justify-between p-4 text-white">
                    <div class="min-w-0">
                        <div class="truncate font-semibold" x-text="viewer.name"></div>
                        <div class="text-sm text-white/60" x-show="viewer.photos.length > 1" x-text="`${viewer.index + 1} / ${viewer.photos.length}`"></div>
                    </div>
                    <button type="button" @click="closeViewer()" class="flex h-10 w-10 items-center justify-center rounded-full bg-white/10 text-2xl transition duration-300 hover:rotate-90 hover:bg-white/20" aria-label="Fermer">×</button>
                </div>
                <div x-ref="viewerTrack" x-init="$nextTick(() => viewerGo(viewer.index, false))" @scroll.debounce.60ms="viewer.index = Math.round($el.scrollLeft / $el.clientWidth); zoomed = false"
                     class="no-scrollbar flex flex-1 snap-x snap-mandatory overflow-x-auto" :class="zoomed && 'overflow-hidden'">
                    <template x-for="(photo, i) in viewer.photos" :key="photo.lg">
                        <div class="flex h-full w-full shrink-0 snap-center items-center justify-center overflow-hidden p-2" @click="tapZoom($event)">
                            <img :src="photo.lg" :alt="viewer.name" class="animate-zoom-in max-h-full max-w-full select-none rounded-lg object-contain transition-transform duration-300 ease-out"
                                 :style="zoomed && viewer.index === i ? `transform: scale(2.2); transform-origin: ${origin}` : ''" draggable="false">
                        </div>
                    </template>
                </div>
                <div class="flex items-center justify-center gap-2 p-4 pb-[max(1rem,env(safe-area-inset-bottom))]" x-show="viewer.photos.length > 1">
                    <template x-for="(photo, i) in viewer.photos" :key="'t' + i">
                        <button type="button" @click="viewerGo(i)" class="h-14 w-14 overflow-hidden rounded-xl ring-2 transition duration-300" :class="viewer.index === i ? 'scale-110 ring-white' : 'opacity-50 ring-transparent hover:opacity-80'">
                            <img :src="photo.sm" alt="" class="h-full w-full object-cover">
                        </button>
                    </template>
                </div>
                <p class="pb-3 text-center text-xs text-white/50">Double-touchez pour zoomer · glissez pour voir les autres photos</p>
            </div>
        </template>

        {{-- Notification --}}
        <template x-if="toast">
            <div class="animate-toast fixed inset-x-0 top-4 z-[60] mx-auto flex w-fit max-w-[90vw] items-center gap-2 rounded-full bg-gray-900 px-4 py-2.5 text-sm font-medium text-white shadow-2xl" :key="toast.id">
                <span class="flex h-5 w-5 items-center justify-center rounded-full bg-green-500 text-xs">✓</span>
                <span x-text="toast.text"></span>
            </div>
        </template>
    </div>
</div>
