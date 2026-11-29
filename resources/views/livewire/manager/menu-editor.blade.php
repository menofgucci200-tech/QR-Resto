<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">Menu</h1>
        <form wire:submit="addCategory" class="flex gap-2">
            <input wire:model="newCategory" class="input w-56!" placeholder="Nouvelle catégorie">
            <button class="btn-primary">Ajouter</button>
        </form>
    </div>
    @error('newCategory')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
    @error('category')<p class="text-sm text-red-600">{{ $message }}</p>@enderror

    @forelse ($this->categories as $category)
        <section wire:key="cat-{{ $category->id }}" class="card {{ $category->active ? '' : 'opacity-60' }}">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <input value="{{ $category->name }}" wire:change="renameCategory({{ $category->id }}, $event.target.value)"
                       class="min-w-0 flex-1 rounded-lg border border-transparent px-2 py-1 text-lg font-bold hover:border-gray-200 focus:border-brand-500 focus:outline-none">
                <button wire:click="moveCategory({{ $category->id }}, -1)" class="btn-secondary btn-sm" title="Monter">↑</button>
                <button wire:click="moveCategory({{ $category->id }}, 1)" class="btn-secondary btn-sm" title="Descendre">↓</button>
                <button wire:click="toggleCategory({{ $category->id }})" class="btn-secondary btn-sm">{{ $category->active ? 'Masquer' : 'Afficher' }}</button>
                <button wire:click="deleteCategory({{ $category->id }})" wire:confirm="Supprimer cette catégorie ?" class="btn-secondary btn-sm text-red-600">Supprimer</button>
                <button wire:click="newProduct({{ $category->id }})" class="btn-primary btn-sm">+ Produit</button>
            </div>
            <div class="divide-y divide-gray-100">
                @forelse ($category->products as $product)
                    <div wire:key="prod-{{ $product->id }}" class="flex items-center gap-3 py-2.5">
                        @if ($product->photoUrl())
                            <img src="{{ $product->photoUrl() }}" class="h-12 w-12 rounded-lg object-cover" alt="">
                        @else
                            <div class="h-12 w-12 rounded-lg bg-gray-100"></div>
                        @endif
                        <button wire:click="editProduct({{ $product->id }})" class="min-w-0 flex-1 text-left">
                            <div class="font-medium">{{ $product->name }}</div>
                            <div class="text-sm text-gray-500">@fcfa($product->price)
                                @if ($product->optionGroups->isNotEmpty()) · {{ $product->optionGroups->pluck('name')->implode(', ') }} @endif</div>
                        </button>
                        <button wire:click="toggleAvailable({{ $product->id }})"
                                class="btn-sm btn rounded-full {{ $product->available ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-700' }}">
                            {{ $product->available ? 'Disponible' : 'Épuisé' }}</button>
                    </div>
                @empty
                    <p class="py-3 text-sm text-gray-500">Aucun produit dans cette catégorie.</p>
                @endforelse
            </div>
        </section>
    @empty
        <p class="card text-center text-gray-500">Commencez par créer une catégorie (Plats, Boissons…).</p>
    @endforelse

    @if ($editingId !== null)
        <div class="fixed inset-0 z-40 flex items-end justify-center bg-black/40 sm:items-center" wire:click.self="$set('editingId', null)">
            <form wire:submit="saveProduct" class="max-h-[92vh] w-full max-w-xl space-y-4 overflow-y-auto rounded-t-3xl bg-white p-5 sm:rounded-3xl">
                <h3 class="text-lg font-bold">{{ $editingId ? 'Modifier le produit' : 'Nouveau produit' }}</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="label">Nom</label>
                        <input wire:model="form.name" class="input">
                        @error('form.name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label">Prix (FCFA)</label>
                        <input type="number" min="0" step="50" wire:model="form.price" class="input">
                        @error('form.price')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label">Catégorie</label>
                        <select wire:model="form.category_id" class="input">
                            @foreach ($this->categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label">Description</label>
                        <textarea wire:model="form.description" rows="2" class="input"></textarea>
                    </div>
                    <div>
                        <label class="label">Photo</label>
                        <input type="file" wire:model="photo" accept="image/*" class="text-sm">
                        @error('photo')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <label class="flex items-center gap-2 self-end text-sm"><input type="checkbox" wire:model="form.available" class="accent-brand-600"> Disponible</label>
                </div>

                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <span class="font-semibold">Choix proposés au client</span>
                        <button type="button" wire:click="addGroup" class="btn-secondary btn-sm">+ Ajouter un choix</button>
                    </div>
                    <p class="mb-2 text-xs text-gray-500">Ex. : « Accompagnement » avec Attiéké, Alloco (+500)… </p>
                    @foreach ($groups as $i => $group)
                        <div wire:key="grp-{{ $i }}" class="mb-3 rounded-xl border border-gray-200 p-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <input wire:model="groups.{{ $i }}.name" class="input flex-1" placeholder="Nom du choix (ex. Cuisson)">
                                <label class="flex items-center gap-1 text-sm"><input type="checkbox" wire:model="groups.{{ $i }}.required" class="accent-brand-600"> Obligatoire</label>
                                <label class="flex items-center gap-1 text-sm">Max <input type="number" min="0" wire:model="groups.{{ $i }}.max" class="input w-16! px-2!"></label>
                                <button type="button" wire:click="removeGroup({{ $i }})" class="text-sm text-red-600">Retirer</button>
                            </div>
                            @error("groups.$i.name")<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            <div class="mt-2 space-y-2 pl-3">
                                @foreach ($group['options'] as $j => $option)
                                    <div wire:key="opt-{{ $i }}-{{ $j }}" class="flex items-center gap-2">
                                        <input wire:model="groups.{{ $i }}.options.{{ $j }}.name" class="input flex-1" placeholder="Option">
                                        <input type="number" min="0" step="50" wire:model="groups.{{ $i }}.options.{{ $j }}.extra" class="input w-28!" placeholder="Supplément">
                                        <button type="button" wire:click="removeOption({{ $i }}, {{ $j }})" class="text-gray-400 hover:text-red-600">×</button>
                                    </div>
                                    @error("groups.$i.options.$j.name")<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                                @endforeach
                                <button type="button" wire:click="addOption({{ $i }})" class="text-sm font-medium text-brand-700">+ Option</button>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="flex gap-2">
                    @if ($editingId)
                        <button type="button" wire:click="deleteProduct" wire:confirm="Supprimer ce produit ?" class="btn-secondary text-red-600">Supprimer</button>
                    @endif
                    <button type="button" wire:click="$set('editingId', null)" class="btn-secondary ml-auto">Annuler</button>
                    <button class="btn-primary" wire:loading.attr="disabled">Enregistrer</button>
                </div>
            </form>
        </div>
    @endif
</div>
