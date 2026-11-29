<div class="flex min-h-screen items-center justify-center px-4">
    <form wire:submit="login" class="card w-full max-w-sm space-y-4 p-6">
        <div class="text-center">
            <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-600 font-bold text-white">QR</div>
            <h1 class="text-xl font-bold">Espace établissement</h1>
            <p class="text-sm text-gray-500">Gérants, serveurs et cuisine</p>
        </div>
        @if (session('error'))
            <div class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-800">{{ session('error') }}</div>
        @endif
        <div>
            <label class="label" for="phone">Téléphone</label>
            <input id="phone" type="tel" inputmode="numeric" wire:model="phone" autocomplete="username" class="input" placeholder="07 00 00 00 00">
            @error('phone')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="password">Mot de passe</label>
            <input id="password" type="password" wire:model="password" autocomplete="current-password" class="input">
            @error('password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        <label class="flex items-center gap-2 text-sm text-gray-600">
            <input type="checkbox" wire:model="remember" class="accent-brand-600"> Rester connecté
        </label>
        <button class="btn-primary w-full py-3!" wire:loading.attr="disabled">Se connecter</button>
    </form>
</div>
