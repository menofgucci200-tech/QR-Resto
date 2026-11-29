<?php

namespace App\Support;

use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/** Identifie le navigateur d'un client (sans compte) pendant quelques heures. */
class ClientToken
{
    public const COOKIE = 'qr_client';

    public static function get(): string
    {
        $token = request()->cookie(self::COOKIE);
        if (! is_string($token) || strlen($token) < 20) {
            $token = Str::random(40);
        }
        Cookie::queue(self::COOKIE, $token, 60 * 8);

        return $token;
    }
}
