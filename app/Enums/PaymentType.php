<?php

namespace App\Enums;

enum PaymentType: string
{
    case Cash = 'cash';
    case OrangeMoney = 'orange_money';
    case MtnMomo = 'mtn_momo';
    case MoovMoney = 'moov_money';
    case Wave = 'wave';
    case Card = 'card';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Espèces',
            self::OrangeMoney => 'Orange Money',
            self::MtnMomo => 'MTN MoMo',
            self::MoovMoney => 'Moov Money',
            self::Wave => 'Wave',
            self::Card => 'Carte bancaire (terminal)',
        };
    }

    /** Libellé court pour les supports imprimés et les badges. */
    public function shortLabel(): string
    {
        return $this === self::Card ? 'Carte bancaire' : $this->label();
    }

    /** Logo dans public/images/paiements (icône neutre pour les espèces et la carte). */
    public function logoPath(): string
    {
        return 'images/paiements/'.match ($this) {
            self::Cash => 'cash.svg',
            self::Card => 'card.svg',
            default => $this->value.'.png',
        };
    }

    /** Couleur fixe dans les graphiques (palette validée daltoniens, dans l'ordre des cas : un moyen garde toujours sa couleur). */
    public function chartColor(): string
    {
        return match ($this) {
            self::Cash => '#2a78d6',
            self::OrangeMoney => '#eb6834',
            self::MtnMomo => '#1baf7a',
            self::MoovMoney => '#eda100',
            self::Wave => '#e87ba4',
            self::Card => '#008300',
        };
    }

    public function logoUrl(): string
    {
        return asset($this->logoPath());
    }
}
