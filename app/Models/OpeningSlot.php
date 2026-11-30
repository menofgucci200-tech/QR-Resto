<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Model;

/** Créneau d'ouverture appliqué tous les jours (hors jours de repos et exceptions). */
class OpeningSlot extends Model
{
    use BelongsToEstablishment;

    protected $guarded = ['id'];
}
