<?php

namespace App\Form;

use App\Entity\Speciality;
use App\Repository\SpecialityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SpecialiteType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => 'Spécialité',
            'class' => Speciality::class,
            'choice_label' => 'nom',
            'choice_translation_domain' => 'messages',
            'query_builder' => static fn (SpecialityRepository $specialites): QueryBuilder => $specialites
                ->createQueryBuilder('s')
                ->orderBy('s.nom'),
        ]);
    }

    public function getParent(): string
    {
        return EntityType::class;
    }
}
