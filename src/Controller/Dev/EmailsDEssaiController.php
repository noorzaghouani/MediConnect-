<?php

namespace App\Controller\Dev;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[When(env: 'dev')]
final readonly class EmailsDEssaiController
{
    private const string A_LIRE = 'emails_d_essai';
    private const int CONSERVES = 20;

    private const string BOUTON = '<a href="/_emails" target="_blank" class="btn btn-warning position-fixed top-0 end-0 m-3">Mode essai : lire l\'email</a>';

    private const string BANDEAU = '<div style="padding: 12px 24px; font: 15px sans-serif; color: #92400e; background: #fef3c7;">'
        .'<strong>Mode essai.</strong> Cet email n\'est pas parti, il se lit seulement ici. Destinataire : %s %s</div>';

    public function __construct(
        #[Autowire(service: 'cache.app')]
        private CacheItemPoolInterface $cache,
        private RequestStack $requestStack,
    ) {
    }

    #[AsEventListener(priority: -100)]
    public function garder(MessageEvent $event): void
    {
        $email = $event->getMessage();
        if ('null://' !== $event->getTransport() || !$email instanceof Email) {
            return;
        }

        $emails = $this->cache->getItem(self::A_LIRE);
        $nouveau = ['destinataire' => $email->getTo()[0]->getAddress(), 'html' => (string) $email->getHtmlBody()];
        $this->cache->save($emails->set(\array_slice([$nouveau, ...$emails->get() ?? []], 0, self::CONSERVES)));

        if ($this->requestStack->getMainRequest()?->hasSession()) {
            $this->requestStack->getSession()->set(self::A_LIRE, true);
        }
    }

    #[Route('/_emails', name: '_emails', methods: ['GET'], env: 'dev')]
    public function lire(Request $request): Response
    {
        $request->getSession()->remove(self::A_LIRE);
        $emails = $this->cache->getItem(self::A_LIRE)->get() ?? [];
        $rang = max(0, $request->query->getInt('rang'));
        if (!isset($emails[$rang])) {
            return new Response("Mode essai : aucun email pour l'instant.", headers: ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $precedent = isset($emails[$rang + 1]) ? \sprintf('— <a href="?rang=%d">Email précédent</a>', $rang + 1) : '';
        $bandeau = \sprintf(self::BANDEAU, htmlspecialchars($emails[$rang]['destinataire']), $precedent);

        return new Response((string) preg_replace('/<body[^>]*>/', '$0'.addcslashes($bandeau, '\\$'), $emails[$rang]['html'], 1));
    }

    #[AsEventListener(priority: -10)]
    public function signaler(ResponseEvent $event): void
    {
        $requete = $event->getRequest();
        $reponse = $event->getResponse();
        if ('_emails' === $requete->attributes->get('_route')) {
            $reponse->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'");
        }

        $page = (string) $reponse->getContent();
        if (str_contains($page, '</body>') && $requete->hasPreviousSession() && $requete->getSession()->has(self::A_LIRE)) {
            $reponse->setContent(str_replace('</body>', self::BOUTON.'</body>', $page));
        }
    }
}
