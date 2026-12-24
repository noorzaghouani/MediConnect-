<?php

namespace App\Form;

use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\Speciality;
use App\Entity\User;
use App\Enum\Genre;
use App\Validator\FichierJoint;
use App\Validator\TelephoneTunisien;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class InscriptionType extends AbstractType
{
    public const string PATIENT = 'patient';
    public const string MEDECIN = 'medecin';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('role', ChoiceType::class, [
            'label' => 'Type de compte',
            'mapped' => false,
            'choices' => ['Patient' => self::PATIENT, 'Médecin' => self::MEDECIN],
            'expanded' => true,
            'constraints' => [new Assert\NotNull(message: 'Choisissez un type de compte.')],
        ]);
        $this->ajouterChampsMedecin($builder);
        $this->ajouterIdentite($builder);
        $builder->add('password', NouveauMotDePasseType::class, [
            'libelle' => 'Mot de passe',
            'libelle_confirmation' => 'Confirmation',
            'indication' => 'Saisir votre mdp ici',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'empty_data' => static fn (FormInterface $form): User => self::MEDECIN === $form->get('role')->getData()
                ? new Medecin()
                : new Patient(),
            'validation_groups' => static fn (FormInterface $form): array => [
                'Default',
                User::GROUPE_INSCRIPTION,
                ...($form->getData() instanceof Medecin ? [self::MEDECIN] : []),
            ],
        ]);
    }

    private function ajouterChampsMedecin(FormBuilderInterface $builder): void
    {
        $builder
            ->add('diplome', FileType::class, [
                'label' => 'Diplôme médical',
                'label_attr' => ['class' => 'required'],
                'help' => FichierJoint::aide(),
                'mapped' => false,
                'required' => false,
                'attr' => FichierJoint::attributsHtml(),
                'constraints' => [
                    new Assert\NotNull(message: 'Le diplôme est obligatoire pour un compte médecin.', groups: [self::MEDECIN]),
                    new FichierJoint(),
                ],
            ])
            ->add('specialite', SpecialiteType::class, [
                'label' => 'Spécialité médicale',
                'label_attr' => ['class' => 'required'],
                'placeholder' => 'Sélectionnez votre spécialité',
                'required' => false,
                'getter' => static fn (User $compte): ?Speciality => $compte instanceof Medecin ? $compte->getSpecialite() : null,
                'setter' => static function (User $compte, ?Speciality $specialite): void {
                    if ($compte instanceof Medecin) {
                        $compte->setSpecialite($specialite);
                    }
                },
            ]);
    }

    private function ajouterIdentite(FormBuilderInterface $builder): void
    {
        $builder
            ->add('genre', EnumType::class, [
                'label' => 'Genre',
                'class' => Genre::class,
                'choice_label' => static fn (Genre $genre): string => $genre->libelle(),
                'expanded' => true,
            ])
            ->add('nom', null, [
                'label' => 'Nom',
                'attr' => ['placeholder' => 'Saisir votre nom ici', 'autocomplete' => 'family-name'],
            ])
            ->add('prenom', null, [
                'label' => 'Prénom',
                'attr' => ['placeholder' => 'Saisir votre prénom ici', 'autocomplete' => 'given-name'],
            ])
            ->add('telephone', TelType::class, [
                'label' => 'Téléphone',
                'attr' => TelephoneTunisien::attributsHtml(),
            ])
            ->add('dateNaissance', DateType::class, [
                'label' => 'Date de naissance',
                'input' => 'datetime_immutable',
                'attr' => ['max' => new \DateTimeImmutable(User::AGE_MINIMAL)->format('Y-m-d'), 'autocomplete' => 'bday'],
            ])
            ->add('email', null, [
                'label' => 'Adresse Email',
                'attr' => ['placeholder' => 'Saisir votre email ici', 'autocomplete' => 'email'],
            ]);
    }
}
