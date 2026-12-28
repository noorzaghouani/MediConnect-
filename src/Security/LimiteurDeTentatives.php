<?php

namespace App\Security;

use Symfony\Contracts\Translation\TranslatorInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class LimiteurDeTentatives
{
    public const int MAXIMUM = 5;

    private const int PERIODE = 300;

    public function __construct(
        #[Autowire(service: 'cache.tentatives')]
        private CacheItemPoolInterface $cache,
        #[Autowire('%env(default:kernel.share_dir:APP_PARTAGE)%/tentatives.lock')]
        private string $verrou,
        private ClockInterface $horloge,
        private TranslatorInterface $traducteur,
    ) {
    }

    public function compter(string $action, string $auteur, int $maximum = self::MAXIMUM): int
    {
        $maintenant = $this->horloge->now()->getTimestamp();
        $attente = 0;

        $this->modifier($action, $auteur, static function (array $essais) use ($maintenant, $maximum, &$attente): array {
            $finDuBlocage = \count($essais) < $maximum ? 0 : end($essais) + self::PERIODE;
            if ($finDuBlocage > $maintenant) {
                $attente = (int) ceil(($finDuBlocage - $maintenant) / 60);

                return $essais;
            }

            $recents = array_filter($essais, static fn (int $instant): bool => $instant > $maintenant - self::PERIODE);

            return [...array_values($recents), $maintenant];
        });

        return $attente;
    }

    public function oublier(string $action, string $auteur): void
    {
        $this->modifier($action, $auteur, static fn (): array => []);
    }

    public function rendre(string $action, string $auteur): void
    {
        $this->modifier($action, $auteur, static fn (array $essais): array => \array_slice($essais, 0, -1));
    }

    public function controler(FormInterface $formulaire, string $action, string $auteur): ?Response
    {
        $minutes = $formulaire->isSubmitted() ? $this->compter($action, $auteur) : 0;
        if (0 === $minutes) {
            return null;
        }
        $formulaire->addError(new FormError($this->message($minutes)));

        return new Response(status: Response::HTTP_TOO_MANY_REQUESTS, headers: ['Retry-After' => (string) (60 * $minutes)]);
    }

    public function message(int $minutes): string
    {
        return $this->traducteur->trans('Trop de tentatives. Réessayez dans %d minute%s.', ['%d' => $minutes, '%s' => $minutes > 1 ? 's' : '']);
    }

    public static function reseau(Request $request): string
    {
        return IpUtils::anonymize($request->getClientIp() ?? '0.0.0.0', 0, 8);
    }

    private function modifier(string $action, string $auteur, \Closure $modification): void
    {
        $verrou = fopen($this->verrou, 'c') ?: throw new \RuntimeException('Le compteur de tentatives ne peut pas être verrouillé.');
        flock($verrou, \LOCK_EX);

        try {
            $element = $this->cache->getItem(hash('sha256', $action.'|'.$auteur));
            $this->cache->save($element->set($modification($element->get() ?? []))->expiresAfter(self::PERIODE));
        } finally {
            fclose($verrou);
        }
    }
}
