<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEstablishment;
use App\Models\Concerns\RefreshesMenuCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Option extends Model
{
    use BelongsToEstablishment, RefreshesMenuCache;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['extra_price' => 'integer'];
    }

    public function group(): BelongsTo { return $this->belongsTo(OptionGroup::class, 'option_group_id'); }
}
