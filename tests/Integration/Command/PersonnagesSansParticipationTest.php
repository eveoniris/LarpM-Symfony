<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('integration')]
final class PersonnagesSansParticipationTest extends KernelTestCase
{
    public function testSeulsLesVivantsSansParticipationSontListes(): void
    {
        $kernel = static::bootKernel();
        $user = UserFactory::createOne();
        PersonnageFactory::createOne(['user' => $user, 'vivant' => true, 'nom' => 'Orphelin']);
        PersonnageFactory::createOne(['user' => $user, 'vivant' => false, 'nom' => 'Defunt']);
        $inscrit = PersonnageFactory::createOne(['user' => $user, 'vivant' => true, 'nom' => 'Inscrit']);
        ParticipantFactory::createOne(['user' => $user, 'gn' => GnFactory::createOne(), 'personnage' => $inscrit]);

        $tester = new CommandTester((new Application($kernel))->find('app:personnages:sans-participation'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        static::assertStringContainsString('Orphelin', $tester->getDisplay());
        static::assertStringNotContainsString('Defunt', $tester->getDisplay());
        static::assertStringNotContainsString('Inscrit', $tester->getDisplay());
    }
}
