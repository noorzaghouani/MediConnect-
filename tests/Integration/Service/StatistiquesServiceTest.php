<?php

namespace App\Tests\Integration\Service;

use App\Service\StatistiquesService;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Chiffres du tableau de bord')]
final class StatistiquesServiceTest extends IntegrationTestCase
{
    public function testTableauDeBord(): void
    {
        $cardiologie = $this->fabrique->specialite('Cardiologie');
        $medecin = $this->fabrique->medecin(specialite: $cardiologie);
        $this->fabrique->medecin(specialite: $cardiologie);
        $this->fabrique->medecin(verifie: false, specialite: $cardiologie);
        $patient = $this->fabrique->patient();
        foreach (['today', 'today', '-2 days', '-10 days'] as $jour) {
            $this->fabrique->consultation($patient, $medecin, date: "$jour 08:00");
        }

        $chiffres = self::service(StatistiquesService::class)->tableauDeBord();

        self::assertSame(3, $chiffres['medecins']);
        self::assertSame(1, $chiffres['patients']);
        self::assertSame(4, $chiffres['consultations']);
        self::assertSame(2, $chiffres['consultationsDuJour']);
        self::assertSame(['Cardiologie' => 2], $chiffres['parSpecialite']);
        self::assertSame([0, 0, 0, 0, 1, 0, 2], array_values($chiffres['parJour']));
        self::assertSame(new \DateTimeImmutable()->format('Y-m-d'), array_key_last($chiffres['parJour']));
    }
}
