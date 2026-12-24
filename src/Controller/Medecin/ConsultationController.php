<?php

namespace App\Controller\Medecin;

use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Form\ConsultationType;
use App\Security\Voter\DossierVoter;
use App\Security\Voter\ProprietaireVoter;
use App\Service\ConsultationService;
use App\Service\DossierMedicalService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/medecin')]
class ConsultationController extends AbstractController
{
    #[Route('/dossier/{id:patient<\d+>}', name: 'app_dossier_show', methods: ['GET'])]
    #[IsGranted(DossierVoter::CONSULTER_DOSSIER, 'patient')]
    public function dossier(Patient $patient, DossierMedicalService $dossiers, #[MapQueryParameter] string $from = 'patients'): Response
    {
        return $this->render('medecin/dossier/show.html.twig', [
            'dossier' => $dossiers->lire($patient),
            'urlRetour' => $this->generateUrl('dashboard' === $from ? 'app_medecin_dashboard' : 'app_medecin_patients'),
        ]);
    }

    #[Route('/consultation/new/{id:rendezVous<\d+>}', name: 'app_consultation_new', methods: ['GET', 'POST'])]
    #[IsGranted(ProprietaireVoter::PROPRIETAIRE, 'rendezVous')]
    public function consulter(RendezVous $rendezVous, Request $request, ConsultationService $consultations): Response
    {
        $consultation = $consultations->preparer($rendezVous);
        $formulaire = $this->createForm(ConsultationType::class, $consultation);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $consultations->enregistrer($rendezVous, $consultation);
            $this->addFlash('success', 'La consultation a été enregistrée avec succès.');

            return $this->redirectToRoute('app_medecin_patients');
        }

        return $this->render('medecin/consultation/new.html.twig', [
            'formulaire' => $formulaire,
            'rendezVous' => $rendezVous,
        ]);
    }
}
