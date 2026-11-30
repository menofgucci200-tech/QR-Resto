<?php

namespace App\Livewire\Manager;

use App\Http\Controllers\QrPdfController;
use App\Models\ActivityLog;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Seat;
use App\Models\Zone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::staff')]
#[Title('Tables et QR codes · QR Resto')]
class Tables extends Component
{
    public string $newZone = '';

    /** Modèle de support QR choisi pour l'impression (voir QrPdfController::MODELS). */
    public string $printModel = 'autocollant';

    public string $tableNumber = '';
    public ?int $tableZone = null;
    public int $seatCount = 4;

    #[Computed]
    public function zones()
    {
        return Zone::orderBy('position')->get();
    }

    #[Computed]
    public function tables()
    {
        return DiningTable::with(['zone', 'seats'])->get()
            ->sortBy(fn ($t) => sprintf('%05d%s', (int) $t->number, $t->number))->values();
    }

    public function addZone(): void
    {
        $this->validate(['newZone' => 'required|string|max:40'], [], ['newZone' => 'zone']);
        Zone::create(['name' => $this->newZone, 'position' => (int) Zone::max('position') + 1]);
        $this->newZone = '';
        unset($this->zones);
    }

    public function deleteZone(int $id): void
    {
        Zone::findOrFail($id)->delete(); // les tables restent, sans zone
        unset($this->zones, $this->tables);
    }

    public function addTable(): void
    {
        $establishmentId = auth()->user()->establishment_id;
        $this->validate([
            'tableNumber' => ['required', 'string', 'max:10', Rule::unique('dining_tables', 'number')->where('establishment_id', $establishmentId)],
            'tableZone' => 'nullable|integer',
            'seatCount' => 'required|integer|min:1|max:20',
        ], ['tableNumber.unique' => 'Cette table existe déjà.'], ['tableNumber' => 'numéro', 'seatCount' => 'nombre de places']);

        DB::transaction(function () {
            $table = DiningTable::create([
                'number' => trim($this->tableNumber),
                'zone_id' => $this->tableZone ? Zone::findOrFail($this->tableZone)->id : null,
            ]);
            $this->createSeats($table, $this->seatCount);
        });

        // Propose le numéro suivant
        $this->tableNumber = is_numeric($this->tableNumber) ? (string) ((int) $this->tableNumber + 1) : '';
        unset($this->tables);
    }

    private function createSeats(DiningTable $table, int $count): void
    {
        $existing = $table->seats()->count();
        for ($i = $existing; $i < $existing + $count; $i++) {
            $table->seats()->create(['letter' => $this->letterFor($i)]);
        }
    }

    private function letterFor(int $index): string
    {
        return $index < 26 ? chr(65 + $index) : chr(65 + intdiv($index, 26) - 1).chr(65 + $index % 26);
    }

    public function addSeat(int $tableId): void
    {
        $this->createSeats(DiningTable::findOrFail($tableId), 1);
        unset($this->tables);
    }

    public function toggleTable(int $id): void
    {
        $table = DiningTable::findOrFail($id);
        $table->update(['active' => ! $table->active]);
        unset($this->tables);
    }

    public function toggleSeat(int $id): void
    {
        $seat = Seat::findOrFail($id);
        $seat->update(['active' => ! $seat->active]);
        unset($this->tables);
    }

    /** Nouveau QR : l'ancien lien cesse de fonctionner (QR perdu ou copié). */
    public function regenerate(int $id): void
    {
        $seat = Seat::findOrFail($id);
        $seat->update(['token' => Seat::newToken()]);
        ActivityLog::record('seat.qr_regenerated', $seat);
        unset($this->tables);
    }

    public function deleteTable(int $id): void
    {
        $table = DiningTable::findOrFail($id);
        if (Order::where('dining_table_id', $id)->exists()) {
            $this->addError('tables', 'Cette table a déjà des commandes : désactivez-la plutôt que de la supprimer.');

            return;
        }
        $table->delete();
        unset($this->tables);
    }

    public function render()
    {
        if (! array_key_exists($this->printModel, QrPdfController::MODELS)) {
            $this->printModel = 'autocollant';
        }

        return view('livewire.manager.tables', [
            'models' => QrPdfController::MODELS,
            'establishment' => auth()->user()->establishment,
        ]);
    }
}
