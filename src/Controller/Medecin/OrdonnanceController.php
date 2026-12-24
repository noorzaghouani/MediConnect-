<?php

namespace App\Controller\Medecin;

use App\Entity\LigneOrdonnance;
use App\Entity\Medecin;
use App\Entity\Ordonnance;
use App\Form\OrdonnanceType;
use App\Repository\OrdonnanceRepository;
use App\Security\Voter\ProprietaireVoter;
use App\Service\OrdonnanceService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/medecin')]
class OrdonnanceController extends AbstractController
{
    public function __construct(private readonly OrdonnanceService $service)
    {
    }

    #[Route('/ordonnances', name: 'app_medecin_ordonnances', methods: ['GET'])]
    public function index(
        #[CurrentUser] Medecin $medecin,
        OrdonnanceRepository $ordonnances,
        #[MapQueryParameter] string $q = '',
        #[MapQueryParameter] int $page = 1,
    ): Response {
        return $this->render('medecin/ordonnance/index.html.twig', [
            'page' => $ordonnances->rechercher($medecin, $q, $page),
            'recherche' => $q,
        ]);
    }

    #[Route('/ordonnance/new', name: 'app_medecin_ordonnance_new', methods: ['GET', 'POST'])]
    public function creer(Request $request, #[CurrentUser] Medecin $medecin): Response
    {
        $ordonnance = new Ordonnance($medecin)->addLigne(new LigneOrdonnance());

        return $this->saisir($request, $ordonnance, $this->generateUrl('app_medecin_ordonnances'), 'Ordonnance créée avec succès.');
    }

    #[Route('/ordonnance/{id:ordonnance<\d+>}', name: 'app_medecin_ordonnance_show', methods: ['GET'])]
    #[IsGranted(ProprietaireVoter::PROPRIETAIRE, 'ordonnance')]
    public function afficher(Ordonnance $ordonnance): Response
    {
        return $this->render('medecin/ordonnance/show.html.twig', ['ordonnance' => $ordonnance]);
    }

    #[Route('/ordonnance/{id:ordonnance<\d+>}/edit', name: 'app_medecin_ordonnance_edit', methods: ['GET', 'POST'])]
    #[IsGranted(ProprietaireVoter::PROPRIETAIRE, 'ordonnance')]
    public function modifier(Request $request, Ordonnance $ordonnance): Response
    {
        $detail = $this->generateUrl('app_medecin_ordonnance_show', ['id' => $ordonnance->getId()]);

        return $this->saisir($request, $ordonnance, $detail, 'Ordonnance modifiée avec succès.');
    }

    #[Route('/ordonnance/{id:ordonnance<\d+>}/delete', name: 'app_medecin_ordonnance_delete', methods: ['POST'])]
    #[IsCsrfTokenValid('supprimer_ordonnance')]
    #[IsGranted(ProprietaireVoter::PROPRIETAIRE, 'ordonnance')]
    public function supprimer(Ordonnance $ordonnance): Response
    {
        $this->service->supprimer($ordonnance);
        $this->addFlash('success', 'Ordonnance supprimée avec succès.');

        return $this->redirectToRoute('app_medecin_ordonnances');
    }

    private function saisir(Request $request, Ordonnance $ordonnance, string $retour, string $succes): Response
    {
        $formulaire = $this->createForm(OrdonnanceType::class, $ordonnance);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $this->service->enregistrer($ordonnance);
            $this->addFlash('success', $succes);

            return $this->redirect($retour);
        }

        return $this->render('medecin/ordonnance/saisir.html.twig', [
            'formulaire' => $formulaire,
            'ordonnance' => $ordonnance,
            'urlRetour' => $retour,
        ]);
    }
}
