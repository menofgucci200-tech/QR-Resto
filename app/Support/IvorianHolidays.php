<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Jours fériés de Côte d'Ivoire dont la date se calcule.
 * Les fêtes musulmanes (Korité, Tabaski, Maouloud, lendemain de la Nuit du Destin)
 * dépendent de l'observation de la lune : le gérant les ajoute quand elles sont annoncées.
 */
class IvorianHolidays
{
    /** @return list<array{date: Carbon, label: string}> triés par date */
    public static function forYear(int $year): array
    {
        $easter = self::easter($year);

        $list = [
            [Carbon::create($year, 1, 1), 'Jour de l’an'],
            [$easter->copy()->addDay(), 'Lundi de Pâques'],
            [Carbon::create($year, 5, 1), 'Fête du Travail'],
            [$easter->copy()->addDays(39), 'Ascension'],
            [$easter->copy()->addDays(50), 'Lundi de Pentecôte'],
            [Carbon::create($year, 8, 7), 'Fête de l’Indépendance'],
            [Carbon::create($year, 8, 15), 'Assomption'],
            [Carbon::create($year, 11, 1), 'Toussaint'],
            [Carbon::create($year, 11, 15), 'Journée nationale de la Paix'],
            [Carbon::create($year, 12, 25), 'Noël'],
        ];

        usort($list, fn ($a, $b) => $a[0] <=> $b[0]);

        return array_map(fn ($h) => ['date' => $h[0]->startOfDay(), 'label' => $h[1]], $list);
    }

    /** Jours fériés des 12 prochains mois à partir d'aujourd'hui. */
    public static function upcoming(?Carbon $from = null): array
    {
        $from = ($from ?? now())->copy()->startOfDay();
        $all = array_merge(self::forYear($from->year), self::forYear($from->year + 1));

        return array_values(array_filter($all, fn ($h) => $h['date']->greaterThanOrEqualTo($from)
            && $h['date']->lessThan($from->copy()->addYear())));
    }

    /** Dimanche de Pâques (algorithme grégorien anonyme), sans dépendre de l'extension calendar. */
    public static function easter(int $year): Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($year, $month, $day)->startOfDay();
    }
}
