<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Message;
use App\Entity\User;
use App\Enum\AffichageExpediteur;
use App\Repository\UserRepository;
use App\Twig\DestinataireExtension;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class NewMessageType extends AbstractType
{
    public function __construct(
        private readonly DestinataireExtension $destinataires,
    ) {
    }

    /**
     * Construction du formulaire.
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('title', TextType::class, [
            'required' => true,
            'label' => 'Titre',
            'attr' => [
                'placeholder' => 'Nouveau message',
            ],
        ])->add('UserRelatedByDestinataire', EntityType::class, [
            'required' => true,
            'label' => 'Destinataire',
            'class' => User::class,
            'choice_label' => 'UserName',
            // Valeurs opaques : la liste ne doit pas associer un identifiant de compte à un pseudo.
            'choice_value' => fn (?User $user): string => null === $user ? '' : $this->destinataires->valeurDeChoix((int) $user->getId()),
            'attr' => [
                // 'class' => 'selectpicker',
                'data-live-search' => 'true',
                'placeholder' => 'Destinataire',
            ],
            'query_builder' => static fn (UserRepository $er) => $er->createQueryBuilder('u')->orderBy('u.username', 'ASC'),
        ])->add('affichageExpediteur', EnumType::class, [
            'class' => AffichageExpediteur::class,
            'label' => 'Expéditeur affiché',
            'choice_label' => static fn (AffichageExpediteur $choix): string => $choix->libelle(),
            'expanded' => true,
            'required' => true,
        ])->add('text', TextareaType::class, [
            'required' => true,
            'label' => 'Message',
            'attr' => [
                'rows' => 9,
                'class' => 'tinymce',
            ],
        ]);
    }

    /**
     * Définition de la classe d'entité concernée.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => Message::class,
            // TinyMce Hide the text field. It's break the form Submit because autovalidate can't allow it
            // Reason : the user can't fill a hidden field, so it's couldn't be "required"
            'attr' => [
                'novalidate' => 'novalidate',
            ],
        ]);
    }

    /*
     * Nom du formlaire.
     */
}
