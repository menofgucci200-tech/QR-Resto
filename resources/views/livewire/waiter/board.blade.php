@php use App\Enums\OrderStatus; @endphp
<div wire:poll.5s="refresh">
    @if ($error)
        <div class="mb-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ $error }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- À encaisser --}}
        <section>
            <h2 class="mb-3 flex items-center gap-2 font-bold">À encaisser
                <span class="rounded-full bg-amber-100 px-2 text-sm text-amber-800">{{ $this->toCollect->count() }}</span></h2>
            <div class="space-y-3">
                @forelse ($this->toCollect as $order)
                    @php $late = $order->ageInMinutes() >= $reminderMinutes; @endphp
                    <div wire:key="c-{{ $order->id }}" class="card animate-pop-in {{ $late ? 'border-red-300 ring-2 ring-red-100' : '' }}">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="text-2xl font-extrabold">{{ $order->seatLabel() }}</div>
                                <div class="text-xs text-gray-500">{{ $order->code() }} · il y a {{ $order->ageInMinutes() }} min
                                    @if ($late)<span class="animate-pulse font-semibold text-red-600"> · en retard</span>@endif</div>
                            </div>
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $order->assignedUser ? 'bg-gray-100 text-gray-700' : 'bg-brand-100 text-brand-700' }}">
                                {{ $order->assignedUser?->name ?? 'Libre' }}</span>
                        </div>
                        <ul class="mt-3 space-y-1 text-sm">
                            @foreach ($order->items as $item)
                                <li wire:key="i-{{ $item->id }}" class="flex items-start justify-between gap-2">
                                    <span>{{ $item->quantity }} × {{ $item->name }}
                                        @if ($item->optionsLabel())<span class="text-gray-500"> ({{ $item->optionsLabel() }})</span>@endif
                                        @if ($item->note)<span class="block text-xs italic text-gray-500">« {{ $item->note }} »</span>@endif</span>
                                    @if ($order->items->count() > 1)
                                        <button wire:click="removeItem({{ $order->id }}, {{ $item->id }})" wire:confirm="Retirer « {{ $item->name }} » (épuisé) ?" class="text-xs text-gray-400 hover:text-red-600" title="Retirer (épuisé)">retirer</button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <div class="mt-3 rounded-xl bg-gray-50 p-3 text-sm">
                            <div class="flex justify-between text-base font-bold"><span>À encaisser</span><span>@fcfa($order->total)</span></div>
                            <div class="text-gray-600">@if ($order->chosenPaymentMethod)<x-payment-logo :type="$order->chosenPaymentMethod->type" class="mr-1 inline h-5 w-5 rounded align-[-5px]" />@endif{{ $order->chosenPaymentMethod?->label() }}
                                @if ($order->cash_tendered) · billet de @fcfa($order->cash_tendered) → <b>monnaie @fcfa($order->cash_tendered - $order->total)</b>@endif
                            </div>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if (! $order->assigned_user_id)
                                <button wire:click="claim({{ $order->id }})" class="btn-secondary flex-1">Je m’en occupe</button>
                            @endif
                            <button wire:click="startPayment({{ $order->id }})" class="btn-success flex-1">Encaisser</button>
                            <button wire:click="startCancel({{ $order->id }})" class="btn-secondary text-red-600">Annuler</button>
                        </div>
                    </div>
                @empty
                    <p class="rounded-2xl border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500">Aucune commande à encaisser.</p>
                @endforelse
            </div>
        </section>

        {{-- Prêtes --}}
        <section>
            <h2 class="mb-3 flex items-center gap-2 font-bold">Prêtes à servir
                <span class="rounded-full bg-green-100 px-2 text-sm text-green-800">{{ $this->ready->count() }}</span></h2>
            <div class="space-y-3">
                @forelse ($this->ready as $order)
                    <div wire:key="r-{{ $order->id }}" class="card animate-pop-in border-green-300">
                        <div class="flex items-start justify-between">
                            <div class="text-2xl font-extrabold">{{ $order->seatLabel() }}</div>
                            <span class="text-xs text-gray-500">{{ $order->code() }} · prête à {{ $order->ready_at?->format('H:i') }}</span>
                        </div>
                        <ul class="mt-2 text-sm">
                            @foreach ($order->items as $item)
                                <li>{{ $item->quantity }} × {{ $item->name }}</li>
                            @endforeach
                        </ul>
                        <button wire:click="serve({{ $order->id }})" class="btn-primary mt-3 w-full">Servie</button>
                    </div>
                @empty
                    <p class="rounded-2xl border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500">Rien à servir pour l’instant.</p>
                @endforelse
            </div>
        </section>

        {{-- En cuisine --}}
        <section>
            <h2 class="mb-3 flex items-center gap-2 font-bold">En cuisine
                <span class="rounded-full bg-indigo-100 px-2 text-sm text-indigo-800">{{ $this->inKitchen->count() }}</span></h2>
            <div class="space-y-2">
                @forelse ($this->inKitchen as $order)
                    <div wire:key="k-{{ $order->id }}" class="card animate-pop-in flex items-center justify-between py-3!">
                        <div>
                            <div class="font-bold">{{ $order->seatLabel() }}</div>
                            <div class="text-xs text-gray-500">{{ $order->code() }} · {{ $order->items->sum('quantity') }} article(s)</div>
                        </div>
                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $order->status->badge() }}">{{ $order->status === OrderStatus::Paid ? 'En attente' : 'En préparation' }}</span>
                    </div>
                @empty
                    <p class="rounded-2xl border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500">Rien en cuisine.</p>
                @endforelse
            </div>
        </section>
    </div>

    {{-- Encaissement --}}
    @if ($payingOrderId && ($paying = $this->toCollect->firstWhere('id', $payingOrderId)))
        <div class="animate-fade-in fixed inset-0 z-40 flex items-end justify-center bg-black/40 sm:items-center" wire:click.self="$set('payingOrderId', null)">
            <div class="animate-sheet-up w-full max-w-sm rounded-t-3xl bg-white p-5 sm:rounded-3xl">
                <h3 class="text-lg font-bold">Encaisser {{ $paying->seatLabel() }}</h3>
                <div class="my-3 text-3xl font-extrabold">@fcfa($paying->total)</div>
                <label class="label">Moyen de paiement utilisé</label>
                <div class="space-y-2">
                    @foreach ($this->paymentMethods as $method)
                        <label wire:key="pay-{{ $method->id }}" class="flex cursor-pointer items-center gap-3 rounded-xl border p-3 {{ $payMethodId === $method->id ? 'border-green-500 bg-green-50' : 'border-gray-200' }}">
                            <input type="radio" wire:model.live="payMethodId" value="{{ $method->id }}" class="accent-green-600">
                            <x-payment-logo :type="$method->type" class="h-8 w-8" />
                            <span class="font-medium">{{ $method->label() }}</span>
                            @if ($method->id === $paying->chosen_payment_method_id)<span class="ml-auto text-xs text-gray-500">choisi par le client</span>@endif
                        </label>
                    @endforeach
                </div>
                <div class="mt-4 flex gap-2">
                    <button wire:click="$set('payingOrderId', null)" class="btn-secondary flex-1">Retour</button>
                    <button wire:click="confirmPayment" class="btn-success flex-1">Payée → cuisine</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Annulation --}}
    @if ($cancellingOrderId && ($cancelling = $this->toCollect->firstWhere('id', $cancellingOrderId)))
        <div class="animate-fade-in fixed inset-0 z-40 flex items-end justify-center bg-black/40 sm:items-center" wire:click.self="$set('cancellingOrderId', null)">
            <div class="animate-sheet-up w-full max-w-sm rounded-t-3xl bg-white p-5 sm:rounded-3xl">
                <h3 class="text-lg font-bold">Annuler la commande {{ $cancelling->code() }} ({{ $cancelling->seatLabel() }})</h3>
                <label class="label mt-3">Motif</label>
                <select wire:model="cancelReason" class="input">
                    <option value="">Choisir…</option>
                    <option>Client parti</option>
                    <option>Commande en double</option>
                    <option>Fausse commande</option>
                    <option>Produit indisponible</option>
                    <option>Autre</option>
                </select>
                <div class="mt-4 flex gap-2">
                    <button wire:click="$set('cancellingOrderId', null)" class="btn-secondary flex-1">Retour</button>
                    <button wire:click="confirmCancel" class="btn-danger flex-1">Annuler la commande</button>
                </div>
            </div>
        </div>
    @endif
</div>
