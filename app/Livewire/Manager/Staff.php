<?php

namespace App\Livewire\Manager;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::staff')]
#[Title('Personnel · QR Resto')]
class Staff extends Component
{
    public string $name = '';
    public string $phone = '';
    public string $role = 'waiter';
    public string $password = '';

    public ?int $resettingId = null;
    public string $newPassword = '';

    #[Computed]
    public function members()
    {
        return User::where('establishment_id', auth()->user()->establishment_id)->orderBy('role')->orderBy('name')->get();
    }

    private function member(int $id): User
    {
        return User::where('establishment_id', auth()->user()->establishment_id)->findOrFail($id);
    }

    public function add(): void
    {
        $this->phone = preg_replace('/\D+/', '', $this->phone);
        $this->validate([
            'name' => 'required|string|max:60',
            'phone' => ['required', 'digits_between:8,15', Rule::unique('users', 'phone')],
            'role' => ['required', Rule::in(['manager', 'waiter', 'kitchen'])],
            'password' => 'required|string|min:6',
        ], ['phone.unique' => 'Ce numéro est déjà utilisé.'], ['name' => 'nom', 'phone' => 'téléphone', 'password' => 'mot de passe']);

        User::create([
            'establishment_id' => auth()->user()->establishment_id,
            'name' => $this->name,
            'phone' => $this->phone,
            'role' => Role::from($this->role),
            'password' => $this->password,
        ]);
        $this->reset('name', 'phone', 'password');
        unset($this->members);
    }

    public function toggle(int $id): void
    {
        $user = $this->member($id);
        if ($user->id === auth()->id()) {
            return;
        }
        $user->update(['active' => ! $user->active]);
        unset($this->members);
    }

    public function savePassword(): void
    {
        $this->validate(['newPassword' => 'required|string|min:6'], [], ['newPassword' => 'mot de passe']);
        $this->member($this->resettingId)->update(['password' => $this->newPassword]);
        $this->reset('resettingId', 'newPassword');
        session()->flash('success', 'Mot de passe modifié.');
    }

    public function render()
    {
        return view('livewire.manager.staff');
    }
}
