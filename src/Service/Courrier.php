<?php

namespace App\Service;

use App\Enum\Langue;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Security\LimiteurDeTentatives;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Exception\RfcComplianceException;

final readonly class Courrier
{
    public function __construct(
        private MailerInterface $mailer,
        private LimiteurDeTentatives $limiteur,
        private LoggerInterface $logger,
        private TranslatorInterface $traducteur,
        #[Autowire(env: 'EMAIL_EXPEDITEUR')]
        private string $expediteur,
    ) {
    }

    public function envoyer(string $adresse, string $objet, string $gabarit, array $donnees = [], ?Langue $langue = null): bool
    {
        $objet = $this->traducteur->trans($objet, locale: $langue?->value);

        try {
            $this->mailer->send(
                new TemplatedEmail()
                    ->from(new Address($this->expediteur, 'MediConnect'))
                    ->to($adresse)
                    ->subject($objet)
                    ->locale($langue?->value)
                    ->htmlTemplate("emails/$gabarit.html.twig")
                    ->context(['objet' => $objet] + $donnees),
            );
        } catch (TransportExceptionInterface|RfcComplianceException $exception) {
            $this->logger->error("Un email n'a pas pu être envoyé.", ['gabarit' => $gabarit, 'exception' => $exception]);

            return false;
        }

        return true;
    }

    public function envoyerSurDemande(string $adresse, string $objet, string $gabarit, array $donnees = []): bool
    {
        return $this->limiteur->compter("email-$gabarit", mb_strtolower($adresse)) > 0
            || $this->envoyer($adresse, $objet, $gabarit, $donnees);
    }
}
