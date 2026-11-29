<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\CompetenceFamily;
use App\Entity\Gn;
use App\Entity\Level;
use App\Entity\LogAction;
use App\Entity\Personnage;
use App\Entity\PersonnageTrigger;
use App\Enum\CompetenceFamilyType;
use App\Enum\LogActionType;
use App\Enum\TriggerType;
use App\Service\Competence\LitteratureService;
use App\Service\Competence\LitteratureTriggerRattrapage;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Rattrapage des déclencheurs de Littérature (commande app:litterature:rattraper-triggers) : un sort et une potion par
 * GN sont dus à chaque participant ayant Littérature initié ou plus, sauf s'il a déjà le déclencheur du GN (ou un
 * déclencheur d'achat non rattaché) ou s'il a déjà fait ce choix depuis la fin du GN précédent (journal log_action).
 * Voir COMP-07 et LitteratureTriggersTest.
 */
#[Group('integration')]
#[Group('COMP-07')]
final class LitteratureTriggerRattrapageTest extends KernelTestCase
{
    private const int NIVEAU = Level::NIVEAU_3;

    private EntityManagerInterface $em;

    private LitteratureTriggerRattrapage $rattrapage;

    private TriggerType $sort;

    private TriggerType $potion;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->rattrapage = static::getContainer()->get(LitteratureTriggerRattrapage::class);
        [$this->sort, $this->potion] = LitteratureService::CHOICE_TAGS[self::NIVEAU];

        // La famille est reconnue par son id (CompetenceFamilyType::getId()), pas par son libellé.
        $this->em->getConnection()->insert('competence_family', ['id' => CompetenceFamilyType::LITERATURE->getId(), 'label' => 'Littérature', 'discr' => 'extended']);
    }

    public function testLaDateDeReferenceEstLaFinDuGnPrecedent(): void
    {
        $premier = GnFactory::createOne(['date_debut' => new \DateTime('2026-03-01'), 'date_fin' => new \DateTime('2026-03-03')]);
        GnFactory::createOne(['date_debut' => new \DateTime('2025-03-01'), 'date_fin' => new \DateTime('2025-03-03')]);
        $second = GnFactory::createOne(['date_debut' => new \DateTime('2026-09-01'), 'date_fin' => new \DateTime('2026-09-03')]);

        static::assertSame('2026-03-03', $this->rattrapage->getDefaultSince($second)?->format('Y-m-d'));
        static::assertSame('2025-03-03', $this->rattrapage->getDefaultSince($premier)?->format('Y-m-d'));
    }

    public function testUnParticipantSansRienRecoitUnSortEtUnePotion(): void
    {
        $gn = GnFactory::createOne();
        $lettre = $this->lettre($gn);

        $skipped = ['trigger' => 0, 'choix' => 0];
        $manquants = $this->manquants($gn, null, $skipped);

        static::assertSame([[$lettre->getId(), $this->sort], [$lettre->getId(), $this->potion]], $manquants);
        static::assertSame(['trigger' => 0, 'choix' => 0], $skipped);
    }

    public function testUnDeclencheurDuGnOuUnChoixDejaFaitEvitentLeDoublon(): void
    {
        $gn = GnFactory::createOne();
        $avecDeclencheur = $this->lettre($gn);
        $this->declencheur($avecDeclencheur, $this->sort, $gn);
        $avecChoix = $this->lettre($gn);
        $this->choixDeSort($avecChoix, new \DateTime('-1 day'));
        $choixAncien = $this->lettre($gn);
        $this->choixDeSort($choixAncien, new \DateTime('-1 year'));
        $this->em->clear();

        $skipped = ['trigger' => 0, 'choix' => 0];
        $manquants = $this->manquants($gn, new \DateTime('-1 month'), $skipped);

        static::assertSame(['trigger' => 1, 'choix' => 1], $skipped);
        static::assertContains([$avecDeclencheur->getId(), $this->potion], $manquants);
        static::assertNotContains([$avecDeclencheur->getId(), $this->sort], $manquants);
        static::assertNotContains([$avecChoix->getId(), $this->sort], $manquants);
        // Un choix antérieur à la date de référence ne compte pas.
        static::assertContains([$choixAncien->getId(), $this->sort], $manquants);
    }

    public function testUnDeclencheurDUnAutreGnNeComptePas(): void
    {
        $gn = GnFactory::createOne();
        $lettre = $this->lettre($gn);
        $this->declencheur($lettre, $this->sort, GnFactory::createOne());
        $this->em->clear();

        $skipped = ['trigger' => 0, 'choix' => 0];

        static::assertContains([$lettre->getId(), $this->sort], $this->manquants($gn, null, $skipped));
        static::assertSame(0, $skipped['trigger']);
    }

    public function testLeDeclencheurDAchatEstDuAuxVivantsQuiNEnOntAucun(): void
    {
        $sansRien = $this->lettre(null);
        $dejaServi = $this->lettre(null);
        // Pour l'achat, un déclencheur du tag, quel que soit son GN, suffit.
        $this->declencheur($dejaServi, $this->sort, GnFactory::createOne());
        $mort = $this->lettre(null, vivant: false);
        $this->em->clear();

        $skipped = ['trigger' => 0, 'choix' => 0];
        $manquants = [];
        foreach ($this->rattrapage->findMissingAchats(null, $skipped) as [$personnage, , $tag]) {
            $manquants[] = [$personnage->getId(), $tag];
        }

        static::assertContains([$sansRien->getId(), $this->sort], $manquants);
        static::assertContains([$sansRien->getId(), $this->potion], $manquants);
        static::assertNotContains([$dejaServi->getId(), $this->sort], $manquants);
        static::assertContains([$dejaServi->getId(), $this->potion], $manquants);
        static::assertSame([], array_filter($manquants, static fn (array $m): bool => $m[0] === $mort->getId()));
        static::assertSame(1, $skipped['trigger']);
    }

    /**
     * Personnage avec Littérature au niveau testé, inscrit au GN s'il est donné. La compétence est posée directement,
     * sans passer par l'achat qui donnerait ses propres déclencheurs.
     */
    private function lettre(?Gn $gn, bool $vivant = true): Personnage
    {
        $personnage = PersonnageFactory::createOne(['vivant' => $vivant]);
        $competence = CompetenceFactory::createOne([
            'competenceFamily' => $this->em->find(CompetenceFamily::class, CompetenceFamilyType::LITERATURE->getId()),
            'level' => LevelFactory::findOrCreate(['index' => self::NIVEAU]),
        ]);
        $competence->addPersonnage($personnage);
        $personnage->addCompetence($competence);
        if ($gn instanceof Gn) {
            ParticipantFactory::createOne(['gn' => $gn, 'personnage' => $personnage, 'user' => UserFactory::new()]);
        }
        $this->em->flush();

        return $personnage;
    }

    private function declencheur(Personnage $personnage, TriggerType $tag, Gn $gn): void
    {
        $trigger = (new PersonnageTrigger())
            ->setPersonnage($personnage)
            ->setTag($tag)
            ->setGn($gn)
            ->setDone(false);
        $personnage->getAllPersonnageTriggers()->add($trigger);
        $this->em->persist($trigger);
        $this->em->flush();
    }

    private function choixDeSort(Personnage $personnage, \DateTime $date): void
    {
        $log = (new LogAction())
            ->setType(LogActionType::ADD_SORT)
            ->setDate($date)
            ->setData(['personnage_id' => $personnage->getId(), 'niveau' => self::NIVEAU - 1]);
        $this->em->persist($log);
        $this->em->flush();
    }

    /**
     * @param array{trigger: int, choix: int} $skipped
     *
     * @return list<array{int|null, TriggerType}>
     */
    private function manquants(Gn $gn, ?\DateTime $since, array &$skipped): array
    {
        $relu = $this->em->find(Gn::class, $gn->getId());
        static::assertNotNull($relu);

        $manquants = [];
        foreach ($this->rattrapage->findMissing($relu, $since, $skipped) as [$personnage, , $tag]) {
            $manquants[] = [$personnage->getId(), $tag];
        }

        return $manquants;
    }
}
