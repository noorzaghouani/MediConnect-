<?php

namespace App\Tests\Unit\Enum;

use App\Enum\StatutRendezVous;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('Statut d’un rendez-vous')]
final class StatutRendezVousTest extends TestCase
{
    public function testSeulsQuatreChangementsSontPermis(): void
    {
        $permis = [];
        foreach (StatutRendezVous::cases() as $avant) {
            foreach (StatutRendezVous::cases() as $apres) {
                if ($avant->peutDevenir($apres)) {
                    $permis[] = "$avant->value > $apres->value";
                }
            }
        }

        self::assertSame([
            'en_attente > confirme',
            'en_attente > annule',
            'confirme > annule',
            'confirme > termine',
        ], $permis);
    }
}
