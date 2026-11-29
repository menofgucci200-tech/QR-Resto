<?php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Connexion · QR Resto')]
class Login extends Component
{
    public string $phone = '';
    public string $password = '';
    public bool $remember = true;

    public function login()
    {
        $this->validate(['phone' => 'required|string', 'password' => 'required|string'], [], ['phone' => 'téléphone', 'password' => 'mot de passe']);

        $phone = preg_replace('/\D+/', '', $this->phone);
        $key = 'login:'.$phone.'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('phone', 'Trop d’essais. Réessayez dans '.RateLimiter::availableIn($key).' secondes.');

            return null;
        }

        if (! Auth::attempt(['phone' => $phone, 'password' => $this->password, 'active' => true], $this->remember)) {
            RateLimiter::hit($key, 60);
            $this->addError('phone', 'Téléphone ou mot de passe incorrect.');

            return null;
        }

        RateLimiter::clear($key);
        session()->regenerate();

        /** @var User $user */
        $user = Auth::user();

        return $this->redirectIntended(route($user->role->homeRoute()));
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
