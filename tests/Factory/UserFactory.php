<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\User;
use DateTime;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return User::class;
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'username' => self::faker()->unique()->userName(),
            'password' => '$2y$13$hashed_test_password',
            'pwd' => 'test_password',
            'rights' => '',
            'isEnabled' => true,
            'roles' => [],
            // Restrictions alimentaires déjà confirmées : sinon un inscrit à un GN à venir serait renvoyé vers la saisie.
            'restrictionsSaisiesLe' => new DateTime(),
        ];
    }
}
