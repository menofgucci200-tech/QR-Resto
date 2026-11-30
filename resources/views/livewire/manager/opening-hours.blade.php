<form wire:submit="save" class="max-w-3xl space-y-4">
    <div>
        <h1 class="text-xl font-bold">Horaires d’ouverture</h1>
        <p class="text-sm text-gray-500">En dehors de ces horaires, les clients voient le menu mais ne peuvent pas commander.</p>
    </div>
    @if (session('success'))<div class="rounded-xl bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>@endif
    @error('days')<div class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror

    {{-- Statut actuel --}}
    <div class="card flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            @if (! $establishment->orders_open)
                <span class="h-3 w-3 rounded-full bg-red-500"></span>
                <div><div class="font-semibold">Commandes fermées manuellement</div><div class="text-sm text-gray-500">L’interrupteur général est coupé dans Réglages.</div></div>
            @elseif ($openNow)
                <span class="h-3 w-3 rounded-full bg-green-500"></span>
                <div class="font-semibold">Ouvert maintenant</div>
            @else
                <span class="h-3 w-3 rounded-full bg-amber-500"></span>
                <div><div class="font-semibold">Fermé maintenant</div>@if ($nextOpening)<div class="text-sm text-gray-500">Réouverture {{ $nextOpening }}</div>@endif</div>
            @endif
        </div>
        <a href="{{ route('manager.settings') }}" wire:navigate class="text-sm font-medium text-brand-700">Interrupteur général →</a>
    </div>

    <label class="card flex items-center justify-between gap-3">
        <span><span class="block font-semibold">Appliquer des horaires</span>
            <span class="text-sm text-gray-500">Décochez pour accepter les commandes à toute heure.</span></span>
        <input type="checkbox" wire:model.live="useSchedule" class="h-5 w-5 accent-brand-600">
    </label>

    @if ($useSchedule)
        <div class="card divide-y divide-gray-100 p-0!">
            @foreach ($dayNames as $day => $name)
                <div wire:key="day-{{ $day }}" class="flex flex-wrap items-start gap-3 p-4">
                    <label class="flex w-32 items-center gap-2 pt-2 font-medium capitalize">
                        <input type="checkbox" wire:model.live="days.{{ $day }}.open" class="h-4 w-4 accent-brand-600"> {{ $name }}
                    </label>
                    <div class="flex-1 space-y-2">
                        @if ($days[$day]['open'])
                            @foreach ($days[$day]['slots'] as $i => $slot)
                                <div wire:key="slot-{{ $day }}-{{ $i }}" class="flex flex-wrap items-center gap-2">
                                    <input type="time" wire:model="days.{{ $day }}.slots.{{ $i }}.from" class="input w-32!">
                                    <span class="text-gray-400">à</span>
                                    <input type="time" wire:model="days.{{ $day }}.slots.{{ $i }}.to" class="input w-32!">
                                    @if ($slot['to'] <= $slot['from'] && $slot['to'] !== '')
                                        <span class="text-xs text-gray-500">{{ $slot['to'] === $slot['from'] ? '24 h/24' : 'jusqu’au lendemain' }}</span>
                                    @endif
                                    <button type="button" wire:click="removeSlot({{ $day }}, {{ $i }})" class="text-gray-400 hover:text-red-600" title="Retirer ce créneau">×</button>
                                </div>
                                @error("days.$day.slots.$i.from")<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                                @error("days.$day.slots.$i.to")<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                            @endforeach
                            <div class="flex gap-3 text-sm">
                                <button type="button" wire:click="addSlot({{ $day }})" class="font-medium text-brand-700">+ Créneau</button>
                                <button type="button" wire:click="copyToAll({{ $day }})" wire:confirm="Appliquer ces horaires à tous les jours ?" class="text-gray-500 hover:text-gray-800">Copier sur tous les jours</button>
                            </div>
                        @else
                            <p class="pt-2 text-sm text-gray-400">Fermé</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <p class="text-xs text-gray-500">Plusieurs créneaux par jour sont possibles (midi et soir). Une fermeture plus tôt que l’ouverture (ex. 18:00 à 02:00) continue le lendemain.</p>
    @endif

    <button class="btn-primary">Enregistrer les horaires</button>
</form>
