<?php

namespace App\Validator;

use App\Entity\User;
use App\Security\LimiteurDeTentatives;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

final class MotDePasseActuelValidator extends ConstraintValidator
{
    public function __construct(
        private readonly Security $security,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly LimiteurDeTentatives $limiteur,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        $compte = $this->security->getUser();
        if (!$compte instanceof User) {
            throw new \LogicException('Personne n\'est connecté : il n\'y a pas de mot de passe à vérifier.');
        }

        $minutes = $this->limiteur->compter('mot-de-passe-actuel', (string) $compte->getId());
        if ($minutes > 0) {
            $this->context->addViolation(LimiteurDeTentatives::message($minutes));
        } elseif (!$this->hasher->isPasswordValid($compte, (string) $value)) {
            $this->context->addViolation('Mot de passe actuel incorrect.');
        }
    }
}
