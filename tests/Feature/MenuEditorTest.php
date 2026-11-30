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
            ->call('newCategory')->set('categoryName', 'Desserts')->call('saveCategory')->assertHasNoErrors();
        $desserts = Category::where('name', 'Desserts')->firstOrFail();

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

    public function test_product_with_photo_and_stock(): void
    {
        $category = Category::where('name', 'Plats')->first();

        Livewire::test(MenuEditor::class)
            ->call('newProduct', $category->id)
            ->set('form.name', 'Placali sauce kopè')
            ->set('form.price', 2500)
            ->set('form.track_stock', true)
            ->set('form.stock', 15)
            ->set('photo', UploadedFile::fake()->image('placali.jpg', 800, 600))
            ->call('saveProduct')
            ->assertHasNoErrors();

        $product = Product::where('name', 'Placali sauce kopè')->firstOrFail();
        $this->assertSame(15, $product->stock);
        Storage::disk('public')->assertExists($product->photo_path);
        $old = $product->photo_path;

        // Remplacer la photo supprime l'ancienne ; retirer le suivi de stock
        Livewire::test(MenuEditor::class)
            ->call('editProduct', $product->id)
            ->set('photo', UploadedFile::fake()->image('new.png'))
            ->set('form.track_stock', false)
            ->call('saveProduct')->assertHasNoErrors();
        $product->refresh();
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($product->photo_path);
        $this->assertNull($product->stock);

        // Retirer la photo
        Livewire::test(MenuEditor::class)
            ->call('editProduct', $product->id)->set('removePhoto', true)->call('saveProduct');
        $this->assertNull($product->fresh()->photo_path);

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
            ->set('photo', UploadedFile::fake()->create('menu.pdf', 100, 'application/pdf'))
            ->call('saveProduct')
            ->assertHasErrors('photo');
    }
}
