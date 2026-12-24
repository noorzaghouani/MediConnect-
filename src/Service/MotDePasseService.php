<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Security\LienParEmail;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class MotDePasseService
{
    private const int UNE_HEURE = 3600;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $utilisateurs,
        private UserPasswordHasherInterface $hasher,
        private InscriptionService $inscriptions,
        private LienParEmail $liens,
        private Courrier $courrier,
        private LoggerInterface $auditLogger,
    ) {
    }

    public function envoyerLeLien(string $adresse): bool
    {
        $compte = $this->utilisateurs->trouverParAdresse($adresse);
        if (null === $compte || !$compte->isActif()) {
            return $this->courrier->envoyerSurDemande($adresse, 'Aucun compte à cette adresse', 'compte_inconnu');
        }

        return $this->courrier->envoyerSurDemande(
            $compte->getUserIdentifier(),
            'Choisissez un nouveau mot de passe',
            'mot_de_passe_oublie',
            ['lien' => $this->liens->creer(LienParEmail::MOT_DE_PASSE, $compte, self::UNE_HEURE)],
        );
    }

    public function reinitialiser(User $compte, #[\SensitiveParameter] string $motDePasse): void
    {
        if (!$compte->isAdresseConfirmee()) {
            $this->inscriptions->confirmer($compte);
        }
        $this->changer($compte, $motDePasse);
    }

    public function changer(User $compte, #[\SensitiveParameter] string $motDePasse): void
    {
        $this->remplacer($compte, $motDePasse);
        $this->courrier->envoyer($compte->getUserIdentifier(), 'Votre mot de passe a été changé', 'mot_de_passe_modifie');
    }

    public function remplacer(User $compte, #[\SensitiveParameter] string $motDePasse): void
    {
        $compte->setPassword($this->hasher->hashPassword($compte, $motDePasse));
        $this->entityManager->flush();
        $this->auditLogger->info('Mot de passe changé', ['compte' => $compte->getId()]);
    }
}
