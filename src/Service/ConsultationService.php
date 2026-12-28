<?php

namespace App\Service;

use App\Entity\Consultation;
use App\Entity\RendezVous;
use App\Exception\RegleMetierException;

final readonly class ConsultationService
{
    public function __construct(
        private ReservationService $reservations,
        private DossierMedicalService $dossiers,
    ) {
    }

    public function preparer(RendezVous $rendezVous): Consultation
    {
        if (!$rendezVous->peutEtreConsulte()) {
            throw new RegleMetierException('Une consultation ne peut être saisie que pour un rendez-vous confirmé, à partir de son heure.');
        }

        return new Consultation($this->dossiers->ouvrir($rendezVous->getPatient()), $rendezVous->getMedecin());
    }

    public function enregistrer(RendezVous $rendezVous, Consultation $consultation): void
    {
        $this->reservations->terminer($rendezVous, $consultation);
    }
}
