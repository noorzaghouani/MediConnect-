<?php

namespace App\Security;

use App\Entity\Medecin;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;

final readonly class AccesMedecinHandler implements AccessDeniedHandlerInterface
{
    public function __construct(
        private Security $security,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function handle(Request $request, AccessDeniedException $accessDeniedException): ?Response
    {
        $utilisateur = $this->security->getUser();

        return $utilisateur instanceof Medecin && !$utilisateur->isEstVerifie()
            ? new RedirectResponse($this->urlGenerator->generate('app_medecin_en_attente'))
            : null;
    }
}
