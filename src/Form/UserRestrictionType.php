<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Restriction;
use App\Entity\User;
use App\Repository\RestrictionRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Choix des restrictions alimentaires dans la liste fermée tenue par la gestion.
 */
class UserRestrictionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $user = $builder->getData();
        $actuelles = $user instanceof User ? $user->getRestrictions()->toArray() : [];

        $builder->add('restrictions', EntityType::class, [
            'required' => false,
            'label' => 'Vos allergies et restrictions alimentaires',
            'multiple' => true,
            'expanded' => true,
            'class' => Restriction::class,
            // Une valeur désactivée reste affichée (et cochée) chez ceux qui l'ont, pour ne pas la perdre en silence
            'query_builder' => static fn (RestrictionRepository $repository) => $repository->createProposeesQueryBuilder($actuelles),
            'choice_label' => 'label',
            'choice_attr' => static fn (Restriction $restriction) => [
                'data-categorie' => $restriction->getCategorie() ?? '',
                'data-code' => $restriction->getCode() ?? '',
            ],
            'constraints' => [new Callback(self::validerChoix(...))],
        ])->add('consentement', CheckboxType::class, [
            'mapped' => false,
            'required' => true,
            'label' => 'J\'accepte que ces informations de santé soient conservées et transmises à la restauration des GN auxquels je participe.',
            'constraints' => [new IsTrue(message: 'Votre accord est nécessaire pour enregistrer vos restrictions.')],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }

    /**
     * Au moins un choix (« Aucune » en est un), et « Aucune » ne se combine pas avec une restriction.
     *
     * @param iterable<Restriction>|null $restrictions
     */
    public static function validerChoix(?iterable $restrictions, ExecutionContextInterface $context): void
    {
        $choix = null === $restrictions ? [] : [...$restrictions];
        if ([] === $choix) {
            $context->addViolation('Cochez au moins une case, « Aucune restriction » si vous n\'en avez pas.');

            return;
        }

        $aucune = array_filter($choix, static fn (Restriction $r) => $r->isAucune());
        if ([] !== $aucune && \count($choix) > 1) {
            $context->addViolation('« Aucune restriction » ne peut pas être cochée avec une autre restriction.');
        }
    }
}
