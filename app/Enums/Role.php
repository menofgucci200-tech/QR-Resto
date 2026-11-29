<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'super_admin';
    case Manager = 'manager';
    case Waiter = 'waiter';
    case Kitchen = 'kitchen';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super admin',
            self::Manager => 'Gérant',
            self::Waiter => 'Serveur',
            self::Kitchen => 'Cuisine / bar',
        };
    }

    /** Page d'accueil après connexion. */
    public function homeRoute(): string
    {
        return match ($this) {
            self::SuperAdmin => 'admin.establishments',
            self::Manager => 'manager.dashboard',
            self::Waiter => 'waiter.board',
            self::Kitchen => 'kitchen.board',
        };
    }
}
