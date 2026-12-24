<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Medecin;
use App\Entity\Ordonnance;
use App\Tests\Support\Fabrique;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('Ordonnance')]
final class OrdonnanceTest extends TestCase
{
    public function testLesLignesRemplacentLAncienTexte(): void
    {
        $ordonnance = new Ordonnance(new Medecin());
        new \ReflectionProperty(Ordonnance::class, 'ancienTexte')->setValue($ordonnance, 'Repos');

        $ligne = Fabrique::ligne('Paracétamol 500mg');
        $ordonnance->addLigne($ligne)->addLigne($ligne);

        self::assertCount(1, $ordonnance->getLignes());
        self::assertSame($ordonnance, $ligne->getOrdonnance());
        self::assertNull($ordonnance->getAncienTexte());
        self::assertCount(0, $ordonnance->removeLigne($ligne)->getLignes());
    }
}
