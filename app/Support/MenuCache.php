<?php

namespace App\Support;

use App\Models\Seat;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Cache du menu client (catalogue, moyens de paiement, horaires, place scannée), par établissement.
 *
 * La base peut être sur un autre serveur que le site : chaque requête SQL coûte alors un aller-retour réseau.
 * Le menu ne change que lorsque le gérant le modifie (ou qu'un stock bouge) : on le garde en cache
 * et on change de « version » à chaque modification, ce qui rend l'ancien cache inutilisé immédiatement.
 */
class MenuCache
{
    public const TTL = 3600; // toute modification invalide le cache aussitôt (version), la durée ne sert que de filet

    public static function version(int $establishmentId): int
    {
        return (int) Cache::get("menu:$establishmentId:version", 1);
    }

    /** À appeler après toute modification qui change ce que voit le client. */
    public static function bump(?int $establishmentId): void
    {
        if ($establishmentId) {
            Cache::forever("menu:$establishmentId:version", self::version($establishmentId) + 1);
        }
    }

    public static function remember(int $establishmentId, string $key, Closure $callback): mixed
    {
        return Cache::remember("menu:$establishmentId:v".self::version($establishmentId).":$key", self::TTL, $callback);
    }

    /** Place scannée (avec sa table et son établissement), sans requête quand elle est en cache. */
    public static function seat(string $token): ?Seat
    {
        $establishmentId = Cache::get("menu:seat-establishment:$token");
        if (! $establishmentId) {
            $establishmentId = Seat::withoutGlobalScopes()->where('token', $token)->value('establishment_id');
            if (! $establishmentId) {
                return null;
            }
            Cache::forever("menu:seat-establishment:$token", $establishmentId);
        }

        return self::remember($establishmentId, "seat:$token", fn () => Seat::withoutGlobalScopes()
            ->with('diningTable', 'establishment')->where('token', $token)->first());
    }

    /** Marque qu'un client a des commandes : sinon le menu n'a pas besoin d'interroger la base pour le savoir. */
    public static function markClientHasOrders(string $clientToken): void
    {
        Cache::put("menu:client-orders:$clientToken", true, now()->addDay());
    }

    public static function clientMayHaveOrders(string $clientToken): bool
    {
        return Cache::has("menu:client-orders:$clientToken");
    }
}
