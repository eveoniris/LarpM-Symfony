<?php

declare(strict_types=1);

namespace App\Tests\Functional\Statistique;

use App\Entity\Gn;
use App\Entity\GroupeClasse;
use App\Entity\GroupeGn;
use App\Entity\User;
use App\Enum\FideliteGroupe;
use App\Service\Statistique\Groupes;
use App\Tests\Factory\BilletFactory;
use App\Tests\Factory\ClasseFactory;
use App\Tests\Factory\ExperienceGainFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Indicateurs par groupe (issue 272, lot 2 : Gr1 à Gr6).
 */
#[Group('functional')]
class StatistiqueGroupesTest extends WebTestCase
{
    private const array CLES = [
        'effectifs',
        'remplissage',
        'roles',
        'parts',
        'fidelite',
        'fideliteGroupes',
        'classes',
        'experience',
    ];

    public function testAidesDeCampJamaisComptesEtXpSansDoublon(): void
    {
        static::createClient();
        $gn = $this->gn('-1 month');
        $session = $this->session($gn, places: 12);
        $personnage = PersonnageFactory::createOne(['renomme' => 4]);
        $this->inscrire($session, UserFactory::createOne(), ['personnage' => $personnage]);
        $this->inscrire($session, UserFactory::createOne(), ['billet' => 'Billet PNJ']);
        $this->inscrire($session, UserFactory::createOne(), ['compteDansPlaces' => false]);
        ExperienceGainFactory::createOne(['personnage' => $personnage, 'xp_gain' => 10]);
        ExperienceGainFactory::createOne(['personnage' => $personnage, 'xp_gain' => 5]);
        ExperienceGainFactory::createOne(['personnage' => $personnage, 'xp_gain' => 100, 'deleted_at' => new \DateTime()]);
        $vide = $this->session($gn, places: 8);
        $this->inscrire($vide, UserFactory::createOne(), ['compteDansPlaces' => false]);

        $tableaux = static::getContainer()->get(Groupes::class)->tableaux([$gn]);

        $nom = $session->getGroupe()->getLabel();
        $nomVide = $vide->getGroupe()->getLabel();
        // Les deux groupes sont critiques : le moins rempli d'abord.
        static::assertSame(
            [
                [$gn->getLabel(), $nomVide, 0, 8, 0, 'Critique'],
                [$gn->getLabel(), $nom, 2, 12, 17, 'Critique'],
            ],
            $tableaux['remplissage']->lignes,
        );
        static::assertSame([$gn->getLabel(), $nom, 1, 1, 100, 2, 0, 0], $tableaux['parts']->lignes[1]);
        static::assertSame([$gn->getLabel(), $nomVide, 0, 0, '', 0, 0, ''], $tableaux['parts']->lignes[0]);
        static::assertSame([$gn->getLabel(), $nom, 1, 15, 15.0, 4, 4.0], $tableaux['experience']->lignes[1]);
    }

    public function testFideliteSurLesGnPrecedentsSeulement(): void
    {
        static::createClient();
        [$premier, $deuxieme, $troisieme, $futur] = [
            $this->gn('-3 years'),
            $this->gn('-2 years'),
            $this->gn('-1 year'),
            $this->gn('+1 year'),
        ];
        $groupe = GroupeFactory::createOne();
        $autre = GroupeFactory::createOne();
        $sessions = [];
        foreach ([$premier, $deuxieme, $troisieme, $futur] as $gn) {
            $sessions[] = $this->session($gn, groupe: $groupe);
        }
        $ailleurs = $this->session($deuxieme, groupe: $autre);

        $fidele = UserFactory::createOne();
        $fauteDeMieux = UserFactory::createOne();
        $opportuniste = UserFactory::createOne();
        $aChange = UserFactory::createOne();
        $nouveau = UserFactory::createOne();
        foreach ([$sessions[0], $sessions[1], $sessions[2]] as $session) {
            $this->inscrire($session, $fidele);
        }
        $this->inscrire($sessions[0], $fauteDeMieux);
        $this->inscrire($sessions[2], $fauteDeMieux);
        $this->inscrire($sessions[0], $opportuniste);
        $this->inscrire($ailleurs, $opportuniste);
        $this->inscrire($sessions[2], $opportuniste);
        $this->inscrire($ailleurs, $aChange);
        $this->inscrire($sessions[2], $aChange);
        $this->inscrire($sessions[2], $nouveau);
        $this->inscrire($sessions[3], $nouveau);

        $tableaux = static::getContainer()->get(Groupes::class)->tableaux([$troisieme]);

        static::assertSame([[$troisieme->getLabel(), $groupe->getLabel(), 1, 1, 1, 1, 1]], $tableaux['fideliteGroupes']->lignes);
    }

    public function testPnjEtMortsExclusDesClassesEtDeLxp(): void
    {
        static::createClient();
        $gn = $this->gn('-1 month');
        $session = $this->session($gn);
        $prevue = ClasseFactory::createOne();
        $imprevue = ClasseFactory::createOne();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        foreach ([1, 2] as $place) {
            $groupeClasse = new GroupeClasse();
            $groupeClasse->setGroupe($session->getGroupe());
            $groupeClasse->setClasse($prevue);
            $em->persist($groupeClasse);
        }
        $em->flush();
        $this->inscrire($session, UserFactory::createOne(), [
            'personnage' => PersonnageFactory::createOne(['classe' => $imprevue, 'renomme' => 2]),
        ]);
        $this->inscrire($session, UserFactory::createOne(), [
            'personnage' => PersonnageFactory::createOne(['classe' => $prevue, 'renomme' => 50]),
            'billet' => 'Billet PNJ',
        ]);
        $this->inscrire($session, UserFactory::createOne(), [
            'personnage' => PersonnageFactory::createOne(['classe' => $prevue, 'renomme' => 50, 'vivant' => false]),
        ]);

        $tableaux = static::getContainer()->get(Groupes::class)->tableaux([$gn]);

        $ecarts = array_column($tableaux['classes']->lignes, 5);
        sort($ecarts);
        static::assertSame([-2, 1], $ecarts);
        static::assertSame(1, $tableaux['experience']->lignes[0][2]);
        static::assertSame(2, $tableaux['experience']->lignes[0][5]);
    }

    public function testSuzerainNommeParDefautOuManquant(): void
    {
        static::createClient();
        $gn = $this->gn('-1 month');
        $nomme = $this->session($gn);
        $nomme->setSuzerain(PersonnageFactory::createOne());
        $parDefaut = $this->session($gn);
        $parDefaut->setParticipant(ParticipantFactory::createOne(['gn' => $gn, 'groupeGn' => $parDefaut, 'user' => UserFactory::createOne()]));
        $manquant = $this->session($gn);
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $tableaux = static::getContainer()->get(Groupes::class)->tableaux([$gn]);

        $suzerains = array_column($tableaux['roles']->lignes, 2, 1);
        static::assertSame('Nommé', $suzerains[$nomme->getGroupe()->getLabel()]);
        static::assertSame('Responsable (par défaut)', $suzerains[$parDefaut->getGroupe()->getLabel()]);
        static::assertSame('Manquant', $suzerains[$manquant->getGroupe()->getLabel()]);
    }

    public function testGnAvecSeulementDesAidesDeCampNonManque(): void
    {
        static::createClient();
        [$premier, $sansJoueur, $dernier] = [$this->gn('-3 years'), $this->gn('-2 years'), $this->gn('-1 year')];
        $groupe = GroupeFactory::createOne();
        $joueur = UserFactory::createOne();
        $this->inscrire($this->session($premier, groupe: $groupe), $joueur);
        $this->inscrire($this->session($sansJoueur), UserFactory::createOne(), ['compteDansPlaces' => false]);
        $this->inscrire($this->session($dernier, groupe: $groupe), $joueur);

        $tableaux = static::getContainer()->get(Groupes::class)->tableaux([$dernier]);

        // Dans l'ordre de FideliteGroupe : le joueur reste fidèle.
        $attendu = array_map(static fn (FideliteGroupe $cas): int => (int) (FideliteGroupe::FIDELE === $cas), FideliteGroupe::cases());
        static::assertSame($attendu, \array_slice($tableaux['fideliteGroupes']->lignes[0], 2));
    }

    public function testPageEtExportsReservesALaZoneGestion(): void
    {
        $client = static::createClient();
        $gn = $this->gn('-1 month');
        $this->inscrire($this->session($gn, places: 12), UserFactory::createOne());
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));

        $client->request('GET', '/statistique/groupes?gn=' . $gn->getId());
        static::assertResponseIsSuccessful();
        static::assertSelectorExists('#tableau-remplissage tbody td');

        foreach (self::CLES as $cle) {
            $client->request('GET', sprintf('/statistique/groupes/export/%s.csv?gn=%d', $cle, $gn->getId()));
            static::assertResponseIsSuccessful($cle);
        }

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_SCENARISTE']]));
        foreach (self::CLES as $cle) {
            $client->request('GET', sprintf('/statistique/groupes/export/%s.csv?gn=%d', $cle, $gn->getId()));
            static::assertResponseRedirects('/access_denied', null, $cle);
        }
    }

    public function testGnSansGroupeInscrit(): void
    {
        $client = static::createClient();
        $gn = $this->gn('-1 month');
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ORGA']]));

        $client->request('GET', '/statistique/groupes?gn=' . $gn->getId());

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('#tableau-remplissage', 'Aucune donnée');
    }

    private function gn(string $date): Gn
    {
        return GnFactory::createOne(['date_debut' => new \DateTime($date), 'date_fin' => new \DateTime($date)]);
    }

    private function session(Gn $gn, int $places = 12, ?object $groupe = null): GroupeGn
    {
        return GroupeGnFactory::createOne([
            'gn' => $gn,
            'groupe' => $groupe ?? GroupeFactory::createOne(),
            'placesMax' => $places,
        ]);
    }

    /** @param array{personnage?: object, billet?: string, compteDansPlaces?: bool} $options */
    private function inscrire(GroupeGn $session, User $user, array $options = []): void
    {
        ParticipantFactory::createOne([
            'gn' => $session->getGn(),
            'user' => $user,
            'groupeGn' => $session,
            'personnage' => $options['personnage'] ?? null,
            'billet' => BilletFactory::createOne([
                'gn' => $session->getGn(),
                'label' => $options['billet'] ?? 'Billet joueur',
                'compteDansPlaces' => $options['compteDansPlaces'] ?? true,
            ]),
        ]);
    }
}
