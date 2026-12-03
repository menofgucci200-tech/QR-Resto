<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEstablishment;
use App\Models\Concerns\RefreshesMenuCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use BelongsToEstablishment, RefreshesMenuCache;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['available' => 'boolean', 'price' => 'integer', 'old_price' => 'integer', 'stock' => 'integer', 'photos' => 'array'];
    }

    public function category(): BelongsTo { return $this->belongsTo(Category::class); }

    public function optionGroups(): HasMany
    {
        return $this->hasMany(OptionGroup::class)->orderBy('position');
    }

    public function tracksStock(): bool
    {
        return $this->stock !== null;
    }

    public function inStock(): bool
    {
        return $this->stock === null || $this->stock > 0;
    }

    /** Commandable : disponible, en stock et dans une catégorie disponible. */
    public function isOrderable(): bool
    {
        return $this->available && $this->inStock() && ($this->category?->active ?? true);
    }

    /** Stock faible à signaler au client (« Plus que 3 »). */
    public function lowStock(): ?int
    {
        return $this->stock !== null && $this->stock > 0 && $this->stock <= 5 ? $this->stock : null;
    }

    /** Première photo : « sm » pour la carte, « lg » pour la galerie. */
    public function photoUrl(string $size = 'sm'): ?string
    {
        return $this->photoUrls()[0][$size] ?? null;
    }

    /** @return list<array{lg: string, sm: string}> */
    public function photoUrls(): array
    {
        $disk = Storage::disk('public');

        return collect($this->photos ?? [])->map(fn ($p) => [
            'lg' => $disk->url($p['lg'] ?? $p['sm']),
            'sm' => $disk->url($p['sm'] ?? $p['lg']),
        ])->values()->all();
    }

    /** Promotion : réduction en % quand un ancien prix plus élevé est indiqué. */
    public function discountPercent(): ?int
    {
        return $this->old_price && $this->old_price > $this->price
            ? (int) round(100 * ($this->old_price - $this->price) / $this->old_price)
            : null;
    }
}
