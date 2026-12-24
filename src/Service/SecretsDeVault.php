<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\EnvVarLoaderInterface;

final readonly class SecretsDeVault implements EnvVarLoaderInterface
{
    public function __construct(private string $fichier = '/run/secrets/app/app.json')
    {
    }

    public function loadEnvVars(): array
    {
        return is_file($this->fichier)
            ? (array) json_decode((string) file_get_contents($this->fichier), true, flags: \JSON_THROW_ON_ERROR)
            : [];
    }
}
