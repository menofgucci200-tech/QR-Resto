<?php

namespace App\Livewire\Manager;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts::staff')]
#[Title('Menu · QR Resto')]
class MenuEditor extends Component
{
    use WithFileUploads;

    public string $newCategory = '';

    /** null = fermé, 0 = nouveau produit */
    public ?int $editingId = null;
    public array $form = [];
    public $photo = null;
    /** @var list<array{name:string, required:bool, max:int, options:list<array{name:string, extra:int|string}>}> */
    public array $groups = [];

    #[Computed]
    public function categories()
    {
        return Category::with(['products.optionGroups'])->orderBy('position')->get();
    }

    public function addCategory(): void
    {
        $this->validate(['newCategory' => 'required|string|max:60'], [], ['newCategory' => 'nom']);
        Category::create(['name' => $this->newCategory, 'position' => (int) Category::max('position') + 1]);
        $this->newCategory = '';
        unset($this->categories);
    }

    public function renameCategory(int $id, string $name): void
    {
        if (trim($name) !== '') {
            Category::findOrFail($id)->update(['name' => mb_substr(trim($name), 0, 60)]);
        }
        unset($this->categories);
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
        }
        unset($this->categories);
    }

    public function toggleCategory(int $id): void
    {
        $category = Category::findOrFail($id);
        $category->update(['active' => ! $category->active]);
        unset($this->categories);
    }

    public function deleteCategory(int $id): void
    {
        $category = Category::withCount('products')->findOrFail($id);
        if ($category->products_count > 0) {
            $this->addError('category', 'Videz la catégorie avant de la supprimer.');

            return;
        }
        $category->delete();
        unset($this->categories);
    }

    public function toggleAvailable(int $id): void
    {
        $product = Product::findOrFail($id);
        $product->update(['available' => ! $product->available]);
        unset($this->categories);
    }

    public function newProduct(int $categoryId): void
    {
        $this->resetValidation();
        $this->editingId = 0;
        $this->photo = null;
        $this->form = ['category_id' => $categoryId, 'name' => '', 'description' => '', 'price' => '', 'available' => true];
        $this->groups = [];
    }

    public function editProduct(int $id): void
    {
        $this->resetValidation();
        $product = Product::with('optionGroups.options')->findOrFail($id);
        $this->editingId = $product->id;
        $this->photo = null;
        $this->form = $product->only('category_id', 'name', 'description', 'price', 'available');
        $this->groups = $product->optionGroups->map(fn ($g) => [
            'name' => $g->name,
            'required' => $g->min_choices > 0,
            'max' => $g->max_choices,
            'options' => $g->options->map(fn ($o) => ['name' => $o->name, 'extra' => $o->extra_price])->all(),
        ])->all();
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

    public function saveProduct(): void
    {
        $this->validate([
            'form.category_id' => 'required|integer',
            'form.name' => 'required|string|max:80',
            'form.description' => 'nullable|string|max:300',
            'form.price' => 'required|integer|min:0|max:10000000',
            'photo' => 'nullable|image|max:3072',
            'groups.*.name' => 'required|string|max:60',
            'groups.*.max' => 'required|integer|min:0|max:20',
            'groups.*.options' => 'required|array|min:1',
            'groups.*.options.*.name' => 'required|string|max:60',
            'groups.*.options.*.extra' => 'nullable|integer|min:0',
        ], [], [
            'form.name' => 'nom', 'form.price' => 'prix', 'groups.*.name' => 'nom du choix',
            'groups.*.options.*.name' => 'nom de l’option', 'groups.*.options' => 'options',
        ]);

        Category::findOrFail($this->form['category_id']); // appartient à l'établissement

        DB::transaction(function () {
            $data = [
                'category_id' => $this->form['category_id'],
                'name' => $this->form['name'],
                'description' => $this->form['description'] ?: null,
                'price' => (int) $this->form['price'],
                'available' => (bool) $this->form['available'],
            ];
            if ($this->photo) {
                $data['photo_path'] = $this->photo->store('products', 'public');
            }

            if ($this->editingId) {
                $product = Product::findOrFail($this->editingId);
                if ($product->price !== $data['price']) {
                    ActivityLog::record('product.price_changed', $product, ['from' => $product->price, 'to' => $data['price']]);
                }
                $product->update($data);
            } else {
                $product = Product::create($data + ['position' => (int) Product::where('category_id', $data['category_id'])->max('position') + 1]);
            }

            // Les commandes gardent une copie des options : on peut recréer les groupes sans risque.
            $product->optionGroups()->delete();
            foreach ($this->groups as $g => $group) {
                $max = (int) $group['max'];
                $created = $product->optionGroups()->create([
                    'name' => $group['name'],
                    'min_choices' => $group['required'] ? 1 : 0,
                    'max_choices' => $max,
                    'position' => $g,
                ]);
                foreach ($group['options'] as $o => $option) {
                    $created->options()->create(['name' => $option['name'], 'extra_price' => (int) ($option['extra'] ?: 0), 'position' => $o]);
                }
            }
        });

        $this->editingId = null;
        unset($this->categories);
    }

    public function deleteProduct(): void
    {
        if ($this->editingId) {
            $product = Product::findOrFail($this->editingId);
            ActivityLog::record('product.deleted', $product, ['name' => $product->name]);
            $product->delete();
        }
        $this->editingId = null;
        unset($this->categories);
    }

    public function render()
    {
        return view('livewire.manager.menu-editor');
    }
}
