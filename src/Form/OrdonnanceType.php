<?php

namespace App\Form;

use App\Entity\Ordonnance;
use App\Entity\Patient;
use App\Repository\PatientRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

class OrdonnanceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $ordonnance = $builder->getData();
        if (!$ordonnance instanceof Ordonnance) {
            throw new \LogicException('Ce formulaire a besoin de l\'ordonnance à remplir.');
        }

        $medecin = $ordonnance->getMedecin();
        if (null === $ordonnance->getId() && null !== $medecin) {
            $builder->add('patient', EntityType::class, [
                'label' => 'Patient',
                'class' => Patient::class,
                'choice_label' => static fn (Patient $patient): string => $patient->getNomListe(),
                'placeholder' => '-- Choisir un patient --',
                'query_builder' => static fn (PatientRepository $patients): QueryBuilder => $patients->consultesPar($medecin),
            ]);
        }

        $builder->add('lignes', CollectionType::class, [
            'label' => false,
            'entry_type' => LigneOrdonnanceType::class,
            'entry_options' => ['label' => false],
            'allow_add' => true,
            'allow_delete' => true,
            'by_reference' => false,
            'error_bubbling' => false,
        ]);

        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $evenement): void {
            $saisie = (array) $evenement->getData();
            $saisie['lignes'] = array_filter((array) ($saisie['lignes'] ?? []), is_int(...), \ARRAY_FILTER_USE_KEY);
            $evenement->setData($saisie);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Ordonnance::class]);
    }
}
