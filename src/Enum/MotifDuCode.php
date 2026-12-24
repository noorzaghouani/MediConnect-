<?php

namespace App\Enum;

enum MotifDuCode: string
{
    case Connexion = 'connexion';
    case NouvelleAdresse = 'nouvelle-adresse';

    public function objetDeLEmail(): string
    {
        return match ($this) {
            self::Connexion => 'Votre code de connexion',
            self::NouvelleAdresse => 'Confirmez votre nouvelle adresse',
        };
    }
}
