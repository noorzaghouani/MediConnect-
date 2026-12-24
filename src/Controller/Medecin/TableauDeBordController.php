<?php

namespace App\Controller\Medecin;

use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Enum\StatutRendezVous;
use App\Repository\PatientRepository;
use App\Repository\RendezVousRepository;
use App\Service\SuiviService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/medecin')]
class TableauDeBordController extends AbstractController
{
    #[Route('/dashboard', name: 'app_medecin_dashboard', methods: ['GET'])]
    public function index(#[CurrentUser] Medecin $medecin, RendezVousRepository $rendezVous): Response
    {
        $demandes = $rendezVous->findProchains($medecin, StatutRendezVous::EnAttente);
        $confirmes = $rendezVous->findProchains($medecin, StatutRendezVous::Confirme);
        $patients = array_map(static fn (RendezVous $prochain): Patient => $prochain->getPatient(), [...$demandes, ...$confirmes]);

        return $this->render('medecin/dashboard.html.twig', [
            'demandes' => $demandes,
            'confirmes' => $confirmes,
            'suivis' => $rendezVous->idsSuivis($patients, $medecin),
        ]);
    }

    #[Route('/patients', name: 'app_medecin_patients', methods: ['GET'])]
    public function patients(
        #[CurrentUser] Medecin $medecin,
        PatientRepository $patients,
        SuiviService $suivis,
        #[MapQueryParameter] string $q = '',
        #[MapQueryParameter] int $page = 1,
    ): Response {
        $liste = $patients->rechercherSuivis($medecin, $q, $page);

        return $this->render('medecin/patients.html.twig', [
            'page' => $liste,
            'recherche' => $q,
            'aConsulter' => $suivis->aConsulter($medecin, $liste->elements),
        ]);
    }

    #[Route('/en-attente', name: 'app_medecin_en_attente', methods: ['GET'])]
    public function enAttente(#[CurrentUser] Medecin $medecin): Response
    {
        return $medecin->isEstVerifie()
            ? $this->redirectToRoute('app_medecin_dashboard')
            : $this->render('medecin/pending_verification.html.twig');
    }
}
