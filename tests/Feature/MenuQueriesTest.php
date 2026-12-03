<?php

namespace Tests\Feature;

use App\Livewire\Client\Menu;
use App\Models\Establishment;
use App\Models\OpeningSlot;
use App\Models\Product;
use App\Models\Seat;
use App\Services\OrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * La base peut être sur un autre serveur : chaque requête SQL coûte un aller-retour réseau.
 * Le menu client doit donc s'afficher depuis le cache, et refléter aussitôt les changements du gérant.
 */
class MenuQueriesTest extends TestCase
{
    use RefreshDatabase;

    private Establishment $resto;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        // Comme en production : cache en fichiers, donc sérialisé (le cache « array » des tests ne l'est pas).
        config(['cache.default' => 'file', 'cache.stores.file.path' => sys_get_temp_dir().'/qr-resto-cache-test-'.getmypid()]);
        \Illuminate\Support\Facades\Cache::flush();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(12, 0));
        $this->seed(DatabaseSeeder::class);
        $this->withoutVite();
        $this->resto = Establishment::where('slug', 'chez-tantie')->first();
        $this->token = Seat::withoutGlobalScopes()->where('establishment_id', $this->resto->id)->value('token');
    }

    private function queries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_menu_is_served_from_cache_once_warm(): void
    {
        $this->get("/t/{$this->token}")->assertOk(); // remplit le cache

        $this->assertSame(0, $this->queries(fn () => $this->get("/t/{$this->token}")->assertOk()));

        $component = Livewire::test(Menu::class, ['token' => $this->token]);
        $product = Product::withoutGlobalScopes()->where('establishment_id', $this->resto->id)->whereHas('optionGroups')->first();
        $options = $product->optionGroups->where('min_choices', '>', 0)->map(fn ($g) => $g->options->first()->id)->values()->all();
        $this->assertSame(0, $this->queries(fn () => $component->call('addToCart', $product->id, $options, 2)));
        $this->assertSame(2, $component->get('cartCount'));
    }

    public function test_manager_changes_show_up_immediately(): void
    {
        $this->get("/t/{$this->token}")->assertOk()->assertSee('Garba');

        $garba = Product::withoutGlobalScopes()->where('name', 'Garba')->first();
        $garba->update(['name' => 'Garba spécial', 'price' => 1200]);
        $this->get("/t/{$this->token}")->assertSee('Garba spécial')->assertSee('1 200');

        $garba->update(['available' => false]);
        Livewire::test(Menu::class, ['token' => $this->token])->call('addToCart', $garba->id)->assertReturned(['ok' => false, 'error' => 'Ce plat n’est plus disponible.']);

        // Mise à jour groupée (sans événement de modèle) suivie d'un rafraîchissement explicite : fermé maintenant.
        OpeningSlot::withoutGlobalScopes()->where('establishment_id', $this->resto->id)->update(['opens_at' => '13:00', 'closes_at' => '14:00']);
        \App\Support\MenuCache::bump($this->resto->id);
        $this->get("/t/{$this->token}")->assertSee('Fermé');
    }

    public function test_stock_reserved_by_an_order_updates_the_menu(): void
    {
        $poisson = Product::withoutGlobalScopes()->where('name', 'Attiéké poisson braisé')->first();
        $seat = Seat::withoutGlobalScopes()->where('token', $this->token)->first();
        $this->get("/t/{$this->token}")->assertOk();

        app(OrderService::class)->place($seat, [['product_id' => $poisson->id, 'option_ids' => [$poisson->optionGroups->first()->options->first()->id], 'quantity' => 8, 'note' => null]],
            $this->resto->paymentMethods()->first()->id, null, 'client-test');

        Livewire::test(Menu::class, ['token' => $this->token])->call('addToCart', $poisson->id, [$poisson->optionGroups->first()->options->first()->id])
            ->assertReturned(['ok' => false, 'error' => 'Ce plat n’est plus disponible.']); // épuisé
    }
}
