<?php

namespace Tests\Feature;

use App\Livewire\Client\Menu;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seat;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoMenus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Menu client : une page par catégorie, fiche plat gérée par le navigateur, ajout au panier revérifié par le serveur. */
class ClientMenuTest extends TestCase
{
    use RefreshDatabase;

    private Establishment $resto;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(12, 0));
        $this->seed(DatabaseSeeder::class);
        $this->withoutVite();
        $this->resto = Establishment::where('slug', 'chez-tantie')->first();
        $this->token = Seat::withoutGlobalScopes()->where('establishment_id', $this->resto->id)->value('token');
    }

    private function product(string $name): Product
    {
        return Product::withoutGlobalScopes()->with('optionGroups.options')->where('name', $name)->firstOrFail();
    }

    public function test_one_page_per_category(): void
    {
        $categories = Category::withoutGlobalScopes()->where('establishment_id', $this->resto->id)->orderBy('position')->get();
        $boissons = $categories->firstWhere('name', 'Boissons');

        // Par défaut la première catégorie est affichée, les autres sont masquées.
        Livewire::test(Menu::class, ['token' => $this->token])->assertSet('category', $categories->first()->id);

        // ?cat= ouvre directement une catégorie (lien partagé, rechargement).
        $html = $this->get("/t/{$this->token}?cat={$boissons->id}")->assertOk()->assertSee('Bissap maison')->getContent();
        $this->assertMatchesRegularExpression('/x-show="active === '.$boissons->id.'"\s*:class/', $html); // pas de display:none sur la catégorie affichée
        $this->assertMatchesRegularExpression('/x-show="active === '.$categories->first()->id.'"\s+style="display: none"/', $html);

        // Les données de la fiche plat sont dans la page (aucun aller-retour pour l'ouvrir).
        $this->assertStringContainsString('id="menu-data"', $html);
    }

    public function test_add_to_cart_validates_options_and_quantity(): void
    {
        $poulet = $this->product('Poulet braisé');            // « Accompagnement » obligatoire, un seul choix
        $attieke = $poulet->optionGroups->first()->options->firstWhere('name', 'Attiéké');
        $alloco = $poulet->optionGroups->first()->options->firstWhere('name', 'Alloco');
        $foreign = $this->product('Kedjenou de poulet')->optionGroups->first()->options->first();
        $menu = Livewire::test(Menu::class, ['token' => $this->token]);

        $menu->call('addToCart', $poulet->id, [])->assertReturned(['ok' => false, 'error' => 'Choisissez « Accompagnement ».']);
        $menu->call('addToCart', $poulet->id, [$foreign->id])->assertReturned(['ok' => false, 'error' => 'Choisissez « Accompagnement ».']); // option d'un autre plat ignorée
        $menu->call('addToCart', $poulet->id, [$attieke->id, $alloco->id])->assertReturned(['ok' => false, 'error' => '« Accompagnement » : 1 choix au maximum.']);
        $menu->call('addToCart', $poulet->id, [$alloco->id], 2, '  bien cuit  ')->assertReturned(['ok' => true, 'count' => 2]);
        $menu->call('addToCart', $this->product('Garba')->id, [], 999)->assertReturned(['ok' => true, 'count' => 52]); // 50 au plus par ajout

        $line = $menu->get('cart')->first();
        $this->assertSame('Alloco', $line->options);
        $this->assertSame('bien cuit', $line->note);
        $this->assertSame(4500, $line->unit_price);
    }

    public function test_demo_menus_command_keeps_accounts_and_tables(): void
    {
        $users = User::where('establishment_id', $this->resto->id)->pluck('password', 'phone')->all();
        $seats = Seat::withoutGlobalScopes()->where('establishment_id', $this->resto->id)->pluck('token')->all();
        $seat = Seat::withoutGlobalScopes()->where('token', $this->token)->first();
        Order::withoutGlobalScopes()->create([
            'establishment_id' => $this->resto->id, 'seat_id' => $seat->id, 'dining_table_id' => $seat->dining_table_id,
            'business_date' => today()->toDateString(), 'number' => 1, 'status' => 'served', 'total' => 1000, 'client_token' => 'x',
        ]);

        $this->artisan('demo:menus', ['slugs' => ['chez-tantie'], '--sans-historique' => true])->assertSuccessful();

        $expected = collect(DemoMenus::for('chez-tantie'))->flatten(1)->count();
        $this->assertSame($expected, Product::withoutGlobalScopes()->where('establishment_id', $this->resto->id)->count());
        $this->assertSame($users, User::where('establishment_id', $this->resto->id)->pluck('password', 'phone')->all());
        $this->assertSame($seats, Seat::withoutGlobalScopes()->where('establishment_id', $this->resto->id)->pluck('token')->all());
        $this->assertSame(1, Order::withoutGlobalScopes()->where('establishment_id', $this->resto->id)->count());

        $this->artisan('demo:menus', ['slugs' => ['inconnu']])->assertFailed();
    }
}
