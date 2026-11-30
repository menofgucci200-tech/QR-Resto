<div wire:poll.10s class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">Tableau de bord</h1>
        <input type="date" wire:model.live="date" class="input w-auto!">
    </div>

    @php $s = $this->stats; @endphp
    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        <div class="card"><div class="text-xs text-gray-500">Chiffre d’affaires encaissé</div><div class="mt-1 text-2xl font-extrabold">@fcfa($s['revenue'])</div></div>
        <div class="card"><div class="text-xs text-gray-500">Commandes payées</div><div class="mt-1 text-2xl font-extrabold">{{ $s['count'] }}</div></div>
        <div class="card"><div class="text-xs text-gray-500">Panier moyen</div><div class="mt-1 text-2xl font-extrabold">@fcfa($s['average'])</div></div>
        <div class="card"><div class="text-xs text-gray-500">Annulées ou expirées</div><div class="mt-1 text-2xl font-extrabold">{{ $s['lost'] }}</div></div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="card">
            <h2 class="mb-2 font-bold">Par moyen de paiement</h2>
            <table class="w-full text-sm">
                @forelse ($s['byMethod'] as $label => $row)
                    <tr class="border-t border-gray-100"><td class="py-2">{{ $label }}</td><td class="text-right text-gray-500">{{ $row['count'] }}</td><td class="text-right font-semibold">@fcfa($row['total'])</td></tr>
                @empty
                    <tr><td class="py-2 text-gray-500">Aucune vente.</td></tr>
                @endforelse
            </table>
        </div>
        <div class="card">
            <h2 class="mb-1 font-bold">À remettre par serveur</h2>
            <p class="mb-2 text-xs text-gray-500">Montants encaissés par chaque serveur.</p>
            <table class="w-full text-sm">
                @forelse ($s['byWaiter'] as $name => $row)
                    <tr class="border-t border-gray-100"><td class="py-2">{{ $name }}</td><td class="text-right text-gray-500">{{ $row['count'] }}</td><td class="text-right font-semibold">@fcfa($row['total'])</td></tr>
                @empty
                    <tr><td class="py-2 text-gray-500">Aucune vente.</td></tr>
                @endforelse
            </table>
        </div>
        <div class="card">
            <h2 class="mb-2 font-bold">Produits les plus vendus</h2>
            <table class="w-full text-sm">
                @forelse ($this->topProducts as $p)
                    <tr class="border-t border-gray-100"><td class="py-2">{{ $p->name }}</td><td class="text-right text-gray-500">{{ $p->qty }}</td><td class="text-right font-semibold">@fcfa($p->total)</td></tr>
                @empty
                    <tr><td class="py-2 text-gray-500">Aucune vente.</td></tr>
                @endforelse
            </table>
        </div>
    </div>

    @if ($this->lowStock->isNotEmpty())
        <div class="card border-amber-300 bg-amber-50">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-bold text-amber-900">Stock bas</h2>
                <a href="{{ route('manager.menu') }}" wire:navigate class="text-sm font-medium text-brand-700">Réapprovisionner →</a>
            </div>
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach ($this->lowStock as $p)
                    <span class="rounded-full px-3 py-1 text-sm {{ $p->stock === 0 ? 'bg-red-100 text-red-800' : 'bg-white text-amber-900' }}">{{ $p->name }} : <b>{{ $p->stock === 0 ? 'rupture' : $p->stock }}</b></span>
                @endforeach
            </div>
        </div>
    @endif

    <div class="card">
        <h2 class="mb-2 font-bold">Commandes en cours ({{ $this->liveOrders->count() }})</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-gray-500"><tr><th class="py-2">N°</th><th>Place</th><th>État</th><th>Serveur</th><th class="text-right">Montant</th><th class="text-right">Depuis</th></tr></thead>
                <tbody>
                    @forelse ($this->liveOrders as $order)
                        <tr class="border-t border-gray-100">
                            <td class="py-2 font-medium">{{ $order->code() }}</td>
                            <td>{{ $order->seatLabel() }}</td>
                            <td><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $order->status->badge() }}">{{ $order->status->label() }}</span></td>
                            <td>{{ $order->assignedUser?->name ?? 'Libre' }}</td>
                            <td class="text-right">@fcfa($order->total)</td>
                            <td class="text-right text-gray-500">{{ $order->ageInMinutes() }} min</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-center text-gray-500">Aucune commande en cours.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
