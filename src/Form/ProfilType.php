<?php

namespace App\Form;

use App\Entity\Administrateur;
use App\Entity\Medecin;
use App\Entity\User;
use App\Validator\MotDePasseActuel;
use App\Validator\TelephoneTunisien;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ProfilType extends AbstractType
{
    private const string CHANGEMENT_SENSIBLE = 'changement_sensible';
    private const string ADRESSE_ACTUELLE = 'adresse_actuelle';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $compte = $builder->getData();
        $identiteVerifiee = $compte instanceof Medecin && $compte->isEstVerifie();

        $builder
            ->add('nom', null, ['label' => 'Nom', 'disabled' => $identiteVerifiee])
            ->add('prenom', null, ['label' => 'Prénom', 'disabled' => $identiteVerifiee])
            ->add('telephone', TelType::class, ['label' => 'Téléphone', 'attr' => TelephoneTunisien::attributsHtml()]);

        if ($compte instanceof Medecin || $compte instanceof Administrateur) {
            $builder
                ->setAttribute(self::ADRESSE_ACTUELLE, $compte->getEmail())
                ->add('email', null, ['label' => 'Email']);
        }
        if ($compte instanceof Medecin) {
            $builder->add('specialite', SpecialiteType::class, ['disabled' => $identiteVerifiee]);
        }

        $builder
            ->add('motDePasseActuel', PasswordType::class, [
                'label' => 'Mot de passe actuel',
                'mapped' => false,
                'required' => false,
                'attr' => ['placeholder' => '••••••••', 'autocomplete' => 'current-password'],
                'constraints' => [new MotDePasseActuel(groups: [self::CHANGEMENT_SENSIBLE])],
            ])
            ->add('nouveauMotDePasse', NouveauMotDePasseType::class, [
                'required' => false,
                'libelle' => 'Nouveau mot de passe',
                'libelle_confirmation' => 'Confirmer le mot de passe',
                'indication' => '••••••••',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'validation_groups' => static fn (FormInterface $form): array => self::estSensible($form)
                ? ['Default', self::CHANGEMENT_SENSIBLE]
                : ['Default'],
        ]);
    }

    private static function estSensible(FormInterface $form): bool
    {
        return null !== $form->get('nouveauMotDePasse')->getData()
            || ($form->has('email') && $form->get('email')->getData() !== $form->getConfig()->getAttribute(self::ADRESSE_ACTUELLE));
    }
}
