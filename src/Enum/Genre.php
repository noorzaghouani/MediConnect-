<?php

namespace App\Enum;

enum Genre: string
{
    case Homme = 'homme';
    case Femme = 'femme';

    public function libelle(): string
    {
        return match ($this) {
            self::Homme => 'Homme',
            self::Femme => 'Femme',
        };
    }
}
