<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\EtatCivil;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class EtatCivilType extends AbstractType
{
    /** Aide de saisie : nomme les lecteurs du champ, à tenir à jour avec les pages qui l'affichent. */
    public const string AIDE_PROBLEME_MEDICAUX = 'Allergie grave, pathologie importante ou traitement à connaître avant une prise en charge. Facultatif. Lu par les organisateurs, les scénaristes et les responsables d\'inter-jeu, et imprimé sur des fiches papier. Signalez-le aussi au poste de secours ou à une personne de confiance.';

    /**
     * Construction du formulaire.
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom civil',
                'required' => true,
                'attr' => [
                    'placeholder' => 'Nom civil',
                ],
            ])
            ->add('prenom', TextType::class, [
                'label' => 'Prénom civil',
                'required' => true,
                'attr' => [
                    'placeholder' => 'Prénom civil',
                ],
            ])
            ->add('prenom_usage', TextType::class, [
                'label' => "Nom d'usage",
                'required' => false,
                'attr' => [
                    'placeholder' => "Nom d'usage",
                ],
            ])
            ->add('date_naissance', DateType::class, [
                'label' => 'Date de naissance',
                'required' => true,
                'years' => range(1900, 2020),
            ])
            ->add('telephone', TextType::class, [
                'label' => 'Numéro de téléphone',
                'required' => true,
                'attr' => [
                    'placeholder' => 'Numéro de téléphone',
                ],
            ])
            ->add('probleme_medicaux', TextareaType::class, [
                'label' => 'Problèmes médicaux',
                'required' => false,
                'help' => self::AIDE_PROBLEME_MEDICAUX,
            ])
            ->add('personne_a_prevenir', TextType::class, [
                'label' => 'Personne à prévenir en cas d\'urgence',
                'required' => true,
                'attr' => [
                    'placeholder' => 'Nom et prénom',
                ],
            ])
            ->add('tel_pap', TextType::class, [
                'label' => 'Numéro de téléphone de la personne à prévenir',
                'required' => true,
                'attr' => [
                    'placeholder' => 'Numéro de téléphone',
                ],
            ])
            ->add('fedegn', TextType::class, [
                'label' => 'Numéro de carte FédéGN',
                'required' => false,
                'attr' => [
                    'placeholder' => 'votre numéro de carte GN ou GN+',
                ],
            ]);
    }

    /**
     * Définition de l'entité concerné.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => EtatCivil::class,
        ]);
    }

    /*
     * Nom du formulaire.
     */
}
