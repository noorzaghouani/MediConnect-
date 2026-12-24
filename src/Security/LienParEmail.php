<?php

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Signature\Exception\ExpiredSignatureException;
use Symfony\Component\Security\Core\Signature\Exception\InvalidSignatureException;
use Symfony\Component\Security\Core\Signature\SignatureHasher;

final readonly class LienParEmail
{
    public const string CONFIRMATION = 'app_confirmer_adresse';
    public const string MOT_DE_PASSE = 'app_nouveau_mot_de_passe';

    public const array PARAMETRES = ['id' => '\d{1,10}', 'fin' => '\d{1,10}'];

    public function __construct(
        private UserRepository $utilisateurs,
        private UrlGeneratorInterface $urlGenerator,
        private PropertyAccessorInterface $proprietes,
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private string $secret,
        #[Autowire(env: 'DEFAULT_URI')]
        private string $adresseDuSite,
    ) {
    }

    public function vers(string $route, array $parametres = []): string
    {
        return rtrim($this->adresseDuSite, '/').$this->urlGenerator->generate($route, $parametres);
    }

    public function creer(string $route, User $compte, int $duree): string
    {
        $fin = time() + $duree;

        return $this->vers($route, [
            'id' => $compte->getId(),
            'fin' => $fin,
            'signature' => $this->signataire($route)->computeSignatureHash($compte, $fin),
        ]);
    }

    public function compteDe(string $route, int $id, int $fin, string $signature): ?User
    {
        $compte = $this->utilisateurs->find($id);
        if (!$compte instanceof User) {
            return null;
        }

        try {
            $this->signataire($route)->verifySignatureHash($compte, $fin, $signature);
        } catch (ExpiredSignatureException|InvalidSignatureException) {
            return null;
        }

        return $compte;
    }

    private function signataire(string $route): SignatureHasher
    {
        return new SignatureHasher($this->proprietes, ['password'], $this->secret, purpose: $route);
    }
}
