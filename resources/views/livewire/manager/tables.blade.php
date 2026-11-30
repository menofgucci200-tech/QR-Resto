<div class="space-y-5">
    <div>
        <h1 class="text-xl font-bold">Tables et QR codes</h1>
        <p class="text-sm text-gray-600">Chaque place a son propre QR code (Table 3 · A, Table 3 · B…). Chacun commande et paie de son côté.</p>
    </div>

    {{-- Modèles de supports à imprimer, aux couleurs de l'établissement --}}
    <div class="card space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="font-bold">Supports QR à imprimer</h2>
                <p class="text-sm text-gray-500">Avec votre logo, votre couleur et vos moyens de paiement. Choisissez un modèle :
                    <a href="{{ route('manager.settings') }}" wire:navigate class="link font-medium text-brand-700">modifier l’identité visuelle</a>.</p>
            </div>
            <a href="{{ route('manager.tables.pdf', ['modele' => $printModel]) }}" target="_blank" class="btn-primary">Imprimer toutes les places (PDF)</a>
        </div>
        <div class="grid gap-3 sm:grid-cols-3">
            @foreach ($models as $key => [$label, $description])
                @php $on = $printModel === $key; @endphp
                <button type="button" wire:click="$set('printModel', '{{ $key }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                    class="group rounded-2xl border-2 p-3 text-left transition hover:-translate-y-0.5 hover:shadow-md {{ $on ? 'border-brand-500 bg-brand-50' : 'border-gray-200 bg-white' }}">
                    {{-- Mini aperçu --}}
                    <div class="mb-3 flex h-36 items-center justify-center rounded-xl bg-gray-100">
                        @if ($key === 'autocollant')
                            <div class="w-24 overflow-hidden rounded-lg border-2 border-brand-600 bg-white shadow transition group-hover:rotate-[-3deg]">
                                <div class="flex items-center gap-1 bg-brand-600 px-1.5 py-1"><span class="h-3 w-3 rounded bg-white"></span><span class="h-1 w-10 rounded bg-white/80"></span></div>
                                <div class="mx-auto my-1.5 grid h-12 w-12 grid-cols-3 gap-0.5 p-0.5">@for ($i = 0; $i < 9; $i++)<span class="{{ in_array($i, [1, 3, 5, 7]) ? 'bg-brand-700/40' : 'bg-brand-700' }} rounded-[1px]"></span>@endfor</div>
                                <div class="mx-auto mb-1.5 w-16 rounded-full bg-brand-600 py-0.5 text-center text-[7px] font-bold text-white">TABLE 3 · A</div>
                            </div>
                        @elseif ($key === 'chevalet')
                            <div class="relative h-24 w-32 transition group-hover:scale-105" style="perspective: 200px">
                                <div class="absolute inset-x-0 bottom-0 flex h-20 overflow-hidden rounded-md bg-white shadow-lg" style="transform: rotateX(18deg)">
                                    <div class="flex w-10 flex-col justify-between bg-brand-600 p-1.5"><span class="h-3 w-3 rounded bg-white"></span><span class="text-[9px] font-bold leading-none text-white">3·A</span></div>
                                    <div class="flex-1 p-1.5"><div class="mb-1 h-1 w-14 rounded bg-brand-700"></div>
                                        <div class="grid h-10 w-10 grid-cols-3 gap-0.5">@for ($i = 0; $i < 9; $i++)<span class="{{ in_array($i, [1, 3, 5, 7]) ? 'bg-brand-700/40' : 'bg-brand-700' }} rounded-[1px]"></span>@endfor</div></div>
                                </div>
                            </div>
                        @else
                            <div class="w-20 overflow-hidden rounded-lg bg-white shadow transition group-hover:rotate-[3deg]">
                                <div class="relative h-8 bg-brand-600">
                                    @if ($establishment->coverUrl())<img src="{{ $establishment->coverUrl() }}" alt="" class="h-full w-full object-cover opacity-80">@endif
                                    <span class="absolute -bottom-2 left-1/2 h-4 w-4 -translate-x-1/2 rounded-full border-2 border-white bg-brand-100"></span>
                                </div>
                                <div class="mx-auto mt-3 h-1 w-12 rounded bg-brand-700"></div>
                                <div class="mx-auto my-1.5 grid h-10 w-10 grid-cols-3 gap-0.5">@for ($i = 0; $i < 9; $i++)<span class="{{ in_array($i, [1, 3, 5, 7]) ? 'bg-brand-700/40' : 'bg-brand-700' }} rounded-[1px]"></span>@endfor</div>
                                <div class="mx-auto mb-2 w-14 rounded-full bg-brand-600 py-0.5 text-center text-[6px] font-bold text-white">TABLE 3 · A</div>
                            </div>
                        @endif
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-semibold">{{ $label }}</span>
                        @if ($on)<span class="rounded-full bg-brand-600 px-2 py-0.5 text-xs font-semibold text-white">Choisi</span>@endif
                    </div>
                    <p class="mt-0.5 text-xs text-gray-500">{{ $description }}</p>
                </button>
            @endforeach
        </div>
    </div>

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
                        <a href="{{ route('manager.tables.pdf', ['table' => $table->id, 'modele' => $printModel]) }}" target="_blank" class="btn-secondary btn-sm" title="Imprimer cette table ({{ $models[$printModel][0] }})">PDF</a>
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
