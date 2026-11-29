<?php

namespace App\Models\Concerns;

use App\Models\Establishment;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToEstablishment
{
    public static function bootBelongsToEstablishment(): void
    {
        static::addGlobalScope('establishment', function (Builder $query) {
            if ($id = app(Tenant::class)->id()) {
                $query->where($query->getModel()->getTable().'.establishment_id', $id);
            }
        });

        static::creating(function ($model) {
            if (! $model->establishment_id && ($id = app(Tenant::class)->id())) {
                $model->establishment_id = $id;
            }
        });
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }
}
