<?php

namespace App\Validator;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints as Assert;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class FichierJoint extends Assert\Compound
{
    public const array EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];
    public const int TAILLE_MAX_MO = 5;

    public static function aide(): TranslatableMessage
    {
        return new TranslatableMessage('Formats acceptés : PDF, JPG, PNG (%d Mo maximum)', ['%d' => self::TAILLE_MAX_MO]);
    }

    public static function attributsHtml(): array
    {
        return ['accept' => '.'.implode(',.', self::EXTENSIONS), 'data-taille-max' => self::TAILLE_MAX_MO * 1_000_000];
    }

    protected function getConstraints(array $options): array
    {
        $tropLourd = \sprintf('Fichier trop volumineux (%d Mo maximum).', self::TAILLE_MAX_MO);

        return [
            new Assert\File(
                maxSize: self::TAILLE_MAX_MO.'M',
                extensions: self::EXTENSIONS,
                maxSizeMessage: $tropLourd,
                extensionsMessage: 'Format non autorisé. Formats acceptés : PDF, JPG, PNG.',
                mimeTypesMessage: 'Le contenu du fichier ne correspond pas à un PDF, un JPG ou un PNG.',
                disallowEmptyMessage: 'Le fichier est vide.',
                uploadIniSizeErrorMessage: $tropLourd,
            ),
        ];
    }
}
