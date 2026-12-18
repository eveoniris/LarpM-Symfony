<?php

declare(strict_types=1);

namespace App\Form\Personnage;

use App\Entity\PersonnageLignee;
use App\Enum\FiliationVisibilite;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Visibilité des deux liens d'une filiation existante. Les parents ne sont pas modifiables ici :
 * le choix des parents est filtré par genre et effacerait un parent qui ne correspond pas au filtre.
 *
 * @extends AbstractType<PersonnageLignee>
 */
class PersonnageLigneeVisibiliteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('parent1Visibilite', EnumType::class, [
            'label' => 'Qui voit le lien avec le premier parent',
            'class' => FiliationVisibilite::class,
            'choice_label' => static fn (FiliationVisibilite $visibilite): string => $visibilite->getLabel(),
            'help' => "Secret : seuls ce parent et l'enfant le voient. Scénaristes seulement : caché aux joueurs.",
        ])->add('parent2Visibilite', EnumType::class, [
            'label' => 'Qui voit le lien avec le second parent',
            'class' => FiliationVisibilite::class,
            'choice_label' => static fn (FiliationVisibilite $visibilite): string => $visibilite->getLabel(),
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PersonnageLignee::class]);
    }
}
