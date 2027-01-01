<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/** Préférences de notification du compte. */
class UserNotificationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('notificationEmail', ChoiceType::class, [
            'label' => 'Être prévenu d\'un nouveau message',
            'choices' => ['Non' => false, 'Par e-mail' => true],
            'expanded' => true,
            // Sans choix soumis, la valeur est null : le compte n'est pas modifié et la contrainte le signale.
            'setter' => static function (User $user, ?bool $valeur): void {
                if (null !== $valeur) {
                    $user->setNotificationEmail($valeur);
                }
            },
            'constraints' => [new NotNull(message: 'Choisissez une option.')],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}
