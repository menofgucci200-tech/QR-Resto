<?php

namespace App\Providers;

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\SetTenant;
use App\Support\Tenant;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Tenant::class);
    }

    public function boot(): void
    {
        // Les requêtes Livewire de mise à jour doivent repasser par l'isolation et les rôles.
        Livewire::addPersistentMiddleware([SetTenant::class, EnsureRole::class]);

        // Base partagée (préfixe de tables) ou production : migrate:fresh, migrate:refresh,
        // migrate:reset et db:wipe supprimeraient AUSSI les tables des autres applications.
        DB::prohibitDestructiveCommands($this->app->isProduction() || config('database.connections.'.config('database.default').'.prefix') !== '');

        Blade::directive('fcfa', fn ($amount) => "<?php echo \\App\\Support\\Money::fcfa((int) ($amount)); ?>");
    }
}
