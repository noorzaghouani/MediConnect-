<?php

namespace App\Service;

use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\User;
use App\Exception\RegleMetierException;
use App\Repository\UserRepository;
use App\Security\LienParEmail;
use App\Validator\MotDePasseFort;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class InscriptionService
{
    private const int UN_JOUR = 86400;

    private const string CONSERVATION = '-7 days';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $utilisateurs,
        private UserPasswordHasherInterface $hasher,
        private ValidatorInterface $validator,
        private DossierMedicalService $dossiers,
        private DiplomeStorage $diplomes,
        private LienParEmail $liens,
        private Courrier $courrier,
        private LoggerInterface $auditLogger,
    ) {
    }

    public function inscrire(User $compte, #[\SensitiveParameter] string $motDePasse): void
    {
        $this->valider($compte, $motDePasse);
        $this->creer($compte->setPassword($this->hasher->hashPassword($compte, $motDePasse)));
    }

    public function demander(User $compte, #[\SensitiveParameter] string $motDePasse, ?UploadedFile $diplome): bool
    {
        $adresse = $compte->getUserIdentifier();
        $compte->setAdresseConfirmee(false)->setPassword($this->hasher->hashPassword($compte, $motDePasse));
        $this->effacerLesAbandons($adresse);

        $titulaire = $this->utilisateurs->trouverParAdresse($adresse);
        if (null !== $titulaire) {
            return $this->courrier->envoyerSurDemande($titulaire->getUserIdentifier(), 'Vous avez déjà un compte', 'compte_existant');
        }

        try {
            $this->creer($compte, $diplome);
        } catch (RegleMetierException) {
            return true;
        }

        return $this->envoyerLeLien($compte);
    }

    public function envoyerLeLien(User $compte): bool
    {
        return $this->courrier->envoyerSurDemande($compte->getUserIdentifier(), 'Confirmez votre adresse', 'confirmation', [
            'lien' => $this->liens->creer(LienParEmail::CONFIRMATION, $compte, self::UN_JOUR),
        ]);
    }

    public function confirmer(User $compte): void
    {
        $compte->setAdresseConfirmee(true);
        $this->ouvrirLeDossier($compte);
        $this->entityManager->flush();
        $this->auditLogger->info('Adresse confirmée', ['compte' => $compte->getId()]);
    }

    private function valider(User $compte, #[\SensitiveParameter] string $motDePasse): void
    {
        $erreurs = $this->validator->validate($compte);
        $erreurs->addAll($this->validator->validate($motDePasse, new MotDePasseFort()));

        if (\count($erreurs) > 0) {
            throw new ValidationFailedException($compte, $erreurs);
        }
    }

    private function creer(User $compte, ?UploadedFile $diplome = null): void
    {
        if ($compte instanceof Medecin && null !== $diplome) {
            $compte->setDiplome($this->diplomes->enregistrer($diplome));
        }

        $this->entityManager->persist($compte);
        $this->ouvrirLeDossier($compte);

        try {
            $this->entityManager->flush();
        } catch (\Throwable $exception) {
            $this->supprimerLeDiplome($compte);

            throw $exception instanceof UniqueConstraintViolationException
                ? new RegleMetierException('Un compte avec cet email existe déjà.', previous: $exception)
                : $exception;
        }

        $this->auditLogger->info('Compte créé', ['compte' => $compte->getId(), 'type' => $compte::class]);
    }

    private function ouvrirLeDossier(User $compte): void
    {
        if ($compte instanceof Patient && $compte->isAdresseConfirmee()) {
            $this->dossiers->ouvrir($compte);
        }
    }

    private function effacerLesAbandons(string $adresse): void
    {
        $abandons = $this->utilisateurs->findInscriptionsAbandonnees($adresse, new \DateTimeImmutable(self::CONSERVATION));
        foreach ($abandons as $abandon) {
            $this->entityManager->remove($abandon);
        }
        $this->entityManager->flush();

        foreach ($abandons as $abandon) {
            $this->supprimerLeDiplome($abandon);
        }
    }

    private function supprimerLeDiplome(User $compte): void
    {
        if ($compte instanceof Medecin && null !== $compte->getDiplome()) {
            $this->diplomes->supprimer($compte->getDiplome());
        }
    }
}
