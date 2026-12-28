<?php

namespace App\Service;

use App\Entity\DocumentMedical;
use App\Entity\DossierMedical;
use App\Entity\Patient;
use App\Exception\RegleMetierException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class DocumentService
{
    public function __construct(
        private DossierMedicalService $dossiers,
        private DocumentStorage $fichiers,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $auditLogger,
    ) {
    }

    public function ajouter(Patient $patient, string $titre, UploadedFile $fichier): void
    {
        $document = $this->entityManager->wrapInTransaction(function () use ($patient, $titre, $fichier): DocumentMedical {
            $this->entityManager->lock($patient, LockMode::PESSIMISTIC_WRITE);
            $dossier = $this->dossiers->ouvrir($patient);
            if ($dossier->estPlein()) {
                throw new RegleMetierException(\sprintf('Votre dossier contient déjà %d documents.', DossierMedical::DOCUMENTS_MAX));
            }
            $document = new DocumentMedical($dossier, $titre, $this->fichiers->enregistrer($fichier));
            try {
                $this->entityManager->persist($document);
                $this->entityManager->flush();
            } catch (\Throwable $exception) {
                $this->fichiers->supprimer($document->getFichier());

                throw $exception;
            }

            return $document;
        });
        $this->auditLogger->info('Document ajouté', ['document' => $document->getId(), 'patient' => $patient->getId()]);
    }

    public function supprimer(DocumentMedical $document): void
    {
        $id = $document->getId();
        $this->entityManager->remove($document);
        $this->entityManager->flush();
        $this->fichiers->supprimer($document->getFichier());
        $this->auditLogger->info('Document supprimé', ['document' => $id, 'patient' => $document->getPatient()->getId()]);
    }
}
