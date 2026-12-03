<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Token;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Range;

class TokenType extends AbstractType
{
    /**
     * Construction du formulaire.
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('label', TextType::class, [
            'required' => true,
        ])->add('tag', TextType::class, [
            'required' => true,

            'help' => "Le tag est un marqueur permettant d'utiliser ce jeton dans LarpManager",
        ])->add('description', TextareaType::class, [
            'required' => true,
            'attr' => [
                'class' => 'tinymce',
                'rows' => 9,
            ],
        ])->add('anneesAge', IntegerType::class, [
            'label' => 'Années d\'âge',
            'empty_data' => '0',
            'help' => 'Ajoutées à l\'âge réel du personnage. Négatif : le rajeunit.',
            'constraints' => [new Range(min: -1000, max: 1000)],
        ])->add('anneesEsperance', IntegerType::class, [
            'label' => 'Années d\'espérance de vie',
            'empty_data' => '0',
            'help' => 'Ajoutées à l\'âge de la mort de vieillesse. Négatif : la mort vient plus tôt.',
            'constraints' => [new Range(min: -1000, max: 1000)],
        ]);
    }

    /**
     * Définition de la classe d'entité concernée.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Token::class,
            // TinyMce Hide the text field. It's break the form Submit because autovalidate can't allow it
            // Reason : the user can't fill a hidden field, so it's couldn't be "required"
            'attr' => [
                'novalidate' => 'novalidate',
            ],
        ]);
    }

    /*
     * Nom du formlaire.
     */
}
