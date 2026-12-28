<?php

namespace App\Tests\Unit\Twig;

use App\Repository\MedecinRepository;
use App\Twig\MediConnectExtension;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Translator;

#[TestDox('Compléments de Twig')]
final class MediConnectExtensionTest extends TestCase
{
    #[TestWith(['fr', 'mardi 22 décembre 2026', 'Mardi 22 décembre 2026'])]
    #[TestWith(['en', 'Tuesday 22 December 2026', 'Tuesday 22 December 2026'])]
    public function testLesDatesSontEcritesDansLaLangueChoisie(string $langue, string $date, string $enTeteDeLigne): void
    {
        $extension = new MediConnectExtension(self::createStub(MedecinRepository::class), new Translator($langue));
        $ecrite = $extension->dateEcrite(new \DateTimeImmutable('2026-12-22'), 'EEEE d MMMM y');

        self::assertSame([$date, $enTeteDeLigne], [$ecrite, $extension->majusculeInitiale($ecrite)]);
    }
}
