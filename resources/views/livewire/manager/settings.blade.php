<form wire:submit="save" class="max-w-2xl space-y-4">
    <h1 class="text-xl font-bold">Réglages</h1>
    @if (session('success'))<div class="rounded-xl bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>@endif

    <div class="card space-y-3">
        <label class="flex items-center justify-between gap-3">
            <span><span class="block font-semibold">Commandes ouvertes</span><span class="text-sm text-gray-500">Interrupteur général : décochez pour fermer les commandes tout de suite, quels que soient les horaires (le menu reste visible). Les horaires se règlent dans <a href="{{ route('manager.hours') }}" class="font-medium text-brand-700">Horaires</a>.</span></span>
            <input type="checkbox" wire:model="orders_open" class="h-5 w-5 accent-brand-600">
        </label>
    </div>

    <div class="card space-y-3">
        <h2 class="font-bold">Établissement</h2>
        <div><label class="label">Nom</label><input wire:model="name" class="input">@error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
        <div><label class="label">Adresse</label><input wire:model="address" class="input"></div>
        <div><label class="label">Téléphone</label><input wire:model="phone" class="input"></div>
    </div>

    <div class="card space-y-3">
        <h2 class="font-bold">Organisation du service</h2>
        <div class="space-y-2">
            @foreach ($modes as $mode)
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 {{ $assignment_mode === $mode->value ? 'border-brand-500 bg-brand-50' : 'border-gray-200' }}">
                    <input type="radio" wire:model.live="assignment_mode" value="{{ $mode->value }}" class="mt-1 accent-brand-600">
                    <span>
                        <span class="block font-medium">{{ $mode->label() }}</span>
                        <span class="text-sm text-gray-600">{{ $mode->value === 'table'
                            ? 'Chaque serveur a ses tables pour le service. Il reçoit seul les commandes de ses tables.'
                            : 'Toutes les commandes sont proposées aux serveurs présents. Le premier qui appuie sur « Je m’en occupe » la prend.' }}</span>
                    </span>
                </label>
            @endforeach
        </div>
        <div>
            <label class="label">Une commande non payée expire au bout de (minutes)</label>
            <input type="number" min="5" max="60" wire:model="expiration_minutes" class="input w-32!">
            @error('expiration_minutes')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
    </div>
    <button class="btn-primary">Enregistrer</button>
</form>
