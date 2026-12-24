<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Disponibilite;
use App\Entity\Medecin;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('Créneau d’un médecin')]
final class DisponibiliteTest extends TestCase
{
    public function testUnCreneauNeSeTerminePasAvantDAvoirCommence(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Disponibilite(new Medecin(), new \DateTimeImmutable('tomorrow 10:00'), new \DateTimeImmutable('tomorrow 10:00'));
    }

    public function testUnCreneauEstPasseDesQuIlACommence(): void
    {
        $ouvert = static fn (string $debut): Disponibilite => new Disponibilite(
            new Medecin(),
            new \DateTimeImmutable($debut),
            new \DateTimeImmutable($debut)->modify('+20 minutes'),
        );

        self::assertTrue($ouvert('-1 minute')->estPasse());
        self::assertFalse($ouvert('+1 minute')->estPasse());
    }
}
