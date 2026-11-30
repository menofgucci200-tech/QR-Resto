<div class="max-w-3xl space-y-4">
    <div>
        <h1 class="text-xl font-bold">Horaires d’ouverture</h1>
        <p class="text-sm text-gray-500">Réglez les horaires de chaque jour une fois : ils se répètent chaque semaine. Ajoutez ensuite vos fermetures ou ouvertures exceptionnelles (jours fériés, congés…).</p>
    </div>
    @if (session('success'))<div class="animate-fade-in rounded-xl bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>@endif

    {{-- Statut actuel --}}
    <div class="card flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            @if (! $establishment->orders_open)
                <span class="h-3 w-3 rounded-full bg-red-500"></span>
                <div><div class="font-semibold">Commandes fermées manuellement</div><div class="text-sm text-gray-500">L’interrupteur général est coupé dans Réglages.</div></div>
            @elseif ($openNow)
                <span class="relative flex h-3 w-3"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-green-400 opacity-60"></span><span class="relative h-3 w-3 rounded-full bg-green-500"></span></span>
                <div class="font-semibold">Ouvert maintenant</div>
            @else
                <span class="h-3 w-3 rounded-full bg-amber-500"></span>
                <div><div class="font-semibold">Fermé maintenant</div>@if ($nextOpening)<div class="text-sm text-gray-500">Réouverture {{ $nextOpening }}</div>@endif</div>
            @endif
        </div>
        <a href="{{ route('manager.settings') }}" wire:navigate class="link text-sm font-medium text-brand-700">Interrupteur général →</a>
    </div>

    {{-- Horaires de la semaine --}}
    <form wire:submit="save" class="card space-y-4">
        <div>
            <h2 class="font-semibold">Horaires de la semaine</h2>
            <p class="text-sm text-gray-500">Chaque jour a ses propres horaires, répétés toutes les semaines. Décochez un jour pour le fermer.</p>
            <label class="mt-2 flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model.live="useSchedule" class="h-4 w-4 accent-brand-600">
                Limiter les commandes à certaines heures <span class="text-gray-400">(sinon : 24 h/24)</span>
            </label>
        </div>
        @error('days')<div class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror

        @if ($useSchedule)
            <div class="-mx-4 divide-y divide-gray-100 border-y border-gray-100">
                @foreach ($dayNames as $day => $name)
                    <div wire:key="day-{{ $day }}" class="flex flex-wrap items-start gap-3 px-4 py-3 transition-colors hover:bg-gray-50">
                        <label class="flex w-32 items-center gap-2 pt-2 font-medium capitalize">
                            <input type="checkbox" wire:model.live="days.{{ $day }}.open" class="h-4 w-4 accent-brand-600"> {{ $name }}
                        </label>
                        <div class="flex-1 space-y-2">
                            @if ($days[$day]['open'])
                                @foreach ($days[$day]['ranges'] as $i => $range)
                                    <div wire:key="r-{{ $day }}-{{ $i }}" class="animate-fade-in flex flex-wrap items-center gap-2">
                                        <span class="text-sm text-gray-400">De</span>
                                        <input type="time" wire:model="days.{{ $day }}.ranges.{{ $i }}.from" class="input w-32!" aria-label="Ouverture {{ $name }}">
                                        <span class="text-sm text-gray-400">à</span>
                                        <input type="time" wire:model="days.{{ $day }}.ranges.{{ $i }}.to" class="input w-32!" aria-label="Fermeture {{ $name }}">
                                        <button type="button" wire:click="removeSlot({{ $day }}, {{ $i }})" class="rounded-lg px-2 py-1 text-gray-400 transition hover:bg-red-50 hover:text-red-600" title="Retirer ce créneau">×</button>
                                    </div>
                                    @error("days.$day.ranges.$i.from")<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                                    @error("days.$day.ranges.$i.to")<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                                @endforeach
                                <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                                    <button type="button" wire:click="addSlot({{ $day }})" class="link font-medium text-brand-700">+ Créneau</button>
                                    <button type="button" wire:click="copyToAll({{ $day }})" wire:confirm="Appliquer les horaires du {{ $name }} à toute la semaine ?" class="link text-gray-500 hover:text-gray-800">Copier sur toute la semaine</button>
                                </div>
                            @else
                                <p class="pt-2 text-sm text-gray-400">Fermé</p>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="text-xs text-gray-500">Plusieurs créneaux par jour sont possibles (midi et soir).</p>
        @endif

        <button class="btn-primary">Enregistrer les horaires</button>
    </form>

    {{-- Exceptions --}}
    <div class="card space-y-4">
        <div>
            <h2 class="font-semibold">Fermetures et ouvertures exceptionnelles</h2>
            <p class="text-sm text-gray-500">Jours fériés, congés, inventaire… ou une ouverture spéciale (horaires différents, ouverture un jour habituellement fermé).</p>
        </div>

        <form wire:submit="addException" class="grid gap-3 rounded-xl bg-gray-50 p-3 sm:grid-cols-2">
            <div>
                <label class="label">Date</label>
                <input type="date" wire:model="exDate" min="{{ today()->toDateString() }}" class="input">
                @error('exDate')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label">Motif <span class="font-normal text-gray-400">(facultatif)</span></label>
                <input type="text" wire:model="exLabel" maxlength="80" placeholder="Ex. Tabaski, inventaire" class="input">
            </div>
            <div class="sm:col-span-2 flex flex-wrap gap-2">
                <label class="chip {{ $exType === 'closed' ? 'border-red-200 bg-red-50 text-red-700' : 'border-gray-200 bg-white text-gray-700' }}">
                    <input type="radio" wire:model.live="exType" value="closed" class="sr-only"> Fermé toute la journée
                </label>
                <label class="chip {{ $exType === 'open' ? 'border-green-200 bg-green-50 text-green-700' : 'border-gray-200 bg-white text-gray-700' }}">
                    <input type="radio" wire:model.live="exType" value="open" class="sr-only"> Ouvert avec horaires spéciaux
                </label>
            </div>
            @if ($exType === 'open')
                <div class="animate-fade-in sm:col-span-2 flex flex-wrap items-center gap-2">
                    <span class="text-sm text-gray-500">De</span>
                    <input type="time" wire:model="exFrom" class="input w-32!" aria-label="Ouverture spéciale">
                    <span class="text-sm text-gray-500">à</span>
                    <input type="time" wire:model="exTo" class="input w-32!" aria-label="Fermeture spéciale">
                    @error('exFrom')<p class="w-full text-sm text-red-600">{{ $message }}</p>@enderror
                    @error('exTo')<p class="w-full text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
            @endif
            <div class="sm:col-span-2"><button class="btn-secondary">Ajouter l’exception</button></div>
        </form>

        @if ($this->exceptions->isEmpty())
            <p class="text-sm text-gray-400">Aucune exception à venir.</p>
        @else
            <ul class="divide-y divide-gray-100">
                @foreach ($this->exceptions as $exception)
                    <li wire:key="ex-{{ $exception->id }}" class="animate-fade-in flex items-center justify-between gap-3 py-2">
                        <div class="flex items-center gap-3">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $exception->isClosed() ? 'bg-red-500' : 'bg-green-500' }}"></span>
                            <div>
                                <div class="font-medium first-letter:uppercase">{{ \App\Support\OpeningSchedule::dateLabel($exception->date) }} {{ $exception->date->year }}
                                    @if ($exception->label)<span class="font-normal text-gray-500">· {{ $exception->label }}</span>@endif</div>
                                <div class="text-sm {{ $exception->isClosed() ? 'text-red-600' : 'text-green-700' }}">
                                    {{ $exception->isClosed() ? 'Fermé' : 'Ouvert '.\App\Support\OpeningSchedule::slotLabel($exception->opens_at, $exception->closes_at) }}</div>
                            </div>
                        </div>
                        <button type="button" wire:click="removeException({{ $exception->id }})" class="rounded-lg px-2 py-1 text-sm text-gray-400 transition hover:bg-red-50 hover:text-red-600">Retirer</button>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="border-t border-gray-100 pt-4">
            <h3 class="text-sm font-semibold">Prochains jours fériés en Côte d’Ivoire</h3>
            <ul class="mt-2 space-y-1">
                @foreach ($holidays as $holiday)
                    <li wire:key="h-{{ $holiday['date']->toDateString() }}" class="flex items-center justify-between gap-3 rounded-lg px-2 py-1.5 text-sm transition hover:bg-gray-50">
                        <span><span class="first-letter:uppercase inline-block">{{ \App\Support\OpeningSchedule::dateLabel($holiday['date']) }}</span> · {{ $holiday['label'] }}</span>
                        @if ($holiday['taken'])
                            <span class="text-xs text-gray-400">Déjà programmé</span>
                        @else
                            <button type="button" wire:click="closeHoliday('{{ $holiday['date']->toDateString() }}', @js($holiday['label']))" class="link font-medium text-brand-700">Fermer ce jour</button>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 text-xs text-gray-500">Korité, Tabaski, Maouloud et le lendemain de la Nuit du Destin dépendent de la lune : ajoutez-les ci-dessus dès que la date est annoncée.</p>
        </div>
    </div>
</div>
