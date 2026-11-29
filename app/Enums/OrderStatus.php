<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Served = 'served';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => 'En attente de paiement',
            self::Paid => 'Payée, envoyée en cuisine',
            self::Preparing => 'En préparation',
            self::Ready => 'Prête',
            self::Served => 'Servie',
            self::Cancelled => 'Annulée',
            self::Expired => 'Expirée',
        };
    }

    /** Classes Tailwind du badge. */
    public function badge(): string
    {
        return match ($this) {
            self::PendingPayment => 'bg-amber-100 text-amber-800',
            self::Paid => 'bg-blue-100 text-blue-800',
            self::Preparing => 'bg-indigo-100 text-indigo-800',
            self::Ready => 'bg-green-100 text-green-800',
            self::Served => 'bg-gray-100 text-gray-700',
            self::Cancelled, self::Expired => 'bg-red-100 text-red-700',
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Served, self::Cancelled, self::Expired], true);
    }

    /** @return list<self> */
    public static function active(): array
    {
        return [self::PendingPayment, self::Paid, self::Preparing, self::Ready];
    }

    /** Étapes affichées au client, dans l'ordre. */
    public static function progression(): array
    {
        return [self::PendingPayment, self::Paid, self::Preparing, self::Ready, self::Served];
    }
}
