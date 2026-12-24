<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraints as Assert;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class MotDePasseFort extends Assert\Compound
{
    public const int LONGUEUR_MIN = 12;

    public const int LONGUEUR_MAX = 4096;

    public const string MOTIF = '(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^a-zA-Z\d]).{'.self::LONGUEUR_MIN.',}';

    public const string MESSAGE = 'Le mot de passe doit contenir au moins '.self::LONGUEUR_MIN.' caractères, dont une majuscule, une minuscule, un chiffre et un caractère spécial.';

    public static function attributsHtml(): array
    {
        return [
            'minlength' => self::LONGUEUR_MIN,
            'maxlength' => self::LONGUEUR_MAX,
            'pattern' => self::MOTIF,
            'title' => self::MESSAGE,
            'autocomplete' => 'new-password',
        ];
    }

    protected function getConstraints(array $options): array
    {
        return [
            new Assert\NotBlank(message: self::MESSAGE, allowNull: true),
            new Assert\Length(max: self::LONGUEUR_MAX),
            new Assert\Regex(pattern: '/^'.self::MOTIF.'$/s', message: self::MESSAGE),
        ];
    }
}
