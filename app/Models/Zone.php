<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Zone extends Model
{
    use BelongsToEstablishment;

    protected $guarded = ['id'];

    public function diningTables(): HasMany
    {
        return $this->hasMany(DiningTable::class);
    }
}
