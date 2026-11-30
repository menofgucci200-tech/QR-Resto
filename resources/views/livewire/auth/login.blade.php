@php $brand = $establishment; @endphp
<div class="flex min-h-screen flex-col md:flex-row">
    @if ($brand)
        {{-- Panneau d'identité : photo de couverture ou couleur de l'établissement --}}
        <aside class="relative flex flex-col justify-end overflow-hidden bg-brand-600 px-6 pt-10 pb-8 text-white md:min-h-screen md:w-1/2 md:p-12">
            @if ($brand->coverUrl())
                <img src="{{ $brand->coverUrl() }}" alt="" class="absolute inset-0 h-full w-full object-cover">
                <div class="absolute inset-0 bg-linear-to-t from-brand-700/95 via-brand-700/60 to-brand-700/20"></div>
            @else
                <div class="absolute -top-24 -right-24 h-72 w-72 rounded-full bg-white/10"></div>
                <div class="absolute -bottom-32 -left-16 h-80 w-80 rounded-full bg-black/10"></div>
            @endif
            <div class="animate-sheet-up relative flex items-center gap-4 md:block">
                @if ($brand->logoUrl())
                    <img src="{{ $brand->logoUrl() }}" alt="" class="h-16 w-16 shrink-0 rounded-2xl bg-white object-contain p-1.5 shadow-lg md:mb-6 md:h-24 md:w-24">
                @else
                    <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-white text-xl font-extrabold text-brand-700 shadow-lg md:mb-6 md:h-24 md:w-24 md:text-3xl">{{ $brand->initials() }}</div>
                @endif
                <div>
                    <h1 class="text-2xl font-extrabold leading-tight md:text-4xl">{{ $brand->name }}</h1>
                    @if ($brand->tagline)<p class="mt-1 text-white/90 md:mt-3 md:text-lg">{{ $brand->tagline }}</p>@endif
                    @if ($brand->address)<p class="mt-1 text-sm text-white/70">{{ $brand->address }}</p>@endif
                </div>
            </div>
        </aside>
    @endif

    <div class="flex flex-1 items-center justify-center px-4 py-8">
        <form wire:submit="login" class="card animate-pop-in w-full max-w-sm space-y-4 p-6">
            <div class="text-center">
                @unless ($brand)
                    <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-600 font-bold text-white">QR</div>
                @endunless
                <h2 class="text-xl font-bold">{{ $brand ? 'Espace équipe' : 'Espace établissement' }}</h2>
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
                <x-password-input />
                @error('password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <label class="flex items-center gap-2 text-sm text-gray-600">
                <input type="checkbox" wire:model="remember" class="accent-brand-600"> Rester connecté
            </label>
            <button class="btn-primary w-full py-3!" wire:loading.attr="disabled" wire:target="login">
                <span wire:loading.remove wire:target="login">Se connecter</span>
                <span wire:loading wire:target="login">Connexion…</span>
            </button>
            @if ($brand)
                <p class="text-center text-xs text-gray-400">
                    <a href="{{ route('login', ['tous' => 1]) }}" class="link hover:text-gray-600">Vous ne travaillez pas chez {{ $brand->name }} ?</a>
                </p>
            @endif
        </form>
    </div>
</div>
