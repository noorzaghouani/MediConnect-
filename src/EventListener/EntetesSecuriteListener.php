<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

#[AsEventListener]
final readonly class EntetesSecuriteListener
{
    private const array CSP = [
        "default-src 'self'",
        "script-src 'self'",
        "style-src 'self' https://fonts.googleapis.com",
        "font-src 'self' https://fonts.gstatic.com",
        "img-src 'self' data:",
        "object-src 'none'",
        "base-uri 'none'",
        "form-action 'self'",
        "frame-ancestors 'none'",
    ];

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $entetes = $event->getResponse()->headers;
        $entetes->set('X-Content-Type-Options', 'nosniff');
        $entetes->set('X-Frame-Options', 'DENY');
        $entetes->set('Referrer-Policy', 'same-origin');
        $entetes->set('Permissions-Policy', 'camera=(), geolocation=(), microphone=()');
        $entetes->set('Content-Security-Policy', implode('; ', self::CSP));
        if ($event->getRequest()->hasPreviousSession()) {
            $entetes->addCacheControlDirective('no-store');
        }
    }
}
