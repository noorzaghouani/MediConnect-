<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class DocumentStorage extends FichierStorage
{
    public function __construct(ValidatorInterface $validator, #[Autowire(param: 'documents_directory')] string $dossier)
    {
        parent::__construct($validator, $dossier);
    }
}
