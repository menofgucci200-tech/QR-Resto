<?php

namespace App\Livewire\Admin;

use App\Enums\PaymentType;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Establishment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::staff')]
#[Title('Établissements · QR Resto')]
class Establishments extends Component
{
    public string $name = '';
    public string $plan = 'essentiel';
    public string $managerName = '';
    public string $managerPhone = '';
    public string $managerPassword = '';
    public string $search = '';

    #[Computed]
    public function establishments()
    {
        return Establishment::query()
            ->when($this->search, fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))
            ->withCount(['diningTables', 'orders as orders_today' => fn ($q) => $q->whereDate('business_date', today())])
            ->latest()->get();
    }

    public function create(): void
    {
        $this->managerPhone = preg_replace('/\D+/', '', $this->managerPhone);
        $this->validate([
            'name' => 'required|string|max:80',
            'plan' => ['required', Rule::in(['essentiel', 'pro', 'premium'])],
            'managerName' => 'required|string|max:60',
            'managerPhone' => ['required', 'digits_between:8,15', Rule::unique('users', 'phone')],
            'managerPassword' => 'required|string|min:6',
        ], ['managerPhone.unique' => 'Ce numéro est déjà utilisé.'], [
            'name' => 'nom', 'managerName' => 'nom du gérant', 'managerPhone' => 'téléphone', 'managerPassword' => 'mot de passe',
        ]);

        DB::transaction(function () {
            $slug = Str::slug($this->name);
            if (Establishment::where('slug', $slug)->exists()) {
                $slug .= '-'.Str::lower(Str::random(4));
            }
            $establishment = Establishment::create([
                'name' => $this->name,
                'slug' => $slug,
                'plan' => $this->plan,
                'subscription_ends_at' => now()->addDays(30), // essai gratuit
            ]);
            $establishment->paymentMethods()->create(['type' => PaymentType::Cash]);
            User::create([
                'establishment_id' => $establishment->id,
                'name' => $this->managerName,
                'phone' => $this->managerPhone,
                'password' => $this->managerPassword,
                'role' => Role::Manager,
            ]);
        });

        $this->reset('name', 'managerName', 'managerPhone', 'managerPassword');
        unset($this->establishments);
        session()->flash('success', 'Établissement créé avec 30 jours d’essai.');
    }

    public function toggleStatus(int $id): void
    {
        $e = Establishment::findOrFail($id);
        $e->update(['status' => $e->isActive() ? 'suspended' : 'active']);
        ActivityLog::record($e->isActive() ? 'establishment.reactivated' : 'establishment.suspended', $e);
        unset($this->establishments);
    }

    public function extend(int $id, int $months): void
    {
        $e = Establishment::findOrFail($id);
        $from = $e->subscription_ends_at && $e->subscription_ends_at->isFuture() ? $e->subscription_ends_at : today();
        $e->update(['subscription_ends_at' => $from->copy()->addMonths($months)]);
        ActivityLog::record('establishment.subscription_extended', $e, ['months' => $months, 'until' => $e->subscription_ends_at->toDateString()]);
        unset($this->establishments);
    }

    public function setPlan(int $id, string $plan): void
    {
        if (in_array($plan, ['essentiel', 'pro', 'premium'], true)) {
            Establishment::findOrFail($id)->update(['plan' => $plan]);
        }
        unset($this->establishments);
    }

    public function render()
    {
        return view('livewire.admin.establishments');
    }
}
