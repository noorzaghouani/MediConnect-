<?php

namespace App\Tests\Unit\Twig;

use App\Repository\MedecinRepository;
use App\Twig\MediConnectExtension;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('Compléments de Twig')]
final class MediConnectExtensionTest extends TestCase
{
    public function testLesDatesSontEcritesEnFrancais(): void
    {
        $extension = new MediConnectExtension(self::createStub(MedecinRepository::class));

        self::assertSame('mardi 22 décembre 2026', $extension->dateFrancaise(new \DateTimeImmutable('2026-12-22'), 'EEEE d MMMM y'));
    }
}
