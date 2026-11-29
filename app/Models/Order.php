<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Concerns\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use BelongsToEstablishment;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'business_date' => 'date',
            'total' => 'integer',
            'cash_tendered' => 'integer',
            'paid_at' => 'datetime',
            'preparing_at' => 'datetime',
            'ready_at' => 'datetime',
            'served_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    public function items(): HasMany { return $this->hasMany(OrderItem::class); }
    public function seat(): BelongsTo { return $this->belongsTo(Seat::class); }
    public function diningTable(): BelongsTo { return $this->belongsTo(DiningTable::class); }
    public function chosenPaymentMethod(): BelongsTo { return $this->belongsTo(PaymentMethod::class, 'chosen_payment_method_id'); }
    public function paidPaymentMethod(): BelongsTo { return $this->belongsTo(PaymentMethod::class, 'paid_payment_method_id'); }
    public function assignedUser(): BelongsTo { return $this->belongsTo(User::class, 'assigned_user_id'); }
    public function paidBy(): BelongsTo { return $this->belongsTo(User::class, 'paid_by_user_id'); }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', OrderStatus::active());
    }

    public function code(): string
    {
        return '#'.str_pad((string) $this->number, 3, '0', STR_PAD_LEFT);
    }

    public function seatLabel(): string
    {
        return 'Table '.$this->diningTable->number.' · '.$this->seat->letter;
    }

    public function recalculateTotal(): void
    {
        $this->total = (int) $this->items()->get()->sum(fn (OrderItem $i) => $i->lineTotal());
    }

    /** Minutes écoulées depuis la création. */
    public function ageInMinutes(): int
    {
        return (int) $this->created_at->diffInMinutes(now());
    }
}
