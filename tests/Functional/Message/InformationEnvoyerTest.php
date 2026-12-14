<?php

declare(strict_types=1);

namespace App\Tests\Functional\Message;

use App\Entity\Message;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('functional')]
class InformationEnvoyerTest extends MessagesTestCase
{
    private string $dossier = '';

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir() . '/information-' . bin2hex(random_bytes(6));
        mkdir($this->dossier);
        file_put_contents($this->dossier . '/S.md', "Sujet détaillé\n\nTexte détaillé");
        file_put_contents($this->dossier . '/I.md', "Sujet simple\n\nTexte [avec un lien](https://example.com)");
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->dossier . '/*') ?: []);
        rmdir($this->dossier);
        parent::tearDown();
    }

    public function testLotOrdreVarianteAdresseEtAbsenceDeDoublon(): void
    {
        self::bootKernel();
        $premier = UserFactory::createOne(['email' => 'compte@test.com', 'emailContact' => 'contact@test.com']);
        $second = UserFactory::createOne(['email' => 'autre@test.com', 'emailContact' => 'pas une adresse']);
        $this->liste("{$second->getId()};2;I\n{$premier->getId()};1;S\n999999;1;S\n");

        // Simulation : rien n'est écrit.
        $this->lancer(['--lot' => '1']);
        static::assertCount(0, $this->messages());

        $this->lancer(['--lot' => '1', '--apply' => true]);
        $messages = $this->messages();
        static::assertCount(1, $messages, 'le lot est respecté');
        static::assertSame('Sujet détaillé', $messages[0]->getTitle(), "l'ordre 1 passe d'abord");
        static::assertTrue($messages[0]->isImportant());
        static::assertTrue($messages[0]->isSystem());
        static::assertSame(['contact@test.com'], $this->adressesEnFile(), "l'e-mail de contact est privilégié");

        $this->lancer(['--lot' => '10', '--apply' => true]);
        static::assertCount(2, $this->messages());
        static::assertContains('autre@test.com', $this->adressesEnFile(), "contact invalide : repli sur l'adresse du compte");

        $this->lancer(['--lot' => '10', '--apply' => true]);
        static::assertCount(2, $this->messages(), 'aucun doublon');
    }

    public function testPassageACompleterRefuse(): void
    {
        self::bootKernel();
        $joueur = UserFactory::createOne();
        file_put_contents($this->dossier . '/S.md', "Sujet\n\nÉcrivez à [contact].");
        $this->liste("{$joueur->getId()};1;S\n");

        static::assertStringContainsString('à compléter', $this->lancer(['--apply' => true], 2));
        static::assertCount(0, $this->messages());
    }

    private function liste(string $contenu): void
    {
        file_put_contents($this->dossier . '/comptes.csv', $contenu);
    }

    /** @param array<string, mixed> $options */
    private function lancer(array $options, int $code = 0): string
    {
        $noyau = self::$kernel;
        static::assertNotNull($noyau);
        $testeur = new CommandTester((new Application($noyau))->find('app:information:envoyer'));
        $resultat = $testeur->execute($options + ['--liste' => $this->dossier . '/comptes.csv', '--textes' => $this->dossier]);
        static::assertSame($code, $resultat, $testeur->getDisplay());

        return $testeur->getDisplay();
    }

    /** @return list<Message> */
    private function messages(): array
    {
        return $this->entityManager()->getRepository(Message::class)->findBy(['important' => true], ['id' => 'ASC']);
    }
}
