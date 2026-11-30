<?php

namespace App\Livewire\Auth;

use App\Models\Establishment;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Connexion du personnel.
 * - /connexion/{slug} : page aux couleurs de l'établissement, réservée à son équipe ;
 * - /connexion : page générique (super admin). Un appareil qui s'est déjà connecté
 *   chez un établissement y est renvoyé automatiquement (cookie), sauf avec ?tous=1.
 */
#[Layout('layouts::app')]
class Login extends Component
{
    public const COOKIE = 'qr_resto';

    public ?Establishment $establishment = null;

    public string $phone = '';
    public string $password = '';
    public bool $remember = true;

    public function mount(?string $slug = null)
    {
        if ($slug) {
            $this->establishment = Establishment::where('slug', $slug)->firstOrFail();

            return null;
        }

        if (request()->boolean('tous')) {
            Cookie::queue(Cookie::forget(self::COOKIE));

            return null;
        }

        $saved = request()->cookie(self::COOKIE);
        if (is_string($saved) && Establishment::where('slug', $saved)->exists()) {
            return $this->redirectRoute('login.establishment', $saved);
        }

        return null;
    }

    public function login()
    {
        $this->validate(['phone' => 'required|string', 'password' => 'required|string'], [], ['phone' => 'téléphone', 'password' => 'mot de passe']);

        $phone = preg_replace('/\D+/', '', $this->phone);
        $key = 'login:'.$phone.'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('phone', 'Trop d’essais. Réessayez dans '.RateLimiter::availableIn($key).' secondes.');

            return null;
        }

        $credentials = ['phone' => $phone, 'password' => $this->password, 'active' => true];
        if ($this->establishment) {
            $credentials['establishment_id'] = $this->establishment->id; // seule l'équipe de cet établissement
        }

        if (! Auth::attempt($credentials, $this->remember)) {
            RateLimiter::hit($key, 60);
            $this->addError('phone', 'Téléphone ou mot de passe incorrect.');

            return null;
        }

        RateLimiter::clear($key);
        session()->regenerate();

        /** @var User $user */
        $user = Auth::user();
        if ($user->establishment) {
            Cookie::queue(self::COOKIE, $user->establishment->slug, 60 * 24 * 365);
        }

        return $this->redirectIntended(route($user->role->homeRoute()));
    }

    public function render()
    {
        return view('livewire.auth.login')
            ->title('Connexion · '.($this->establishment?->name ?? config('app.name')))
            ->layoutData(['brand' => $this->establishment]);
    }
}
