<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Fixe l'établissement du membre du personnel connecté et bloque les comptes ou établissements inactifs. */
class SetTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->active) {
            auth()->logout();

            return redirect()->route('login')->with('error', 'Votre compte est désactivé.');
        }

        if ($user && $user->role !== Role::SuperAdmin) {
            $establishment = $user->establishment;
            if (! $establishment || ! $establishment->isActive()) {
                auth()->logout();

                return redirect()->route('login')->with('error', 'L’accès de cet établissement est suspendu. Contactez QR Resto.');
            }
            app(Tenant::class)->set($establishment->id);
        }

        return $next($request);
    }
}
