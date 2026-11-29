<?php

namespace App\Support;

/**
 * Établissement courant pour les espaces du personnel.
 * Quand il est défini, les modèles BelongsToEstablishment sont filtrés automatiquement.
 */
class Tenant
{
    private ?int $establishmentId = null;

    public function set(?int $establishmentId): void
    {
        $this->establishmentId = $establishmentId;
    }

    public function id(): ?int
    {
        return $this->establishmentId;
    }
}
