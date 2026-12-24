<?php

namespace App\Controller\Medecin;

use App\Entity\RendezVous;
use App\Security\Voter\ProprietaireVoter;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/medecin')]
#[IsGranted(ProprietaireVoter::PROPRIETAIRE, 'rendezVous')]
class RendezVousController extends AbstractController
{
    #[Route('/confirm/{id:rendezVous<\d+>}', name: 'app_medecin_confirm_appointment', methods: ['POST'])]
    #[IsCsrfTokenValid('confirmer_rendez_vous')]
    public function confirmer(RendezVous $rendezVous, ReservationService $reservations): Response
    {
        $reservations->confirmer($rendezVous);
        $this->addFlash('success', 'Rendez-vous confirmé avec succès.');

        return $this->redirectToRoute('app_medecin_dashboard');
    }

    #[Route('/reject/{id:rendezVous<\d+>}', name: 'app_medecin_reject_appointment', methods: ['POST'])]
    #[IsCsrfTokenValid('refuser_rendez_vous')]
    public function refuser(RendezVous $rendezVous, ReservationService $reservations): Response
    {
        $reservations->annuler($rendezVous, $rendezVous->getMedecin());
        $this->addFlash('success', 'Rendez-vous refusé.');

        return $this->redirectToRoute('app_medecin_dashboard');
    }
}
