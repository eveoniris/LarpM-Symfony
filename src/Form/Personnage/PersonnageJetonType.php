<?php

declare(strict_types=1);

namespace App\Form\Personnage;

use App\Entity\Token;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;

/** Pose d'un jeton sur un personnage : effet par défaut du jeton, ou effet propre à ce personnage. */
class PersonnageJetonType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('token', EntityType::class, [
                'class' => Token::class,
                'choice_label' => 'label',
                'label' => 'Jeton',
                'constraints' => [new NotNull()],
            ])
            ->add('anneesAge', IntegerType::class, [
                'required' => false,
                'label' => 'Années d\'âge',
                'help' => 'Vide : effet par défaut du jeton. Négatif : rajeunit. La tranche d\'âge suit l\'âge réel.',
                'constraints' => [new Range(min: -1000, max: 1000)],
            ])
            ->add('anneesEsperance', IntegerType::class, [
                'required' => false,
                'label' => 'Années d\'espérance de vie',
                'help' => 'Vide : effet par défaut du jeton. Négatif : la mort de vieillesse vient plus tôt.',
                'constraints' => [new Range(min: -1000, max: 1000)],
            ])
            ->add('motif', TextType::class, [
                'required' => false,
                'label' => 'Motif',
                'help' => 'Par exemple : coincé dans une instance temporelle.',
                'constraints' => [new Length(max: 255)],
            ])
            ->add('save', SubmitType::class, ['label' => 'Poser le jeton']);
    }
}
