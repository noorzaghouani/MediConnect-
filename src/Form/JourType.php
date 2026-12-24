<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\OptionsResolver\OptionsResolver;

class JourType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => 'Date',
            'input' => 'datetime_immutable',
            'attr' => ['min' => new \DateTimeImmutable('today')->format('Y-m-d')],
        ]);
    }

    public function getParent(): string
    {
        return DateType::class;
    }
}
