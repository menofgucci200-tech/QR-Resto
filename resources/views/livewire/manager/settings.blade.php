<form wire:submit="save" class="max-w-4xl space-y-4">
    <h1 class="text-xl font-bold">Réglages</h1>

    <div class="card space-y-3">
        <label class="flex items-center justify-between gap-3">
            <span><span class="block font-semibold">Commandes ouvertes</span><span class="text-sm text-gray-500">Interrupteur général : décochez pour fermer les commandes tout de suite, quels que soient les horaires (le menu reste visible). Les horaires se règlent dans <a href="{{ route('manager.hours') }}" class="font-medium text-brand-700">Horaires</a>.</span></span>
            <input type="checkbox" wire:model="orders_open" class="h-5 w-5 accent-brand-600">
        </label>
    </div>

    {{-- Identité visuelle --}}
    <div class="card space-y-5">
        <div>
            <h2 class="font-bold">Identité visuelle</h2>
            <p class="text-sm text-gray-500">Votre logo, votre couleur et votre photo apparaissent sur le menu des clients, la page de connexion de l’équipe, les écrans du personnel et les étiquettes QR.</p>
        </div>

        <div class="grid gap-5 md:grid-cols-2">
            <div class="space-y-4">
                {{-- Logo --}}
                <div>
                    <span class="label">Logo</span>
                    <div class="flex items-center gap-3">
                        <div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-gray-200 bg-gray-50">
                            @if ($logoPreview)<img src="{{ $logoPreview }}" alt="Logo" class="h-full w-full object-contain">@else<span class="text-xs text-gray-400">Aucun</span>@endif
                        </div>
                        <div class="flex flex-wrap gap-2 text-sm">
                            <label class="btn-secondary btn-sm">{{ $logoPreview ? 'Changer' : 'Ajouter un logo' }}
                                <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="sr-only"></label>
                            @if ($logoPreview)<button type="button" wire:click="$set('removeLogo', true)" class="link text-red-600">Retirer</button>@endif
                        </div>
                    </div>
                    <div wire:loading wire:target="logo" class="mt-1 text-xs text-gray-500">Envoi…</div>
                    @error('logo')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    <p class="mt-1 text-xs text-gray-500">Carré de préférence, fond transparent (PNG), 2 Mo max.</p>
                </div>

                {{-- Couleur --}}
                <div>
                    <span class="label">Couleur principale</span>
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach ($presets as $hex => $label)
                            <button type="button" wire:click="pickColor('{{ $hex }}')" title="{{ $label }}" aria-label="{{ $label }}"
                                class="h-8 w-8 rounded-full ring-offset-2 transition hover:scale-110 {{ strtolower($brand_color) === $hex ? 'ring-2 ring-gray-900' : '' }}"
                                style="background: {{ $hex }}"></button>
                        @endforeach
                        <label class="flex items-center gap-2 rounded-full border border-gray-200 py-1 pr-3 pl-1 text-sm transition hover:bg-gray-50" title="Couleur personnalisée">
                            <input type="color" wire:model.live.debounce.250ms="brand_color" class="h-6 w-6 cursor-pointer rounded-full border-0 bg-transparent p-0">
                            <span class="font-mono text-xs uppercase text-gray-600">{{ $brand_color }}</span>
                        </label>
                    </div>
                    @error('brand_color')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    <p class="mt-1 text-xs text-gray-500">Une couleur trop claire est assombrie sur les boutons pour que le texte reste lisible.</p>
                </div>

                {{-- Slogan --}}
                <div>
                    <label class="label" for="tagline">Slogan ou phrase d’accueil <span class="font-normal text-gray-400">(facultatif)</span></label>
                    <input id="tagline" wire:model.live.debounce.400ms="tagline" maxlength="120" class="input" placeholder="Ex. Le meilleur garba de Cocody">
                    @error('tagline')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                {{-- Couverture --}}
                <div>
                    <span class="label">Photo de couverture <span class="font-normal text-gray-400">(facultatif)</span></span>
                    <div class="flex flex-wrap gap-2 text-sm">
                        <label class="btn-secondary btn-sm">{{ $coverPreview ? 'Changer la photo' : 'Ajouter une photo' }}
                            <input type="file" wire:model="cover" accept="image/png,image/jpeg,image/webp" class="sr-only"></label>
                        @if ($coverPreview)<button type="button" wire:click="$set('removeCover', true)" class="link text-red-600">Retirer</button>@endif
                    </div>
                    <div wire:loading wire:target="cover" class="mt-1 text-xs text-gray-500">Envoi…</div>
                    @error('cover')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    <p class="mt-1 text-xs text-gray-500">Votre salle, un plat phare… Affichée en haut du menu et sur la page de connexion. 4 Mo max.</p>
                </div>
            </div>

            {{-- Aperçu --}}
            <div>
                <span class="label">Aperçu du menu client</span>
                <div style="{{ $previewVars }}" class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm transition-all">
                    <div class="relative bg-brand-600 px-4 pt-5 pb-4 text-white">
                        @if ($coverPreview)
                            <img src="{{ $coverPreview }}" alt="" class="absolute inset-0 h-full w-full object-cover">
                            <div class="absolute inset-0 bg-linear-to-t from-brand-700/95 via-brand-700/70 to-brand-700/30"></div>
                        @endif
                        <div class="relative flex items-center gap-3">
                            <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white text-sm font-bold text-brand-700 shadow">
                                @if ($logoPreview)<img src="{{ $logoPreview }}" alt="" class="h-full w-full object-contain p-0.5">@else{{ $establishment->initials() }}@endif
                            </div>
                            <div class="min-w-0">
                                <div class="truncate font-bold">{{ $name ?: 'Votre établissement' }}</div>
                                <div class="truncate text-xs text-white/85">{{ $tagline ?: ($address ?: 'Votre slogan ici') }}</div>
                            </div>
                        </div>
                    </div>
                    <div class="space-y-2 p-4">
                        <div class="flex gap-2"><span class="rounded-full bg-brand-50 px-3 py-1 text-xs font-medium text-brand-700">Plats</span><span class="rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-600">Boissons</span></div>
                        <div class="flex items-center justify-between py-1">
                            <div><div class="text-sm font-semibold">Poulet braisé</div><div class="text-xs font-semibold text-brand-700">4 000 FCFA</div></div>
                            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand-50 font-bold text-brand-700">+</span>
                        </div>
                        <div class="rounded-xl bg-brand-600 py-2.5 text-center text-sm font-semibold text-white">Voir mon panier</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Lien de connexion de l'équipe --}}
        <div class="rounded-xl bg-gray-50 p-3" x-data="{ copied: false }">
            <div class="text-sm font-semibold">Page de connexion de votre équipe</div>
            <p class="text-xs text-gray-500">À vos couleurs. Ouvrez-la une fois sur le téléphone de chaque serveur : il y reviendra automatiquement.</p>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <a href="{{ $establishment->loginUrl() }}" target="_blank" class="link min-w-0 truncate font-mono text-sm text-brand-700">{{ $establishment->loginUrl() }}</a>
                <button type="button" class="btn-secondary btn-sm"
                    @click="navigator.clipboard.writeText(@js($establishment->loginUrl())); copied = true; setTimeout(() => copied = false, 1500)">
                    <span x-show="!copied">Copier le lien</span><span x-show="copied" x-cloak>✓ Copié</span>
                </button>
            </div>
        </div>
    </div>

    <div class="card space-y-3">
        <h2 class="font-bold">Établissement</h2>
        <div><label class="label">Nom</label><input wire:model.live.debounce.400ms="name" class="input">@error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
        <div><label class="label">Adresse</label><input wire:model="address" class="input"></div>
        <div><label class="label">Téléphone</label><input wire:model="phone" class="input"></div>
    </div>

    <div class="card space-y-3">
        <h2 class="font-bold">Organisation du service</h2>
        <div class="space-y-2">
            @foreach ($modes as $mode)
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 {{ $assignment_mode === $mode->value ? 'border-brand-500 bg-brand-50' : 'border-gray-200' }}">
                    <input type="radio" wire:model.live="assignment_mode" value="{{ $mode->value }}" class="mt-1 accent-brand-600">
                    <span>
                        <span class="block font-medium">{{ $mode->label() }}</span>
                        <span class="text-sm text-gray-600">{{ $mode->value === 'table'
                            ? 'Chaque serveur a ses tables pour le service. Il reçoit seul les commandes de ses tables.'
                            : 'Toutes les commandes sont proposées aux serveurs présents. Le premier qui appuie sur « Je m’en occupe » la prend.' }}</span>
                    </span>
                </label>
            @endforeach
        </div>
        <div>
            <label class="label">Une commande non payée expire au bout de (minutes)</label>
            <input type="number" min="5" max="60" wire:model="expiration_minutes" class="input w-32!">
            @error('expiration_minutes')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
    </div>
    <div class="sticky bottom-0 -mx-4 border-t border-gray-200 bg-gray-100/90 px-4 py-3 backdrop-blur">
        <button class="btn-primary" wire:loading.attr="disabled" wire:target="save,logo,cover">Enregistrer les réglages</button>
    </div>
</form>
