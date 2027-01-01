<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Rgpd;

use App\Entity\User;
use App\Service\Rgpd\ExportDonneesService;
use App\Tests\Factory\EtatCivilFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use ZipArchive;

/**
 * Export des données personnelles : contenu du zip vérifié en lisant le zip produit.
 */
#[Group('integration')]
// @mago-expect lint:too-many-methods
class ExportDonneesServiceTest extends KernelTestCase
{
    private Connection $db;
    private ExportDonneesService $service;
    private string $dossier;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->db = static::getContainer()->get(Connection::class);
        $this->service = new ExportDonneesService($this->db);
        $this->dossier = sys_get_temp_dir() . '/export-rgpd-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dossier . '/*') ?: [] as $fichier) {
            unlink($fichier);
        }
        if (is_dir($this->dossier)) {
            rmdir($this->dossier);
        }
        parent::tearDown();
    }

    public function testZipCreeEtLisibleAvecLesFichiersAttendus(): void
    {
        $user = $this->creerUser('Dupont', 'Jean');
        $chemin = $this->dossier . '/sous/export.zip';

        $resultat = $this->service->genererZip((int) $user->getId(), $chemin, new DateTimeImmutable('2026-12-15 10:30:00'));

        static::assertFileExists($chemin);
        static::assertSame(filesize($chemin), $resultat['taille']);
        $zip = $this->ouvrir($chemin);
        static::assertNotFalse($zip->locateName('donnees.json'));
        static::assertNotFalse($zip->locateName('LISEZMOI.txt'));
        static::assertSame($zip->numFiles, $resultat['fichiers']);
        $lisezmoi = (string) $zip->getFromName('LISEZMOI.txt');
        static::assertStringContainsString('15/12/2026', $lisezmoi);
        static::assertStringContainsString('gestion@eveoniris.com', $lisezmoi);
        $zip->close();
    }

    public function testDonneesJsonContientEmailEtatCivilEtPersonnage(): void
    {
        $user = $this->creerUser('Dupont', 'Jean');
        PersonnageFactory::createOne(['user' => $user, 'nom' => 'Conan le test']);
        $personnageId = (int) $this->db->fetchOne('SELECT id FROM personnage WHERE user_id = ?', [$user->getId()]);
        $this->db->insert('personnage_background', [
            'text' => 'Histoire secrète du personnage',
            'visibility' => 'PUBLIC',
            'creation_date' => '2026-01-01 00:00:00',
            'update_date' => '2026-01-01 00:00:00',
            'personnage_id' => $personnageId,
            'user_id' => $user->getId(),
            'gn_id' => GnFactory::createOne()->getId(),
            'discr' => 'extended',
        ]);
        $this->message(null, (int) $user->getId(), 'Reçu pour moi');
        $this->message($user->getId(), (int) UserFactory::createOne()->getId(), 'Envoyé par moi');

        $json = $this->json($user);

        static::assertSame($user->getEmail(), $json['compte'][0]['email']);
        static::assertSame(1, (int) $json['compte'][0]['notification_email']);
        static::assertSame('Dupont', $json['etat_civil'][0]['nom']);
        static::assertSame('Jean', $json['etat_civil'][0]['prenom']);
        static::assertSame('Conan le test', $json['personnages'][0]['nom']);
        static::assertSame('Histoire secrète du personnage', $json['personnages_backgrounds'][0]['text']);
        static::assertSame('Reçu pour moi', $json['messages_recus'][0]['title']);
        static::assertSame('Envoyé par moi', $json['messages_envoyes'][0]['title']);
    }

    public function testAucunSecretDansLeZip(): void
    {
        $user = $this->creerUser('Dupont', 'Jean');
        $this->db->executeStatement("UPDATE user SET password = 'hash-mdp-secret', pwd = 'pwd-secret', salt = 'sel-secret', confirmationToken = 'jeton-secret' WHERE id = ?", [$user->getId()]);
        $this->db->insert('api_client', [
            'name' => 'Mon client',
            'client_id' => 'cid-visible',
            'secret_hash' => 'secret-hash-api',
            'active' => 1,
            'created_at' => '2026-01-01 00:00:00',
            'user_id' => $user->getId(),
        ]);
        $chemin = $this->dossier . '/export.zip';

        $this->service->genererZip((int) $user->getId(), $chemin);

        $zip = $this->ouvrir($chemin);
        $tout = '';
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $tout .= (string) $zip->getFromIndex($i);
        }
        $zip->close();
        static::assertStringContainsString('cid-visible', $tout);
        foreach (['hash-mdp-secret', 'pwd-secret', 'sel-secret', 'jeton-secret', 'secret-hash-api', 'secret_hash'] as $secret) {
            static::assertStringNotContainsString($secret, $tout, $secret);
        }
    }

    public function testCsvPresentPourSectionRempliePasPourSectionVide(): void
    {
        $user = $this->creerUser('Dupont', 'Jean');
        $chemin = $this->dossier . '/export.zip';

        $resultat = $this->service->genererZip((int) $user->getId(), $chemin);

        $zip = $this->ouvrir($chemin);
        static::assertNotFalse($zip->locateName('etat_civil.csv'));
        static::assertFalse($zip->locateName('clients_api.csv'));
        static::assertSame(0, $resultat['sections']['clients_api']);
        static::assertSame(1, $resultat['sections']['etat_civil']);
        $csv = (string) $zip->getFromName('etat_civil.csv');
        static::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        static::assertStringContainsString('nom;prenom', $csv);
        static::assertStringContainsString('Dupont', $csv);
        $zip->close();
    }

    public function testNeDivulguePasLesDonneesDUnAutreUtilisateur(): void
    {
        $moi = $this->creerUser('Dupont', 'Jean');
        $autre = $this->creerUser('Martin', 'Paul');
        PersonnageFactory::createOne(['user' => $autre, 'nom' => 'Personnage de l autre']);
        $this->message(null, (int) $autre->getId(), 'Message prive autre');
        $chemin = $this->dossier . '/export.zip';

        $this->service->genererZip((int) $moi->getId(), $chemin);

        $zip = $this->ouvrir($chemin);
        $tout = '';
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $tout .= (string) $zip->getFromIndex($i);
        }
        $zip->close();
        static::assertStringContainsString('Dupont', $tout);
        foreach (['Martin', 'Paul', (string) $autre->getEmail(), 'Personnage de l autre', 'Message prive autre'] as $valeur) {
            static::assertStringNotContainsString($valeur, $tout, $valeur);
        }
    }

    public function testSectionsVidesSansException(): void
    {
        $user = UserFactory::createOne();

        $sections = $this->service->collecter((int) $user->getId());

        static::assertSame([], $sections['personnages']);
        static::assertSame([], $sections['journal_actions']);
        static::assertSame([], $sections['demandes_donnees']);
    }

    private function creerUser(string $nom, string $prenom): User
    {
        return UserFactory::createOne([
            'etatCivil' => EtatCivilFactory::new(['nom' => $nom, 'prenom' => $prenom]),
        ]);
    }

    private function message(?int $auteur, int $destinataire, string $titre): void
    {
        $this->db->insert('message', [
            'title' => $titre,
            'text' => 'Texte',
            'creation_date' => '2026-01-01 00:00:00',
            'update_date' => '2026-01-01 00:00:00',
            'lu' => 0,
            'archived' => 0,
            'auteur' => $auteur,
            'destinataire' => $destinataire,
            'discr' => 'extended',
            'important' => 0,
        ]);
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function json(User $user): array
    {
        $chemin = $this->dossier . '/export.zip';
        $this->service->genererZip((int) $user->getId(), $chemin);
        $zip = $this->ouvrir($chemin);
        $json = json_decode((string) $zip->getFromName('donnees.json'), true, 512, JSON_THROW_ON_ERROR);
        $zip->close();

        return $json;
    }

    private function ouvrir(string $chemin): ZipArchive
    {
        $zip = new ZipArchive();
        static::assertTrue($zip->open($chemin));

        return $zip;
    }
}
