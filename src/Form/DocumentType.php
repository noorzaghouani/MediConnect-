<?php

namespace App\Form;

use App\Entity\DocumentMedical;
use App\Validator\FichierJoint;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

class DocumentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', TextType::class, [
                'label' => 'Titre',
                'attr' => ['placeholder' => 'Ex : Analyse de sang', 'maxlength' => DocumentMedical::TITRE_MAX],
                'constraints' => [
                    new Assert\NotBlank(message: 'Donnez un titre au document.'),
                    new Assert\Length(max: DocumentMedical::TITRE_MAX, maxMessage: 'Le titre est trop long ({{ limit }} caractères maximum).'),
                ],
            ])
            ->add('fichier', FileType::class, [
                'label' => 'Fichier',
                'help' => FichierJoint::aide(),
                'attr' => FichierJoint::attributsHtml(),
                'constraints' => [new Assert\NotNull(message: 'Choisissez un fichier.'), new FichierJoint()],
            ])
        ;
    }
}
