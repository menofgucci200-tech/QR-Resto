<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QR Resto · Commande à table par QR code</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-white font-sans text-gray-900 antialiased">
    <div class="mx-auto max-w-3xl px-6 py-16 text-center">
        <div class="mx-auto mb-6 flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-600 text-lg font-bold text-white">QR</div>
        <h1 class="text-3xl font-extrabold sm:text-4xl">Vos clients commandent depuis leur table</h1>
        <p class="mt-4 text-lg text-gray-600">Ils scannent le QR code, choisissent sur le menu et indiquent comment ils paient. Le serveur encaisse à la table, et la commande part en cuisine.</p>
        <div class="mt-8 flex justify-center gap-3">
            <a href="{{ route('login') }}" class="btn-primary px-6! py-3!">Espace établissement</a>
        </div>
        <div class="mt-14 grid gap-4 text-left sm:grid-cols-3">
            <div class="card"><div class="font-bold">1. Le client scanne</div><p class="text-sm text-gray-600">Menu, panier et choix du paiement, sans application.</p></div>
            <div class="card"><div class="font-bold">2. Le serveur encaisse</div><p class="text-sm text-gray-600">Il voit la table, le montant et le moyen de paiement.</p></div>
            <div class="card"><div class="font-bold">3. La cuisine prépare</div><p class="text-sm text-gray-600">Seules les commandes payées arrivent en cuisine.</p></div>
        </div>
    </div>
</body>
</html>
