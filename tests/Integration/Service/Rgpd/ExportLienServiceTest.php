<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Rgpd;

use App\Entity\DemandeDonnees;
use App\Entity\ExportDonnees;
use App\Enum\DemandeDonneesType;
use App\Repository\ExportDonneesRepository;
use App\Service\Rgpd\ExportLienService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('integration')]
// @mago-expect lint:too-many-methods
final class ExportLienServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private string $racine;
    private ExportLienService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->racine = sys_get_temp_dir() . '/rgpd-test-' . bin2hex(random_bytes(4));
        mkdir($this->racine, 0o777, true);
        $this->service = new ExportLienService($this->em, static::getContainer()->get(ExportDonneesRepository::class), $this->racine);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->racine . '/{,*/,*/*/,*/*/*/}*', GLOB_BRACE) ?: [] as $chemin) {
            is_file($chemin) && unlink($chemin);
        }
        parent::tearDown();
    }

    private function demande(): DemandeDonnees
    {
        $demande = new DemandeDonnees(DemandeDonneesType::EXPORT, str_repeat('b', 64));
        $this->em->persist($demande);
        $this->em->flush();

        return $demande;
    }

    private function zipSource(): string
    {
        $chemin = $this->racine . '/source-' . bin2hex(random_bytes(3)) . '.zip';
        file_put_contents($chemin, 'PK-test');

        return $chemin;
    }

    public function testCreationDeplaceLeZipEtNeStockeQueLEmpreinte(): void
    {
        $now = new DateTimeImmutable('2026-12-15 10:00:00');
        $resultat = $this->service->creer($this->demande(), $this->zipSource(), 7, $now);

        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $resultat['jeton']);
        self::assertNotSame($resultat['jeton'], $resultat['export']->getTokenHash());
        self::assertSame(ExportLienService::empreinte($resultat['jeton']), $resultat['export']->getTokenHash());
        self::assertSame('2026-12-22 10:00:00', $resultat['export']->getExpireLe()->format('Y-m-d H:i:s'));
        self::assertNotNull($this->service->cheminAbsolu($resultat['export']));
    }

    public function testLaDureeEstBorneEntreUnEtTrenteJours(): void
    {
        $now = new DateTimeImmutable('2026-12-15 10:00:00');
        $court = $this->service->creer($this->demande(), $this->zipSource(), 0, $now)['export'];
        $long = $this->service->creer($this->demande(), $this->zipSource(), 90, $now)['export'];

        self::assertSame('2026-12-16', $court->getExpireLe()->format('Y-m-d'));
        self::assertSame('2027-01-14', $long->getExpireLe()->format('Y-m-d'));
    }

    public function testLeLienEstValideJusquAExpiration(): void
    {
        $now = new DateTimeImmutable('2026-12-15 10:00:00');
        $resultat = $this->service->creer($this->demande(), $this->zipSource(), 1, $now);

        self::assertNotNull($this->service->trouverValide($resultat['jeton'], new DateTimeImmutable('2026-12-16 09:59:59')));
        self::assertNull($this->service->trouverValide($resultat['jeton'], new DateTimeImmutable('2026-12-16 10:00:00')));
    }

    public function testJetonInvalideOuInconnuNeDonneRien(): void
    {
        self::assertNull($this->service->trouverValide('pas-un-jeton'));
        self::assertNull($this->service->trouverValide(str_repeat('a', 64)));
    }

    public function testRevocationInvalideLeLienEtSupprimeLeFichier(): void
    {
        $resultat = $this->service->creer($this->demande(), $this->zipSource());
        $chemin = $this->service->cheminAbsolu($resultat['export']);
        self::assertNotNull($chemin);

        $this->service->revoquer($resultat['export']);

        self::assertFileDoesNotExist($chemin);
        self::assertNull($this->service->trouverValide($resultat['jeton']));
        self::assertFalse($resultat['export']->estValide());
    }

    public function testPurgeSupprimeSeulementLesExportsExpires(): void
    {
        $now = new DateTimeImmutable('2026-12-15 10:00:00');
        $expire = $this->service->creer($this->demande(), $this->zipSource(), 1, $now)['export'];
        $actif = $this->service->creer($this->demande(), $this->zipSource(), 7, $now)['export'];
        $apres = new DateTimeImmutable('2026-12-17 00:00:00');

        self::assertSame(1, $this->service->purgerExpires($apres, false), 'simulation');
        self::assertNotNull($this->service->cheminAbsolu($expire));

        self::assertSame(1, $this->service->purgerExpires($apres, true));
        self::assertNull($this->service->cheminAbsolu($expire));
        self::assertNotNull($this->service->cheminAbsolu($actif));
        self::assertSame(0, $this->service->purgerExpires($apres, true), 'idempotent');
    }

    public function testCompteurDeTelechargements(): void
    {
        $export = $this->service->creer($this->demande(), $this->zipSource())['export'];

        $this->service->enregistrerTelechargement($export);
        $this->service->enregistrerTelechargement($export);

        self::assertInstanceOf(ExportDonnees::class, $export);
        self::assertSame(2, $export->getTelechargements());
    }
}
