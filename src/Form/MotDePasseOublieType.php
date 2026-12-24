<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

class MotDePasseOublieType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('email', EmailType::class, [
            'label' => 'Adresse email',
            'attr' => ['placeholder' => 'Entrez votre adresse email', 'autocomplete' => 'username', 'maxlength' => 180, 'autofocus' => true],
            'constraints' => [
                new Assert\NotBlank(message: "L'email est obligatoire."),
                new Assert\Length(max: 180),
                new Assert\Email(message: "L'email {{ value }} n'est pas valide."),
            ],
        ]);
    }
}
