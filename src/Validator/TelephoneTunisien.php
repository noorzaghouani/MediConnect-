<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraints as Assert;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class TelephoneTunisien extends Assert\Compound
{
    public const string MOTIF = '(\+|00)216\s?[2-9](\s?\d){7}';

    public const int LONGUEUR_MAX = 20;

    public const string MESSAGE = 'Le téléphone doit être un numéro tunisien, par exemple +216 20 123 456.';

    public static function attributsHtml(): array
    {
        return [
            'maxlength' => self::LONGUEUR_MAX,
            'pattern' => self::MOTIF,
            'title' => self::MESSAGE,
            'placeholder' => '+216 20 123 456',
            'autocomplete' => 'tel',
        ];
    }

    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Length(max: self::LONGUEUR_MAX),
            new Assert\Regex(pattern: '/^'.self::MOTIF.'$/', message: self::MESSAGE),
        ];
    }
}
