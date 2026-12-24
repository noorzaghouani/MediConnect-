<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    private const string FUSEAU_HORAIRE = 'Africa/Tunis';

    public function __construct(string $environment, bool $debug)
    {
        date_default_timezone_set(self::FUSEAU_HORAIRE);

        parent::__construct($environment, $debug);
    }
}
