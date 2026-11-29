<?php

namespace App\Livewire\Manager;

use App\Enums\AssignmentMode;
use App\Enums\Role;
use App\Models\DiningTable;
use App\Models\Service;
use App\Models\ServiceAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Service du jour : qui travaille, et en mode « par table » qui sert quelle table.
 * Les serveurs tournant d'un jour à l'autre, tout se refait à chaque service.
 */
#[Layout('layouts::staff')]
#[Title('Service du jour · QR Resto')]
class ServiceDay extends Component
{
    /** @var list<int> */
    public array $present = [];
    /** @var array<int, int|string|null> dining_table_id => user_id */
    public array $tableWaiter = [];

    public function mount(): void
    {
        $this->loadAssignments();
    }

    #[Computed]
    public function service(): ?Service
    {
        return auth()->user()->establishment->currentService;
    }

    #[Computed]
    public function waiters()
    {
        return User::where('establishment_id', auth()->user()->establishment_id)
            ->where('role', Role::Waiter)->where('active', true)->orderBy('name')->get();
    }

    #[Computed]
    public function tables()
    {
        return DiningTable::with('zone')->where('active', true)->get()->sortBy(fn ($t) => (int) $t->number)->values();
    }

    public function isTableMode(): bool
    {
        return auth()->user()->establishment->assignment_mode === AssignmentMode::Table;
    }

    private function loadAssignments(): void
    {
        $assignments = $this->service?->assignments ?? collect();
        $this->present = $assignments->pluck('user_id')->unique()->values()->all();
        $this->tableWaiter = $assignments->whereNotNull('dining_table_id')->pluck('user_id', 'dining_table_id')->all();
    }

    public function open(): void
    {
        if (! $this->service) {
            Service::create(['opened_at' => now(), 'opened_by' => auth()->id()]);
            unset($this->service);
        }
        $this->present = $this->waiters->pluck('id')->all();
        $this->save();
    }

    public function close(): void
    {
        $this->service?->update(['closed_at' => now()]);
        unset($this->service);
        $this->reset('present', 'tableWaiter');
        session()->flash('success', 'Service clôturé.');
    }

    /** Répartit les tables à parts égales entre les serveurs présents. */
    public function distribute(): void
    {
        $present = array_values($this->present);
        if (! $present) {
            return;
        }
        foreach ($this->tables->values() as $i => $table) {
            $this->tableWaiter[$table->id] = $present[$i % count($present)];
        }
        $this->save();
    }

    public function save(): void
    {
        $service = $this->service;
        if (! $service) {
            return;
        }
        $validWaiters = $this->waiters->pluck('id')->all();
        $present = array_values(array_intersect(array_map('intval', $this->present), $validWaiters));

        DB::transaction(function () use ($service, $present) {
            $service->assignments()->delete();
            foreach ($present as $userId) {
                ServiceAssignment::create(['service_id' => $service->id, 'user_id' => $userId]);
            }
            if ($this->isTableMode()) {
                $tableIds = $this->tables->pluck('id')->all();
                foreach ($this->tableWaiter as $tableId => $userId) {
                    if ($userId && in_array((int) $userId, $present, true) && in_array((int) $tableId, $tableIds, true)) {
                        ServiceAssignment::create(['service_id' => $service->id, 'user_id' => (int) $userId, 'dining_table_id' => (int) $tableId]);
                    }
                }
            }
        });

        unset($this->service);
        $this->loadAssignments();
        session()->flash('success', 'Service enregistré.');
    }

    public function render()
    {
        return view('livewire.manager.service-day');
    }
}
