<?php

namespace App\Models\Concerns;

use App\Support\MenuCache;

/** Toute modification de ce modèle rafraîchit le menu client de son établissement. */
trait RefreshesMenuCache
{
    public static function bootRefreshesMenuCache(): void
    {
        foreach (['saved', 'updated', 'deleted'] as $event) {
            static::$event(fn ($model) => MenuCache::bump($model->establishment_id));
        }
    }
}
