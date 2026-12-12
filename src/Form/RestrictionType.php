<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Restriction;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

/**
 * Valeur de la liste des restrictions alimentaires (gestion par ROLE_GESTION).
 */
class RestrictionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<string> $categories */
        $categories = $options['categories'];

        $builder
            ->add('label', TextType::class, [
                'label' => 'Libellé',
                'constraints' => [new NotBlank(), new Length(max: 90)],
                'attr' => ['maxlength' => 90],
            ])
            ->add('categorie', TextType::class, [
                'label' => 'Catégorie',
                'required' => false,
                'constraints' => [new Length(max: 40)],
                'attr' => ['maxlength' => 40, 'list' => 'restriction-categories'],
                'help' => [] === $categories ? null : 'Catégories existantes : ' . implode(', ', $categories) . '.',
            ])
            ->add('ordre', IntegerType::class, [
                'label' => 'Ordre d\'affichage',
                'empty_data' => '0',
                'constraints' => [new PositiveOrZero()],
                'help' => 'Place la catégorie parmi les autres (le plus petit ordre de ses valeurs compte). Dans une catégorie, les valeurs sont triées par ordre alphabétique. « Aucune » reste en tête et « Autre » à la fin.',
            ])
            ->add('actif', CheckboxType::class, [
                'label' => 'Proposée aux utilisateurs',
                'required' => false,
                'disabled' => $options['valeur_speciale'],
                'help' => $options['valeur_speciale'] ? '« Aucune » et « Autre » sont toujours proposées.' : 'Une valeur retirée reste affichée chez les utilisateurs qui l\'ont déjà choisie.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Restriction::class,
            'categories' => [],
            'valeur_speciale' => false,
        ]);
        $resolver->setAllowedTypes('categories', 'array');
        $resolver->setAllowedTypes('valeur_speciale', 'bool');
    }
}
