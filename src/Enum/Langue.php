<?php

namespace App\Enum;

use Symfony\Component\HttpFoundation\Cookie;

enum Langue: string
{
    case Anglais = 'en';
    case Francais = 'fr';

    public const string TEMOIN = 'langue';

    public static function choisie(string $code): self
    {
        return self::tryFrom($code) ?? self::Anglais;
    }

    public function temoin(): Cookie
    {
        return Cookie::create(self::TEMOIN, $this->value, new \DateTimeImmutable('+1 year'));
    }
}
