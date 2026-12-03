<?php

namespace App\Models;

use App\Enums\PaymentType;
use App\Models\Concerns\BelongsToEstablishment;
use App\Models\Concerns\RefreshesMenuCache;
use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    use BelongsToEstablishment, RefreshesMenuCache;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => PaymentType::class, 'active' => 'boolean'];
    }

    public function label(): string
    {
        return $this->type->label();
    }
}
