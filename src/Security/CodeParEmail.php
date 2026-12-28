<?php

namespace App\Security;

use Symfony\Contracts\Translation\TranslatorInterface;
use App\Entity\User;
use App\Enum\MotifDuCode;
use App\Service\Courrier;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

final readonly class CodeParEmail
{
    private const string SESSION = 'code_par_email';
    private const int MINUTES = 10;

    public function __construct(
        private RequestStack $requestStack,
        private Courrier $courrier,
        private LimiteurDeTentatives $limiteur,
        private ClockInterface $horloge,
        private TranslatorInterface $traducteur,
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    public function demander(MotifDuCode $motif, User $compte, ?string $nouvelleAdresse = null): bool
    {
        return $this->envoyer($motif, (int) $compte->getId(), $nouvelleAdresse ?? $compte->getUserIdentifier());
    }

    public function enAttente(MotifDuCode $motif): ?DemandeDeCode
    {
        $demande = $this->requestStack->getSession()->get(self::SESSION);

        return $demande instanceof DemandeDeCode && $demande->motif === $motif ? $demande : null;
    }

    public function abandonner(): void
    {
        $this->requestStack->getSession()->remove(self::SESSION);
    }

    public function accepter(DemandeDeCode $demande, FormInterface $formulaire): bool
    {
        if (!$formulaire->isSubmitted() || !$formulaire->isValid()) {
            return false;
        }

        $bouton = $formulaire->get('renvoyer');
        $renvoi = $bouton instanceof ClickableInterface && $bouton->isClicked();
        $refus = $renvoi ? $this->renvoyer($demande) : $this->controler($demande, (string) $formulaire->get('code')->getData());

        if (null !== $refus) {
            $formulaire->addError(new FormError($this->traducteur->trans($refus)));
        }

        return !$renvoi && null === $refus;
    }

    private function controler(DemandeDeCode $demande, #[\SensitiveParameter] string $saisie): ?string
    {
        $minutes = $this->limiteur->compter('code', $this->auteur($demande));
        if ($minutes > 0) {
            return $this->limiteur->message($minutes);
        }
        if ($demande->fin <= $this->horloge->now()->getTimestamp()) {
            return 'Ce code a expiré. Demandez-en un nouveau.';
        }
        if (!hash_equals($demande->empreinte, $this->empreinte((string) preg_replace('/\D/', '', $saisie)))) {
            return 'Code incorrect.';
        }

        $this->limiteur->oublier('code', $this->auteur($demande));
        $this->abandonner();

        return null;
    }

    private function renvoyer(DemandeDeCode $demande): ?string
    {
        $minutes = $this->limiteur->compter('renvoi-du-code', $this->auteur($demande));
        if ($minutes > 0) {
            return $this->limiteur->message($minutes);
        }
        if (!$this->envoyer($demande->motif, $demande->compte, $demande->adresse)) {
            return "L'email n'a pas pu être envoyé. Réessayez dans quelques minutes.";
        }

        $session = $this->requestStack->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('success', 'Un nouveau code est parti. Seul le dernier reçu fonctionne.');
        }

        return null;
    }

    private function envoyer(MotifDuCode $motif, int $compte, string $adresse): bool
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', \STR_PAD_LEFT);
        $this->requestStack->getSession()->set(self::SESSION, new DemandeDeCode(
            $motif,
            $compte,
            $adresse,
            $this->empreinte($code),
            $this->horloge->now()->getTimestamp() + 60 * self::MINUTES,
        ));

        return $this->courrier->envoyer($adresse, $motif->objetDeLEmail(), 'code', [
            'code' => $code,
            'minutes' => self::MINUTES,
        ]);
    }

    private function auteur(DemandeDeCode $demande): string
    {
        return $demande->motif->value.'|'.$demande->compte;
    }

    private function empreinte(#[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $code, $this->secret);
    }
}
