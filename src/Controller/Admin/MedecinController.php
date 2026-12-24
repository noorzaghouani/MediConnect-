<?php

namespace App\Controller\Admin;

use App\Entity\Medecin;
use App\Entity\Speciality;
use App\Exception\RegleMetierException;
use App\Repository\MedecinRepository;
use App\Repository\SpecialityRepository;
use App\Service\CompteService;
use App\Service\DiplomeStorage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin')]
class MedecinController extends AbstractController
{
    #[Route('/medecins', name: 'app_admin_medecins', methods: ['GET'])]
    public function liste(
        MedecinRepository $medecins,
        #[MapQueryParameter] string $q = '',
        #[MapQueryParameter] int $page = 1,
    ): Response {
        return $this->render('admin/medecins.html.twig', [
            'page' => $medecins->rechercher($q, $page),
            'recherche' => $q,
        ]);
    }

    #[Route('/demandes', name: 'app_admin_demandes', methods: ['GET'])]
    public function demandes(MedecinRepository $medecins, SpecialityRepository $specialites): Response
    {
        return $this->render('admin/demandes.html.twig', [
            'demandes' => $medecins->findEnAttente(),
            'specialites' => $specialites->findBy([], ['nom' => 'ASC']),
        ]);
    }

    #[Route('/medecin/{id:medecin<\d+>}/valider', name: 'app_admin_valider_medecin', methods: ['POST'])]
    #[IsCsrfTokenValid('valider_medecin')]
    public function valider(Medecin $medecin, Request $request, SpecialityRepository $specialites, CompteService $comptes): Response
    {
        $choix = (int) $request->getPayload()->getString('specialite');
        $specialite = $specialites->find($choix) ?? $medecin->getSpecialite();
        if (!$specialite instanceof Speciality) {
            throw new RegleMetierException('Choisissez la spécialité du médecin avant de le valider.');
        }

        $comptes->valider($medecin, $specialite);
        $this->addFlash('success', 'Médecin validé avec succès.');

        return $this->redirectToRoute('app_admin_dashboard');
    }

    #[Route('/medecin/{id:medecin<\d+>}/refuser', name: 'app_admin_refuser_medecin', methods: ['POST'])]
    #[IsCsrfTokenValid('refuser_medecin')]
    public function refuser(Medecin $medecin, CompteService $comptes): Response
    {
        $comptes->refuser($medecin);
        $this->addFlash('warning', 'Demande médecin refusée et supprimée.');

        return $this->redirectToRoute('app_admin_dashboard');
    }

    #[Route('/medecin/{id:medecin<\d+>}/diplome', name: 'app_admin_medecin_diplome', methods: ['GET'])]
    public function diplome(Medecin $medecin, DiplomeStorage $diplomes): BinaryFileResponse
    {
        $fichier = null === $medecin->getDiplome() ? null : $diplomes->trouver($medecin->getDiplome());
        if (null === $fichier) {
            throw $this->createNotFoundException('Diplôme introuvable.');
        }

        return $this->file($fichier);
    }
}
