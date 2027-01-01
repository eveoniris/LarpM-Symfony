<?php

declare(strict_types=1);

namespace App\Form\Personnage;

use App\Entity\Age;
use App\Entity\Classe;
use App\Entity\Genre;
use App\Entity\Personnage;
use App\Entity\Territoire;
use App\Repository\ClasseRepository;
use App\Repository\TerritoireRepository;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

class PersonnageType extends AbstractType
{
    public function __construct(
        private readonly ClasseRepository $classeRepository,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'required' => true,
                'label' => '',
                // Une saisie d'espaces vaut vide : sans cela le mapping échoue (500) avant la validation.
                'empty_data' => '',
                'constraints' => [new NotBlank()],
            ])
            ->add('surnom', TextType::class, [
                'required' => false,
                'label' => '',
            ])
            ->add('age', EntityType::class, [
                'required' => true,
                'label' => '',
                'class' => Age::class,
                'choice_label' => 'label',
                'query_builder' => static function (EntityRepository $er) {
                    $qb = $er->createQueryBuilder('a');
                    $qb->andWhere('a.enableCreation = true');

                    return $qb;
                },
            ]);
        // Année de naissance facultative, dans la tranche d'âge choisie (vérifiée par CreationPersonnageService)
        if (null !== $options['annee_naissance']) {
            $builder->add('anneeNaissance', IntegerType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Année de naissance',
                'help' => $options['annee_naissance'],
            ]);
        }

        $builder
            ->add('genre', EntityType::class, [
                'required' => true,
                'label' => '',
                'class' => Genre::class,
                'choice_label' => 'label',
            ])
            ->add('territoire', EntityType::class, [
                'required' => true,
                'label' => 'Votre origine',
                'class' => Territoire::class,
                'choice_label' => 'nom',
                'placeholder' => '— Choisir une origine —',
                'constraints' => [new NotBlank(message: 'Veuillez choisir une origine.')],
                'query_builder' => static function (TerritoireRepository $er) {
                    $qb = $er->createQueryBuilder('t');
                    $qb->andWhere('t.territoire IS NULL AND t.allowed_in_character_creation = true');
                    $qb->orderBy('t.nom', 'ASC');

                    return $qb;
                },
            ])
            ->add('intrigue', ChoiceType::class, [
                'required' => true,
                'choices' => ['Oui' => true, 'Non' => false],
                'label' => 'Participer aux intrigues',
            ])
            ->add('sensible', ChoiceType::class, [
                'required' => true,
                'choices' => ['Non' => false, 'Oui' => true],
                'label' => 'Personnage sensible',
            ])
            ->add('bracelet', ChoiceType::class, [
                'required' => true,
                'choices' => ['Non' => false, 'Oui' => true],
                'label' => 'Possédez-vous votre propre bracelet pour les langues du jeu ?',
            ])
            ->add('classe', EntityType::class, [
                'required' => true,
                'label' => 'Classes disponibles',
                'choice_label' => 'label',
                'class' => Classe::class,
                'choices' => $this->classeRepository->findAllCreation(),
                'placeholder' => '— Choisir une classe —',
                'constraints' => [new NotBlank(message: 'Veuillez choisir une classe.')],
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Valider le personnage',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Personnage::class,
            'annee_naissance' => null,
        ]);
        $resolver->setAllowedTypes('annee_naissance', ['null', 'string']);
    }
}
