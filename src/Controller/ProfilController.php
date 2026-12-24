<?php

namespace App\Controller;

use App\Entity\User;
use App\Enum\MotifDuCode;
use App\Form\ProfilType;
use App\Security\CodeParEmail;
use App\Security\EspacePersonnel;
use App\Service\ProfilService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class ProfilController extends AbstractController
{
    #[Route('/profil', name: 'app_profil', methods: ['GET', 'POST'])]
    public function modifier(
        Request $request,
        #[CurrentUser] User $utilisateur,
        ProfilService $profils,
        CodeParEmail $codes,
        EspacePersonnel $espacePersonnel,
    ): Response {
        $formulaire = $this->createForm(ProfilType::class, $utilisateur);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $nouveauMotDePasse = $formulaire->get('nouveauMotDePasse')->getData();
            $nouvelleAdresse = $profils->enregistrer($utilisateur, $nouveauMotDePasse);
            if (null !== $nouveauMotDePasse) {
                $request->getSession()->migrate(true);
            }
            if (null === $nouvelleAdresse) {
                $this->addFlash('success', 'Profil mis à jour avec succès !');
            } elseif ($codes->demander(MotifDuCode::NouvelleAdresse, $utilisateur, $nouvelleAdresse)) {
                return $this->redirectToRoute('app_profil_adresse');
            } else {
                $this->addFlash('error', "Votre adresse email n'a pas été changée : aucun email n'a pu partir vers la nouvelle.");
            }

            return $this->redirect($espacePersonnel->urlDe($utilisateur));
        }

        if ($formulaire->isSubmitted()) {
            $profils->abandonner($utilisateur);
        }

        return $this->render('profil/modifier.html.twig', [
            'formulaire' => $formulaire,
            'espace' => $espacePersonnel->nomDe($utilisateur),
            'urlRetour' => $espacePersonnel->urlDe($utilisateur),
        ]);
    }

    public function fenetre(): Response
    {
        return $this->render('profil/_fenetre.html.twig', [
            'formulaire' => $this->createForm(ProfilType::class, $this->getUser(), ['action' => $this->generateUrl('app_profil')]),
        ]);
    }
}
