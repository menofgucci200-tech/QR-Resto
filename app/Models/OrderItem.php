<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['options' => 'array', 'unit_price' => 'integer', 'quantity' => 'integer'];
    }

    public function order(): BelongsTo { return $this->belongsTo(Order::class); }

    public function lineTotal(): int
    {
        return $this->unit_price * $this->quantity;
    }

    public function optionsLabel(): string
    {
        return collect($this->options ?? [])->pluck('name')->implode(', ');
    }
}
