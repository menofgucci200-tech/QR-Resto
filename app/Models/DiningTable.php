<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEstablishment;
use App\Models\Concerns\RefreshesMenuCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiningTable extends Model
{
    use BelongsToEstablishment, RefreshesMenuCache;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function zone(): BelongsTo { return $this->belongsTo(Zone::class); }
    public function seats(): HasMany { return $this->hasMany(Seat::class)->orderBy('letter'); }
}
