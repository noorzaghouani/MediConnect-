<?php

namespace App\Service;

use App\Entity\DossierMedical;
use App\Entity\Patient;
use App\Repository\DossierMedicalRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DossierMedicalService
{
    public function __construct(
        private DossierMedicalRepository $dossiers,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function ouvrir(Patient $patient): DossierMedical
    {
        $dossier = null === $patient->getId() ? null : $this->dossiers->findOneBy(['patient' => $patient]);

        if (!$dossier instanceof DossierMedical) {
            $dossier = new DossierMedical($patient);
            $this->entityManager->persist($dossier);
        }

        return $dossier;
    }

    public function lire(Patient $patient): DossierMedical
    {
        return $this->dossiers->findAvecConsultations($patient) ?? new DossierMedical($patient);
    }
}
