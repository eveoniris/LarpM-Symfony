<?php

declare(strict_types=1);

namespace App\Form\Personnage;

use App\Entity\Lignee;
use App\Entity\Personnage;
use App\Enum\FiliationVisibilite;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotNull;

/** Saisie d'un héritier depuis la fiche de son parent. */
class DescendantType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('heritier', EntityType::class, [
                'label' => 'Héritier',
                'class' => Personnage::class,
                'autocomplete' => true,
                'placeholder' => 'Choisir un personnage',
                'choice_label' => static fn (Personnage $personnage): string => $personnage->getLigneeIdentity(),
                'constraints' => [new NotNull(message: 'Choisissez un héritier.')],
            ])
            ->add('lignee', EntityType::class, [
                'label' => 'Lignée',
                'class' => Lignee::class,
                'autocomplete' => true,
                'required' => false,
                'query_builder' => static fn (EntityRepository $repository) => $repository
                    ->createQueryBuilder('p')
                    ->orderBy('p.nom', 'ASC'),
                'help' => 'Ignorée si l\'héritier a déjà une lignée.',
            ])
            ->add('visibilite', EnumType::class, [
                'label' => 'Visibilité de cette filiation',
                'class' => FiliationVisibilite::class,
                'choice_label' => static fn (FiliationVisibilite $visibilite): string => $visibilite->getLabel(),
                'data' => FiliationVisibilite::PUBLIC,
                'help' => 'Secret : seuls ce parent et l\'héritier le voient. Scénaristes seulement : caché aux joueurs.',
            ]);
    }
}
