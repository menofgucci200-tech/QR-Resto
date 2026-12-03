@php
    use App\Enums\Role;
    $user = auth()->user();
    $brand = $user->establishment;
    $links = match ($user->role) {
        Role::Manager => [
            ['manager.dashboard', 'Tableau de bord'],
            ['waiter.board', 'Serveurs'],
            ['kitchen.board', 'Cuisine'],
            ['manager.service', 'Service du jour'],
            ['manager.menu', 'Menu'],
            ['manager.tables', 'Tables et QR'],
            ['manager.hours', 'Horaires'],
            ['manager.payments', 'Paiements'],
            ['manager.staff', 'Personnel'],
            ['manager.settings', 'Réglages'],
        ],
        Role::SuperAdmin => [['admin.establishments', 'Établissements']],
        default => [],
    };
    // Sur téléphone : les pages du quotidien dans la barre du bas, les autres derrière « Plus ».
    $primary = array_slice($links, 0, 4);
    $more = array_slice($links, 4);
    $moreActive = collect($more)->contains(fn ($l) => request()->routeIs($l[0]));
    $withNav = count($links) > 1;
    $initials = \App\Support\Initials::of($user->name);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @include('partials.brand-head', ['brand' => $brand ?? null])
    <title>{{ $title ?? config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-gray-100 font-sans text-gray-900 antialiased">
@if ($withNav)
    {{-- Ordinateur : barre latérale --}}
    <aside class="fixed inset-y-0 left-0 z-30 hidden w-64 flex-col border-r border-gray-200 bg-white lg:flex">
        <div class="flex items-center gap-3 px-5 pt-5 pb-4">
            @include('partials.staff-logo', ['brand' => $brand, 'size' => 'h-10 w-10'])
            <div class="min-w-0">
                <div class="truncate font-semibold">{{ $brand?->name ?? 'QR Resto' }}</div>
                <div class="truncate text-xs text-gray-500">Espace {{ mb_strtolower($user->role->label()) }}</div>
            </div>
        </div>
        <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 py-2">
            @foreach ($links as $i => [$route, $label])
                @php $active = request()->routeIs($route); @endphp
                <a href="{{ route($route) }}" wire:navigate style="--i: {{ $i }}"
                   class="nav-in group relative flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-all duration-200 {{ $active ? 'bg-brand-50 text-brand-700' : 'text-gray-600 hover:translate-x-0.5 hover:bg-gray-50 hover:text-gray-900' }}">
                    @if ($active)<span class="nav-active-bar absolute top-2 bottom-2 left-0 w-1 rounded-r-full bg-brand-600"></span>@endif
                    @include('partials.nav-icon', ['name' => $route, 'class' => 'h-5 w-5 shrink-0 transition-transform duration-200 group-hover:scale-110 '.($active ? 'text-brand-600' : 'text-gray-400 group-hover:text-gray-600')])
                    {{ $label }}
                </a>
            @endforeach
        </nav>
        <div class="space-y-2 border-t border-gray-100 p-3">
            <div x-data="{ on: false }">
                <button type="button" x-show="!on" @click="on = qrEnableSound()" class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left text-sm font-medium text-gray-600 transition hover:bg-amber-50 hover:text-amber-800">
                    @include('partials.nav-icon', ['name' => 'bell', 'class' => 'h-5 w-5 text-amber-500'])
                    Activer le son des commandes
                </button>
                <div x-show="on" x-cloak class="flex items-center gap-3 rounded-xl bg-green-50 px-3 py-2 text-sm font-medium text-green-800">
                    @include('partials.nav-icon', ['name' => 'bell', 'class' => 'h-5 w-5 animate-ring'])
                    Son activé
                </div>
            </div>
            <div class="flex items-center gap-3 rounded-xl px-3 py-2">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gray-900 text-xs font-bold text-white">{{ $initials }}</div>
                <div class="min-w-0 flex-1">
                    <div class="truncate text-sm font-semibold">{{ $user->name }}</div>
                    <div class="truncate text-xs text-gray-500">{{ $user->role->label() }}</div>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="rounded-lg p-2 text-gray-400 transition hover:bg-red-50 hover:text-red-600" title="Déconnexion" aria-label="Déconnexion">
                        @include('partials.nav-icon', ['name' => 'logout'])
                    </button>
                </form>
            </div>
        </div>
    </aside>

    {{-- Téléphone et tablette : en-tête compact --}}
    <header class="sticky top-0 z-30 border-b border-gray-200 bg-white/90 backdrop-blur-md lg:hidden">
        <div class="flex items-center gap-3 px-4 py-2.5">
            @include('partials.staff-logo', ['brand' => $brand, 'size' => 'h-9 w-9'])
            <div class="min-w-0 flex-1">
                <div class="truncate text-sm font-semibold">{{ $brand?->name ?? 'QR Resto' }}</div>
                <div class="truncate text-xs text-gray-500">{{ $user->name }} · {{ $user->role->label() }}</div>
            </div>
            <div x-data="{ on: false }">
                <button type="button" x-show="!on" @click="on = qrEnableSound()" class="flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 transition active:scale-95">
                    @include('partials.nav-icon', ['name' => 'bell', 'class' => 'h-4 w-4'])
                    Son
                </button>
                <span x-show="on" x-cloak class="flex h-8 w-8 items-center justify-center rounded-full bg-green-50 text-green-700" title="Son activé">
                    @include('partials.nav-icon', ['name' => 'bell', 'class' => 'h-4 w-4 animate-ring'])
                </span>
            </div>
        </div>
    </header>

    <div class="lg:pl-64">
        <main class="animate-fade-in mx-auto max-w-7xl px-4 pt-5 pb-28 lg:px-8 lg:pt-8 lg:pb-10">
            @if (session('success'))
                <div class="animate-toast mb-4 rounded-xl bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
            @endif
            {{ $slot }}
        </main>
    </div>

    {{-- Téléphone : barre d'onglets en bas, le reste derrière « Plus » --}}
    <nav x-data="{ more: false }" @keydown.escape.window="more = false" class="lg:hidden">
        <div x-show="more" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-black/40" @click="more = false"></div>
        <div x-show="more" x-cloak
             x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
             x-transition:leave="transition duration-200 ease-in" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full"
             class="fixed inset-x-0 bottom-0 z-50 rounded-t-3xl bg-white p-4 pb-[max(1rem,env(safe-area-inset-bottom))] shadow-2xl">
            <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-gray-200"></div>
            <div class="grid grid-cols-3 gap-2">
                @foreach ($more as [$route, $label])
                    @php $active = request()->routeIs($route); @endphp
                    <a href="{{ route($route) }}" wire:navigate @click="more = false"
                       class="flex flex-col items-center gap-1.5 rounded-2xl px-2 py-3 text-center text-xs font-medium transition active:scale-95 {{ $active ? 'bg-brand-50 text-brand-700' : 'bg-gray-50 text-gray-700' }}">
                        @include('partials.nav-icon', ['name' => $route, 'class' => 'h-6 w-6 '.($active ? 'text-brand-600' : 'text-gray-500')])
                        {{ $label }}
                    </a>
                @endforeach
            </div>
            <form method="POST" action="{{ route('logout') }}" class="mt-3">
                @csrf
                <button class="flex w-full items-center justify-center gap-2 rounded-2xl border border-gray-200 py-3 text-sm font-semibold text-gray-700 transition active:scale-[0.98]">
                    @include('partials.nav-icon', ['name' => 'logout', 'class' => 'h-4 w-4'])
                    Déconnexion · {{ $user->name }}
                </button>
            </form>
        </div>

        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-gray-200 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-md">
            <div class="mx-auto grid max-w-xl grid-cols-5">
                @foreach ($primary as [$route, $label])
                    @php $active = request()->routeIs($route); @endphp
                    <a href="{{ route($route) }}" wire:navigate class="relative flex flex-col items-center gap-0.5 pt-2.5 pb-2 text-[11px] font-medium transition active:scale-90 {{ $active ? 'text-brand-700' : 'text-gray-500' }}">
                        @if ($active)<span class="nav-active-dot absolute top-0 h-0.5 w-8 rounded-full bg-brand-600"></span>@endif
                        @include('partials.nav-icon', ['name' => $route, 'class' => 'h-6 w-6 '.($active ? 'text-brand-600' : '')])
                        <span class="max-w-full truncate px-1">{{ ['manager.dashboard' => 'Tableau', 'manager.service' => 'Service'][$route] ?? $label }}</span>
                    </a>
                @endforeach
                <button type="button" @click="more = !more" class="relative flex flex-col items-center gap-0.5 pt-2.5 pb-2 text-[11px] font-medium transition active:scale-90 {{ $moreActive ? 'text-brand-700' : 'text-gray-500' }}">
                    @if ($moreActive)<span class="nav-active-dot absolute top-0 h-0.5 w-8 rounded-full bg-brand-600"></span>@endif
                    @include('partials.nav-icon', ['name' => 'more', 'class' => 'h-6 w-6'])
                    Plus
                </button>
            </div>
        </div>
    </nav>
@else
    {{-- Serveurs et cuisine : une seule page, en-tête simple --}}
    <header class="sticky top-0 z-30 border-b border-gray-200 bg-white">
        <div class="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3">
            @include('partials.staff-logo', ['brand' => $brand, 'size' => 'h-9 w-9'])
            <div class="min-w-0 flex-1">
                <div class="truncate text-sm font-semibold">{{ $brand?->name ?? 'QR Resto' }}</div>
                <div class="truncate text-xs text-gray-500">{{ $user->name }} · {{ $user->role->label() }}</div>
            </div>
            <div x-data="{ on: false }">
                <button type="button" x-show="!on" @click="on = qrEnableSound()" class="btn-secondary btn-sm">🔔 Activer le son</button>
                <span x-show="on" x-cloak class="text-xs font-medium text-green-700">🔔 Son activé</span>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="btn-secondary btn-sm">Déconnexion</button>
            </form>
        </div>
    </header>

    <main class="mx-auto max-w-7xl px-4 py-5">
        @if (session('success'))
            <div class="mb-4 rounded-xl bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
        @endif
        {{ $slot }}
    </main>
@endif
    @livewireScripts
</body>
</html>
