<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function trouverParAdresse(string $adresse): ?User
    {
        $compte = $this->findOneBy(['email' => $adresse]);

        return $compte instanceof User && 0 === strcasecmp($compte->getUserIdentifier(), $adresse) ? $compte : null;
    }

    public function findInscriptionsAbandonnees(string $adresse, \DateTimeImmutable $limite): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.adresseConfirmee = false')
            ->andWhere('u.email = :adresse OR u.createdAt < :limite')
            ->setParameter('adresse', $adresse)
            ->setParameter('limite', $limite)
            ->getQuery()
            ->getResult();
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Le type "%s" n\'est pas pris en charge.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }
}
