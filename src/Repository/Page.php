<?php

namespace App\Repository;

use Doctrine\ORM\Query;
use Doctrine\ORM\Tools\Pagination\Paginator;

final readonly class Page
{
    public const int TAILLE = 15;

    private function __construct(
        public array $elements,
        public int $numero,
        public int $nombreDePages,
        public int $total,
    ) {
    }

    public static function depuis(Query $requete, int $numero): self
    {
        $resultats = new Paginator($requete, fetchJoinCollection: false);
        $total = \count($resultats);
        $nombreDePages = max(1, (int) ceil($total / self::TAILLE));
        $numero = max(1, min($numero, $nombreDePages));
        $resultats->getQuery()->setFirstResult(($numero - 1) * self::TAILLE)->setMaxResults(self::TAILLE);

        return new self(iterator_to_array($resultats, false), $numero, $nombreDePages, $total);
    }
}
