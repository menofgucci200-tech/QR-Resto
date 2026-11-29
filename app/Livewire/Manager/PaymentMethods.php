<?php

namespace App\Livewire\Manager;

use App\Enums\PaymentType;
use App\Models\PaymentMethod;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::staff')]
#[Title('Moyens de paiement · QR Resto')]
class PaymentMethods extends Component
{
    /** @var array<string, array{active:bool, instructions:string}> */
    public array $methods = [];

    public function mount(): void
    {
        $existing = PaymentMethod::get()->keyBy(fn ($m) => $m->type->value);
        foreach (PaymentType::cases() as $type) {
            $m = $existing->get($type->value);
            $this->methods[$type->value] = ['active' => (bool) $m?->active, 'instructions' => (string) $m?->instructions];
        }
    }

    public function save(): void
    {
        $this->validate(['methods.*.instructions' => 'nullable|string|max:120']);

        if (! collect($this->methods)->contains('active', true)) {
            $this->addError('methods', 'Gardez au moins un moyen de paiement actif.');

            return;
        }

        foreach ($this->methods as $type => $data) {
            PaymentMethod::updateOrCreate(
                ['type' => $type, 'establishment_id' => auth()->user()->establishment_id],
                ['active' => (bool) $data['active'], 'instructions' => trim($data['instructions']) ?: null],
            );
        }
        session()->flash('success', 'Moyens de paiement enregistrés.');
    }

    public function render()
    {
        return view('livewire.manager.payment-methods', ['types' => PaymentType::cases()]);
    }
}
