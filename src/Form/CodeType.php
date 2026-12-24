<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

class CodeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('code', TextType::class, [
                'label' => 'Code à 6 chiffres',
                'attr' => [
                    'placeholder' => '000000',
                    'inputmode' => 'numeric',
                    'autocomplete' => 'one-time-code',
                    'autofocus' => true,
                ],
                'constraints' => [new Assert\NotBlank(message: 'Entrez le code reçu par email.')],
            ])
            ->add('valider', SubmitType::class, ['label' => 'Valider', 'attr' => ['class' => 'btn-primary w-100']])
            ->add('renvoyer', SubmitType::class, [
                'label' => 'Renvoyer le code',
                'validation_groups' => false,
                'attr' => ['class' => 'btn-link', 'formnovalidate' => true],
            ]);
    }
}
