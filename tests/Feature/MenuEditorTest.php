<?php

namespace Tests\Feature;

use App\Livewire\Manager\MenuEditor;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\Tenant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MenuEditorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');
        $manager = User::where('phone', '0700000001')->first();
        $this->actingAs($manager);
        app(Tenant::class)->set($manager->establishment_id);
    }

    public function test_category_crud(): void
    {
        Livewire::test(MenuEditor::class)
            ->call('newCategory')->set('categoryName', 'Spécialités')->call('saveCategory')->assertHasNoErrors();
        $desserts = Category::where('name', 'Spécialités')->firstOrFail();

        Livewire::test(MenuEditor::class)
            ->call('editCategory', $desserts->id)->set('categoryName', 'Douceurs')->set('categoryActive', false)->call('saveCategory');
        $this->assertFalse($desserts->fresh()->active);
        $this->assertSame('Douceurs', $desserts->fresh()->name);

        Livewire::test(MenuEditor::class)->call('deleteCategory', $desserts->id);
        $this->assertNull(Category::find($desserts->id));

        // Une catégorie avec des plats ne se supprime pas
        $plats = Category::where('name', 'Plats')->first();
        Livewire::test(MenuEditor::class)->call('deleteCategory', $plats->id)->assertHasErrors('menu');
    }

    public function test_product_with_photos_promo_and_stock(): void
    {
        $category = Category::where('name', 'Plats')->first();

        // Sans photo : refusé
        Livewire::test(MenuEditor::class)
            ->call('newProduct', $category->id)
            ->set('form.name', 'Placali sauce kopè')->set('form.price', 2500)
            ->call('saveProduct')
            ->assertHasErrors('photos');

        Livewire::test(MenuEditor::class)
            ->call('newProduct', $category->id)
            ->set('form.name', 'Placali sauce kopè')
            ->set('form.price', 2500)
            ->set('form.old_price', 3000)
            ->set('form.track_stock', true)
            ->set('form.stock', 15)
            ->set('uploads', [UploadedFile::fake()->image('a.jpg', 1800, 1200), UploadedFile::fake()->image('b.png', 600, 600)])
            ->call('makeMainPhoto', 1)
            ->call('saveProduct')
            ->assertHasNoErrors();

        $product = Product::where('name', 'Placali sauce kopè')->firstOrFail();
        $this->assertSame(15, $product->stock);
        $this->assertSame(3000, $product->old_price);
        $this->assertSame(17, $product->discountPercent());
        $this->assertCount(2, $product->photos);
        foreach ($product->photos as $photo) {
            Storage::disk('public')->assertExists([$photo['lg'], $photo['sm']]);
        }
        // Grande taille limitée à 1400 px, vignette à 640 px
        [$w] = getimagesizefromstring(Storage::disk('public')->get($product->photos[1]['lg']));
        $this->assertSame(1400, $w);
        [$w] = getimagesizefromstring(Storage::disk('public')->get($product->photos[1]['sm']));
        $this->assertSame(640, $w);
        $first = $product->photos[0];

        // Retirer une photo la supprime du disque ; un ancien prix inférieur au prix est refusé
        Livewire::test(MenuEditor::class)
            ->call('editProduct', $product->id)
            ->set('form.old_price', 2000)->call('saveProduct')->assertHasErrors('form.old_price')
            ->set('form.old_price', '')
            ->call('removePhoto', 0)
            ->set('form.track_stock', false)
            ->call('saveProduct')->assertHasNoErrors();
        $product->refresh();
        Storage::disk('public')->assertMissing($first['lg']);
        $this->assertCount(1, $product->photos);
        $this->assertNull($product->old_price);
        $this->assertNull($product->stock);

        // Photo envoyée puis fiche annulée : fichier supprimé
        $component = Livewire::test(MenuEditor::class)->call('editProduct', $product->id)
            ->set('uploads', [UploadedFile::fake()->image('c.jpg', 500, 500)]);
        $abandoned = $component->get('photos')[1]['lg'];
        Storage::disk('public')->assertExists($abandoned);
        $component->call('cancelProduct');
        Storage::disk('public')->assertMissing($abandoned);
        $this->assertCount(1, $product->fresh()->photos);

        // Ajustements rapides
        Livewire::test(MenuEditor::class)->call('setStock', $product->id, '5')->call('addStock', $product->id, 3)->call('toggleAvailable', $product->id);
        $this->assertSame(8, $product->fresh()->stock);
        $this->assertFalse($product->fresh()->available);
    }

    public function test_non_image_upload_is_rejected(): void
    {
        Livewire::test(MenuEditor::class)
            ->call('newProduct', Category::first()->id)
            ->set('form.name', 'Test')->set('form.price', 100)
            ->set('uploads', [UploadedFile::fake()->create('menu.pdf', 100, 'application/pdf')])
            ->assertHasErrors('uploads.0')
            ->assertSet('photos', []);
    }
}
