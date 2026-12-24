<?php

namespace App\Entity;

use App\Repository\PatientRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PatientRepository::class)]
class Patient extends User
{
    public function __construct()
    {
        parent::__construct();
        $this->setRoles(['ROLE_PATIENT']);
    }
}
