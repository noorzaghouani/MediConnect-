<?php

namespace App\EventListener;

use App\Entity\User;
use App\Enum\Langue;
use App\Service\ProfilService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

final readonly class LangueListener
{
    public function __construct(private ProfilService $profils)
    {
    }

    #[AsEventListener(priority: 100)]
    public function appliquer(RequestEvent $event): void
    {
        $requete = $event->getRequest();
        $requete->setLocale(Langue::choisie($requete->cookies->getString(Langue::TEMOIN))->value);
    }

    #[AsEventListener]
    public function retenir(LoginSuccessEvent $event): void
    {
        $compte = $event->getUser();
        if (!$compte instanceof User) {
            return;
        }

        $choix = $event->getRequest()->cookies->getString(Langue::TEMOIN);
        if ('' !== $choix) {
            $this->profils->changerLangue($compte, Langue::choisie($choix));
        } else {
            $event->getResponse()?->headers->setCookie($compte->getLangue()->temoin());
        }
    }
}
