<?php

namespace App\Form;

use App\Entity\LigneOrdonnance;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class LigneOrdonnanceType extends AbstractType
{
    public const array SUGGESTIONS = [
        'medicament' => [
            'Paracétamol 500mg', 'Paracétamol 1000mg', 'Ibuprofène 200mg', 'Ibuprofène 400mg', 'Amoxicilline 500mg',
            'Amoxicilline 1g', 'Doliprane 500mg', 'Doliprane 1000mg', 'Oméprazole 20mg', 'Oméprazole 40mg',
            'Azithromycine 250mg', 'Azithromycine 500mg', 'Dexaméthasone 4mg', 'Prednisone 5mg', 'Prednisone 20mg',
            'Loratadine 10mg', 'Cétirizine 10mg', 'Metformine 500mg', 'Metformine 1000mg', 'Atorvastatine 10mg',
            'Atorvastatine 20mg', 'Amlodipine 5mg', 'Amlodipine 10mg',
        ],
        'posologie' => [
            '1/4 comprimé', '1/2 comprimé', '1 comprimé', '2 comprimés', '3 comprimés', '1 gélule', '2 gélules',
            '1 sachet', '2 sachets', '5 ml', '10 ml', '1 cuillère à café', '1 cuillère à soupe',
        ],
        'frequence' => [
            '1 fois par jour', '2 fois par jour', '3 fois par jour', '4 fois par jour', 'Le matin', 'Le soir',
            'Matin et soir', 'Avant les repas', 'Pendant les repas', 'Après les repas', 'Au coucher',
            'Si besoin (max 3x/jour)', 'Si besoin (max 4x/jour)',
        ],
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('medicament', null, ['label' => 'Médicament', 'attr' => ['list' => 'suggestions-medicament', 'placeholder' => 'Paracétamol 500mg']])
            ->add('posologie', null, ['label' => 'Posologie', 'attr' => ['list' => 'suggestions-posologie', 'placeholder' => '1 comprimé']])
            ->add('frequence', null, ['label' => 'Fréquence', 'attr' => ['list' => 'suggestions-frequence', 'placeholder' => '3 fois par jour']])
            ->add('dureeJours', IntegerType::class, [
                'label' => 'Durée (jours)',
                'attr' => LigneOrdonnance::DUREE + ['placeholder' => '7'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => LigneOrdonnance::class]);
    }
}
