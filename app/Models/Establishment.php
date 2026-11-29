<?php

namespace App\Models;

use App\Enums\AssignmentMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Establishment extends Model
{
    protected $guarded = ['id'];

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

    public function acceptsOrders(): bool
    {
        return $this->isActive() && $this->orders_open;
    }

    public function users(): HasMany { return $this->hasMany(User::class); }
    public function zones(): HasMany { return $this->hasMany(Zone::class)->orderBy('position'); }
    public function diningTables(): HasMany { return $this->hasMany(DiningTable::class); }
    public function categories(): HasMany { return $this->hasMany(Category::class)->orderBy('position'); }
    public function products(): HasMany { return $this->hasMany(Product::class); }
    public function paymentMethods(): HasMany { return $this->hasMany(PaymentMethod::class); }
    public function orders(): HasMany { return $this->hasMany(Order::class); }
    public function services(): HasMany { return $this->hasMany(Service::class); }

    public function currentService(): HasOne
    {
        return $this->hasOne(Service::class)->whereNull('closed_at')->latestOfMany('opened_at');
    }
}
