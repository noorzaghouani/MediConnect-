<?php

namespace App\Controller;

use App\Entity\User;
use App\Enum\Langue;
use App\Security\EspacePersonnel;
use App\Security\PagePrecedente;
use App\Service\ProfilService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

class LangueController extends AbstractController
{
    #[Route('/langue', name: 'app_langue', methods: ['POST'])]
    #[IsCsrfTokenValid('langue')]
    public function __invoke(Request $request, ProfilService $profils, EspacePersonnel $espacePersonnel): RedirectResponse
    {
        $langue = Langue::choisie($request->getPayload()->getString('langue'));
        $compte = $this->getUser();
        if ($compte instanceof User) {
            $profils->changerLangue($compte, $langue);
        }

        $reponse = $this->redirect(PagePrecedente::de($request) ?? $espacePersonnel->urlDe($compte));
        $reponse->headers->setCookie($langue->temoin());

        return $reponse;
    }
}
