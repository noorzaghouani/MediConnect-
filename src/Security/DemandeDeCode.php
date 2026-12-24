<?php

namespace App\Security;

use App\Enum\MotifDuCode;

final readonly class DemandeDeCode
{
    public function __construct(
        public MotifDuCode $motif,
        public int $compte,
        public string $adresse,
        public string $empreinte,
        public int $fin,
    ) {
    }
}
