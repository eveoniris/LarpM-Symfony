<?php

declare(strict_types=1);

namespace App\Form\Personnage;

use App\Entity\PersonnagesReligions;
use App\Entity\ReligionLevel;
use App\Repository\ReligionLevelRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

class PersonnageReligionType extends AbstractType
{
    /**
     * Construction du formulaire.
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('religionLevel', EntityType::class, [
            'required' => true,
            'label' => 'Votre degré de fanatisme',
            'class' => ReligionLevel::class,
            'choice_label' => 'label',
            // un prêtre sans religion Fervent ni Fanatique ne voit que ces deux niveaux
            'query_builder' => static fn (ReligionLevelRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('rl')
                ->where('rl.index >= :minimum')
                ->setParameter('minimum', $options['niveau_minimum'])
                ->orderBy('rl.id', 'ASC'),
            'choice_attr' => static fn (ReligionLevel $level): array => ['data-niveau' => $level->getLabel()],
            'placeholder' => '— Choisir un degré —',
            'attr' => ['data-confirm-choice-target' => 'select', 'data-confirm-choice-name' => 'level'],
            'constraints' => [new NotBlank(message: 'Veuillez choisir un degré de fanatisme.')],
        ]);
    }

    /**
     * Définition de l'entité concerné.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PersonnagesReligions::class,
            'niveau_minimum' => 1,
        ]);
        $resolver->setAllowedTypes('niveau_minimum', 'int');
    }

    /*
     * Nom du formulaire.
     */
}
