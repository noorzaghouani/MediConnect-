<?php

namespace App\Controller\Admin;

use App\Entity\Medecin;
use App\Entity\User;
use App\Service\CompteService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/compte/{id:compte<\d+>}')]
class CompteController extends AbstractController
{
    #[Route('/desactiver', name: 'app_admin_desactiver_compte', methods: ['POST'])]
    #[IsCsrfTokenValid('desactiver_compte')]
    public function desactiver(User $compte, CompteService $comptes): Response
    {
        $annules = $comptes->desactiver($compte);
        $this->addFlash('success', \sprintf(
            'Le compte de %s est désactivé. Rendez-vous à venir annulés : %d.',
            $compte->getNomComplet(),
            $annules,
        ));

        return $this->retourListe($compte);
    }

    #[Route('/reactiver', name: 'app_admin_reactiver_compte', methods: ['POST'])]
    #[IsCsrfTokenValid('reactiver_compte')]
    public function reactiver(User $compte, CompteService $comptes): Response
    {
        $comptes->reactiver($compte);
        $this->addFlash('success', \sprintf('Le compte de %s est réactivé.', $compte->getNomComplet()));

        return $this->retourListe($compte);
    }

    private function retourListe(User $compte): Response
    {
        return $this->redirectToRoute($compte instanceof Medecin ? 'app_admin_medecins' : 'app_admin_patients');
    }
}
