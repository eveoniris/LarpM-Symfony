<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Entity\Competence;
use App\Entity\ExperienceGain;
use App\Entity\ExperienceUsage;
use App\Entity\LogAction;
use App\Entity\Personnage;
use App\Enum\LogActionType;
use App\Service\XpReportCalculateur;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Support\NonNull;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Retrait d'une compétence par un administrateur, ligne d'historique rayée ou purgée (issue #271).
 */
#[Group('functional')]
final class CompetenceRetraitAdminTest extends WebTestCase
{
    use NonNull;

    public function testRayerUnNiveauInferieurPuisPurgerNeRendLXpQuUneFois(): void
    {
        $client = static::createClient();
        [$personnageId, $premier, $second] = $this->deuxNiveauxAchetes($client);
        $avant = $this->personnage($personnageId)->getXp();
        [$usageId, $paye] = $this->usage($personnageId, $premier);
        $url = '/personnage/' . $personnageId . '/competence/' . $premier . '/retrait?usage=' . $usageId;

        $crawler = $client->request('GET', $url);
        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('.well', 'niveau sauté');
        $client->submit($crawler->selectButton('Retirer la compétence')->form(['form[mode]' => 'rayer']));
        static::assertResponseRedirects();

        $personnage = $this->personnage($personnageId);
        static::assertSame($avant + $paye, $personnage->getXp());
        static::assertSame([$second], $this->competences($personnage));
        static::assertCount(2, $personnage->getExperienceUsages());

        $this->soumettre($client, $url, 'Purger la ligne', ['form[mode]' => 'purger']);

        $personnage = $this->personnage($personnageId);
        static::assertSame($avant + $paye, $personnage->getXp());
        static::assertCount(1, $personnage->getExperienceUsages());
        static::assertCount(0, $personnage->getExperienceGains());
        static::assertNotEmpty(
            static::getContainer()
                ->get(EntityManagerInterface::class)
                ->getRepository(LogAction::class)
                ->findBy(['type' => LogActionType::XP_RETRAIT]),
        );
    }

    public function testUneLigneRayeeNePeutPasEtreRayeeANouveau(): void
    {
        $client = static::createClient();
        [$personnageId, $premier] = $this->deuxNiveauxAchetes($client);
        [$usageId] = $this->usage($personnageId, $premier);
        $url = '/personnage/' . $personnageId . '/competence/' . $premier . '/retrait?usage=' . $usageId;
        $this->soumettre($client, $url, 'Retirer la compétence', ['form[mode]' => 'rayer']);
        $solde = $this->personnage($personnageId)->getXp();

        $crawler = $client->request('GET', $url);
        $valeurs = $crawler->selectButton('Purger la ligne')->form()->getPhpValues();
        $valeurs['form']['mode'] = 'rayer';
        $client->request('POST', $url, $valeurs);

        // Formulaire réaffiché, sans redirection ni effet.
        static::assertResponseIsSuccessful();
        static::assertSame($solde, $this->personnage($personnageId)->getXp());
        static::assertCount(2, $this->personnage($personnageId)->getExperienceUsages());
    }

    public function testPurgerUnAncienRemboursementNeToucheNiLeSoldeNiLaCompetenceRachetee(): void
    {
        $client = static::createClient();
        [$personnageId, $premier] = $this->niveauxAchetes($client, 1);
        $ancienUsageId = $this->rembourserALAncienneMode($personnageId, $premier);
        $this->acheter($client, $personnageId, $premier);
        $solde = $this->personnage($personnageId)->getXp();

        $url = '/personnage/' . $personnageId . '/competence/' . $premier . '/retrait?usage=' . $ancienUsageId;
        $this->soumettre($client, $url, 'Purger la ligne', ['form[mode]' => 'purger']);

        $personnage = $this->personnage($personnageId);
        static::assertSame($solde, $personnage->getXp());
        static::assertContains($premier, $this->competences($personnage));
        static::assertCount(1, $personnage->getExperienceUsages());
        static::assertCount(0, $personnage->getExperienceGains());
    }

    public function testUnAncienRemboursementSansGainDuMemeMontantNeSeModifiePas(): void
    {
        $client = static::createClient();
        [$personnageId, $premier] = $this->niveauxAchetes($client, 1);
        $ancienUsageId = $this->rembourserALAncienneMode($personnageId, $premier, ecart: 1);

        $client->request('GET', '/personnage/' . $personnageId . '/competence/' . $premier . '/retrait?usage=' . $ancienUsageId);

        static::assertResponseIsSuccessful();
        static::assertSelectorNotExists('.well form');
        static::assertSelectorTextContains('.well', 'à la main');
    }

    public function testUneCompetenceSansHistoriqueEstRetireeSansXpRendue(): void
    {
        $client = static::createClient();
        [$personnageId, , $second] = $this->deuxNiveauxAchetes($client);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        [$usageId] = $this->usage($personnageId, $second);
        $em->remove(self::nonNull($em->find(ExperienceUsage::class, $usageId)));
        $em->flush();
        $solde = $this->personnage($personnageId)->getXp();

        $url = '/personnage/' . $personnageId . '/competence/' . $second . '/retrait';
        $this->soumettre($client, $url, 'Retirer la compétence');

        $personnage = $this->personnage($personnageId);
        static::assertSame($solde, $personnage->getXp());
        static::assertNotContains($second, $this->competences($personnage));
    }

    public function testRembourserUnAchatEnDoubleConserveLaCompetence(): void
    {
        $client = static::createClient();
        [$personnageId, , $second] = $this->deuxNiveauxAchetes($client);
        [$usageId, $paye] = $this->usage($personnageId, $second);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $usage = self::nonNull($em->find(ExperienceUsage::class, $usageId));
        $double = new ExperienceUsage();
        $double->setPersonnage($usage->getPersonnage());
        $double->setCompetence($usage->getCompetence());
        $double->setXpUse($paye);
        $double->setOperationDate(new \DateTime());
        $em->persist($double);
        $em->flush();
        $solde = $this->personnage($personnageId)->getXp();

        $url = '/personnage/' . $personnageId . '/competence/' . $second . '/retrait?usage=' . $usageId;
        $this->soumettre($client, $url, 'Rembourser cet achat', ['form[mode]' => 'rayer']);
        $client->followRedirect();

        static::assertSelectorTextContains('body', 'La compétence reste inchangée');
        $personnage = $this->personnage($personnageId);
        static::assertSame($solde + $paye, $personnage->getXp());
        static::assertContains($second, $this->competences($personnage));
    }

    public function testReserveAuxAdministrateursEtAUsageDuPersonnage(): void
    {
        $client = static::createClient();
        [$personnageId, $premier, $second] = $this->deuxNiveauxAchetes($client);
        [$autreUsageId] = $this->usage($personnageId, $second);
        $base = '/personnage/' . $personnageId . '/competence/' . $premier . '/retrait';

        // L'usage d'une autre compétence n'est pas accepté.
        $client->request('GET', $base . '?usage=' . $autreUsageId);
        static::assertResponseStatusCodeSame(404);

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        $client->request('GET', $base);
        static::assertResponseRedirects('/access_denied');
    }

    /** @return array{int, int, int} personnage, niveau 1, niveau 2 */
    private function deuxNiveauxAchetes(KernelBrowser $client): array
    {
        return $this->niveauxAchetes($client, 2);
    }

    /**
     * Niveaux d'une même famille achetés par la route réelle, en tant qu'administrateur.
     *
     * @return array{int, int, int} personnage, niveau 1, niveau 2 (0 s'il n'est pas demandé)
     */
    private function niveauxAchetes(KernelBrowser $client, int $nombre): array
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $famille = CompetenceFamilyFactory::createOne();
        $competences = [];
        foreach (array_slice([1 => 5, 2 => 10], 0, $nombre, true) as $index => $cout) {
            $level = LevelFactory::createOne(['index' => $index, 'cout' => $cout, 'cout_favori' => $cout, 'cout_meconu' => $cout]);
            $competences[] = CompetenceFactory::createOne(['competenceFamily' => $famille, 'level' => $level]);
        }
        $personnage = PersonnageFactory::createOne(['xp' => 1000]);
        $personnageId = (int) $personnage->getId();
        $em->flush();
        $ids = array_map(static fn (Competence $competence): int => (int) $competence->getId(), $competences);
        $em->clear();

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
        foreach ($ids as $id) {
            $this->acheter($client, $personnageId, $id);
        }

        return [$personnageId, $ids[0], $ids[1] ?? 0];
    }

    private function acheter(KernelBrowser $client, int $personnageId, int $competenceId): void
    {
        $url = '/personnage/' . $personnageId . '/competence/add';
        $this->soumettre($client, $url, 'Ajouter la compétence', ['form[id]' => (string) $competenceId]);
    }

    /**
     * Reproduit l'ancien remboursement : usage non rayé, gain compensatoire et compétence retirée.
     */
    private function rembourserALAncienneMode(int $personnageId, int $competenceId, int $ecart = 0): int
    {
        [$usageId, $paye] = $this->usage($personnageId, $competenceId);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $personnage = $this->personnage($personnageId);
        $competence = self::nonNull($em->find(Competence::class, $competenceId));

        $gain = new ExperienceGain();
        $gain->setPersonnage($personnage);
        $gain->setExplanation(XpReportCalculateur::LIBELLE_SUPPRESSION_COMPETENCE . ' ' . $competence->getLabel());
        $gain->setXpGain($paye + $ecart);
        // L'ordre compte : achat, puis remboursement, puis un éventuel rachat (fait après cet appel).
        $achat = self::nonNull($em->find(ExperienceUsage::class, $usageId));
        $achat->setOperationDate(new \DateTime('-2 minutes'));
        $gain->setOperationDate(new \DateTime('-1 minute'));
        $em->persist($gain);
        $personnage->setXp($personnage->getXp() + $paye);
        $personnage->removeCompetence($competence);
        $competence->removePersonnage($personnage);
        $em->flush();

        return $usageId;
    }

    /** @return array{int, int} identifiant et XP payée de l'achat de cette compétence */
    private function usage(int $personnageId, int $competenceId): array
    {
        foreach ($this->personnage($personnageId)->getExperienceUsages() as $usage) {
            if ($usage->getCompetence()?->getId() === $competenceId) {
                return [(int) $usage->getId(), (int) $usage->getXpUse()];
            }
        }

        static::fail('Achat introuvable.');
    }

    /** Relit le personnage en base. */
    private function personnage(int $id): Personnage
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return self::nonNull($em->find(Personnage::class, $id));
    }

    /** @return list<int> */
    private function competences(Personnage $personnage): array
    {
        return array_values(
            $personnage
                ->getCompetences()
                ->map(static fn (Competence $competence): int => (int) $competence->getId())
                ->toArray(),
        );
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
