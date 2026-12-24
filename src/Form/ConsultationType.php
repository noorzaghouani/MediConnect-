<?php

namespace App\Form;

use App\Entity\Consultation;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ConsultationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('motif', null, [
                'label' => 'Motif de consultation',
                'attr' => ['rows' => 2, 'placeholder' => 'Ex: Consultation de suivi, Douleurs abdominales...'],
            ])
            ->add('symptomes', null, [
                'label' => 'Symptômes',
                'attr' => ['rows' => 2, 'placeholder' => 'Fièvre, toux, fatigue, maux de tête...'],
            ])
            ->add('allergies', null, [
                'label' => 'Allergies',
                'attr' => ['rows' => 2, 'placeholder' => 'Allergies médicamenteuses, alimentaires...'],
            ])
            ->add('tension', null, [
                'label' => 'Tension artérielle',
                'help' => 'mmHg',
                'attr' => ['placeholder' => '120/80', 'title' => 'Par exemple 120/80'],
            ])
            ->add('temperature', null, [
                'label' => 'Température',
                'help' => '°C',
                'html5' => true,
                'scale' => 1,
                'attr' => Consultation::TEMPERATURE + ['step' => '0.1', 'placeholder' => '37.0'],
            ])
            ->add('frequenceCardiaque', null, [
                'label' => 'Fréquence cardiaque',
                'help' => 'bpm',
                'attr' => Consultation::FREQUENCE_CARDIAQUE + ['placeholder' => '72'],
            ])
            ->add('diagnostic', null, [
                'label' => 'Diagnostic',
                'attr' => ['rows' => 4, 'placeholder' => 'Diagnostic médical détaillé'],
            ])
            ->add('observations', null, [
                'label' => 'Observations & Recommandations',
                'attr' => ['rows' => 3, 'placeholder' => 'Observations complémentaires, recommandations...'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Consultation::class]);
    }
}
