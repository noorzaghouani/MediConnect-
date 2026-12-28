<?php

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;

final class RegleMetierException extends \DomainException
{
    public readonly TranslatableMessage $texte;

    public function __construct(string $modele, array $valeurs = [], ?\Throwable $previous = null)
    {
        $enFrancais = array_map(static fn (mixed $valeur): mixed => $valeur instanceof TranslatableMessage ? $valeur->getMessage() : $valeur, $valeurs);
        parent::__construct(strtr($modele, $enFrancais), previous: $previous);
        $this->texte = new TranslatableMessage($modele, $valeurs);
    }
}
