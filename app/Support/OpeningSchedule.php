<?php

namespace App\Support;

use App\Models\ScheduleException;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Calcule si un établissement est ouvert à un instant donné.
 *
 * Ordre de priorité pour une date :
 *   1. exception datée (fermé, ou horaires spéciaux) ;
 *   2. horaires du jour de la semaine (aucun créneau ce jour-là = fermé) ;
 *   3. aucun horaire défini du tout = ouvert 24 h/24.
 * Un créneau qui ferme plus tôt qu'il n'ouvre se termine après minuit.
 */
class OpeningSchedule
{
    public const DAYS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];
    public const MONTHS = [1 => 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

    /** @var array<string, ScheduleException> */
    private array $exceptions;

    /**
     * @param  array<int, list<array{0:string, 1:string}>>  $week  créneaux par jour (1 = lundi … 7 = dimanche)
     * @param  Collection<int, ScheduleException>  $exceptions
     */
    public function __construct(private array $week, Collection $exceptions)
    {
        $this->week = array_filter($week);
        $this->exceptions = $exceptions->keyBy(fn ($e) => $e->date->toDateString())->all();
    }

    /** Des horaires ou des exceptions limitent les commandes. */
    public function isRestricted(): bool
    {
        return $this->week !== [] || $this->exceptions !== [];
    }

    /** Créneaux effectifs d'une date. */
    public function slotsFor(CarbonInterface $date): array
    {
        if ($exception = $this->exceptionFor($date)) {
            return $exception->isClosed() ? [] : [[$exception->opens_at, $exception->closes_at]];
        }
        if ($this->week === []) {
            return [['00:00', '00:00']];
        }

        return $this->week[$date->dayOfWeekIso] ?? [];
    }

    public function exceptionFor(CarbonInterface $date): ?ScheduleException
    {
        return $this->exceptions[$date->toDateString()] ?? null;
    }

    public function isOpenAt(CarbonInterface $at): bool
    {
        $time = $at->format('H:i');

        foreach ($this->slotsFor($at) as [$from, $to]) {
            if ($from === $to) {
                return true; // 24 h
            }
            if ($to > $from ? ($time >= $from && $time < $to) : $time >= $from) {
                return true;
            }
        }
        // Créneau de la veille qui déborde après minuit
        foreach ($this->slotsFor($at->copy()->subDay()) as [$from, $to]) {
            if ($to < $from && $time < $to) {
                return true;
            }
        }

        return false;
    }

    /** Prochaine ouverture après $at (null si ouvert maintenant ou rien dans les 60 jours). */
    public function nextOpening(CarbonInterface $at): ?CarbonInterface
    {
        if ($this->isOpenAt($at)) {
            return null;
        }
        for ($d = 0; $d <= 60; $d++) {
            $date = $at->copy()->startOfDay()->addDays($d);
            $starts = collect($this->slotsFor($date))->map(fn ($s) => $s[0])->sort()
                ->map(fn ($from) => $date->copy()->setTimeFromTimeString($from));
            foreach ($starts as $start) {
                if ($start->greaterThan($at)) {
                    return $start;
                }
            }
        }

        return null;
    }

    /** « aujourd'hui à 11:00 », « demain à 11:00 », « jeudi 25 déc. à 11:00 ». */
    public function nextOpeningLabel(CarbonInterface $at): ?string
    {
        $next = $this->nextOpening($at);
        if (! $next) {
            return null;
        }
        $days = (int) $at->copy()->startOfDay()->diffInDays($next->copy()->startOfDay());
        $when = match (true) {
            $days === 0 => 'aujourd’hui',
            $days === 1 => 'demain',
            $days < 7 => self::DAYS[$next->dayOfWeekIso],
            default => self::dateLabel($next),
        };

        return $when.' à '.$next->format('H:i');
    }

    public static function dateLabel(CarbonInterface $date): string
    {
        return self::DAYS[$date->dayOfWeekIso].' '.$date->day.' '.self::MONTHS[$date->month];
    }

    public static function slotLabel(string $from, string $to): string
    {
        return $from === $to ? '24 h/24' : $from.' – '.$to;
    }

    /** Horaires de la semaine lisibles : [1 => '08:00 – 12:00', 2 => null (fermé), …]. */
    public function weekSummary(): array
    {
        $summary = [];
        foreach (array_keys(self::DAYS) as $day) {
            $slots = $this->week === [] ? [['00:00', '00:00']] : ($this->week[$day] ?? []);
            $summary[$day] = $slots ? collect($slots)->map(fn ($s) => self::slotLabel($s[0], $s[1]))->implode(', ') : null;
        }

        return $summary;
    }

    /** Exceptions à venir (aujourd'hui inclus), triées par date. */
    public function upcomingExceptions(CarbonInterface $from, int $days = 30): Collection
    {
        $limit = $from->copy()->startOfDay()->addDays($days);

        return collect($this->exceptions)
            ->filter(fn ($e) => $e->date->greaterThanOrEqualTo($from->copy()->startOfDay()) && $e->date->lessThanOrEqualTo($limit))
            ->sortBy(fn ($e) => $e->date->toDateString())->values();
    }
}
