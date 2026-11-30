<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use BelongsToEstablishment;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['available' => 'boolean', 'price' => 'integer', 'stock' => 'integer'];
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

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }
}
