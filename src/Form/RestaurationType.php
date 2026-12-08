<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Restauration;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class RestaurationType extends AbstractType
{
    /**
     * Construction du formulaire.
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('label', TextType::class, [
            'required' => true,
            'label' => 'Label',
        ])->add('description', TextareaType::class, [
            'required' => false,
            'label' => 'Description',
            'empty_data' => '',
            'attr' => [
                'class' => 'tinymce',
                'row' => 9,
            ],
        ])->add('bonEnveloppe', CheckboxType::class, [
            'required' => false,
            'label' => 'Bon à mettre dans l\'enveloppe du joueur',
            'help' => 'Coché : le bon figure sur la fiche d\'enveloppe du personnage et dans les synthèses d\'enveloppes.',
        ]);
    }

    /**
     * Définition de l'entité concerné.
     */
    public function setDefaultOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Restauration::class,
            'attr' => [
                'novalidate' => 'novalidate',
            ],
        ]);
    }

    /*
     * Nom du formulaire.
     */
}
