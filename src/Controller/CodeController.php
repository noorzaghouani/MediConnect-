<?php

namespace App\Controller;

use App\Entity\User;
use App\Enum\MotifDuCode;
use App\Form\CodeType;
use App\Repository\UserRepository;
use App\Security\CodeParEmail;
use App\Security\DemandeDeCode;
use App\Security\LoginAuthenticator;
use App\Service\ProfilService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class CodeController extends AbstractController
{
    public function __construct(private readonly CodeParEmail $codes)
    {
    }

    #[Route('/login/code', name: 'app_login_code', methods: ['GET', 'POST'])]
    public function connexion(Request $request, UserRepository $utilisateurs, Security $security): Response
    {
        return $this->saisir($request, MotifDuCode::Connexion, static function (DemandeDeCode $demande) use ($utilisateurs, $security): ?Response {
            $compte = $utilisateurs->find($demande->compte);

            return $compte instanceof User && $compte->isActif() ? $security->login($compte, LoginAuthenticator::class, 'main') : null;
        });
    }

    #[Route('/profil/adresse', name: 'app_profil_adresse', methods: ['GET', 'POST'])]
    public function nouvelleAdresse(Request $request, #[CurrentUser] User $utilisateur, ProfilService $profils): Response
    {
        return $this->saisir($request, MotifDuCode::NouvelleAdresse, function (DemandeDeCode $demande) use ($utilisateur, $profils): null {
            $profils->changerAdresse($utilisateur, $demande->adresse);
            $this->addFlash('success', 'Votre nouvelle adresse email est enregistrée.');

            return null;
        });
    }

    private function saisir(Request $request, MotifDuCode $motif, \Closure $suite): Response
    {
        $demande = $this->codes->enAttente($motif);
        if (null === $demande) {
            return $this->redirectToRoute('app_login');
        }

        $formulaire = $this->createForm(CodeType::class);
        $formulaire->handleRequest($request);

        if ($this->codes->accepter($demande, $formulaire)) {
            return $suite($demande) ?? $this->redirectToRoute('app_login');
        }
        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            return $this->redirectToRoute($request->attributes->getString('_route'));
        }

        return $this->render('security/code.html.twig', ['formulaire' => $formulaire, 'adresse' => $demande->adresse]);
    }
}
