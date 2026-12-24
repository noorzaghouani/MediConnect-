<?php

namespace App\Service;

use App\Entity\Ordonnance;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final readonly class OrdonnanceService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $auditLogger,
    ) {
    }

    public function enregistrer(Ordonnance $ordonnance): void
    {
        $this->entityManager->persist($ordonnance);
        $this->entityManager->flush();
        $this->auditLogger->info('Ordonnance enregistrée', $this->reference($ordonnance));
    }

    public function supprimer(Ordonnance $ordonnance): void
    {
        $reference = $this->reference($ordonnance);
        $this->entityManager->remove($ordonnance);
        $this->entityManager->flush();
        $this->auditLogger->info('Ordonnance supprimée', $reference);
    }

    private function reference(Ordonnance $ordonnance): array
    {
        return [
            'ordonnance' => $ordonnance->getId(),
            'patient' => $ordonnance->getPatient()?->getId(),
            'medecin' => $ordonnance->getMedecin()?->getId(),
        ];
    }
}
