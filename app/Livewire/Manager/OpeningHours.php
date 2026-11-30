<?php

namespace App\Livewire\Manager;

use App\Models\ActivityLog;
use App\Models\OpeningHour;
use App\Support\OpeningSchedule;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::staff')]
#[Title('Horaires · QR Resto')]
class OpeningHours extends Component
{
    /** @var array<int, array{open:bool, slots:list<array{from:string, to:string}>}> 1 = lundi … 7 = dimanche */
    public array $days = [];

    /** Sans horaires, les commandes sont possibles à toute heure (si l'interrupteur général est ouvert). */
    public bool $useSchedule = true;

    public function mount(): void
    {
        $slots = OpeningHour::orderBy('opens_at')->get();
        $this->useSchedule = $slots->isNotEmpty();

        foreach (OpeningSchedule::DAYS as $day => $name) {
            $daySlots = $slots->where('day', $day)->map(fn ($s) => ['from' => $s->opens_at, 'to' => $s->closes_at])->values()->all();
            $this->days[$day] = [
                'open' => $daySlots !== [] || ! $this->useSchedule,
                'slots' => $daySlots ?: [['from' => '11:00', 'to' => '23:00']],
            ];
        }
    }

    public function addSlot(int $day): void
    {
        $this->days[$day]['slots'][] = ['from' => '18:00', 'to' => '23:00'];
    }

    public function removeSlot(int $day, int $i): void
    {
        unset($this->days[$day]['slots'][$i]);
        $this->days[$day]['slots'] = array_values($this->days[$day]['slots']);
        if ($this->days[$day]['slots'] === []) {
            $this->days[$day] = ['open' => false, 'slots' => [['from' => '11:00', 'to' => '23:00']]];
        }
    }

    /** Applique les horaires d'un jour à tous les autres jours ouverts… ou à tous. */
    public function copyToAll(int $day): void
    {
        foreach (array_keys(OpeningSchedule::DAYS) as $d) {
            $this->days[$d] = $this->days[$day];
        }
    }

    public function save(): void
    {
        $time = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];
        $this->validate([
            'days.*.slots.*.from' => $time,
            'days.*.slots.*.to' => $time,
        ], ['regex' => 'Heure invalide (format HH:MM).'], ['days.*.slots.*.from' => 'ouverture', 'days.*.slots.*.to' => 'fermeture']);

        if ($this->useSchedule && ! collect($this->days)->contains('open', true)) {
            $this->addError('days', 'Ouvrez au moins un jour, ou désactivez les horaires.');

            return;
        }

        DB::transaction(function () {
            OpeningHour::query()->delete();
            if (! $this->useSchedule) {
                return;
            }
            foreach ($this->days as $day => $data) {
                if (! $data['open']) {
                    continue;
                }
                foreach ($data['slots'] as $slot) {
                    OpeningHour::create(['day' => $day, 'opens_at' => $slot['from'], 'closes_at' => $slot['to']]);
                }
            }
        });

        ActivityLog::record('establishment.hours_updated', auth()->user()->establishment);
        session()->flash('success', 'Horaires enregistrés.');
    }

    public function render()
    {
        $establishment = auth()->user()->establishment->fresh();
        $schedule = $establishment->schedule();

        return view('livewire.manager.opening-hours', [
            'dayNames' => OpeningSchedule::DAYS,
            'establishment' => $establishment,
            'openNow' => $schedule->isOpenAt(now()),
            'nextOpening' => $schedule->nextOpeningLabel(now()),
        ]);
    }
}
