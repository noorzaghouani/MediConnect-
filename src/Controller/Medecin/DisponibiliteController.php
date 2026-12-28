<?php

namespace App\Controller\Medecin;

use Symfony\Component\Translation\TranslatableMessage;
use App\Entity\Disponibilite;
use App\Entity\Medecin;
use App\Form\Model\PlageHoraire;
use App\Form\PlageHoraireType;
use App\Repository\DisponibiliteRepository;
use App\Security\Voter\ProprietaireVoter;
use App\Service\DisponibiliteService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/medecin/disponibilites')]
class DisponibiliteController extends AbstractController
{
    #[Route('', name: 'app_medecin_disponibilites', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        #[CurrentUser] Medecin $medecin,
        DisponibiliteRepository $disponibilites,
        DisponibiliteService $service,
    ): Response {
        $plage = new PlageHoraire();
        $formulaire = $this->createForm(PlageHoraireType::class, $plage);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $crees = $service->ouvrir($medecin, $plage);
            $this->addFlash('success', new TranslatableMessage('%d créneau(x) créé(s) avec succès', ['%d' => $crees]));

            return $this->redirectToRoute('app_medecin_disponibilites');
        }

        return $this->render('medecin/disponibilites.html.twig', [
            'formulaire' => $formulaire,
            'creneaux' => $disponibilites->findAVenir($medecin),
        ]);
    }

    #[Route('/{id:creneau<\d+>}/delete', name: 'app_medecin_disponibilite_delete', methods: ['POST'])]
    #[IsCsrfTokenValid('supprimer_creneau')]
    #[IsGranted(ProprietaireVoter::PROPRIETAIRE, 'creneau')]
    public function supprimer(Disponibilite $creneau, DisponibiliteService $service): Response
    {
        $service->supprimer($creneau);
        $this->addFlash('success', 'Disponibilité supprimée avec succès');

        return $this->redirectToRoute('app_medecin_disponibilites');
    }
}
