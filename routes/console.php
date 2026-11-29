<?php

use App\Services\OrderService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('orders:expire', function (OrderService $orders) {
    $count = $orders->expireOverdue();
    $this->info("{$count} commande(s) expirée(s).");
})->purpose('Passe à « expirée » les commandes non payées trop anciennes');

// Sur hébergement mutualisé : une tâche cron « php artisan schedule:run » chaque minute.
Schedule::command('orders:expire')->everyMinute()->withoutOverlapping();
