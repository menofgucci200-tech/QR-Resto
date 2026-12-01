<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Establishment;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoRestaurantsTest extends TestCase
{
    use RefreshDatabase;

    private string $credentials;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(15, 0));
        Storage::fake('public');
        $this->credentials = tempnam(sys_get_temp_dir(), 'demo');
        putenv("DEMO_CREDENTIALS_FILE={$this->credentials}");
        $this->seed(DatabaseSeeder::class);
    }

    protected function tearDown(): void
    {
        putenv('DEMO_CREDENTIALS_FILE');
        @unlink($this->credentials);
        parent::tearDown();
    }

    public function test_demo_restaurants_are_branded_staffed_and_have_history(): void
    {
        $this->seed(DemoRestaurantsSeeder::class);
        $this->assertSame('2026-12-02 15:00', now()->format('Y-m-d H:i')); // l'horloge du test est rendue

        foreach (['mr-chawarma', 'chawarma-plus', 'wallace', 'moobest', 'picasso'] as $slug) {
            $resto = Establishment::where('slug', $slug)->firstOrFail();
            $this->assertNotSame('#ea580c', $resto->brand_color);
            $this->assertNotEmpty($resto->tagline);
            $this->assertGreaterThan(10, $resto->products()->count());
            $this->assertGreaterThan(50, Order::withoutGlobalScopes()->where('establishment_id', $resto->id)->where('status', OrderStatus::Served)->count());
            $this->assertSame(0, Order::withoutGlobalScopes()->where('establishment_id', $resto->id)->where('created_at', '>', now())->count());
            if (is_file(database_path("seeders/demo/$slug/logo.png"))) {
                Storage::disk('public')->assertExists($resto->logo_path);
            }
            $this->get($resto->loginUrl())->assertOk()->assertSee($resto->name);
        }

        $manager = User::where('phone', '0711000001')->firstOrFail();
        $this->assertSame(10, strlen($manager->phone));
        $this->assertTrue(Hash::check('password', $manager->password));
        $this->assertStringContainsString('/connexion/picasso', file_get_contents($this->credentials));
    }

    public function test_seeder_can_be_run_again_without_duplicates(): void
    {
        $this->seed(DemoRestaurantsSeeder::class);
        $this->seed(DemoRestaurantsSeeder::class);

        $this->assertSame(1, Establishment::where('slug', 'wallace')->count());
        $this->assertSame(6, Establishment::count()); // Chez Tantie + 5 restos
    }
}
