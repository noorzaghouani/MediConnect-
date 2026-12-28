<?php

namespace App\Tests\Unit\Validator;

use App\Validator\MotDePasseFort;
use App\Validator\TelephoneTunisien;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Validation;

#[TestDox('Mot de passe et téléphone')]
final class ReglesDeSaisieTest extends TestCase
{
    public static function valeurs(): iterable
    {
        $motDePasse = new MotDePasseFort();
        yield 'mot de passe complet' => [$motDePasse, 'Mot-de-passe-1', true];
        yield 'mot de passe avec accents et espaces' => [$motDePasse, 'Été à Tunis 26', true];
        yield 'mot de passe de 11 caractères' => [$motDePasse, 'Mot-de-pas1', false];
        yield 'phrase sans majuscule ni chiffre' => [$motDePasse, 'mon chat dort sur le balcon', true];
        yield 'mot de passe avec le nom du site' => [$motDePasse, 'MediConnect2026!', false];
        yield 'mot de passe avec un mot interdit' => [$motDePasse, 'Motdepasse2026', false];
        yield 'mot de passe très courant' => [$motDePasse, 'Azerty123456!', false];
        yield 'même caractère répété' => [$motDePasse, 'aaaaaaaaaaaaaaaa', false];
        yield 'mot de passe vide' => [$motDePasse, '', false];
        yield 'mot de passe démesuré' => [$motDePasse, 'Aa1-'.str_repeat('x', 4096), false];

        $telephone = new TelephoneTunisien();
        yield 'téléphone avec +216' => [$telephone, '+21620123456', true];
        yield 'téléphone avec 00216 et espaces' => [$telephone, '00216 71 234 567', true];
        yield 'téléphone sans indicatif' => [$telephone, '20123456', false];
        yield 'téléphone d’un autre pays' => [$telephone, '+33612345678', false];
        yield 'téléphone trop court' => [$telephone, '+2162012345', false];
        yield 'téléphone suivi d’un autre texte' => [$telephone, '+21620123456 poste 3', false];
        yield 'téléphone commençant par 0' => [$telephone, '+21600123456', false];
    }

    #[DataProvider('valeurs')]
    public function testValeur(Constraint $regle, string $valeur, bool $acceptee): void
    {
        self::assertSame($acceptee, 0 === \count(Validation::createValidator()->validate($valeur, $regle)));
    }
}
