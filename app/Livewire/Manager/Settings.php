<?php

namespace App\Livewire\Manager;

use App\Enums\AssignmentMode;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::staff')]
#[Title('Réglages · QR Resto')]
class Settings extends Component
{
    public string $name = '';
    public string $address = '';
    public string $phone = '';
    public string $assignment_mode = 'order';
    public int $expiration_minutes = 15;
    public bool $orders_open = true;

    public function mount(): void
    {
        $e = auth()->user()->establishment;
        $this->fill([
            'name' => $e->name,
            'address' => (string) $e->address,
            'phone' => (string) $e->phone,
            'assignment_mode' => $e->assignment_mode->value,
            'expiration_minutes' => $e->expiration_minutes,
            'orders_open' => $e->orders_open,
        ]);
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => 'required|string|max:80',
            'address' => 'nullable|string|max:150',
            'phone' => 'nullable|string|max:20',
            'assignment_mode' => ['required', Rule::enum(AssignmentMode::class)],
            'expiration_minutes' => 'required|integer|min:5|max:60',
            'orders_open' => 'boolean',
        ], [], ['expiration_minutes' => 'délai d’expiration']);

        auth()->user()->establishment->update($data);
        session()->flash('success', 'Réglages enregistrés.');
    }

    public function render()
    {
        return view('livewire.manager.settings', ['modes' => AssignmentMode::cases()]);
    }
}
