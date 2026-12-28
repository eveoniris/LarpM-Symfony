<?php

declare(strict_types=1);

namespace App\Tests\Functional\Statistique;

use App\Entity\Gn;
use App\Service\StatistiqueDashboardService;
use App\Tests\Factory\BilletFactory;
use App\Tests\Factory\ClasseFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\LangueFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Règle de population des statistiques (issue 272, décisions D3, D4, D7 et correction C1).
 */
#[Group('functional')]
class StatistiquePopulationTest extends WebTestCase
{
    public function testPnjMortsEtAidesDeCampSontExclusDesPersonnages(): void
    {
        static::createClient();
        $gn = GnFactory::createOne();
        $classe = ClasseFactory::createOne();

        $this->inscrire($gn, $classe, null);
        $this->inscrire($gn, $classe, 'Billet joueur');
        // Même règle que Billet::isPnj() : un libellé qui commence par « PNJ » n'est pas reconnu.
        $this->inscrire($gn, $classe, 'PNJ volant');
        $this->inscrire($gn, $classe, 'Billet PNJ');
        $this->inscrire($gn, $classe, 'Billet joueur', vivant: false);
        $this->inscrire($gn, $classe, 'Aide de camp', compteDansPlaces: false);

        $service = static::getContainer()->get(StatistiqueDashboardService::class);
        $kpis = $service->getKpis($gn);

        static::assertSame(5, $kpis['participants']);
        static::assertSame(3, $kpis['personnages']);
        static::assertSame(1, $kpis['pnj']);
        static::assertSame(1, $kpis['morts']);
        static::assertSame(0, $kpis['pjEtPnj']);
        static::assertSame(
            [['label' => (string) $classe->getLabelMasculin(), 'value' => 3]],
            array_values(array_filter($service->getRepartitions($gn)['classes'], static fn (array $ligne): bool => $ligne['value'] > 0)),
        );
    }

    public function testSeulsLesTerritoiresDesGroupesInscritsSontComptesParLangue(): void
    {
        static::createClient();
        $gn = GnFactory::createOne();
        $langue = LangueFactory::createOne();
        $inscrit = GroupeFactory::createOne();
        GroupeGnFactory::createOne(['gn' => $gn, 'groupe' => $inscrit]);
        $autre = GroupeFactory::createOne();
        GroupeGnFactory::createOne(['gn' => GnFactory::createOne(), 'groupe' => $autre]);

        TerritoireFactory::createOne(['groupe' => $inscrit, 'langue' => $langue]);
        TerritoireFactory::createOne(['groupe' => $autre, 'langue' => $langue]);
        TerritoireFactory::createOne(['langue' => $langue]);

        $langues = static::getContainer()->get(StatistiqueDashboardService::class)->getRepartitions($gn)['langues'];

        static::assertSame([['label' => (string) $langue->getLabel(), 'value' => 1]], $langues);
    }

    public function testParDefautLeDernierGnActifEstCompareAuPrecedent(): void
    {
        $client = static::createClient();
        GnFactory::createOne(['label' => 'Opus ancien', 'date_fin' => new \DateTime('-3 years'), 'date_debut' => new \DateTime('-3 years')]);
        GnFactory::createOne(['label' => 'Opus passé', 'date_fin' => new \DateTime('-1 year'), 'date_debut' => new \DateTime('-1 year')]);
        GnFactory::createOne(['label' => 'Opus courant', 'actif' => true, 'date_fin' => new \DateTime('+1 month'), 'date_debut' => new \DateTime('+1 month')]);
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));

        $client->request('GET', '/statistique/export/chiffres.csv');

        static::assertResponseIsSuccessful();
        $entete = strtok((string) $client->getInternalResponse()->getContent(), "\n");
        static::assertStringContainsString('Opus courant', (string) $entete);
        static::assertStringContainsString('Opus passé', (string) $entete);
        static::assertStringNotContainsString('Opus ancien', (string) $entete);
    }

    private function inscrire(
        Gn $gn,
        object $classe,
        ?string $billet,
        bool $vivant = true,
        bool $compteDansPlaces = true,
    ): void {
        $user = UserFactory::createOne();

        ParticipantFactory::createOne([
            'gn' => $gn,
            'user' => $user,
            'billet' => null === $billet
                ? null
                : BilletFactory::createOne([
                    'gn' => $gn,
                    'label' => $billet,
                    'compteDansPlaces' => $compteDansPlaces,
                ]),
            'personnage' => PersonnageFactory::createOne(['classe' => $classe, 'vivant' => $vivant, 'user' => $user]),
        ]);
    }
}
