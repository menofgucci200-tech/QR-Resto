<?php

namespace App\Livewire\Manager;

use App\Enums\AssignmentMode;
use App\Models\ActivityLog;
use App\Support\Branding;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts::staff')]
#[Title('Réglages · QR Resto')]
class Settings extends Component
{
    use WithFileUploads;

    public string $name = '';
    public string $address = '';
    public string $phone = '';
    public string $assignment_mode = 'order';
    public int $expiration_minutes = 15;
    public bool $orders_open = true;

    // Identité visuelle
    public string $tagline = '';
    public string $brand_color = Branding::DEFAULT;
    public $logo = null;
    public $cover = null;
    public bool $removeLogo = false;
    public bool $removeCover = false;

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
            'tagline' => (string) $e->tagline,
            'brand_color' => $e->brand_color ?: Branding::DEFAULT,
        ]);
    }

    public function pickColor(string $hex): void
    {
        if (Branding::isValid($hex)) {
            $this->brand_color = strtolower($hex);
        }
    }

    public function updatedLogo(): void
    {
        $this->removeLogo = false;
        $this->validateOnly('logo', ['logo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048'], [], ['logo' => 'logo']);
    }

    public function updatedCover(): void
    {
        $this->removeCover = false;
        $this->validateOnly('cover', ['cover' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096'], [], ['cover' => 'photo de couverture']);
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
            'tagline' => 'nullable|string|max:120',
            'brand_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'cover' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        ], ['brand_color.regex' => 'Couleur invalide (format #RRGGBB).'], [
            'expiration_minutes' => 'délai d’expiration', 'tagline' => 'slogan', 'brand_color' => 'couleur',
            'logo' => 'logo', 'cover' => 'photo de couverture',
        ]);

        $establishment = auth()->user()->establishment;
        unset($data['logo'], $data['cover']);
        $data['tagline'] = trim($data['tagline']) ?: null;
        $data['brand_color'] = strtolower($data['brand_color']);

        foreach (['logo' => 'logo_path', 'cover' => 'cover_path'] as $field => $column) {
            $remove = $field === 'logo' ? $this->removeLogo : $this->removeCover;
            if ($this->{$field} || $remove) {
                if ($establishment->{$column}) {
                    Storage::disk('public')->delete($establishment->{$column});
                }
                $data[$column] = $this->{$field}
                    ? $this->{$field}->store('establishments/'.$establishment->id, 'public')
                    : null;
            }
        }

        $establishment->update($data);
        ActivityLog::record('establishment.settings_updated', $establishment);
        $this->reset('logo', 'cover', 'removeLogo', 'removeCover');

        // Recharge la page pour appliquer les nouvelles couleurs à toute l'interface.
        session()->flash('success', 'Réglages enregistrés.');
        $this->redirectRoute('manager.settings', navigate: false);
    }

    public function render()
    {
        $establishment = auth()->user()->establishment;

        return view('livewire.manager.settings', [
            'modes' => AssignmentMode::cases(),
            'establishment' => $establishment,
            'presets' => Branding::PRESETS,
            'previewVars' => Branding::cssVars(Branding::isValid($this->brand_color) ? $this->brand_color : null),
            'logoPreview' => $this->removeLogo ? null : ($this->logo && ! $this->getErrorBag()->has('logo') ? $this->logo->temporaryUrl() : $establishment->logoUrl()),
            'coverPreview' => $this->removeCover ? null : ($this->cover && ! $this->getErrorBag()->has('cover') ? $this->cover->temporaryUrl() : $establishment->coverUrl()),
        ]);
    }
}
