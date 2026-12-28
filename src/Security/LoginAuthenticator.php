<?php

namespace App\Security;

use App\Entity\Administrateur;
use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\User;
use App\Enum\MotifDuCode;
use App\Repository\UserRepository;
use App\Service\InscriptionService;
use App\Validator\MotDePasseFort;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\PasswordUpgradeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

class LoginAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    public const string LOGIN_ROUTE = 'app_login';

    public const string ACTION = 'connexion';

    public const string LIEN_OUVERT = 'lien_de_confirmation_ouvert';

    private const int MAXIMUM_PAR_RESEAU = 25;

    private const int MAXIMUM_PAR_COMPTE = 20;

    private const string COMPTE_VISE = 'compte_vise';

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly EspacePersonnel $espacePersonnel,
        private readonly UserRepository $utilisateurs,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly LimiteurDeTentatives $limiteur,
        private readonly InscriptionService $inscriptions,
        private readonly CodeParEmail $codes,
    ) {
    }

    public function authenticate(Request $request): Passport
    {
        $saisie = $request->getPayload();
        $email = trim($saisie->getString('email'));
        $motDePasse = $saisie->getString('_password');

        $this->limiter($email, LimiteurDeTentatives::reseau($request));
        if ('' === $email || '' === $motDePasse || max(\strlen($email), \strlen($motDePasse)) > MotDePasseFort::LONGUEUR_MAX) {
            throw new BadCredentialsException('Adresse email ou mot de passe absent, ou trop long.');
        }
        $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $email);

        $passeport = new Passport(new UserBadge($email, fn (): ?User => $this->charger($email, $motDePasse)), new PasswordCredentials($motDePasse), [
            new CsrfTokenBadge('authenticate', $saisie->getString('_csrf_token')),
            new PasswordUpgradeBadge($motDePasse, $this->utilisateurs),
        ]);
        $passeport->setAttribute(self::LIEN_OUVERT, $request->getSession()->get(self::LIEN_OUVERT));
        $passeport->setAttribute(self::COMPTE_VISE, $this->limiteur->compter('connexion-compte', mb_strtolower($email), self::MAXIMUM_PAR_COMPTE) > 0);

        return $passeport;
    }

    public function createToken(Passport $passport, string $firewallName): TokenInterface
    {
        $compte = $passport->getUser();
        if ($compte instanceof User && $compte->isActif() && $passport->hasBadge(PasswordCredentials::class)) {
            if (!$compte->isAdresseConfirmee()) {
                $this->confirmerLAdresse($compte, $passport->getAttribute(self::LIEN_OUVERT));
            } elseif ($compte instanceof Medecin || $compte instanceof Administrateur || $passport->getAttribute(self::COMPTE_VISE)) {
                $this->renforcerLEmpreinte($compte, $passport);
                $this->demanderUnCode($compte);
            }
        }

        return parent::createToken($passport, $firewallName);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        $reseau = LimiteurDeTentatives::reseau($request);
        $this->limiteur->oublier(self::ACTION, self::auteur($token->getUserIdentifier(), $reseau));
        $this->limiteur->rendre('connexion-reseau', $reseau);
        $this->codes->abandonner();

        return new RedirectResponse(
            $this->getTargetPath($request->getSession(), $firewallName)
            ?? $this->espacePersonnel->urlDe($token->getUser())
        );
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return $exception instanceof CodeRequisException
            ? new RedirectResponse($this->urlGenerator->generate('app_login_code'))
            : parent::onAuthenticationFailure($request, $exception);
    }

    protected function getLoginUrl(Request $request): string
    {
        return $this->urlGenerator->generate(self::LOGIN_ROUTE);
    }

    private function limiter(string $email, string $reseau): void
    {
        $minutes = $this->limiteur->compter(self::ACTION, self::auteur($email, $reseau))
            ?: $this->limiteur->compter('connexion-reseau', $reseau, self::MAXIMUM_PAR_RESEAU);

        if ($minutes > 0) {
            throw new TooManyLoginAttemptsAuthenticationException($minutes);
        }
    }

    public static function auteur(string $email, string $reseau): string
    {
        return mb_strtolower($email).'|'.$reseau;
    }

    private function charger(string $email, #[\SensitiveParameter] string $motDePasse): ?User
    {
        $compte = $this->utilisateurs->trouverParAdresse($email);
        if (null === $compte) {
            $this->hasher->hashPassword(new Patient(), $motDePasse);
        }

        return $compte;
    }

    private function confirmerLAdresse(User $compte, mixed $lienOuvert): void
    {
        if ($lienOuvert === $compte->getId()) {
            $this->inscriptions->confirmer($compte);

            return;
        }

        throw new CustomUserMessageAuthenticationException($this->inscriptions->envoyerLeLien($compte)
            ? "Votre adresse n'est pas encore confirmée. Ouvrez sur cet appareil le lien que nous venons de vous envoyer."
            : "Votre adresse n'est pas encore confirmée, et l'email n'a pas pu être envoyé. Réessayez dans quelques minutes.");
    }

    private function demanderUnCode(User $compte): never
    {
        if (!$this->codes->demander(MotifDuCode::Connexion, $compte)) {
            throw new CustomUserMessageAuthenticationException("Votre code n'a pas pu être envoyé. Réessayez dans quelques minutes.");
        }

        throw new CodeRequisException();
    }

    private function renforcerLEmpreinte(User $compte, Passport $passport): void
    {
        $badge = $passport->getBadge(PasswordUpgradeBadge::class);
        if ($badge instanceof PasswordUpgradeBadge && $this->hasher->needsRehash($compte)) {
            $this->utilisateurs->upgradePassword(
                $compte,
                $this->hasher->hashPassword($compte, $badge->getAndErasePlaintextPassword()),
            );
        }
    }
}
