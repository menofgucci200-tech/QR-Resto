<?php

namespace App\Enums;

enum AssignmentMode: string
{
    case Table = 'table';
    case Order = 'order';

    public function label(): string
    {
        return match ($this) {
            self::Table => 'Par table',
            self::Order => 'Par commande',
        };
    }
}
