<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Age;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AgeType extends AbstractType
{
    /**
     * Construction du formulaire.
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('label', TextType::class, [
                'required' => true,
            ])
            ->add('description', TextareaType::class, [
                'required' => false,
            ])
            ->add('enableCreation', ChoiceType::class, [
                'required' => true,
                'choices' => ['Oui' => true, 'Non' => false],
                'label' => 'Disponible lors de la création d\'un personnage',
            ])
            ->add('bonus', IntegerType::class, [
                'label' => 'XP en bonus',
                'required' => true,
            ])
            ->add('minimumValue', IntegerType::class, [
                'label' => 'Age de départ',
                'required' => true,
            ])
            ->add('immortel', ChoiceType::class, [
                'required' => true,
                'choices' => ['Non' => false, 'Oui' => true],
                'label' => 'Immortel : pas de mort de vieillesse, et la tranche est conservée quel que soit l\'âge réel',
            ]);
    }

    /**
     * Définition de la classe d'entité concernée.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => Age::class,
        ]);
    }

    /*
     * Nom du formlaire.
     */
}
