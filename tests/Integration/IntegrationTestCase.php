<?php

namespace App\Tests\Integration;

use App\Tests\Support\BaseDeDonnees;
use App\Tests\Support\Fabrique;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreFlushEventArgs;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class IntegrationTestCase extends WebTestCase
{
    protected Fabrique $fabrique;

    protected function setUp(): void
    {
        BaseDeDonnees::vider(self::entityManager());
        self::getContainer()->get('cache.tentatives')->clear();
        $this->fabrique = new Fabrique(self::entityManager(...));
    }

    protected static function entityManager(): EntityManagerInterface
    {
        return self::service(EntityManagerInterface::class);
    }

    protected static function service(string $classe): object
    {
        $service = self::getContainer()->get($classe);
        self::assertInstanceOf($classe, $service);

        return $service;
    }

    protected function pendantLEnregistrement(\Closure $action, string $moment = Events::preFlush): void
    {
        self::entityManager()->getEventManager()->addEventListener($moment, new class($action) {
            public function __construct(private ?\Closure $action)
            {
            }

            public function preFlush(PreFlushEventArgs $evenement): void
            {
                $this->agir($evenement->getObjectManager());
            }

            public function prePersist(PrePersistEventArgs $evenement): void
            {
                $this->agir($evenement->getObjectManager());
            }

            private function agir(EntityManagerInterface $entityManager): void
            {
                [$action, $this->action] = [$this->action, null];
                $action?->__invoke($entityManager->getConnection());
            }
        });
    }

    protected static function relire(object $entite): object
    {
        $classe = $entite::class;
        $identifiant = self::entityManager()->getClassMetadata($classe)->getIdentifierValues($entite);
        self::entityManager()->clear();
        $relue = self::entityManager()->find($classe, $identifiant);
        self::assertNotNull($relue, "$classe n'existe plus en base.");

        return $relue;
    }

    protected static function compter(string $classe): int
    {
        return self::entityManager()->getRepository($classe)->count();
    }
}
