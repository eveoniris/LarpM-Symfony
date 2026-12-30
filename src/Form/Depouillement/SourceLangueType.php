<?php

declare(strict_types=1);

namespace App\Form\Depouillement;

use App\Enum\LangueSourceType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;

/**
 * Source d'une langue apprise : une valeur de LangueSourceType, ou « Autre » avec un texte libre. La donnée reste une seule chaîne :
 * vide = apprise en jeu, code de LangueSourceType, ou le texte précisé.
 */
class SourceLangueType extends AbstractType
{
    private const string AUTRE = 'autre';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $choix = [];
        foreach (LangueSourceType::getLabels() as $valeur => $libelle) {
            // « Apprise en jeu » est le choix vide ; « Admin » désigne un ajout fait hors dépouillement.
            if (\in_array($valeur, [LangueSourceType::JEU->value, LangueSourceType::ADMIN->value], true)) {
                continue;
            }

            $choix[$libelle] = $valeur;
        }

        $choix['Autre'] = self::AUTRE;

        $builder
            ->add('type', ChoiceType::class, [
                'label' => 'Origine de l\'apprentissage',
                'choices' => $choix,
                'required' => false,
                'placeholder' => LangueSourceType::JEU->getLabel(),
            ])
            ->add('precision', TextType::class, [
                'label' => 'Précision (pour « Autre »)',
                'required' => false,
                'empty_data' => '',
                'constraints' => [new Length(max: 45)],
                'attr' => ['maxlength' => 45, 'placeholder' => 'Par exemple : récompense de quête'],
            ])
            ->addModelTransformer(
                new CallbackTransformer(static function (mixed $source): array {
                    $source = trim((string) $source);
                    if ('' === $source || LangueSourceType::JEU->value === $source) {
                        return ['type' => null, 'precision' => ''];
                    }

                    if (LangueSourceType::ADMIN->value !== $source && null !== LangueSourceType::tryFrom($source)) {
                        return ['type' => $source, 'precision' => ''];
                    }

                    return ['type' => self::AUTRE, 'precision' => $source];
                }, static function (mixed $saisie): string {
                    $type = (string) ($saisie['type'] ?? '');
                    $precision = trim((string) ($saisie['precision'] ?? ''));

                    if (self::AUTRE === $type && '' === $precision) {
                        throw new TransformationFailedException('Source « Autre » sans précision.');
                    }

                    if ('' !== $type && self::AUTRE !== $type && '' !== $precision) {
                        throw new TransformationFailedException('Précision sans « Autre ».');
                    }

                    return self::AUTRE === $type || '' === $type ? $precision : $type;
                }),
            );
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'invalid_message' => 'Choisissez « Autre » et précisez la source, ou choisissez une source de la liste sans précision.',
        ]);
    }
}
