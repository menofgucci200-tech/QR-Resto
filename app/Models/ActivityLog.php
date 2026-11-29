<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public static function record(string $action, ?Model $subject = null, array $data = []): self
    {
        $user = auth()->user();

        return self::create([
            'establishment_id' => $subject?->establishment_id ?? $user?->establishment_id,
            'user_id' => $user?->id,
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'data' => $data ?: null,
        ]);
    }
}
