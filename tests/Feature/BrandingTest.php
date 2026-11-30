<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Manager\Settings;
use App\Models\Establishment;
use App\Models\Seat;
use App\Models\User;
use App\Support\Branding;
use App\Support\Tenant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use RefreshDatabase;

    private Establishment $resto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(12, 0));
        $this->seed(DatabaseSeeder::class);
        $this->withoutVite();
        $this->resto = Establishment::where('slug', 'chez-tantie')->first();
    }

    public function test_light_colors_are_darkened_for_readable_buttons(): void
    {
        $yellow = Branding::shades('#facc15');
        $this->assertSame('#facc15', $yellow[500]);
        $this->assertNotSame('#facc15', $yellow[600]); // assombri pour le texte blanc

        $this->assertSame('#1f2937', Branding::shades('#1f2937')[600]); // déjà foncé : inchangé
        $this->assertSame(Branding::shades(Branding::DEFAULT), Branding::shades('pas une couleur'));
    }

    public function test_manager_sets_logo_color_tagline_and_cover(): void
    {
        $this->travelBack(); // les fichiers envoyés vers Livewire sont datés à l'heure réelle
        Storage::fake('public');
        $manager = User::where('phone', '0700000001')->first();
        $this->actingAs($manager);
        app(Tenant::class)->set($manager->establishment_id);

        Livewire::test(Settings::class)
            ->call('pickColor', '#2563eb')
            ->set('tagline', 'Le meilleur garba de Cocody')
            ->set('logo', UploadedFile::fake()->image('logo.png', 200, 200))
            ->set('cover', UploadedFile::fake()->image('salle.jpg', 1200, 600))
            ->call('save')->assertHasNoErrors();

        $resto = $this->resto->fresh();
        $this->assertSame('#2563eb', $resto->brand_color);
        $this->assertSame('Le meilleur garba de Cocody', $resto->tagline);
        Storage::disk('public')->assertExists($resto->logo_path);
        Storage::disk('public')->assertExists($resto->cover_path);

        // Le menu client reprend l'identité
        $this->get('/t/'.Seat::first()->token)->assertOk()
            ->assertSee('--color-brand-500: #2563eb;', false)
            ->assertSee('Le meilleur garba de Cocody')
            ->assertSee($resto->logoUrl());

        // Retirer le logo supprime le fichier
        $old = $resto->logo_path;
        Livewire::test(Settings::class)->set('removeLogo', true)->call('save');
        $this->assertNull($this->resto->fresh()->logo_path);
        Storage::disk('public')->assertMissing($old);

        Livewire::test(Settings::class)->set('brand_color', 'rouge')->call('save')->assertHasErrors('brand_color');
        Livewire::test(Settings::class)->set('logo', UploadedFile::fake()->create('menu.pdf', 50))->assertHasErrors('logo');
    }

    public function test_branded_login_page_shows_identity(): void
    {
        $this->resto->update(['brand_color' => '#15803d', 'tagline' => 'Ambiance garantie']);

        $this->get('/connexion/chez-tantie')->assertOk()
            ->assertSee('Maquis Chez Tantie')->assertSee('Ambiance garantie')
            ->assertSee('--color-brand-500: #15803d;', false)
            ->assertSee('Afficher le mot de passe');
        $this->get('/connexion/inconnu')->assertNotFound();
    }

    public function test_branded_login_only_accepts_its_own_team(): void
    {
        $other = Establishment::create(['name' => 'Le Bar d’en face', 'slug' => 'bar-en-face']);

        Livewire::test(Login::class, ['slug' => 'bar-en-face'])
            ->set('phone', '0700000002')->set('password', 'password')
            ->call('login')->assertHasErrors('phone');
        $this->assertGuest();

        Livewire::test(Login::class, ['slug' => 'chez-tantie'])
            ->set('phone', '07 00 00 00 02')->set('password', 'password')
            ->call('login')->assertHasNoErrors()->assertRedirect(route('waiter.board'));
        $this->assertAuthenticated();
        $this->assertNotNull($other->id);
    }

    public function test_device_returns_to_its_establishment_login(): void
    {
        $this->get('/connexion')->assertOk()->assertSee('Espace établissement'); // appareil jamais connecté
        $this->withCookie(Login::COOKIE, 'chez-tantie')->get('/connexion')->assertRedirect('/connexion/chez-tantie');
        $this->withCookie(Login::COOKIE, 'chez-tantie')->get('/connexion?tous=1')->assertOk()->assertSee('Espace établissement');
    }

    public function test_logout_returns_to_branded_login(): void
    {
        $waiter = User::where('phone', '0700000002')->first();
        $this->actingAs($waiter)->post('/deconnexion')->assertRedirect('/connexion/chez-tantie');
    }
}
