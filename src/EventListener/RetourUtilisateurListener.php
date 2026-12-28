<?php

namespace App\EventListener;

use App\Exception\RegleMetierException;
use App\Security\EspacePersonnel;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\LogoutException;

#[AsEventListener(priority: 10)]
final readonly class RetourUtilisateurListener
{
    public function __construct(
        private Security $security,
        private EspacePersonnel $espacePersonnel,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        $message = match (true) {
            $exception instanceof RegleMetierException => $exception->getMessage(),
            $exception instanceof LogoutException && null === $this->security->getUser() => 'Votre session a expiré.',
            $exception instanceof InvalidCsrfTokenException, $exception instanceof LogoutException => 'Token de sécurité invalide.',
            default => null,
        };

        $session = $event->getRequest()->hasSession() ? $event->getRequest()->getSession() : null;
        if (null === $message || !$session instanceof FlashBagAwareSessionInterface) {
            return;
        }

        $session->getFlashBag()->add('error', $message);
        $event->setResponse(new RedirectResponse(
            $this->pagePrecedente($event->getRequest()) ?? $this->espacePersonnel->urlDe($this->security->getUser())
        ));
    }

    private function pagePrecedente(Request $request): ?string
    {
        $origine = $request->getSchemeAndHttpHost().'/';
        $precedente = (string) $request->headers->get('referer');

        return str_starts_with($precedente, $origine) && $precedente !== $request->getUri() ? $precedente : null;
    }
}
