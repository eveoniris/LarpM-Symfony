<?php

declare(strict_types=1);

namespace App\Tests\Functional\Statistique;

use App\Entity\Billet;
use App\Entity\Gn;
use App\Entity\User;
use App\Service\Statistique\Inscriptions;
use App\Tests\Factory\BilletFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Page /statistique/inscriptions (issue 272, lot 1 : G1 à G5).
 */
#[Group('functional')]
class StatistiqueInscriptionsTest extends WebTestCase
{
    public function testRythmeCumulAvanceBilletsEtJoueurs(): void
    {
        static::createClient();
        $ancien = $this->gn('Opus ancien', '-1000 days');
        $passe = $this->gn('Opus passé', '-365 days');
        $courant = $this->gn('Opus courant', '+30 days');

        $x = UserFactory::createOne();
        $y = UserFactory::createOne();
        $z = UserFactory::createOne();
        $billet = BilletFactory::createOne(['gn' => $courant, 'label' => 'Joueur']);
        $aide = BilletFactory::createOne(['gn' => $courant, 'label' => 'Aide de camp', 'compteDansPlaces' => false]);

        $this->inscrire($ancien, $x, '-1010 days');
        $this->inscrire($passe, $y, '-449 days'); // S-12
        $this->inscrire($passe, $z, '-375 days'); // S-2

        $this->inscrire($courant, $x, '-10 days', $billet); // J-40, billet sans date
        $this->inscrire($courant, $y, '+0 days', $billet, '+0 days'); // J-30
        $this->inscrire($courant, UserFactory::createOne(), '+0 days'); // sans billet
        $this->inscrire($courant, UserFactory::createOne(), '-10 days', $aide);

        $tableaux = static::getContainer()->get(Inscriptions::class)->tableaux([$courant, $passe]);

        $semaines = array_map(static fn (int $n): string => 'S-' . $n, range(12, 0));
        static::assertSame($semaines, $tableaux['rythme']->barres()['labels']);

        $cumul = array_column($tableaux['cumul']->lignes, null, 0);
        static::assertSame(['S-12', 0, 1], $cumul['S-12']);
        static::assertSame(['S-6', 1, 1], $cumul['S-6']);
        static::assertSame(['S-5', 3, 1], $cumul['S-5']);
        // Les semaines à venir restent vides, le GN passé conserve son total.
        static::assertSame(['S-0', '', 2], $cumul['S-0']);

        static::assertSame(
            [
                ['Opus courant',          3],
                ['Opus passé (écart +2)', 1],
            ],
            $tableaux['avance']->lignes,
        );

        static::assertSame([['Joueur', 2, 0], ['Sans billet', 1, 2]], $this->triees($tableaux['billets']->lignes));

        $dates = array_column($tableaux['dateBillet']->lignes, null, 0);
        static::assertSame(['Date inconnue', 1, 0], $dates['Date inconnue']);
        static::assertSame(['S-5', 1, 0], $dates['S-5']);

        $manques = array_column($tableaux['manques']->lignes, 1, 0);
        static::assertSame(1, $manques['Sans billet']);
        static::assertSame(3, $manques['Sans groupe']);
        static::assertSame(3, $manques['Sans personnage (hors PNJ)']);
        static::assertSame(3, $manques['Joueurs sans état civil (état actuel)']);

        static::assertSame(
            [
                ['Nouveaux joueurs',                         1, 2],
                ['Revenants',                                2, 0],
                ['Inscrits au GN précédent, non réinscrits', 1, 1],
            ],
            $tableaux['joueurs']->lignes,
        );
    }

    public function testGnSansDateDeDebut(): void
    {
        static::createClient();
        $gn = GnFactory::createOne(['date_debut' => null]);
        $this->inscrire($gn, UserFactory::createOne(), '-1 day');

        $tableaux = static::getContainer()->get(Inscriptions::class)->tableaux([$gn]);

        static::assertSame([['Date du GN inconnue', 1]], $tableaux['rythme']->lignes);
        static::assertSame([], $tableaux['cumul']->lignes);
        static::assertSame([], $tableaux['avance']->lignes);
        static::assertSame(
            [
                ['Nouveaux joueurs',                         ''],
                ['Revenants',                                ''],
                ['Inscrits au GN précédent, non réinscrits', ''],
            ],
            $tableaux['joueurs']->lignes,
        );
    }

    public function testLExportCsvEstDisponible(): void
    {
        $client = static::createClient();
        $gn = GnFactory::createOne(['actif' => true, 'date_debut' => new \DateTime('+1 month'), 'date_fin' => new \DateTime('+1 month')]);
        $this->inscrire($gn, UserFactory::createOne(), '-1 day');
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));

        $client->request('GET', '/statistique/inscriptions/export/rythme.csv');

        static::assertResponseIsSuccessful();
        static::assertStringContainsString('Semaine', (string) $client->getInternalResponse()->getContent());

        $client->request('GET', '/statistique/inscriptions');
        static::assertResponseIsSuccessful();
    }

    private function gn(string $label, string $debut): Gn
    {
        return GnFactory::createOne(['label' => $label, 'date_debut' => new \DateTime('today 12:00 ' . $debut)]);
    }

    private function inscrire(Gn $gn, User $user, string $inscription, ?Billet $billet = null, ?string $dateBillet = null): void
    {
        $attributs = [
            'gn' => $gn,
            'user' => $user,
            'billet' => $billet,
            'subscription_date' => new \DateTime('today 09:00 ' . $inscription),
        ];
        if (null !== $dateBillet) {
            $attributs['billet_date'] = new \DateTime('today 09:00 ' . $dateBillet);
        }

        ParticipantFactory::createOne($attributs);
    }

    /**
     * @param list<list<int|float|string>> $lignes
     *
     * @return list<list<int|float|string>>
     */
    private function triees(array $lignes): array
    {
        sort($lignes);

        return $lignes;
    }
}
