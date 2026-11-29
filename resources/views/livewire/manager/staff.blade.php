<div class="grid gap-5 lg:grid-cols-3">
    <div class="space-y-3 lg:col-span-2">
        <h1 class="text-xl font-bold">Personnel</h1>
        <div class="card overflow-x-auto p-0!">
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-gray-500"><tr><th class="p-3">Nom</th><th>Téléphone</th><th>Rôle</th><th>Statut</th><th></th></tr></thead>
                <tbody>
                    @foreach ($this->members as $member)
                        <tr wire:key="m-{{ $member->id }}" class="border-t border-gray-100 {{ $member->active ? '' : 'text-gray-400' }}">
                            <td class="p-3 font-medium">{{ $member->name }}</td>
                            <td>{{ $member->phone }}</td>
                            <td>{{ $member->role->label() }}</td>
                            <td>{{ $member->active ? 'Actif' : 'Désactivé' }}</td>
                            <td class="space-x-2 p-3 text-right whitespace-nowrap">
                                <button wire:click="$set('resettingId', {{ $member->id }})" class="text-xs text-gray-600 hover:underline">Mot de passe</button>
                                @if ($member->id !== auth()->id())
                                    <button wire:click="toggle({{ $member->id }})" class="text-xs {{ $member->active ? 'text-red-600' : 'text-green-700' }} hover:underline">{{ $member->active ? 'Désactiver' : 'Réactiver' }}</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($resettingId)
            <form wire:submit="savePassword" class="card flex flex-wrap items-end gap-2">
                <div class="flex-1">
                    <label class="label">Nouveau mot de passe pour {{ $this->members->firstWhere('id', $resettingId)?->name }}</label>
                    <input type="text" wire:model="newPassword" class="input">
                    @error('newPassword')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <button type="button" wire:click="$set('resettingId', null)" class="btn-secondary">Annuler</button>
                <button class="btn-primary">Enregistrer</button>
            </form>
        @endif
    </div>
    <form wire:submit="add" class="card h-fit space-y-3">
        <h2 class="font-bold">Ajouter un membre</h2>
        <div><label class="label">Nom</label><input wire:model="name" class="input">@error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
        <div><label class="label">Téléphone (identifiant)</label><input type="tel" wire:model="phone" class="input">@error('phone')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
        <div><label class="label">Rôle</label>
            <select wire:model="role" class="input"><option value="waiter">Serveur</option><option value="kitchen">Cuisine / bar</option><option value="manager">Gérant</option></select></div>
        <div><label class="label">Mot de passe</label><input type="text" wire:model="password" class="input">@error('password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
        <button class="btn-primary w-full">Ajouter</button>
    </form>
</div>
