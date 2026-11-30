<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Model;

class OpeningHour extends Model
{
    use BelongsToEstablishment;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day' => 'integer'];
    }

    /** Le créneau se termine le lendemain (ex. 18:00 → 02:00). 00:00 → 00:00 = ouvert 24 h. */
    public function overnight(): bool
    {
        return $this->closes_at <= $this->opens_at;
    }
}
