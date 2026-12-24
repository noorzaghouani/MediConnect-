<?php

namespace App\Form;

use App\Form\Model\PlageHoraire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PlageHoraireType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('date', JourType::class)
            ->add('heureDebut', TimeType::class, [
                'label' => 'Heure de début',
                'help' => 'Ex : 09:00',
                'input' => 'datetime_immutable',
            ])
            ->add('heureFin', TimeType::class, [
                'label' => 'Heure de fin',
                'help' => 'Ex : 17:20',
                'input' => 'datetime_immutable',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PlageHoraire::class,
            'error_mapping' => ['debut' => 'heureDebut', 'fin' => 'heureFin'],
        ]);
    }
}
