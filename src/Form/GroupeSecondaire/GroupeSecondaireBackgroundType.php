<?php

declare(strict_types=1);

namespace App\Form\GroupeSecondaire;

use App\Entity\Gn;
use App\Entity\SecondaryGroupBackground;
use App\Enum\VisibilityType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Background d'un groupe secondaire : le groupe vient de la route, pas du formulaire.
 *
 * @extends AbstractType<SecondaryGroupBackground>
 */
class GroupeSecondaireBackgroundType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', TextType::class, [
                'label' => 'Titre',
                'required' => true,
                'empty_data' => '',
                'attr' => ['maxlength' => 45],
            ])
            ->add('text', TextareaType::class, [
                'label' => 'Contenu',
                'required' => false,
                'attr' => ['class' => 'tinymce', 'rows' => 15],
            ])
            ->add('gn', EntityType::class, [
                'label' => 'GN',
                'required' => true,
                'class' => Gn::class,
                'choice_label' => 'label',
                'placeholder' => 'Choisissez le GN auquel est lié ce background',
                'empty_data' => null,
            ])
            ->add('visibility', EnumType::class, [
                'label' => 'Visibilité',
                'required' => true,
                'class' => VisibilityType::class,
                'choice_label' => static fn (VisibilityType $visibility): string => $visibility->getLabel(),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SecondaryGroupBackground::class,
            'attr' => ['novalidate' => 'novalidate'],
        ]);
    }
}
