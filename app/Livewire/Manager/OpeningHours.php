<?php

namespace App\Livewire\Manager;

use App\Models\ActivityLog;
use App\Models\OpeningSlot;
use App\Models\ScheduleException;
use App\Support\IvorianHolidays;
use App\Support\OpeningSchedule;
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

    /** Sans horaires, les commandes sont possibles à toute heure (hors repos et fermetures). */
    public bool $useSchedule = true;

    /** @var list<array{from:string, to:string}> créneaux appliqués tous les jours */
    public array $ranges = [];

    /** @var list<int> jours de repos hebdomadaires, 1 = lundi … 7 = dimanche */
    public array $closedWeekdays = [];

    // Nouvelle exception
    public string $exDate = '';
    public string $exType = ScheduleException::CLOSED;
    public string $exFrom = '11:00';
    public string $exTo = '23:00';
    public string $exLabel = '';

    public function mount(): void
    {
        $this->ranges = OpeningSlot::orderBy('opens_at')->get()
            ->map(fn ($s) => ['from' => $s->opens_at, 'to' => $s->closes_at])->all();
        $this->useSchedule = $this->ranges !== [];
        $this->ranges = $this->ranges ?: [['from' => '11:00', 'to' => '23:00']];
        $this->closedWeekdays = array_map('intval', auth()->user()->establishment->closed_weekdays ?? []);
    }

    #[Computed]
    public function exceptions()
    {
        return ScheduleException::where('date', '>=', today()->toDateString())->orderBy('date')->get();
    }

    public function addSlot(): void
    {
        $this->ranges[] = ['from' => '18:00', 'to' => '23:00'];
    }

    public function removeSlot(int $i): void
    {
        unset($this->ranges[$i]);
        $this->ranges = array_values($this->ranges) ?: [['from' => '11:00', 'to' => '23:00']];
    }

    public function toggleWeekday(int $day): void
    {
        $this->closedWeekdays = in_array($day, $this->closedWeekdays, true)
            ? array_values(array_diff($this->closedWeekdays, [$day]))
            : [...$this->closedWeekdays, $day];
        sort($this->closedWeekdays);
    }

    public function save(): void
    {
        if ($this->useSchedule) {
            $this->validate(['ranges.*.from' => self::TIME, 'ranges.*.to' => self::TIME],
                ['regex' => 'Heure invalide (format HH:MM).'], ['ranges.*.from' => 'ouverture', 'ranges.*.to' => 'fermeture']);
        }
        if (count($this->closedWeekdays) >= 7) {
            $this->addError('weekdays', 'Gardez au moins un jour d’ouverture dans la semaine.');

            return;
        }

        DB::transaction(function () {
            OpeningSlot::query()->delete();
            if ($this->useSchedule) {
                foreach (collect($this->ranges)->unique(fn ($s) => $s['from'].$s['to']) as $slot) {
                    OpeningSlot::create(['opens_at' => $slot['from'], 'closes_at' => $slot['to']]);
                }
            }
            auth()->user()->establishment->update(['closed_weekdays' => $this->closedWeekdays ?: null]);
        });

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
