<?php

namespace App\Controller;

use App\Entity\DocumentMedical;
use App\Security\Voter\DossierVoter;
use App\Service\DocumentStorage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;

class DocumentController extends AbstractController
{
    #[Route('/patient/document/{id:document<\d+>}', name: 'app_patient_document', methods: ['GET'])]
    #[Route('/medecin/document/{id:document<\d+>}', name: 'app_medecin_document', methods: ['GET'])]
    #[IsGranted(DossierVoter::CONSULTER_DOSSIER, 'document')]
    public function __invoke(DocumentMedical $document, DocumentStorage $fichiers, SluggerInterface $slugger): BinaryFileResponse
    {
        $fichier = $fichiers->trouver($document->getFichier());
        if (null === $fichier) {
            throw $this->createNotFoundException('Document introuvable.');
        }
        $nom = $slugger->slug($document->getTitre())->toString() ?: 'document';

        return $this->file($fichier, $nom.'.'.pathinfo($fichier, \PATHINFO_EXTENSION));
    }
}
