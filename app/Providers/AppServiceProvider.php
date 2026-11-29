<?php

namespace App\Providers;

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\SetTenant;
use App\Support\Tenant;
use Illuminate\Support\Facades\Blade;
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

        Blade::directive('fcfa', fn ($amount) => "<?php echo \\App\\Support\\Money::fcfa((int) ($amount)); ?>");
    }
}
