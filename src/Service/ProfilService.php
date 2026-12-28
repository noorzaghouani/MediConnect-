<?php

namespace App\Service;

use App\Entity\User;
use App\Enum\Langue;
use App\Exception\RegleMetierException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final readonly class ProfilService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MotDePasseService $motsDePasse,
        private Courrier $courrier,
        private LoggerInterface $auditLogger,
    ) {
    }

    public function enregistrer(User $compte, #[\SensitiveParameter] ?string $nouveauMotDePasse): ?string
    {
        $demandee = $compte->getUserIdentifier();
        $actuelle = $this->entityManager->getUnitOfWork()->getOriginalEntityData($compte)['email'];
        $compte->setEmail($actuelle);

        $this->entityManager->flush();
        $this->auditLogger->info('Profil modifié', ['compte' => $compte->getId()]);

        if (null !== $nouveauMotDePasse) {
            $this->motsDePasse->changer($compte, $nouveauMotDePasse);
        }

        return $demandee === $actuelle ? null : $demandee;
    }

    public function changerLangue(User $compte, Langue $langue): void
    {
        if ($compte->getLangue() !== $langue) {
            $compte->setLangue($langue);
            $this->entityManager->flush();
        }
    }

    public function abandonner(User $compte): void
    {
        $this->entityManager->refresh($compte);
    }

    public function changerAdresse(User $compte, string $nouvelle): void
    {
        $ancienne = $compte->getUserIdentifier();
        $compte->setEmail($nouvelle);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            $compte->setEmail($ancienne);

            throw new RegleMetierException('Il existe déjà un compte avec cette adresse email.', previous: $exception);
        }

        $this->auditLogger->info('Adresse changée', ['compte' => $compte->getId()]);
        $this->courrier->envoyer($ancienne, 'Votre adresse email a été changée', 'adresse_modifiee');
    }
}
