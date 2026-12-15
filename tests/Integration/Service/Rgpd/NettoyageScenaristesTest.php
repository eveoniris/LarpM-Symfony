<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Rgpd;

use App\Entity\DemandeDonnees;
use App\Entity\DemandeDonneesScenariste;
use App\Entity\User;
use App\Enum\DemandeDonneesType;
use App\Enum\DonneesBloc;
use App\Enum\PersonnageChoix;
use App\Repository\DemandeDonneesRepository;
use App\Service\Rgpd\AnonymisationService;
use App\Service\Rgpd\DemandeDonneesMailer;
use App\Service\Rgpd\TraitementDemandesService;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use ReflectionMethod;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Suivi du nettoyage des scénaristes : ligne créée à la notification, sans doublon, rappel unique à 14 jours.
 */
#[Group('integration')]
final class NettoyageScenaristesTest extends KernelTestCase
{
    private Connection $db;
    private EntityManagerInterface $em;
    private TraitementDemandesService $service;
    private DateTimeImmutable $t0;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->db = $container->get(Connection::class);
        $this->em = $container->get(EntityManagerInterface::class);
        $this->t0 = new DateTimeImmutable('2026-12-15 10:00:00');
        $this->service = new TraitementDemandesService(
            $this->em,
            $container->get(DemandeDonneesRepository::class),
            new AnonymisationService($this->db),
            $container->get(DemandeDonneesMailer::class),
            new NullLogger(),
        );
    }

    private function demande(User $user): DemandeDonnees
    {
        $demande = new DemandeDonnees(DemandeDonneesType::EFFACEMENT_PARTIEL, str_repeat('a', 64), $user, $this->t0->modify('-1 hour'));
        $demande->setPerimetre([
            'blocs' => [DonneesBloc::PERSONNAGES->value],
            'personnages' => [],
            'personnage_par_defaut' => PersonnageChoix::DELIER->value,
            'export_avant' => false,
        ]);
        $this->em->persist($demande);
        $this->em->flush();
        $demande->confirmer($this->t0);
        $this->em->flush();

        return $demande;
    }

    private function ligne(DemandeDonnees $demande, User $scenariste, DateTimeImmutable $notifieLe): DemandeDonneesScenariste
    {
        $ligne = new DemandeDonneesScenariste($demande, $scenariste, 'personnage(s) : #1 Conan ; groupe(s) : aucun', $notifieLe);
        $this->em->persist($ligne);
        $this->em->flush();

        return $ligne;
    }

    public function testExecutionCreeUneLigneParScenaristeEtPointeVersLaPage(): void
    {
        $user = UserFactory::createOne();
        $scenariste = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $user, 'nom' => 'Conan Test']);
        $this->db->executeStatement('UPDATE personnage SET scenariste_id = ? WHERE id = ?', [$scenariste->getId(), $personnage->getId()]);
        $demande = $this->demande($user);

        $this->service->traiter($this->t0->modify('+25 hours'), true);

        $lignes = $this->em->getRepository(DemandeDonneesScenariste::class)->findBy(['demande' => $demande]);
        static::assertCount(1, $lignes);
        static::assertSame($scenariste->getId(), $lignes[0]->getScenariste()?->getId());
        static::assertStringContainsString('Conan Test', $lignes[0]->getResume());
        static::assertFalse($lignes[0]->estFait());

        $url = (string) $this->db->fetchOne('SELECT url FROM notification WHERE user_id = ?', [$scenariste->getId()]);
        static::assertSame('/scenariste/nettoyage-donnees', $url);

        $destinataires = array_map(static fn ($m): string => $m->getTo()[0]->getAddress(), self::getMailerMessages());
        $indice = array_search($scenariste->getEmail(), $destinataires, true);
        static::assertNotFalse($indice);
        static::assertStringContainsString('/scenariste/nettoyage-donnees', (string) self::getMailerMessages()[$indice]->getTextBody());
    }

    public function testPasDeDoublonPourLeMemePersonnage(): void
    {
        $user = UserFactory::createOne();
        $scenariste = UserFactory::createOne();
        $demande = $this->demande($user);
        $affectes = [['id' => 1, 'nom' => 'Conan', 'scenaristes' => [$scenariste->getId()], 'groupes' => ['Les Loups']]];
        $notifier = new ReflectionMethod($this->service, 'notifierScenaristes');
        $erreurs = [];

        $notifier->invokeArgs($this->service, [$demande, $affectes, 0, &$erreurs]);
        $notifier->invokeArgs($this->service, [$demande, $affectes, 0, &$erreurs]);

        static::assertCount(1, $this->em->getRepository(DemandeDonneesScenariste::class)->findBy(['demande' => $demande]));
        static::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM notification WHERE user_id = ?', [$scenariste->getId()]));
        static::assertCount(1, self::getMailerMessages());

        // Un personnage de plus pour la même demande (repli héritier) : une seule ligne, nouvelle notification limitée au nouveau.
        $affectes[] = ['id' => 2, 'nom' => 'Valeria', 'scenaristes' => [$scenariste->getId()], 'groupes' => []];
        $notifier->invokeArgs($this->service, [$demande, $affectes, 0, &$erreurs]);

        $lignes = $this->em->getRepository(DemandeDonneesScenariste::class)->findBy(['demande' => $demande]);
        static::assertCount(1, $lignes);
        static::assertStringContainsString('#2 Valeria', $lignes[0]->getResume());
        static::assertStringContainsString('#1 Conan', $lignes[0]->getResume());
        static::assertCount(2, self::getMailerMessages());
    }

    public function testRappelUniqueApres14Jours(): void
    {
        $demande = $this->demande(UserFactory::createOne());
        $ancien = UserFactory::createOne();
        $recent = UserFactory::createOne();
        $fait = UserFactory::createOne();
        $ligneAncienne = $this->ligne($demande, $ancien, $this->t0->modify('-15 days'));
        $this->ligne($demande, $recent, $this->t0->modify('-13 days'));
        $this->ligne($demande, $fait, $this->t0->modify('-20 days'))->marquerFait($this->t0->modify('-2 days'));
        $this->em->flush();

        $simulation = $this->service->rappeler($this->t0, false);
        static::assertSame(1, $simulation['rappels']);
        static::assertCount(0, self::getMailerMessages());
        static::assertNull($ligneAncienne->getRappelLe());

        $reel = $this->service->rappeler($this->t0, true);
        static::assertSame(1, $reel['rappels']);
        static::assertSame([], $reel['erreurs']);
        $mails = self::getMailerMessages();
        static::assertCount(1, $mails);
        static::assertSame($ancien->getEmail(), $mails[0]->getTo()[0]->getAddress());
        static::assertStringContainsString($demande->getReference(), (string) $mails[0]->getSubject());
        static::assertEquals($this->t0, $ligneAncienne->getRappelLe());

        // Une seule fois.
        static::assertSame(0, $this->service->rappeler($this->t0->modify('+1 hour'), true)['rappels']);
        static::assertCount(1, self::getMailerMessages());
    }
}
