<?php

namespace App\Support;

/** Initiales d'un nom pour les pastilles (« Aïcha (gérante) » → « AG »). */
class Initials
{
    public static function of(string $name): string
    {
        $words = preg_split('/[^\p{L}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];

        return mb_strtoupper(collect($words)->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode(''));
    }
}
