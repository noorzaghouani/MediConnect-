<?php

namespace App\Form;

use App\Validator\MotDePasseFort;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class NouveauMotDePasseType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['libelle', 'libelle_confirmation', 'indication']);
        $resolver->setDefaults([
            'type' => PasswordType::class,
            'mapped' => false,
            'invalid_message' => 'Les mots de passe ne correspondent pas.',
            'first_options' => static fn (Options $options): array => [
                'label' => $options['libelle'],
                'attr' => ['placeholder' => $options['indication']] + MotDePasseFort::attributsHtml(),
            ],
            'second_options' => static fn (Options $options): array => [
                'label' => $options['libelle_confirmation'],
                'attr' => ['placeholder' => $options['indication'], 'autocomplete' => 'new-password'],
            ],
            'constraints' => static fn (Options $options): array => self::regles((bool) $options['required']),
        ]);
    }

    public function getParent(): string
    {
        return RepeatedType::class;
    }

    private static function regles(bool $obligatoire): array
    {
        return $obligatoire
            ? [new Assert\NotNull(message: 'Veuillez entrer un mot de passe.'), new MotDePasseFort()]
            : [new MotDePasseFort()];
    }
}
