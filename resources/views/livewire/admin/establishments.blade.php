<div class="grid gap-5 lg:grid-cols-3">
    <div class="space-y-3 lg:col-span-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-xl font-bold">Établissements ({{ $this->establishments->count() }})</h1>
            <input wire:model.live.debounce.300ms="search" class="input w-56!" placeholder="Rechercher…">
        </div>
        @if (session('success'))<div class="rounded-xl bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>@endif
        <div class="card overflow-x-auto p-0!">
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-gray-500"><tr><th class="p-3">Nom</th><th>Formule</th><th>Échéance</th><th>Tables</th><th>Cmd. du jour</th><th>Statut</th><th></th></tr></thead>
                <tbody>
                    @forelse ($this->establishments as $e)
                        @php $expired = $e->subscription_ends_at && $e->subscription_ends_at->isPast(); $soon = $e->subscription_ends_at && ! $expired && $e->subscription_ends_at->diffInDays(today(), true) <= 7; @endphp
                        <tr wire:key="e-{{ $e->id }}" class="border-t border-gray-100">
                            <td class="p-3 font-medium">{{ $e->name }}</td>
                            <td>
                                <select wire:change="setPlan({{ $e->id }}, $event.target.value)" class="rounded-lg border border-gray-200 px-2 py-1 text-xs">
                                    @foreach (['essentiel' => 'Essentiel', 'pro' => 'Pro', 'premium' => 'Premium'] as $value => $label)
                                        <option value="{{ $value }}" @selected($e->plan === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="{{ $expired ? 'font-semibold text-red-600' : ($soon ? 'font-semibold text-amber-600' : '') }}">{{ $e->subscription_ends_at?->format('d/m/Y') ?? '—' }}</td>
                            <td>{{ $e->dining_tables_count }}</td>
                            <td>{{ $e->orders_today }}</td>
                            <td><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $e->isActive() ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-700' }}">{{ $e->isActive() ? 'Actif' : 'Suspendu' }}</span></td>
                            <td class="space-x-2 p-3 text-right whitespace-nowrap">
                                <button wire:click="extend({{ $e->id }}, 1)" class="text-xs text-brand-700 hover:underline">+1 mois</button>
                                <button wire:click="extend({{ $e->id }}, 12)" class="text-xs text-brand-700 hover:underline">+1 an</button>
                                <button wire:click="toggleStatus({{ $e->id }})" wire:confirm="{{ $e->isActive() ? 'Suspendre' : 'Réactiver' }} {{ $e->name }} ?" class="text-xs {{ $e->isActive() ? 'text-red-600' : 'text-green-700' }} hover:underline">{{ $e->isActive() ? 'Suspendre' : 'Réactiver' }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-4 text-center text-gray-500">Aucun établissement.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <form wire:submit="create" class="card h-fit space-y-3">
        <h2 class="font-bold">Nouvel établissement</h2>
        <div><label class="label">Nom</label><input wire:model="name" class="input">@error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
        <div><label class="label">Formule</label>
            <select wire:model="plan" class="input"><option value="essentiel">Essentiel</option><option value="pro">Pro</option><option value="premium">Premium</option></select></div>
        <div class="border-t border-gray-100 pt-3 text-sm font-semibold">Compte du gérant</div>
        <div><label class="label">Nom</label><input wire:model="managerName" class="input">@error('managerName')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
        <div><label class="label">Téléphone</label><input type="tel" wire:model="managerPhone" class="input">@error('managerPhone')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
        <div><label class="label">Mot de passe provisoire</label><input type="text" wire:model="managerPassword" class="input">@error('managerPassword')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
        <button class="btn-primary w-full">Créer (30 jours d’essai)</button>
    </form>
</div>
