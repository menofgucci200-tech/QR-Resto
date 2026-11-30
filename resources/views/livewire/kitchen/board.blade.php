<div wire:poll.5s="refresh">
    @if ($error)
        <div class="mb-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ $error }}</div>
    @endif

    <div class="grid gap-5 md:grid-cols-3">
        @foreach ([
            ['À préparer', $this->toPrepare, 'bg-blue-600', 'start', 'Je commence'],
            ['En préparation', $this->preparing, 'bg-indigo-600', 'done', 'Prête'],
            ['Prêtes', $this->ready, 'bg-green-600', null, null],
        ] as [$title, $orders, $color, $action, $label])
            <section>
                <h2 class="mb-3 flex items-center justify-between rounded-xl {{ $color }} px-4 py-2 font-bold text-white">
                    {{ $title }} <span>{{ $orders->count() }}</span>
                </h2>
                <div class="space-y-3">
                    @forelse ($orders as $order)
                        @php $minutes = (int) $order->paid_at?->diffInMinutes(now()); @endphp
                        <div wire:key="{{ $title }}-{{ $order->id }}" class="card animate-pop-in {{ $action === null ? 'opacity-70' : '' }}">
                            <div class="flex items-baseline justify-between">
                                <div class="text-xl font-extrabold">{{ $order->seatLabel() }}</div>
                                <div class="text-sm font-semibold {{ $minutes >= 20 && $action ? 'text-red-600' : 'text-gray-500' }}">{{ $order->code() }} · {{ $minutes }} min</div>
                            </div>
                            <ul class="mt-3 space-y-2">
                                @foreach ($order->items as $item)
                                    <li class="text-base">
                                        <span class="font-bold">{{ $item->quantity }} ×</span> {{ $item->name }}
                                        @if ($item->optionsLabel())<div class="pl-6 text-sm text-gray-600">{{ $item->optionsLabel() }}</div>@endif
                                        @if ($item->note)<div class="pl-6 text-sm font-semibold text-red-700">⚠ {{ $item->note }}</div>@endif
                                    </li>
                                @endforeach
                            </ul>
                            @if ($action)
                                <button wire:click="{{ $action }}({{ $order->id }})" class="{{ $action === 'done' ? 'btn-success' : 'btn-primary' }} mt-4 w-full py-3! text-base">{{ $label }}</button>
                            @endif
                        </div>
                    @empty
                        <p class="rounded-2xl border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500">Rien ici.</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
</div>
