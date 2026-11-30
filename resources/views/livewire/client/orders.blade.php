@php use App\Enums\OrderStatus; @endphp
<div class="mx-auto min-h-screen max-w-lg bg-white pb-10" wire:poll.5s>
    <header class="bg-brand-600 px-4 pt-5 pb-4 text-white">
        <div class="flex items-start justify-between gap-3">
            <div class="flex min-w-0 items-center gap-3">
                @if ($this->seat->establishment->logoUrl())
                    <img src="{{ $this->seat->establishment->logoUrl() }}" alt="" class="h-11 w-11 shrink-0 rounded-xl bg-white object-contain p-1 shadow">
                @endif
                <div class="min-w-0">
                    <h1 class="text-xl font-bold">Mes commandes</h1>
                    <p class="truncate text-sm text-white/85">{{ $this->seat->establishment->name }}</p>
                </div>
            </div>
            <span class="shrink-0 rounded-full bg-white/20 px-3 py-1 text-sm font-semibold">{{ $this->seat->label() }}</span>
        </div>
    </header>

    <div class="space-y-4 p-4">
        @if ($error)
            <div class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ $error }}</div>
        @endif

        @forelse ($this->orders as $order)
            @php
                $steps = OrderStatus::progression();
                $index = array_search($order->status, $steps, true);
            @endphp
            <div wire:key="o-{{ $order->id }}" class="card animate-pop-in">
                <div class="flex items-center justify-between">
                    <div class="text-lg font-bold">Commande {{ $order->code() }}</div>
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $order->status->badge() }}">{{ $order->status->label() }}</span>
                </div>
                <div class="text-xs text-gray-500">Passée à {{ $order->created_at->format('H:i') }}</div>

                @if ($index !== false)
                    <ol class="mt-4 flex items-center gap-1">
                        @foreach ($steps as $i => $step)
                            <li class="h-1.5 flex-1 rounded-full {{ $i <= $index ? 'bg-brand-500' : 'bg-gray-200' }}"></li>
                        @endforeach
                    </ol>
                @endif

                @if ($order->status === OrderStatus::PendingPayment)
                    <div class="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
                        <div class="font-semibold">Un serveur arrive pour encaisser @fcfa($order->total)</div>
                        <div>Paiement prévu : @if ($order->chosenPaymentMethod)<x-payment-logo :type="$order->chosenPaymentMethod->type" class="mx-0.5 inline h-5 w-5 rounded align-[-5px]" />@endif{{ $order->chosenPaymentMethod?->label() }}
                            @if ($order->cash_tendered) · billet de @fcfa($order->cash_tendered) @endif
                        </div>
                        @if ($order->chosenPaymentMethod?->instructions)<div class="text-xs">{{ $order->chosenPaymentMethod->instructions }}</div>@endif
                        <div class="mt-1 text-xs">Votre commande partira en cuisine dès le paiement.</div>
                    </div>
                @elseif ($order->status === OrderStatus::Ready)
                    <div class="mt-4 rounded-xl bg-green-50 p-3 text-sm font-semibold text-green-800">Votre commande est prête, le serveur vous l’apporte.</div>
                @elseif ($order->status === OrderStatus::Expired)
                    <div class="mt-4 rounded-xl bg-red-50 p-3 text-sm text-red-800">Elle n’a pas été payée à temps. Repassez commande ou appelez un serveur.</div>
                @elseif ($order->status === OrderStatus::Cancelled)
                    <div class="mt-4 rounded-xl bg-red-50 p-3 text-sm text-red-800">{{ $order->cancel_reason }}</div>
                @endif

                <ul class="mt-4 divide-y divide-gray-100 text-sm">
                    @foreach ($order->items as $item)
                        <li class="flex justify-between gap-3 py-2">
                            <span>{{ $item->quantity }} × {{ $item->name }}
                                @if ($item->optionsLabel())<span class="block text-xs text-gray-500">{{ $item->optionsLabel() }}</span>@endif
                                @if ($item->note)<span class="block text-xs italic text-gray-500">« {{ $item->note }} »</span>@endif
                            </span>
                            <span class="whitespace-nowrap">@fcfa($item->lineTotal())</span>
                        </li>
                    @endforeach
                    <li class="flex justify-between py-2 font-bold"><span>Total</span><span>@fcfa($order->total)</span></li>
                </ul>

                @if ($order->status === OrderStatus::PendingPayment)
                    <button wire:click="cancel({{ $order->id }})" wire:confirm="Annuler cette commande ?" class="mt-2 text-sm font-medium text-red-600">Annuler la commande</button>
                @endif
            </div>
        @empty
            <p class="py-10 text-center text-gray-500">Aucune commande pour le moment.</p>
        @endforelse

        <a href="{{ route('client.menu', $token) }}" wire:navigate class="btn-primary w-full py-3.5! text-base">Commander autre chose</a>
    </div>
</div>
