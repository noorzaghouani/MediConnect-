<?php

namespace App\Service;

use App\Validator\FichierJoint;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

abstract readonly class FichierStorage
{
    public function __construct(
        private ValidatorInterface $validator,
        private string $dossier,
    ) {
    }

    public function enregistrer(UploadedFile $fichier): string
    {
        $erreurs = $this->validator->validate($fichier, new FichierJoint());
        if (\count($erreurs) > 0) {
            throw new ValidationFailedException($fichier, $erreurs);
        }

        $nom = bin2hex(random_bytes(16)).'.'.$fichier->guessExtension();
        $fichier->move($this->dossier, $nom);

        return $nom;
    }

    public function supprimer(string $nom): void
    {
        $chemin = $this->trouver($nom);
        if (null !== $chemin) {
            unlink($chemin);
        }
    }

    public function trouver(string $nom): ?string
    {
        $chemin = $this->dossier.'/'.basename($nom);

        return is_file($chemin) ? $chemin : null;
    }
}
