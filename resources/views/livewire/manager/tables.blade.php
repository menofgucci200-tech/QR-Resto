<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">Tables et QR codes</h1>
        <a href="{{ route('manager.tables.pdf') }}" target="_blank" class="btn-primary">Imprimer tous les QR codes (PDF)</a>
    </div>
    <p class="text-sm text-gray-600">Chaque place a son propre QR code (Table 3 · A, Table 3 · B…). Chacun commande et paie de son côté.</p>

    <div class="grid gap-4 md:grid-cols-2">
        <form wire:submit="addTable" class="card space-y-3">
            <h2 class="font-bold">Ajouter une table</h2>
            <div class="grid grid-cols-3 gap-2">
                <div>
                    <label class="label">Numéro</label>
                    <input wire:model="tableNumber" class="input" placeholder="7">
                </div>
                <div>
                    <label class="label">Places</label>
                    <input type="number" min="1" max="20" wire:model="seatCount" class="input">
                </div>
                <div>
                    <label class="label">Zone</label>
                    <select wire:model="tableZone" class="input">
                        <option value="">—</option>
                        @foreach ($this->zones as $zone)<option value="{{ $zone->id }}">{{ $zone->name }}</option>@endforeach
                    </select>
                </div>
            </div>
            @error('tableNumber')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            @error('seatCount')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            <button class="btn-primary w-full">Créer la table et ses QR codes</button>
        </form>

        <div class="card space-y-3">
            <h2 class="font-bold">Zones</h2>
            <div class="flex flex-wrap gap-2">
                @foreach ($this->zones as $zone)
                    <span wire:key="z-{{ $zone->id }}" class="inline-flex items-center gap-2 rounded-full bg-gray-100 px-3 py-1 text-sm">{{ $zone->name }}
                        <button wire:click="deleteZone({{ $zone->id }})" wire:confirm="Supprimer la zone {{ $zone->name }} ?" class="text-gray-400 hover:text-red-600">×</button></span>
                @endforeach
            </div>
            <form wire:submit="addZone" class="flex gap-2">
                <input wire:model="newZone" class="input" placeholder="Salle, Terrasse, VIP…">
                <button class="btn-secondary">Ajouter</button>
            </form>
        </div>
    </div>

    @error('tables')<div class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($this->tables as $table)
            <div wire:key="t-{{ $table->id }}" class="card {{ $table->active ? '' : 'opacity-60' }}">
                <div class="mb-2 flex items-center justify-between">
                    <div>
                        <span class="text-lg font-bold">Table {{ $table->number }}</span>
                        @if ($table->zone)<span class="ml-1 text-sm text-gray-500">· {{ $table->zone->name }}</span>@endif
                    </div>
                    <div class="flex gap-1">
                        <a href="{{ route('manager.tables.pdf', ['table' => $table->id]) }}" target="_blank" class="btn-secondary btn-sm">PDF</a>
                        <button wire:click="toggleTable({{ $table->id }})" class="btn-secondary btn-sm">{{ $table->active ? 'Désactiver' : 'Activer' }}</button>
                        <button wire:click="deleteTable({{ $table->id }})" wire:confirm="Supprimer la table {{ $table->number }} et ses QR codes ?" class="btn-secondary btn-sm text-red-600">×</button>
                    </div>
                </div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($table->seats as $seat)
                        <li wire:key="s-{{ $seat->id }}" class="flex items-center gap-2 py-1.5 {{ $seat->active ? '' : 'text-gray-400' }}">
                            <span class="w-8 font-bold">{{ $seat->letter }}</span>
                            <a href="{{ $seat->url() }}" target="_blank" class="min-w-0 flex-1 truncate text-brand-700 hover:underline">Ouvrir le menu</a>
                            <button wire:click="regenerate({{ $seat->id }})" wire:confirm="Générer un nouveau QR ? L’ancien ne marchera plus." class="text-xs text-gray-500 hover:text-gray-800">Nouveau QR</button>
                            <button wire:click="toggleSeat({{ $seat->id }})" class="text-xs text-gray-500 hover:text-gray-800">{{ $seat->active ? 'Désactiver' : 'Activer' }}</button>
                        </li>
                    @endforeach
                </ul>
                <button wire:click="addSeat({{ $table->id }})" class="mt-2 text-sm font-medium text-brand-700">+ Ajouter une place</button>
            </div>
        @endforeach
    </div>
</div>
