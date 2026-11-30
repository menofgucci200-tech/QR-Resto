<?php

namespace App\Support;

use App\Models\OpeningHour;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Calcule si un établissement est ouvert à un instant donné à partir de ses créneaux.
 * Aucun créneau défini = pas de restriction horaire.
 */
class OpeningSchedule
{
    public const DAYS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

    /** @param Collection<int, OpeningHour> $slots */
    public function __construct(private Collection $slots) {}

    public function isRestricted(): bool
    {
        return $this->slots->isNotEmpty();
    }

    public function isOpenAt(CarbonInterface $at): bool
    {
        if (! $this->isRestricted()) {
            return true;
        }

        $day = $at->dayOfWeekIso;
        $previous = $day === 1 ? 7 : $day - 1;
        $time = $at->format('H:i');

        foreach ($this->slots as $slot) {
            if ($slot->day === $day) {
                $open = $slot->overnight()
                    ? $time >= $slot->opens_at
                    : $time >= $slot->opens_at && $time < $slot->closes_at;
                if ($open) {
                    return true;
                }
            }
            // Fin d'un créneau commencé la veille
            if ($slot->day === $previous && $slot->overnight() && $slot->opens_at !== $slot->closes_at && $time < $slot->closes_at) {
                return true;
            }
        }

        return false;
    }

    /** Prochaine ouverture après $at, ou null si ouvert maintenant ou jamais ouvert. */
    public function nextOpening(CarbonInterface $at): ?CarbonInterface
    {
        if ($this->isOpenAt($at) || ! $this->isRestricted()) {
            return null;
        }

        for ($d = 0; $d <= 7; $d++) {
            $date = $at->copy()->startOfDay()->addDays($d);
            $starts = $this->slots->where('day', $date->dayOfWeekIso)->sortBy('opens_at')
                ->map(fn ($s) => $date->copy()->setTimeFromTimeString($s->opens_at));
            foreach ($starts as $start) {
                if ($start->greaterThan($at)) {
                    return $start;
                }
            }
        }

        return null;
    }

    /** « aujourd'hui à 11:00 », « demain à 11:00 », « lundi à 11:00 ». */
    public function nextOpeningLabel(CarbonInterface $at): ?string
    {
        $next = $this->nextOpening($at);
        if (! $next) {
            return null;
        }
        $days = (int) $at->copy()->startOfDay()->diffInDays($next->copy()->startOfDay());
        $when = match ($days) {
            0 => 'aujourd’hui',
            1 => 'demain',
            default => self::DAYS[$next->dayOfWeekIso],
        };

        return $when.' à '.$next->format('H:i');
    }

    /** Horaires lisibles par jour : [1 => '11:00 – 15:00, 18:00 – 23:00', …] (vide = fermé). */
    public function summary(): array
    {
        $out = [];
        foreach (self::DAYS as $day => $name) {
            $out[$day] = $this->slots->where('day', $day)->sortBy('opens_at')
                ->map(fn ($s) => $s->opens_at === $s->closes_at ? '24 h/24' : $s->opens_at.' – '.$s->closes_at)
                ->implode(', ');
        }

        return $out;
    }
}
