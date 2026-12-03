<?php

namespace App\Models;

use App\Enums\AssignmentMode;
use App\Support\Branding;
use App\Support\MenuCache;
use App\Support\OpeningSchedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

class Establishment extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        foreach (['saved', 'updated', 'deleted'] as $event) {
            static::$event(fn (Establishment $e) => MenuCache::bump($e->id));
        }
    }

    protected function casts(): array
    {
        return [
            'assignment_mode' => AssignmentMode::class,
            'orders_open' => 'boolean',
            'subscription_ends_at' => 'date',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Commandes possibles maintenant : compte actif, interrupteur général ouvert et dans les horaires. */
    public function acceptsOrders(): bool
    {
        return $this->isActive() && $this->orders_open && $this->schedule()->isOpenAt(now());
    }

    public function schedule(): OpeningSchedule
    {
        // Mis en cache (la base peut être distante) ; invalidé à chaque modification des horaires.
        return new OpeningSchedule(...MenuCache::remember($this->id, 'schedule:'.now()->toDateString(), fn () => [
            OpeningSlot::withoutGlobalScopes()->where('establishment_id', $this->id)
                ->orderBy('day')->orderBy('opens_at')->get()
                ->groupBy('day')->map(fn ($slots) => $slots->map(fn ($s) => [$s->opens_at, $s->closes_at])->all())->all(),
            ScheduleException::withoutGlobalScopes()->where('establishment_id', $this->id)
                ->whereBetween('date', [now()->subDay()->toDateString(), now()->addDays(60)->toDateString()])->get(),
        ]));
    }

    // ---------- Identité visuelle ----------

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    public function brandVars(): string
    {
        return Branding::cssVars($this->brand_color);
    }

    /** Initiales affichées quand il n'y a pas de logo (« Maquis Chez Tantie » → « MC »). */
    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))->filter()->take(2)
            ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: 'QR';
    }

    /** Page de connexion aux couleurs de l'établissement. */
    public function loginUrl(): string
    {
        return route('login.establishment', $this->slug);
    }

    /** Raison de fermeture à afficher au client, ou null si ouvert. */
    public function closedMessage(): ?string
    {
        if (! $this->isActive() || ! $this->orders_open) {
            return 'L’établissement ne prend pas de commandes en ligne pour le moment.';
        }
        $schedule = $this->schedule();
        if ($schedule->isOpenAt(now())) {
            return null;
        }
        $next = $schedule->nextOpeningLabel(now());
        $exception = $schedule->exceptionFor(now());
        $reason = $exception?->isClosed()
            ? 'Fermé aujourd’hui'.($exception->label ? ' ('.$exception->label.')' : '').'.'
            : 'Fermé pour le moment.';

        return $reason.($next ? ' Réouverture '.$next.'.' : '');
    }

    public function users(): HasMany { return $this->hasMany(User::class); }
    public function zones(): HasMany { return $this->hasMany(Zone::class)->orderBy('position'); }
    public function diningTables(): HasMany { return $this->hasMany(DiningTable::class); }
    public function categories(): HasMany { return $this->hasMany(Category::class)->orderBy('position'); }
    public function products(): HasMany { return $this->hasMany(Product::class); }
    public function paymentMethods(): HasMany { return $this->hasMany(PaymentMethod::class); }
    public function orders(): HasMany { return $this->hasMany(Order::class); }
    public function services(): HasMany { return $this->hasMany(Service::class); }
    public function openingSlots(): HasMany { return $this->hasMany(OpeningSlot::class)->orderBy('day')->orderBy('opens_at'); }
    public function scheduleExceptions(): HasMany { return $this->hasMany(ScheduleException::class)->orderBy('date'); }

    public function currentService(): HasOne
    {
        return $this->hasOne(Service::class)->whereNull('closed_at')->latestOfMany('opened_at');
    }
}
