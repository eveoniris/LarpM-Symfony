<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Tests\Support\NonNull;
use App\Entity\ExperienceUsage;
use App\Entity\Personnage;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Retrait d'une compétence : l'XP payée est rendue et le total dépensé redescend (issue #251).
 */
#[Group('functional')]
final class CompetenceRetraitXpTest extends WebTestCase
{
    use NonNull;

    public function testRetraitDUneCompetenceAcheteeRembourseLXpPayeeEtDeduitLeTotalDepense(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $level = LevelFactory::createOne(['index' => 1, 'cout' => 5, 'cout_favori' => 3, 'cout_meconu' => 8]);
        $competence = CompetenceFactory::createOne(['competenceFamily' => CompetenceFamilyFactory::createOne(), 'level' => $level]);
        $personnage = PersonnageFactory::createOne(['xp' => 1000]);
        $personnageId = $personnage->getId();
        $em->flush();
        $em->clear();

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));

        // Achat par la route réelle : l'XP est dépensée et l'usage historisé.
        $this->soumettre($client, '/personnage/' . $personnageId . '/competence/add', 'Ajouter la compétence', ['form[id]' => (string) $competence->getId()]);
        $em->clear();
        $apresAchat = $em->find(Personnage::class, $personnageId);
        static::assertNotNull($apresAchat);
        $paye = 1000 - $apresAchat->getXp();
        static::assertGreaterThan(0, $paye);
        static::assertSame($paye, $apresAchat->getXpDepense());

        // Retrait : l'XP revient et le total dépensé retombe à zéro.
        $this->soumettre($client, '/personnage/' . $personnageId . '/deleteCompetence', 'Retirer la compétence');
        $em->clear();
        $apresRetrait = $em->find(Personnage::class, $personnageId);
        static::assertNotNull($apresRetrait);
        static::assertSame(1000, $apresRetrait->getXp());
        static::assertSame(0, $apresRetrait->getXpDepense());
        // La ligne d'achat est rayée, sans gain compensatoire.
        static::assertCount(1, $apresRetrait->getExperienceUsages());
        static::assertNotNull(self::nonNull($apresRetrait->getExperienceUsages()->first() ?: null)->getDeletedAt());
        static::assertCount(0, $apresRetrait->getExperienceGains());
        static::assertCount(0, $apresRetrait->getCompetences());
    }

    public function testRetraitDUneCompetenceOfferteNeRembourseRien(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $level = LevelFactory::createOne(['index' => 1, 'cout' => 5, 'cout_favori' => 3, 'cout_meconu' => 8]);
        $competence = CompetenceFactory::createOne(['competenceFamily' => CompetenceFamilyFactory::createOne(), 'level' => $level]);
        $personnage = PersonnageFactory::createOne(['xp' => 20]);

        // Compétence offerte : détenue, usage à 0 XP. Elle doit être signalée, et son retrait ne rien rendre.
        $personnage->addCompetence($competence);
        $competence->addPersonnage($personnage);
        $usage = new ExperienceUsage();
        $usage->setOperationDate(new \DateTime());
        $usage->setXpUse(0);
        $usage->setCompetence($competence);
        $usage->setPersonnage($personnage);
        $em->persist($usage);
        $em->flush();
        $personnageId = $personnage->getId();
        $em->clear();

        static::assertCount(1, self::nonNull($em->find(Personnage::class, $personnageId))->getCompetencesSansDepense());
        $em->clear();

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->soumettre($client, '/personnage/' . $personnageId . '/deleteCompetence', 'Retirer la compétence');

        $em->clear();
        $apres = $em->find(Personnage::class, $personnageId);
        static::assertNotNull($apres);
        static::assertSame(20, $apres->getXp());
        static::assertSame(0, $apres->getXpDepense());
        static::assertCount(0, $apres->getCompetences());
    }

    /** @param array<string, string> $valeurs */
    private function soumettre(KernelBrowser $client, string $url, string $bouton, array $valeurs = []): void
    {
        $crawler = $client->request('GET', $url);
        static::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton($bouton)->form($valeurs));
        static::assertResponseRedirects();
    }
}
