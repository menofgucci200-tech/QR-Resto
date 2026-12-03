<?php

namespace App\Livewire\Manager;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Support\MenuCache;
use App\Support\ProductPhotos;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts::staff')]
#[Title('Menu · QR Resto')]
class MenuEditor extends Component
{
    use WithFileUploads;

    // ---------- Catégorie (création / modification) ----------
    /** null = fermé, 0 = nouvelle catégorie */
    public ?int $categoryId = null;
    public string $categoryName = '';
    public bool $categoryActive = true;

    // ---------- Plat (création / modification) ----------
    /** null = fermé, 0 = nouveau plat */
    public ?int $editingId = null;
    public array $form = [];
    /** Photos du plat dans l'ordre (la première est la principale). « new » : envoyée pendant cette édition. */
    #[Locked]
    public array $photos = [];
    /** Fichiers en cours d'envoi (plusieurs à la fois). */
    public array $uploads = [];
    /** @var list<array{name:string, required:bool, max:int, options:list<array{name:string, extra:int|string}>}> */
    public array $groups = [];

    #[Computed]
    public function categories()
    {
        return Category::with(['products.optionGroups'])->orderBy('position')->get();
    }

    #[Computed]
    public function editingProduct(): ?Product
    {
        return $this->editingId ? Product::find($this->editingId) : null;
    }

    private function refreshList(): void
    {
        unset($this->categories, $this->editingProduct);
    }

    // =============== Catégories ===============

    public function newCategory(): void
    {
        $this->resetValidation();
        $this->categoryId = 0;
        $this->categoryName = '';
        $this->categoryActive = true;
    }

    public function editCategory(int $id): void
    {
        $this->resetValidation();
        $category = Category::findOrFail($id);
        $this->categoryId = $category->id;
        $this->categoryName = $category->name;
        $this->categoryActive = $category->active;
    }

    public function saveCategory(): void
    {
        $this->validate(['categoryName' => 'required|string|max:60'], [], ['categoryName' => 'nom']);

        if ($this->categoryId) {
            Category::findOrFail($this->categoryId)->update(['name' => trim($this->categoryName), 'active' => $this->categoryActive]);
        } else {
            Category::create([
                'name' => trim($this->categoryName),
                'active' => $this->categoryActive,
                'position' => (int) Category::max('position') + 1,
            ]);
        }
        $this->categoryId = null;
        $this->refreshList();
    }

    public function moveCategory(int $id, int $direction): void
    {
        $ids = $this->categories->pluck('id')->all();
        $index = array_search($id, $ids, true);
        $target = $index + $direction;
        if ($index !== false && isset($ids[$target])) {
            [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];
            foreach ($ids as $i => $categoryId) {
                Category::whereKey($categoryId)->update(['position' => $i + 1]);
            }
            MenuCache::bump(auth()->user()->establishment_id); // mise à jour groupée : pas d'événement de modèle
        }
        $this->refreshList();
    }

    public function toggleCategory(int $id): void
    {
        $category = Category::findOrFail($id);
        $category->update(['active' => ! $category->active]);
        $this->refreshList();
    }

    public function deleteCategory(int $id): void
    {
        $category = Category::withCount('products')->findOrFail($id);
        if ($category->products_count > 0) {
            $this->addError('menu', "Videz la catégorie « {$category->name} » avant de la supprimer (déplacez ou supprimez ses plats).");

            return;
        }
        $category->delete();
        $this->categoryId = null;
        $this->refreshList();
    }

    // =============== Plats : actions rapides ===============

    public function toggleAvailable(int $id): void
    {
        $product = Product::findOrFail($id);
        $product->update(['available' => ! $product->available]);
        $this->refreshList();
    }

    /** Ajuste le stock depuis la liste (valeur vide = stock non suivi). */
    public function setStock(int $id, $value): void
    {
        $product = Product::findOrFail($id);
        $stock = ($value === '' || $value === null) ? null : max(0, min(100000, (int) $value));
        if ($product->stock !== $stock) {
            ActivityLog::record('product.stock_set', $product, ['from' => $product->stock, 'to' => $stock]);
            $product->update(['stock' => $stock]);
        }
        $this->refreshList();
    }

    public function addStock(int $id, int $quantity): void
    {
        $product = Product::findOrFail($id);
        if ($product->tracksStock()) {
            $this->setStock($id, max(0, $product->stock + $quantity));
        }
    }

    public function moveProduct(int $id, int $direction): void
    {
        $product = Product::findOrFail($id);
        $ids = Product::where('category_id', $product->category_id)->orderBy('position')->orderBy('name')->pluck('id')->all();
        $index = array_search($id, $ids, true);
        $target = $index + $direction;
        if ($index !== false && isset($ids[$target])) {
            [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];
            foreach ($ids as $i => $productId) {
                Product::whereKey($productId)->update(['position' => $i + 1]);
            }
            MenuCache::bump(auth()->user()->establishment_id);
        }
        $this->refreshList();
    }

    // =============== Plats : formulaire ===============

    public function newProduct(int $categoryId): void
    {
        $this->resetValidation();
        $this->discardNewPhotos();
        $this->editingId = 0;
        $this->form = [
            'category_id' => $categoryId, 'name' => '', 'description' => '', 'price' => '', 'old_price' => '',
            'available' => true, 'track_stock' => false, 'stock' => '',
        ];
        $this->groups = [];
        unset($this->editingProduct);
    }

    public function editProduct(int $id): void
    {
        $this->resetValidation();
        $product = Product::with('optionGroups.options')->findOrFail($id);
        $this->discardNewPhotos();
        $this->editingId = $product->id;
        $this->photos = collect($product->photos ?? [])->map(fn ($p) => $p + ['new' => false])->all();
        $this->form = $product->only('category_id', 'name', 'description', 'price', 'available') + [
            'old_price' => $product->old_price ?? '',
            'track_stock' => $product->tracksStock(),
            'stock' => $product->stock ?? '',
        ];
        $this->groups = $product->optionGroups->map(fn ($g) => [
            'name' => $g->name,
            'required' => $g->min_choices > 0,
            'max' => $g->max_choices,
            'options' => $g->options->map(fn ($o) => ['name' => $o->name, 'extra' => $o->extra_price])->all(),
        ])->all();
        unset($this->editingProduct);
    }

    public function addGroup(): void
    {
        $this->groups[] = ['name' => '', 'required' => true, 'max' => 1, 'options' => [['name' => '', 'extra' => 0]]];
    }

    public function removeGroup(int $i): void
    {
        unset($this->groups[$i]);
        $this->groups = array_values($this->groups);
    }

    public function addOption(int $i): void
    {
        $this->groups[$i]['options'][] = ['name' => '', 'extra' => 0];
    }

    public function removeOption(int $i, int $j): void
    {
        unset($this->groups[$i]['options'][$j]);
        $this->groups[$i]['options'] = array_values($this->groups[$i]['options']);
    }

    // =============== Plats : photos ===============

    public function updatedUploads(): void
    {
        $this->validate(['uploads.*' => 'image|mimes:jpg,jpeg,png,webp|max:10240'], [], ['uploads.*' => 'photo']);
        $establishmentId = auth()->user()->establishment_id;
        foreach ($this->uploads as $file) {
            if (count($this->photos) >= ProductPhotos::MAX) {
                $this->addError('photos', 'Six photos au maximum par plat.');
                break;
            }
            try {
                $this->photos[] = ProductPhotos::store($file->getRealPath(), $establishmentId) + ['new' => true];
            } catch (\RuntimeException) {
                $this->addError('photos', 'Une des images n’a pas pu être lue.');
            }
        }
        $this->uploads = [];
    }

    public function removePhoto(int $i): void
    {
        if (($this->photos[$i]['new'] ?? false) === true) {
            ProductPhotos::delete([$this->photos[$i]]); // jamais enregistrée : rien ne la référence
        }
        unset($this->photos[$i]);
        $this->photos = array_values($this->photos);
    }

    public function makeMainPhoto(int $i): void
    {
        if (isset($this->photos[$i])) {
            $photo = $this->photos[$i];
            unset($this->photos[$i]);
            $this->photos = [$photo, ...array_values($this->photos)];
        }
    }

    public function cancelProduct(): void
    {
        $this->discardNewPhotos();
        $this->editingId = null;
    }

    /** Supprime les photos envoyées puis abandonnées (fiche fermée sans enregistrer). */
    private function discardNewPhotos(): void
    {
        ProductPhotos::delete(array_filter($this->photos, fn ($p) => $p['new'] ?? false));
        $this->reset('photos', 'uploads');
    }

    /** @return list<array{lg: string, sm: string}> */
    private function photoPaths(): array
    {
        return array_map(fn ($p) => ['lg' => $p['lg'], 'sm' => $p['sm']], $this->photos);
    }

    public function saveProduct(): void
    {
        $this->validate([
            'form.category_id' => 'required|integer',
            'form.name' => 'required|string|max:80',
            'form.description' => 'nullable|string|max:300',
            'form.price' => 'required|integer|min:0|max:10000000',
            'form.old_price' => 'nullable|integer|gt:form.price|max:10000000',
            'form.track_stock' => 'boolean',
            'form.stock' => 'exclude_unless:form.track_stock,true|required|integer|min:0|max:100000',
            'photos' => 'required|array|min:1|max:'.ProductPhotos::MAX,
            'groups.*.name' => 'required|string|max:60',
            'groups.*.max' => 'required|integer|min:0|max:20',
            'groups.*.options' => 'required|array|min:1',
            'groups.*.options.*.name' => 'required|string|max:60',
            'groups.*.options.*.extra' => 'nullable|integer|min:0',
        ], [
            'photos.required' => 'Ajoutez au moins une photo : les clients choisissent avec les yeux.',
            'photos.min' => 'Ajoutez au moins une photo : les clients choisissent avec les yeux.',
            'form.old_price.gt' => 'L’ancien prix doit être plus élevé que le prix actuel.',
        ], [
            'form.name' => 'nom', 'form.price' => 'prix', 'form.old_price' => 'ancien prix', 'form.stock' => 'stock',
            'groups.*.name' => 'nom du choix', 'groups.*.options.*.name' => 'nom de l’option', 'groups.*.options' => 'options',
        ]);

        Category::findOrFail($this->form['category_id']); // appartient à l'établissement

        DB::transaction(function () {
            $data = [
                'category_id' => $this->form['category_id'],
                'name' => trim($this->form['name']),
                'description' => trim((string) $this->form['description']) ?: null,
                'price' => (int) $this->form['price'],
                'old_price' => ($this->form['old_price'] ?? '') === '' ? null : (int) $this->form['old_price'],
                'photos' => $this->photoPaths(),
                'available' => (bool) $this->form['available'],
                'stock' => $this->form['track_stock'] ? (int) $this->form['stock'] : null,
            ];

            $product = $this->editingId ? Product::findOrFail($this->editingId) : null;

            // Photos retirées pendant l'édition : supprimées du disque.
            $kept = collect($data['photos'])->pluck('lg')->all();
            ProductPhotos::delete(collect($product?->photos ?? [])->reject(fn ($p) => in_array($p['lg'] ?? null, $kept, true))->all());

            if ($product) {
                if ($product->price !== $data['price']) {
                    ActivityLog::record('product.price_changed', $product, ['from' => $product->price, 'to' => $data['price']]);
                }
                if ($product->stock !== $data['stock']) {
                    ActivityLog::record('product.stock_set', $product, ['from' => $product->stock, 'to' => $data['stock']]);
                }
                $product->update($data);
            } else {
                $product = Product::create($data + ['position' => (int) Product::where('category_id', $data['category_id'])->max('position') + 1]);
            }

            // Les commandes gardent une copie des options : on peut recréer les groupes sans risque.
            $product->optionGroups()->delete();
            MenuCache::bump($product->establishment_id);
            foreach ($this->groups as $g => $group) {
                $created = $product->optionGroups()->create([
                    'name' => $group['name'],
                    'min_choices' => $group['required'] ? 1 : 0,
                    'max_choices' => (int) $group['max'],
                    'position' => $g,
                ]);
                foreach ($group['options'] as $o => $option) {
                    $created->options()->create(['name' => $option['name'], 'extra_price' => (int) ($option['extra'] ?: 0), 'position' => $o]);
                }
            }
        });

        $this->editingId = null;
        $this->reset('photos', 'uploads');
        $this->refreshList();
    }

    public function deleteProduct(): void
    {
        if ($this->editingId) {
            $product = Product::findOrFail($this->editingId);
            ActivityLog::record('product.deleted', $product, ['name' => $product->name]);
            $this->discardNewPhotos();
            ProductPhotos::delete($product->photos);
            $product->delete();
        }
        $this->editingId = null;
        $this->refreshList();
    }

    public function render()
    {
        return view('livewire.manager.menu-editor');
    }
}
