<form wire:submit="save" class="max-w-2xl space-y-4">
    <h1 class="text-xl font-bold">Moyens de paiement</h1>
    <p class="text-sm text-gray-600">Cochez ceux que vous acceptez. Le client choisit parmi eux avant l’arrivée du serveur. La consigne s’affiche au client (ex. : numéro Wave).</p>
    @if (session('success'))<div class="rounded-xl bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>@endif
    @error('methods')<div class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror
    <div class="card divide-y divide-gray-100 p-0!">
        @foreach ($types as $type)
            <div class="flex flex-wrap items-center gap-3 p-4">
                <label class="flex w-64 items-center gap-3 font-medium">
                    <input type="checkbox" wire:model="methods.{{ $type->value }}.active" class="h-4 w-4 accent-brand-600">
                    <x-payment-logo :type="$type" class="h-9 w-9" /> {{ $type->label() }}
                </label>
                <input wire:model="methods.{{ $type->value }}.instructions" class="input flex-1" placeholder="Consigne (facultatif)">
            </div>
        @endforeach
    </div>
    <button class="btn-primary">Enregistrer</button>
</form>
