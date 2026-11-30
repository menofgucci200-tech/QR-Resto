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
    <header class="sticky top-0 z-30 border-b border-gray-200 bg-white">
        <div class="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3">
            @if ($brand?->logoUrl())
                <img src="{{ $brand->logoUrl() }}" alt="" class="h-9 w-9 shrink-0 rounded-xl border border-gray-100 object-contain">
            @else
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand-600 text-sm font-bold text-white">{{ $brand?->initials() ?? 'QR' }}</div>
            @endif
            <div class="min-w-0 flex-1">
                <div class="truncate text-sm font-semibold">{{ $user->establishment?->name ?? 'QR Resto' }}</div>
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
        @if ($links)
            <nav class="mx-auto flex max-w-7xl gap-1 overflow-x-auto px-4 pb-2 text-sm">
                @foreach ($links as [$route, $label])
                    <a href="{{ route($route) }}" wire:navigate
                       class="whitespace-nowrap rounded-lg px-3 py-1.5 {{ request()->routeIs($route) ? 'bg-brand-50 font-semibold text-brand-700' : 'text-gray-600 transition-colors hover:bg-gray-100 hover:text-gray-900' }}">{{ $label }}</a>
                @endforeach
            </nav>
        @endif
    </header>

    <main class="mx-auto max-w-7xl px-4 py-5">
        @if (session('success'))
            <div class="mb-4 rounded-xl bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
        @endif
        {{ $slot }}
    </main>
    @livewireScripts
</body>
</html>
