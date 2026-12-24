<?php

namespace App\Tests\Unit\Form;

use App\Form\Model\PlageHoraire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

#[TestDox('Plage horaire ouverte par un médecin')]
final class PlageHoraireTest extends TestCase
{
    public function testLaPlageEstDecoupeeEnCreneauxCompletsQuiSeSuivent(): void
    {
        $creneaux = array_map(
            static fn (array $creneau): string => $creneau[0]->format('H:i').'-'.$creneau[1]->format('H:i'),
            $this->plage('tomorrow', '09:00', '10:10')->decouper(20),
        );

        self::assertSame(['09:00-09:20', '09:20-09:40', '09:40-10:00'], $creneaux);
    }

    public function testUnePlageIncompleteNeDonneAucunCreneau(): void
    {
        self::assertSame([], new PlageHoraire()->decouper(20));
    }

    public static function plages(): iterable
    {
        yield 'valide' => ['tomorrow', '09:00', '09:20', []];
        yield 'dans le passé' => ['yesterday', '09:00', '10:00', ['Vous ne pouvez pas créer de disponibilités dans le passé.']];
        yield 'trop courte' => ['tomorrow', '09:00', '09:19', ["L'heure de fin doit être au moins 20 minutes après l'heure de début."]];
        yield 'fin avant le début' => ['tomorrow', '10:00', '09:00', ["L'heure de fin doit être au moins 20 minutes après l'heure de début."]];
    }

    #[DataProvider('plages')]
    public function testValidation(string $jour, string $debut, string $fin, array $messages): void
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $erreurs = $validateur->validate($this->plage($jour, $debut, $fin));

        self::assertSame($messages, array_map(static fn ($erreur): string => (string) $erreur->getMessage(), [...$erreurs]));
    }

    private function plage(string $jour, string $debut, string $fin): PlageHoraire
    {
        $plage = new PlageHoraire();
        $plage->date = new \DateTimeImmutable($jour);
        $plage->heureDebut = new \DateTimeImmutable($debut);
        $plage->heureFin = new \DateTimeImmutable($fin);

        return $plage;
    }
}
