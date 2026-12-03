<?php

namespace App\Livewire\Manager;

use App\Models\ActivityLog;
use App\Models\OpeningSlot;
use App\Models\ScheduleException;
use App\Support\IvorianHolidays;
use App\Support\OpeningSchedule;
use App\Support\MenuCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::staff')]
#[Title('Horaires · QR Resto')]
class OpeningHours extends Component
{
    private const TIME = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

    /** Sans horaires, les commandes sont possibles à toute heure (hors fermetures exceptionnelles). */
    public bool $useSchedule = true;

    /** @var array<int, array{open:bool, ranges:list<array{from:string, to:string}>}> 1 = lundi … 7 = dimanche */
    public array $days = [];

    // Nouvelle exception
    public string $exDate = '';
    public string $exType = ScheduleException::CLOSED;
    public string $exFrom = '11:00';
    public string $exTo = '23:00';
    public string $exLabel = '';

    public function mount(): void
    {
        $slots = OpeningSlot::orderBy('opens_at')->get();
        $this->useSchedule = $slots->isNotEmpty();

        foreach (array_keys(OpeningSchedule::DAYS) as $day) {
            $ranges = $slots->where('day', $day)->map(fn ($s) => ['from' => $s->opens_at, 'to' => $s->closes_at])->values()->all();
            $this->days[$day] = [
                'open' => $ranges !== [] || ! $this->useSchedule,
                'ranges' => $ranges ?: [['from' => '08:00', 'to' => '22:00']],
            ];
        }
    }

    #[Computed]
    public function exceptions()
    {
        return ScheduleException::where('date', '>=', today()->toDateString())->orderBy('date')->get();
    }

    public function addSlot(int $day): void
    {
        $this->days[$day]['ranges'][] = ['from' => '18:00', 'to' => '23:00'];
    }

    public function removeSlot(int $day, int $i): void
    {
        unset($this->days[$day]['ranges'][$i]);
        $this->days[$day]['ranges'] = array_values($this->days[$day]['ranges']);
        if ($this->days[$day]['ranges'] === []) {
            $this->days[$day] = ['open' => false, 'ranges' => [['from' => '08:00', 'to' => '22:00']]];
        }
    }

    /** Recopie les horaires d'un jour sur toute la semaine. */
    public function copyToAll(int $day): void
    {
        foreach (array_keys(OpeningSchedule::DAYS) as $d) {
            $this->days[$d] = $this->days[$day];
        }
    }

    public function save(): void
    {
        if (! $this->useSchedule) {
            OpeningSlot::query()->delete();
            MenuCache::bump(auth()->user()->establishment_id);
            ActivityLog::record('establishment.hours_updated', auth()->user()->establishment);
            session()->flash('success', 'Horaires enregistrés : commandes possibles à toute heure.');

            return;
        }

        $openDays = array_filter($this->days, fn ($d) => $d['open']);
        $rules = [];
        foreach (array_keys($openDays) as $day) {
            $rules["days.$day.ranges.*.from"] = self::TIME;
            $rules["days.$day.ranges.*.to"] = self::TIME;
        }
        $this->validate($rules, ['regex' => 'Heure invalide (format HH:MM).'], [
            'days.*.ranges.*.from' => 'ouverture', 'days.*.ranges.*.to' => 'fermeture',
        ]);
        if ($openDays === []) {
            $this->addError('days', 'Ouvrez au moins un jour, ou décochez « Limiter les commandes à certaines heures ».');

            return;
        }

        DB::transaction(function () use ($openDays) {
            OpeningSlot::query()->delete();
            foreach ($openDays as $day => $data) {
                foreach (collect($data['ranges'])->unique(fn ($r) => $r['from'].$r['to']) as $range) {
                    OpeningSlot::create(['day' => $day, 'opens_at' => $range['from'], 'closes_at' => $range['to']]);
                }
            }
        });
        MenuCache::bump(auth()->user()->establishment_id); // après validation de la transaction

        ActivityLog::record('establishment.hours_updated', auth()->user()->establishment);
        session()->flash('success', 'Horaires enregistrés.');
    }

    // =============== Fermetures et ouvertures exceptionnelles ===============

    public function addException(): void
    {
        $establishmentId = auth()->user()->establishment_id;
        $rules = [
            'exDate' => ['required', 'date', 'after_or_equal:today',
                Rule::unique('schedule_exceptions', 'date')->where('establishment_id', $establishmentId)],
            'exType' => ['required', Rule::in([ScheduleException::CLOSED, ScheduleException::OPEN])],
            'exLabel' => ['nullable', 'string', 'max:80'],
        ];
        if ($this->exType === ScheduleException::OPEN) {
            $rules += ['exFrom' => self::TIME, 'exTo' => self::TIME];
        }
        $this->validate($rules, [
            'exDate.unique' => 'Une exception existe déjà pour cette date.',
            'exDate.after_or_equal' => 'Choisissez une date à venir.',
            'regex' => 'Heure invalide (format HH:MM).',
        ], ['exDate' => 'date', 'exLabel' => 'motif', 'exFrom' => 'ouverture', 'exTo' => 'fermeture']);

        $open = $this->exType === ScheduleException::OPEN;
        ScheduleException::create([
            'date' => $this->exDate,
            'type' => $this->exType,
            'opens_at' => $open ? $this->exFrom : null,
            'closes_at' => $open ? $this->exTo : null,
            'label' => trim($this->exLabel) ?: null,
        ]);
        $this->reset('exDate', 'exLabel', 'exType');
        unset($this->exceptions);
    }

    /** Raccourci depuis la liste des jours fériés. */
    public function closeHoliday(string $date, string $label): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < today()->toDateString()) {
            return;
        }
        ScheduleException::firstOrCreate(['date' => $date], ['type' => ScheduleException::CLOSED, 'label' => mb_substr($label, 0, 80)]);
        unset($this->exceptions);
    }

    public function removeException(int $id): void
    {
        ScheduleException::findOrFail($id)->delete();
        unset($this->exceptions);
    }

    public function render()
    {
        $establishment = auth()->user()->establishment->fresh();
        $schedule = $establishment->schedule();
        $taken = $this->exceptions->map(fn ($e) => $e->date->toDateString())->all();

        return view('livewire.manager.opening-hours', [
            'dayNames' => OpeningSchedule::DAYS,
            'establishment' => $establishment,
            'openNow' => $schedule->isOpenAt(now()),
            'nextOpening' => $schedule->nextOpeningLabel(now()),
            'holidays' => collect(IvorianHolidays::upcoming())->take(6)
                ->map(fn ($h) => $h + ['taken' => in_array($h['date']->toDateString(), $taken, true)]),
        ]);
    }
}
