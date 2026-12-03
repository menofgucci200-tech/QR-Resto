<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEstablishment;
use App\Models\Concerns\RefreshesMenuCache;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Fermeture (jour férié, congés…) ou ouverture avec horaires spéciaux, pour une date précise. */
class ScheduleException extends Model
{
    use BelongsToEstablishment, RefreshesMenuCache;

    public const CLOSED = 'closed';
    public const OPEN = 'open';

    protected $guarded = ['id'];

    /** Toujours stockée en AAAA-MM-JJ (comparaisons et unicité fiables quel que soit le SGBD). */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->startOfDay() : null,
            set: fn ($value) => $value ? Carbon::parse($value)->toDateString() : null,
        );
    }

    public function isClosed(): bool
    {
        return $this->type === self::CLOSED;
    }
}
