<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        $allowed = array_map(fn ($r) => Role::from($r), $roles);

        if (! $user || ! in_array($user->role, $allowed, true)) {
            abort(403, 'Vous n’avez pas accès à cette page.');
        }

        return $next($request);
    }
}
