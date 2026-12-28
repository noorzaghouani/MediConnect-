<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;

#[AsEventListener(priority: 16)]
final readonly class DureeDeSessionListener
{
    private const int INACTIVITE = 30 * 60;

    private const int DUREE_MAX = 12 * 3600;

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !$event->getRequest()->hasPreviousSession()) {
            return;
        }

        $session = $event->getRequest()->getSession();
        $session->start();
        $dates = $session->getMetadataBag();
        if (time() - $dates->getLastUsed() > self::INACTIVITE || time() - $dates->getCreated() > self::DUREE_MAX) {
            $session->invalidate();
        }
    }
}
