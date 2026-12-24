<?php

namespace App\Controller\Patient;

use App\Entity\DocumentMedical;
use App\Entity\Patient;
use App\Form\DocumentType;
use App\Security\Voter\ProprietaireVoter;
use App\Service\DocumentService;
use App\Service\DossierMedicalService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/patient')]
class DossierController extends AbstractController
{
    #[Route('/mon-dossier-medical', name: 'app_patient_mon_dossier_medical', methods: ['GET', 'POST'])]
    public function index(
        #[CurrentUser] Patient $patient,
        Request $request,
        DossierMedicalService $dossiers,
        DocumentService $documents,
    ): Response {
        $formulaire = $this->createForm(DocumentType::class);
        $formulaire->handleRequest($request);
        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $documents->ajouter($patient, $formulaire->get('titre')->getData(), $formulaire->get('fichier')->getData());
            $this->addFlash('success', 'Document ajouté à votre dossier.');

            return $this->redirectToRoute('app_patient_mon_dossier_medical');
        }

        return $this->render('patient/mon_dossier.html.twig', [
            'dossier' => $dossiers->lire($patient),
            'formulaire' => $formulaire,
        ]);
    }

    #[Route('/document/{id:document<\d+>}/supprimer', name: 'app_patient_supprimer_document', methods: ['POST'])]
    #[IsCsrfTokenValid('supprimer_document')]
    #[IsGranted(ProprietaireVoter::PROPRIETAIRE, 'document')]
    public function supprimer(DocumentMedical $document, DocumentService $documents): Response
    {
        $documents->supprimer($document);
        $this->addFlash('success', 'Document supprimé.');

        return $this->redirectToRoute('app_patient_mon_dossier_medical');
    }
}
