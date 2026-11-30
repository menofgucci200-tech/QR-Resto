<?php

namespace Tests\Feature;

use App\Models\Seat;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(12, 0)); // mercredi midi, dans les horaires de démo
        $this->seed(DatabaseSeeder::class);
        $this->withoutVite();
    }

    public function test_client_menu_opens_from_qr_token(): void
    {
        $seat = Seat::first();
        $this->get('/t/'.$seat->token)->assertOk()->assertSee('Maquis Chez Tantie')->assertSee('Table 1 · A')->assertSee('Garba');
        $this->get('/t/'.$seat->token.'/commandes')->assertOk();
        $this->get('/t/inconnu')->assertNotFound();
    }

    public function test_staff_pages_by_role(): void
    {
        $manager = User::where('phone', '0700000001')->first();
        foreach (['/gerant', '/gerant/menu', '/gerant/tables', '/gerant/paiements', '/gerant/personnel', '/gerant/service', '/gerant/reglages', '/serveur', '/cuisine'] as $url) {
            $this->actingAs($manager)->get($url)->assertOk();
        }

        $waiter = User::where('phone', '0700000002')->first();
        $this->actingAs($waiter)->get('/serveur')->assertOk();
        $this->actingAs($waiter)->get('/gerant')->assertForbidden();
        $this->actingAs($waiter)->get('/cuisine')->assertForbidden();

        $admin = User::where('phone', '0700000000')->first();
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Maquis Chez Tantie');
    }

    public function test_qr_pdf_is_generated(): void
    {
        $manager = User::where('phone', '0700000001')->first();
        $this->actingAs($manager)->get('/gerant/tables/qr-codes.pdf')->assertOk()->assertHeader('content-type', 'application/pdf');

        $table = \App\Models\DiningTable::where('number', 1)->first();
        foreach (['autocollant', 'chevalet', 'carte', 'inconnu'] as $model) {
            $response = $this->actingAs($manager)->get("/gerant/tables/qr-codes.pdf?modele=$model&table={$table->id}");
            $response->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $response->getContent());
            $this->assertLessThan(300_000, strlen($response->getContent()), "PDF $model trop lourd");
        }
        $this->actingAs($manager)->get('/gerant/tables')->assertOk()->assertSee('Chevalet')->assertSee('Carte photo');

        // Logos des moyens de paiement
        $this->actingAs($manager)->get('/gerant/paiements')->assertOk()
            ->assertSee('images/paiements/wave.png')->assertSee('images/paiements/cash.svg');
        foreach (\App\Enums\PaymentType::cases() as $type) {
            $this->assertFileExists(public_path($type->logoPath()));
        }
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/serveur')->assertRedirect('/connexion');
    }

    public function test_suspended_establishment_blocks_staff(): void
    {
        $manager = User::where('phone', '0700000001')->first();
        $manager->establishment->update(['status' => 'suspended']);
        $this->actingAs($manager)->get('/gerant')->assertRedirect('/connexion');
    }
}
