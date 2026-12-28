<?php

namespace App\Controller\Patient;

use Symfony\Contracts\Translation\TranslatorInterface;
use App\Entity\Disponibilite;
use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Form\RechercheCreneauType;
use App\Repository\DisponibiliteRepository;
use App\Repository\MedecinRepository;
use App\Security\Voter\ProprietaireVoter;
use App\Service\ReservationService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/patient')]
class RendezVousController extends AbstractController
{
    #[Route('/rdv', name: 'app_patient_rdv', methods: ['GET'])]
    public function rechercher(Request $request, DisponibiliteRepository $disponibilites): Response
    {
        $formulaire = $this->createForm(RechercheCreneauType::class);
        $formulaire->handleRequest($request);

        $creneaux = null;
        if ($formulaire->isSubmitted() && $formulaire->isValid() && null !== $formulaire->get('date')->getData()) {
            $creneaux = $disponibilites->findReservablesLe(
                $formulaire->get('date')->getData(),
                $formulaire->get('specialite')->getData(),
            );
        }

        return $this->render('patient/rdv.html.twig', ['formulaire' => $formulaire, 'creneaux' => $creneaux]);
    }

    #[Route('/search-medecin', name: 'app_patient_search_medecin', methods: ['GET'])]
    public function rechercherMedecin(
        MedecinRepository $medecins,
        TranslatorInterface $traducteur,
        #[MapQueryParameter] string $nom = '',
        #[MapQueryParameter] string $prenom = '',
        #[MapQueryParameter] string $specialite = '',
    ): JsonResponse {
        return $this->json(array_map(fn (Medecin $medecin): array => [
            'titre' => $medecin->getTitre(),
            'specialite' => $traducteur->trans($medecin->getLibelleSpecialite()),
            'telephone' => $medecin->getTelephone() ?: $traducteur->trans('Non renseigné'),
            'creneaux' => $this->generateUrl('api_medecin_disponibilites', ['id' => $medecin->getId()]),
        ], $medecins->findReservables($nom, $prenom, $specialite)));
    }

    #[Route('/book/{id:creneau<\d+>}', name: 'app_patient_book_appointment', methods: ['POST'])]
    #[IsCsrfTokenValid('reserver_creneau')]
    public function reserver(Disponibilite $creneau, #[CurrentUser] Patient $patient, ReservationService $reservations): Response
    {
        $reservations->reserver($patient, $creneau);
        $this->addFlash('success', 'Votre demande de rendez-vous a été envoyée. En attente de confirmation.');

        return $this->redirectToRoute('app_patient_dashboard');
    }

    #[Route('/move/{id:rendezVous<\d+>}/{creneau<\d+>}', name: 'app_patient_move_appointment', methods: ['POST'])]
    #[IsCsrfTokenValid('reserver_creneau')]
    #[IsGranted(ProprietaireVoter::PROPRIETAIRE, 'rendezVous')]
    public function deplacer(
        RendezVous $rendezVous,
        #[MapEntity(id: 'creneau')] Disponibilite $creneau,
        ReservationService $reservations,
    ): Response {
        $reservations->deplacer($rendezVous, $creneau);
        $this->addFlash('success', 'Votre rendez-vous est déplacé. En attente de confirmation.');

        return $this->redirectToRoute('app_patient_dashboard');
    }

    #[Route('/cancel/{id:rendezVous<\d+>}', name: 'app_patient_cancel_appointment', methods: ['POST'])]
    #[IsCsrfTokenValid('annuler_rendez_vous')]
    #[IsGranted(ProprietaireVoter::PROPRIETAIRE, 'rendezVous')]
    public function annuler(RendezVous $rendezVous, ReservationService $reservations): Response
    {
        $reservations->annuler($rendezVous, $rendezVous->getPatient());
        $this->addFlash('success', 'Rendez-vous annulé avec succès.');

        return $this->redirectToRoute('app_patient_dashboard');
    }
}
