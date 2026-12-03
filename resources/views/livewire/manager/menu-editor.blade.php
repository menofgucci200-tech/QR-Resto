<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold">Menu</h1>
            <p class="text-sm text-gray-500">Catégories et plats, photos, stock et disponibilité.</p>
        </div>
        <button wire:click="newCategory" class="btn-primary">+ Nouvelle catégorie</button>
    </div>
    @error('menu')<div class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror

    @forelse ($this->categories as $category)
        <section wire:key="cat-{{ $category->id }}" class="card p-0! overflow-hidden">
            <div class="flex flex-wrap items-center gap-2 border-b border-gray-100 px-4 py-3 {{ $category->active ? '' : 'bg-gray-50' }}">
                <div class="w-full min-w-0 md:w-auto md:flex-1">
                    <span class="text-lg font-bold {{ $category->active ? '' : 'text-gray-400' }}">{{ $category->name }}</span>
                    <span class="ml-1 text-sm text-gray-400">{{ $category->products->count() }} plat(s)</span>
                </div>
                <button wire:click="toggleCategory({{ $category->id }})"
                        class="btn btn-sm rounded-full {{ $category->active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-700' }}">
                    {{ $category->active ? 'Disponible' : 'Indisponible' }}</button>
                <button wire:click="moveCategory({{ $category->id }}, -1)" class="btn-secondary btn-sm" title="Monter">↑</button>
                <button wire:click="moveCategory({{ $category->id }}, 1)" class="btn-secondary btn-sm" title="Descendre">↓</button>
                <button wire:click="editCategory({{ $category->id }})" class="btn-secondary btn-sm">Modifier</button>
                <button wire:click="deleteCategory({{ $category->id }})" wire:confirm="Supprimer la catégorie « {{ $category->name }} » ?" class="btn-secondary btn-sm text-red-600">Supprimer</button>
                <button wire:click="newProduct({{ $category->id }})" class="btn-primary btn-sm">+ Plat</button>
            </div>
            @unless ($category->active)
                <p class="bg-gray-50 px-4 pb-2 text-xs text-gray-500">Catégorie indisponible : les clients la voient grisée et ne peuvent pas commander ses plats.</p>
            @endunless

            <div class="divide-y divide-gray-100">
                @forelse ($category->products as $product)
                    @php $soldOut = $product->tracksStock() && $product->stock === 0; @endphp
                    <div wire:key="prod-{{ $product->id }}" class="flex flex-wrap items-center gap-3 px-4 py-3 transition-colors hover:bg-gray-50 sm:flex-nowrap">
                        <button wire:click="editProduct({{ $product->id }})" class="group flex min-w-0 flex-1 basis-full items-center gap-3 text-left sm:basis-auto">
                            @if ($product->photoUrl())
                                <img src="{{ $product->photoUrl() }}" class="h-14 w-14 shrink-0 rounded-xl object-cover transition duration-300 group-hover:scale-105" alt="">
                            @else
                                <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-xs text-gray-400">Photo</div>
                            @endif
                            <div class="min-w-0">
                                <div class="truncate font-medium {{ $product->available ? '' : 'text-gray-400 line-through' }}">{{ $product->name }}</div>
                                <div class="truncate text-sm text-gray-500">@fcfa($product->price)
                                    @if ($product->discountPercent())<span class="ml-1 rounded bg-red-100 px-1 text-xs font-semibold text-red-700">−{{ $product->discountPercent() }} %</span>@endif
                                    @if (count($product->photos ?? []) > 1)<span class="ml-1 text-xs text-gray-400">· {{ count($product->photos) }} photos</span>@endif
                                    @if ($product->optionGroups->isNotEmpty()) · {{ $product->optionGroups->pluck('name')->implode(', ') }} @endif</div>
                            </div>
                        </button>

                        {{-- Stock --}}
                        <div class="flex items-center gap-1">
                            @if ($product->tracksStock())
                                <button wire:click="addStock({{ $product->id }}, -1)" class="h-8 w-8 rounded-lg border border-gray-300 text-gray-600 transition hover:border-brand-500 hover:bg-brand-50 active:scale-90" title="Retirer 1">−</button>
                                <input type="number" min="0" value="{{ $product->stock }}" wire:change="setStock({{ $product->id }}, $event.target.value)"
                                       class="h-8 w-16 rounded-lg border px-2 text-center text-sm font-semibold {{ $soldOut ? 'border-red-300 bg-red-50 text-red-700' : ($product->lowStock() ? 'border-amber-300 bg-amber-50 text-amber-800' : 'border-gray-300') }}"
                                       title="Stock restant">
                                <button wire:click="addStock({{ $product->id }}, 1)" class="h-8 w-8 rounded-lg border border-gray-300 text-gray-600 transition hover:border-brand-500 hover:bg-brand-50 active:scale-90" title="Ajouter 1">+</button>
                            @else
                                <span class="text-xs text-gray-400" title="Stock non suivi : définissez-le dans la fiche du plat">Stock illimité</span>
                            @endif
                        </div>

                        <button wire:click="toggleAvailable({{ $product->id }})"
                                class="btn btn-sm w-28 rounded-full {{ ! $product->available ? 'bg-red-100 text-red-700' : ($soldOut ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800') }}">
                            {{ ! $product->available ? 'Indisponible' : ($soldOut ? 'Rupture' : 'Disponible') }}</button>

                        <div class="flex gap-1">
                            <button wire:click="moveProduct({{ $product->id }}, -1)" class="rounded px-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700" title="Monter">↑</button>
                            <button wire:click="moveProduct({{ $product->id }}, 1)" class="rounded px-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700" title="Descendre">↓</button>
                        </div>
                    </div>
                @empty
                    <p class="px-4 py-4 text-sm text-gray-500">Aucun plat. <button wire:click="newProduct({{ $category->id }})" class="font-medium text-brand-700">Ajouter le premier</button></p>
                @endforelse
            </div>
        </section>
    @empty
        <div class="card text-center text-gray-500">
            <p>Commencez par créer une catégorie (Plats, Boissons…).</p>
            <button wire:click="newCategory" class="btn-primary mt-3">+ Nouvelle catégorie</button>
        </div>
    @endforelse

    {{-- Fenêtre catégorie --}}
    @if ($categoryId !== null)
        <div class="animate-fade-in fixed inset-0 z-40 flex items-end justify-center bg-black/40 sm:items-center" wire:click.self="$set('categoryId', null)">
            <form wire:submit="saveCategory" class="animate-sheet-up w-full max-w-md space-y-4 rounded-t-3xl bg-white p-5 sm:rounded-3xl">
                <h3 class="text-lg font-bold">{{ $categoryId ? 'Modifier la catégorie' : 'Nouvelle catégorie' }}</h3>
                <div>
                    <label class="label">Nom</label>
                    <input wire:model="categoryName" class="input" placeholder="Plats, Grillades, Boissons…" autofocus>
                    @error('categoryName')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="categoryActive" class="h-4 w-4 accent-brand-600"> Disponible pour les clients</label>
                <div class="flex gap-2">
                    @if ($categoryId)
                        <button type="button" wire:click="deleteCategory({{ $categoryId }})" wire:confirm="Supprimer cette catégorie ?" class="btn-secondary text-red-600">Supprimer</button>
                    @endif
                    <button type="button" wire:click="$set('categoryId', null)" class="btn-secondary ml-auto">Annuler</button>
                    <button class="btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Fenêtre plat --}}
    @if ($editingId !== null)
        <div class="animate-fade-in fixed inset-0 z-40 flex items-end justify-center bg-black/40 sm:items-center" wire:click.self="cancelProduct">
            <form wire:submit="saveProduct" class="animate-sheet-up max-h-[92vh] w-full max-w-xl space-y-4 overflow-y-auto rounded-t-3xl bg-white p-5 sm:rounded-3xl">
                <h3 class="text-lg font-bold">{{ $editingId ? 'Modifier le plat' : 'Nouveau plat' }}</h3>

                {{-- Photos --}}
                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <span class="font-semibold">Photos <span class="text-xs font-normal text-gray-500">(1 minimum, {{ \App\Support\ProductPhotos::MAX }} maximum)</span></span>
                        @if (count($photos) < \App\Support\ProductPhotos::MAX)
                            <label class="btn-secondary btn-sm cursor-pointer">
                                + Ajouter des photos
                                <input type="file" wire:model="uploads" multiple accept="image/jpeg,image/png,image/webp" class="hidden">
                            </label>
                        @endif
                    </div>
                    <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                        @foreach ($photos as $i => $p)
                            <div wire:key="ph-{{ md5($p['lg']) }}" class="animate-pop-in group relative aspect-square overflow-hidden rounded-2xl bg-gray-100">
                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($p['sm']) }}" class="h-full w-full object-cover transition duration-300 group-hover:scale-105" alt="">
                                @if ($i === 0)
                                    <span class="absolute left-1.5 top-1.5 rounded-full bg-brand-600 px-2 py-0.5 text-[10px] font-semibold text-white shadow">Principale</span>
                                @else
                                    <button type="button" wire:click="makeMainPhoto({{ $i }})" class="absolute left-1.5 top-1.5 rounded-full bg-white/90 px-2 py-0.5 text-[10px] font-semibold text-gray-700 shadow transition hover:bg-white" title="Mettre en photo principale">☆ 1re</button>
                                @endif
                                <button type="button" wire:click="removePhoto({{ $i }})" class="absolute right-1.5 top-1.5 flex h-6 w-6 items-center justify-center rounded-full bg-black/60 text-sm text-white transition hover:bg-red-600" aria-label="Retirer">×</button>
                            </div>
                        @endforeach
                        <div wire:loading.flex wire:target="uploads" class="aspect-square items-center justify-center rounded-2xl border-2 border-dashed border-brand-200 bg-brand-50 text-xs text-brand-700">
                            <span class="animate-pulse">Envoi…</span>
                        </div>
                        @if (! $photos)
                            <label wire:loading.remove wire:target="uploads" class="col-span-3 flex cursor-pointer flex-col items-center justify-center gap-1 rounded-2xl border-2 border-dashed border-gray-300 py-6 text-sm text-gray-500 transition hover:border-brand-400 hover:bg-brand-50 sm:col-span-4">
                                <span class="text-2xl">📷</span>
                                Ajoutez une ou plusieurs photos du plat
                                <input type="file" wire:model="uploads" multiple accept="image/jpeg,image/png,image/webp" class="hidden">
                            </label>
                        @endif
                    </div>
                    <p class="mt-1 text-xs text-gray-400">JPG, PNG ou WebP, 10 Mo max par photo. Elles sont redimensionnées automatiquement.</p>
                    @error('photos')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    @error('uploads.*')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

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
                        <label class="label">Ancien prix <span class="font-normal text-gray-400">(promo, facultatif)</span></label>
                        <input type="number" min="0" step="50" wire:model="form.old_price" class="input" placeholder="Affiché barré">
                        @error('form.old_price')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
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
                </div>

                <div class="grid gap-3 rounded-xl bg-gray-50 p-3 sm:grid-cols-2">
                    <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" wire:model="form.available" class="h-4 w-4 accent-brand-600"> Disponible</label>
                    <div>
                        <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" wire:model.live="form.track_stock" class="h-4 w-4 accent-brand-600"> Gérer le stock</label>
                        @if ($form['track_stock'] ?? false)
                            <div class="mt-2 flex items-center gap-2">
                                <input type="number" min="0" wire:model="form.stock" class="input w-28!" placeholder="Quantité">
                                <span class="text-xs text-gray-500">portions restantes</span>
                            </div>
                            @error('form.stock')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        @endif
                    </div>
                    <p class="text-xs text-gray-500 sm:col-span-2">Avec le stock, chaque commande retire les portions ; une annulation ou une expiration les remet. À 0, le plat passe en rupture automatiquement.</p>
                </div>

                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <span class="font-semibold">Choix proposés au client</span>
                        <button type="button" wire:click="addGroup" class="btn-secondary btn-sm">+ Ajouter un choix</button>
                    </div>
                    <p class="mb-2 text-xs text-gray-500">Ex. : « Accompagnement » avec Attiéké, Alloco (+500)…</p>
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
                        <button type="button" wire:click="deleteProduct" wire:confirm="Supprimer ce plat ?" class="btn-secondary text-red-600">Supprimer</button>
                    @endif
                    <button type="button" wire:click="cancelProduct" class="btn-secondary ml-auto">Annuler</button>
                    <button class="btn-primary" wire:loading.attr="disabled" wire:target="saveProduct, uploads">Enregistrer</button>
                </div>
            </form>
        </div>
    @endif
</div>
