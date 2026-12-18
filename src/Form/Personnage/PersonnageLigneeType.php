<?php

declare(strict_types=1);

namespace App\Form\Personnage;

use App\Entity\Lignee;
use App\Entity\Personnage;
use App\Enum\FiliationVisibilite;
use App\Repository\LigneeRepository;
use App\Repository\PersonnageRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PersonnageLigneeType extends AbstractType
{
    /**
     * Construction du formulaire.
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('parent1', EntityType::class, [
            'label' => 'Choisissez le Parent Male ou Ambigüe du personnage',
            'expanded' => false,
            'required' => false,
            'autocomplete' => true,
            'class' => Personnage::class,
            'choice_label' => static fn (Personnage $personnage) => $personnage->getLigneeIdentity(),
            'query_builder' => static fn (PersonnageRepository $pr) => $pr->getFindGenderQueryBuilder(1, 3), // Men or ambigous
        ])->add('parent2', EntityType::class, [
            'label' => 'Choisissez le Parent Femelle ou Ambigüe du personnage',
            'expanded' => false,
            'required' => false,
            'autocomplete' => true,
            'empty_data' => null,
            'class' => Personnage::class,
            'choice_label' => static fn (Personnage $personnage) => $personnage->getLigneeIdentity(),
            'query_builder' => static fn (PersonnageRepository $pr) => $pr->getFindGenderQueryBuilder(2, 3), // women or ambigous
        ])->add('lignee', EntityType::class, [
            'label' => 'Choisissez la lignée de votre personnage ',
            'expanded' => false,
            'required' => false,
            'autocomplete' => true,
            'empty_data' => null,
            'class' => Lignee::class,
            'query_builder' => static fn (LigneeRepository $pr) => $pr->createQueryBuilder('p')->orderBy('p.nom', 'ASC'),
        ])->add('parent1Visibilite', EnumType::class, [
            'label' => 'Qui voit le lien avec le parent mâle ou ambigu',
            'class' => FiliationVisibilite::class,
            'choice_label' => static fn (FiliationVisibilite $visibilite): string => $visibilite->getLabel(),
            'help' => "Secret : seuls ce parent et l'enfant le voient. Scénaristes seulement : caché aux joueurs.",
        ])->add('parent2Visibilite', EnumType::class, [
            'label' => 'Qui voit le lien avec le parent femelle ou ambigu',
            'class' => FiliationVisibilite::class,
            'choice_label' => static fn (FiliationVisibilite $visibilite): string => $visibilite->getLabel(),
        ]);
    }

    /**
     * Définition de l'entité concerné.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
    }

    /*
     * Nom du formulaire.
     */
}
