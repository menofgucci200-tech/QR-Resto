<div class="max-w-3xl space-y-4">
    <h1 class="text-xl font-bold">Service du jour</h1>
    @if (session('success'))<div class="rounded-xl bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>@endif

    @if (! $this->service)
        <div class="card space-y-3 text-center">
            <p class="text-gray-600">Aucun service ouvert. Ouvrez le service pour indiquer les serveurs présents{{ $this->isTableMode() ? ' et leur répartir les tables' : '' }}.</p>
            <button wire:click="open" class="btn-primary">Ouvrir le service</button>
        </div>
    @else
        <div class="card flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="font-semibold">Service ouvert depuis {{ $this->service->opened_at->format('H:i') }}</div>
                <div class="text-sm text-gray-500">Mode {{ $this->isTableMode() ? 'par table' : 'par commande' }} (modifiable dans Réglages)</div>
            </div>
            <button wire:click="close" wire:confirm="Clôturer le service ?" class="btn-secondary text-red-600">Clôturer le service</button>
        </div>

        <div class="card space-y-3">
            <h2 class="font-bold">Serveurs présents</h2>
            @forelse ($this->waiters as $waiter)
                <label wire:key="w-{{ $waiter->id }}" class="flex items-center gap-2"><input type="checkbox" wire:model.live="present" value="{{ $waiter->id }}" class="h-4 w-4 accent-brand-600"> {{ $waiter->name }}</label>
            @empty
                <p class="text-sm text-gray-500">Aucun serveur. Ajoutez-en dans Personnel.</p>
            @endforelse
        </div>

        @if ($this->isTableMode())
            <div class="card space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="font-bold">Qui sert quelle table ?</h2>
                    <button wire:click="distribute" class="btn-secondary btn-sm">Répartir automatiquement</button>
                </div>
                <p class="text-sm text-gray-500">Une table sans serveur : ses commandes sont proposées à tous et vous êtes alerté.</p>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($this->tables as $table)
                        <div wire:key="tw-{{ $table->id }}" class="flex items-center gap-2">
                            <span class="w-28 text-sm font-medium">Table {{ $table->number }}@if ($table->zone)<span class="text-gray-400"> · {{ $table->zone->name }}</span>@endif</span>
                            <select wire:model="tableWaiter.{{ $table->id }}" class="input">
                                <option value="">— Personne —</option>
                                @foreach ($this->waiters->whereIn('id', $present) as $waiter)
                                    <option value="{{ $waiter->id }}">{{ $waiter->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <button wire:click="save" class="btn-primary">Enregistrer</button>
    @endif
</div>
