<?php

namespace App\Controller;

use App\Security\EspacePersonnel;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authentification, EspacePersonnel $espacePersonnel): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirect($espacePersonnel->urlDe($this->getUser()));
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authentification->getLastUsername(),
            'error' => $authentification->getLastAuthenticationError(),
        ]);
    }

    #[Route('/logout', name: 'app_logout', methods: ['GET', 'POST'])]
    public function logout(): never
    {
        throw new \LogicException('Cette adresse est traitée par le pare-feu de Symfony.');
    }
}
