<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEstablishment;
use App\Models\Concerns\RefreshesMenuCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OptionGroup extends Model
{
    use BelongsToEstablishment, RefreshesMenuCache;

    protected $guarded = ['id'];

    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function options(): HasMany { return $this->hasMany(Option::class)->orderBy('position'); }

    public function isRequired(): bool
    {
        return $this->min_choices > 0;
    }
}
