<?php

declare(strict_types=1);

namespace App\Tests\Functional\Gn;

use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Export CSV de la page /gn/{gn}/participants/withoutEtatCivil :
 * toutes les lignes du jeu (pas seulement la page affichée), et seulement celles du jeu.
 */
#[Group('functional')]
class ParticipantsSansEtatCivilCsvTest extends WebTestCase
{
    public function testExportContientTousLesParticipantsSansEtatCivil(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));

        $gn = GnFactory::createOne();
        $autreGn = GnFactory::createOne();

        // Plus que la taille de page par défaut (10) pour vérifier l'absence de pagination.
        $emails = [];
        for ($i = 0; $i < 12; ++$i) {
            $email = sprintf('sans-ec-%d@example.test', $i);
            $emails[] = $email;
            ParticipantFactory::createOne(['gn' => $gn, 'user' => UserFactory::createOne(['email' => $email])]);
        }

        $complet = UserFactory::createOne(['email' => 'complet@example.test', 'etatCivil' => EtatCivilFactory::new()]);
        ParticipantFactory::createOne(['gn' => $gn, 'user' => $complet]);

        ParticipantFactory::createOne(['gn' => $autreGn, 'user' => UserFactory::createOne(['email' => 'autre-gn@example.test'])]);

        ob_start();
        $client->request('GET', sprintf('/gn/%d/participants/withoutEtatCivil.csv', $gn->getId()));
        $csv = (string) ob_get_clean() . (string) $client->getInternalResponse()->getContent();

        static::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');

        foreach ($emails as $email) {
            static::assertStringContainsString($email, $csv);
        }
        static::assertStringNotContainsString('complet@example.test', $csv);
        static::assertStringNotContainsString('autre-gn@example.test', $csv);
    }

    public function testExportRefuseSansRoleOrga(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));
        $gn = GnFactory::createOne();

        $client->request('GET', sprintf('/gn/%d/participants/withoutEtatCivil.csv', $gn->getId()));

        static::assertResponseRedirects('/access_denied');
    }
}
