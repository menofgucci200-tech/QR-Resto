<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEstablishment;
use App\Models\Concerns\RefreshesMenuCache;
use Illuminate\Database\Eloquent\Model;

/** Créneau d'ouverture d'un jour de la semaine (1 = lundi … 7 = dimanche), répété chaque semaine. */
class OpeningSlot extends Model
{
    use BelongsToEstablishment, RefreshesMenuCache;

    protected $guarded = ['id'];
}
