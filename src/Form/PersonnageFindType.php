<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Classe;
use App\Entity\Competence;
use App\Entity\Espece;
use App\Entity\Gn;
use App\Entity\Groupe;
use App\Entity\Langue;
use App\Entity\Religion;
use App\Entity\Territoire;
use App\Entity\User;
use App\Repository\ClasseRepository;
use App\Repository\CompetenceRepository;
use App\Repository\EspeceRepository;
use App\Repository\GroupeRepository;
use App\Repository\LangueRepository;
use App\Repository\ReligionRepository;
use App\Repository\TerritoireRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * LarpManager\Form\PersonnageFindForm.
 *
 * @author kevin
 */
class PersonnageFindType extends AbstractType
{
    /**
     * Construction du formulaire.
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('value', TextType::class, [
                'required' => false,
                'label' => 'Recherche',
                'attr' => [
                    'placeholder' => 'Votre recherche',
                    'aria-label' => '...',
                ],
            ])
            ->add('type', ChoiceType::class, [
                'required' => false,
                'choices' => [
                    'Tous les champs' => '',
                    'Numéro' => 'id',
                    'Nom' => 'nom',
                    'Pseudo' => 'pseudo',
                ],
                'label' => 'Type',
                'attr' => [
                    'aria-label' => '...',
                ],
            ])
            ->add('religion', EntityType::class, [
                'required' => false,
                'label' => '	Par religion : ',
                'placeholder' => 'Filtrer par religion',
                'class' => Religion::class,
                'choice_label' => 'label',
                'query_builder' => static fn (ReligionRepository $er) => $er->createQueryBuilder('r')->orderBy('r.label', 'ASC'),
            ])
            ->add('competence', EntityType::class, [
                'required' => false,
                'label' => '	Par compétence : ',
                'placeholder' => 'Filtrer par compétence',
                'class' => Competence::class,
                'choice_label' => 'label',
                'query_builder' => static fn (CompetenceRepository $cr) => $cr->getQueryBuilderFindAllOrderedByLabel(),
            ])
            ->add('classe', EntityType::class, [
                'required' => false,
                'label' => '	Par classe : ',
                'placeholder' => 'Filtrer par classe',
                'class' => Classe::class,
                'choice_label' => 'label',
                'query_builder' => static fn (ClasseRepository $er) => $er->getQueryBuilderFindAllOrderedByLabel(),
            ])
            ->add('groupe', EntityType::class, [
                'required' => false,
                'label' => '	Par groupe : ',
                'placeholder' => 'Filtrer par groupe',
                'class' => Groupe::class,
                'choice_label' => 'nom',
                'query_builder' => static fn (GroupeRepository $gr) => $gr->createQueryBuilder('gr')->orderBy('gr.nom', 'ASC'),
            ])
            ->add('gn', EntityType::class, [
                'required' => false,
                'label' => 'Par participation à un GN : ',
                'placeholder' => 'Participation à un GN',
                'class' => Gn::class,
                'choice_label' => 'label',
                'query_builder' => static fn (EntityRepository $er) => $er->createQueryBuilder('gn')->orderBy('gn.id', 'DESC'),
            ])
            ->add('vivant', ChoiceType::class, [
                'required' => false,
                'label' => 'Filtrer par statut',
                'placeholder' => 'Filtrer par statut',
                'choices' => [
                    'Vivants' => 'vivants',
                    'Morts' => 'morts',
                ],
            ])
            ->add('bracelet', ChoiceType::class, [
                'required' => false,
                'label' => 'Filtrer par bracelet',
                'placeholder' => 'Filtrer par bracelet',
                'choices' => [
                    'Avec bracelet' => 'oui',
                    'Sans bracelet' => 'non',
                ],
            ])
            ->add('langue', EntityType::class, [
                'required' => false,
                'label' => 'Par langue : ',
                'placeholder' => 'Filtrer par langue',
                'class' => Langue::class,
                'choice_label' => 'label',
                'query_builder' => static fn (LangueRepository $lr) => $lr->createQueryBuilder('l')->orderBy('l.label', 'ASC'),
            ])
            ->add('origine', EntityType::class, [
                'required' => false,
                'label' => 'Par origine : ',
                'placeholder' => 'Filtrer par origine',
                'class' => Territoire::class,
                'choice_label' => 'nom',
                'query_builder' => static fn (TerritoireRepository $tr) => $tr->createQueryBuilder('t')->andWhere('t.territoire IS NULL')->orderBy('t.nom', 'ASC'),
            ])
            ->add('espece', EntityType::class, [
                'required' => false,
                'label' => 'Par espèce : ',
                'placeholder' => 'Filtrer par espèce',
                'class' => Espece::class,
                'choice_label' => 'nom',
                'query_builder' => static fn (EspeceRepository $er) => $er->createQueryBuilder('e')->orderBy('e.nom', 'ASC'),
            ])
            ->add('scenariste', EntityType::class, [
                'required' => false,
                'label' => 'Par scénariste : ',
                'placeholder' => 'Filtrer par scénariste',
                'class' => User::class,
                'choice_label' => 'identity',
                'query_builder' => static fn (UserRepository $ur) => $ur->createQueryBuilder('u')->join('u.groupeRelatedByScenaristeIds', 'g')->orderBy('u.username', 'ASC'),
            ]);
    }

    /**
     * Définition de l'entité concernée.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_protection' => false,
        ]);
    }

    /*
     * Nom du formulaire.
     */
}
