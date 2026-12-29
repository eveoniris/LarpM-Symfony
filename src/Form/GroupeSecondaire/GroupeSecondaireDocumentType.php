<?php

declare(strict_types=1);

namespace App\Form\GroupeSecondaire;

use App\Entity\Document;
use App\Entity\SecondaryGroup;
use App\Repository\DocumentRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Documents d'un groupe secondaire, sur le modèle de ceux des groupes.
 *
 * @extends AbstractType<SecondaryGroup>
 */
class GroupeSecondaireDocumentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('documents', EntityType::class, [
            'label' => 'Choisissez les documents possédés par le groupe',
            'multiple' => true,
            'expanded' => true,
            'required' => false,
            'by_reference' => false,
            'class' => Document::class,
            'choice_label' => 'identity',
            'query_builder' => static fn (DocumentRepository $er) => $er->createQueryBuilder('d')->orderBy('d.code', 'ASC'),
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SecondaryGroup::class]);
    }
}
