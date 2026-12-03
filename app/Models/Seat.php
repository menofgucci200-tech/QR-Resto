<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEstablishment;
use App\Models\Concerns\RefreshesMenuCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Seat extends Model
{
    use BelongsToEstablishment, RefreshesMenuCache;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (Seat $seat) {
            $seat->token ??= self::newToken();
        });
    }

    public static function newToken(): string
    {
        return Str::lower(Str::random(20));
    }

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function diningTable(): BelongsTo { return $this->belongsTo(DiningTable::class); }

    public function label(): string
    {
        return 'Table '.$this->diningTable->number.' · '.$this->letter;
    }

    public function url(): string
    {
        return route('client.menu', $this->token);
    }
}
