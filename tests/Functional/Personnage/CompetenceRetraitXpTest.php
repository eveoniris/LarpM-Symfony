<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Tests\Support\NonNull;
use App\Entity\ExperienceUsage;
use App\Entity\Personnage;
use App\Entity\PersonnageLangues;
use App\Entity\PersonnageTrigger;
use App\Enum\LangueSourceType;
use App\Enum\TriggerType;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\LangueFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\ParticipantFactory;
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

    public function testLaLangueChoisieGraceALAchatEstPrecocheePuisRetiree(): void
    {
        $client = static::createClient();
        [$personnageId, $choisie, $autre] = $this->achatAvecLangueChoisie($client);

        $crawler = $client->request('GET', '/personnage/' . $personnageId . '/deleteCompetence');
        static::assertResponseIsSuccessful();
        static::assertCount(1, $crawler->filter('input[type="checkbox"][name="form[choix][]"][checked]'));

        $this->soumettre($client, '/personnage/' . $personnageId . '/deleteCompetence', 'Retirer la compétence');

        static::assertSame([$autre], $this->langues($personnageId));
        static::assertNotContains($choisie, $this->langues($personnageId));
    }

    public function testUneLangueDOrigineNEstNiProposeeNiRetiree(): void
    {
        $client = static::createClient();
        [$personnageId, $choisie, $autre] = $this->achatAvecLangueChoisie($client, LangueSourceType::ORIGINE);

        $crawler = $client->request('GET', '/personnage/' . $personnageId . '/deleteCompetence');
        static::assertResponseIsSuccessful();
        static::assertCount(0, $crawler->filter('input[name="form[choix][]"]'));

        $this->soumettre($client, '/personnage/' . $personnageId . '/deleteCompetence', 'Retirer la compétence');

        static::assertEqualsCanonicalizing([$choisie, $autre], $this->langues($personnageId));
        static::assertCount(0, $this->personnage($personnageId)->getCompetences());
    }

    public function testUnChoixDecocheEstConserve(): void
    {
        $client = static::createClient();
        [$personnageId, $choisie, $autre] = $this->achatAvecLangueChoisie($client);

        $url = '/personnage/' . $personnageId . '/deleteCompetence';
        $form = $client->request('GET', $url)->selectButton('Retirer la compétence')->form();
        $valeurs = $form->getPhpValues();
        unset($valeurs['form']['choix']);
        $client->request('POST', $url, $valeurs);
        static::assertResponseRedirects();

        static::assertEqualsCanonicalizing([$choisie, $autre], $this->langues($personnageId));
        static::assertCount(0, $this->personnage($personnageId)->getCompetences());
    }

    public function testUnGnJoueDepuisLAchatImposeUneConfirmation(): void
    {
        $client = static::createClient();
        [$personnageId] = $this->achatAvecLangueChoisie($client);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $gn = GnFactory::createOne(['date_debut' => new \DateTime('+1 second')]);
        ParticipantFactory::createOne(['gn' => $gn, 'user' => UserFactory::createOne(), 'personnage' => $this->personnage($personnageId)]);
        $em->flush();
        $em->clear();
        sleep(2);

        $url = '/personnage/' . $personnageId . '/deleteCompetence';
        $client->submit($client->request('GET', $url)->selectButton('Retirer la compétence')->form());
        static::assertFalse($client->getResponse()->isRedirect());
        static::assertCount(1, $this->personnage($personnageId)->getCompetences());
        static::assertCount(2, $this->langues($personnageId));

        $this->soumettre($client, $url, 'Retirer la compétence', ['form[confirmation]' => '1']);
        static::assertCount(0, $this->personnage($personnageId)->getCompetences());
    }

    public function testUnFormulairePerimeNeRetireRien(): void
    {
        $client = static::createClient();
        [$personnageId] = $this->achatAvecLangueChoisie($client);

        $url = '/personnage/' . $personnageId . '/deleteCompetence';
        $form = $client->request('GET', $url)->selectButton('Retirer la compétence')->form();
        $valeurs = $form->getPhpValues();
        $valeurs['form']['usage'] = '0-0';
        $client->request('POST', $url, $valeurs);
        static::assertResponseRedirects($url);

        static::assertCount(1, $this->personnage($personnageId)->getCompetences());
        static::assertCount(2, $this->langues($personnageId));
    }

    /**
     * Achat réel d'une compétence, puis une langue obtenue grâce à lui et une autre d'une source différente.
     *
     * @return array{int, int, int} personnage, langue choisie, autre langue
     */
    private function achatAvecLangueChoisie(KernelBrowser $client, LangueSourceType $sourceChoisie = LangueSourceType::LITTERATURE): array
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $level = LevelFactory::createOne(['index' => 1, 'cout' => 5, 'cout_favori' => 3, 'cout_meconu' => 8]);
        $competence = CompetenceFactory::createOne(['competenceFamily' => CompetenceFamilyFactory::createOne(), 'level' => $level]);
        $personnage = PersonnageFactory::createOne(['xp' => 1000]);
        $personnageId = (int) $personnage->getId();
        $em->flush();
        $em->clear();

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $this->soumettre($client, '/personnage/' . $personnageId . '/competence/add', 'Ajouter la compétence', ['form[id]' => (string) $competence->getId()]);
        // Le noyau a redémarré entre les requêtes : l'EntityManager d'avant n'est plus celui des fabriques.
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        $personnage = $this->personnage($personnageId);
        $langues = [];
        foreach ([$sourceChoisie, LangueSourceType::ORIGINE] as $source) {
            $langue = LangueFactory::createOne();
            $personnageLangue = (new PersonnageLangues())
                ->setPersonnage($personnage)
                ->setLangue($langue)
                ->setSource($source->value);
            $em->persist($personnageLangue);
            $langues[] = (int) $langue->getId();
        }

        $trigger = new PersonnageTrigger();
        $trigger->setPersonnage($personnage);
        $trigger->setTag(TriggerType::LANGUE_COURANTE);
        $trigger->setSource(PersonnageTrigger::SOURCE_ACHAT);
        $trigger->setExperienceUsage(self::nonNull($personnage->getExperienceUsages()->first() ?: null));
        $trigger->consume('Langue choisie', choixId: $langues[0]);
        $em->persist($trigger);
        $em->flush();
        $em->clear();

        return [$personnageId, $langues[0], $langues[1]];
    }

    private function personnage(int $id): Personnage
    {
        return self::nonNull(static::getContainer()->get(EntityManagerInterface::class)->find(Personnage::class, $id));
    }

    /** @return list<int> */
    private function langues(int $personnageId): array
    {
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $ids = [];
        foreach ($this->personnage($personnageId)->getPersonnageLangues() as $personnageLangue) {
            $ids[] = (int) $personnageLangue->getLangue()?->getId();
        }

        return $ids;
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
