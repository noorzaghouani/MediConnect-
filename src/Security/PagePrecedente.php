<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;

final class PagePrecedente
{
    public static function de(Request $request): ?string
    {
        $origine = $request->getSchemeAndHttpHost().'/';
        $precedente = (string) $request->headers->get('referer');

        return str_starts_with($precedente, $origine) && $precedente !== $request->getUri() ? $precedente : null;
    }
}
