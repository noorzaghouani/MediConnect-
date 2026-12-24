<?php

namespace App\Enum;

enum StatutRendezVous: string
{
    case EnAttente = 'en_attente';
    case Confirme = 'confirme';
    case Annule = 'annule';
    case Termine = 'termine';

    public const array SUIVI = [self::Confirme, self::Termine];

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Confirme => 'Confirmé',
            self::Annule => 'Annulé',
            self::Termine => 'Terminé',
        };
    }

    public function peutDevenir(self $suivant): bool
    {
        return match ($this) {
            self::EnAttente => \in_array($suivant, [self::Confirme, self::Annule], true),
            self::Confirme => \in_array($suivant, [self::Termine, self::Annule], true),
            self::Annule, self::Termine => false,
        };
    }
}
