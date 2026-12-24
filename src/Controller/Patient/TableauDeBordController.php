<?php

namespace App\Controller\Patient;

use App\Entity\Patient;
use App\Repository\OrdonnanceRepository;
use App\Repository\RendezVousRepository;
use App\Repository\SpecialityRepository;
use App\Service\SuiviService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/patient')]
class TableauDeBordController extends AbstractController
{
    #[Route('/dashboard', name: 'app_patient_dashboard', methods: ['GET'])]
    public function index(
        #[CurrentUser] Patient $patient,
        RendezVousRepository $rendezVous,
        SpecialityRepository $specialites,
        SuiviService $suivis,
    ): Response {
        $mesRendezVous = $rendezVous->findDuPatient($patient);

        return $this->render('patient/dashboard.html.twig', [
            'rendezVous' => $mesRendezVous,
            'specialites' => $specialites->findBy([], ['nom' => 'ASC']),
            'medecinAReproposer' => $suivis->medecinAReproposer($mesRendezVous),
        ]);
    }

    #[Route('/ordonnances', name: 'app_patient_ordonnances', methods: ['GET'])]
    public function ordonnances(#[CurrentUser] Patient $patient, OrdonnanceRepository $ordonnances): Response
    {
        return $this->render('patient/ordonnances.html.twig', ['ordonnances' => $ordonnances->findDuPatient($patient)]);
    }
}
