<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function logout(Request $request)
    {
        // Retour sur la page de connexion aux couleurs de l'établissement
        $establishment = $request->user()?->establishment;
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $establishment ? redirect($establishment->loginUrl()) : redirect()->route('login');
    }
}
