<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Bonus;
use App\Entity\Competence;
use App\Entity\ExperienceGain;
use App\Entity\ExperienceUsage;
use App\Entity\OrigineBonus;
use App\Entity\Personnage;
use App\Entity\PersonnageApprentissage;
use App\Entity\PersonnageBonus;
use App\Entity\PersonnageLangues;
use App\Entity\PersonnageSecondaireCompetence;
use App\Entity\PersonnageTrigger;
use App\Enum\AnomalieType;
use App\Enum\BonusPeriode;
use App\Enum\BonusType;
use App\Enum\TriggerType;
use App\Service\AnomalieService;
use App\Tests\Factory\AgeFactory;
use App\Tests\Factory\BilletFactory;
use App\Tests\Factory\BonusFactory;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\LangueFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\PersonnageSecondaireFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Lot 3 de la page /anomalies (ANO-09 à 12, 16 à 19). Brouillon : docs/rulebook-brouillons/anomalies-personnages.md.
 */
#[Group('integration')]
// @mago-expect lint:too-many-methods
final class AnomalieServiceLot3Test extends KernelTestCase
{
    private EntityManagerInterface $em;
    private AnomalieService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->service = static::getContainer()->get(AnomalieService::class);
    }

    #[Group('ANO-01')]
    public function testUneLangueDeBonusNEstPasEnTropSaufSiLeBonusEstInactif(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $langue = LangueFactory::createOne();
        $ligneLangue = (new PersonnageLangues())
            ->setPersonnage($personnage)
            ->setLangue($langue)
            ->setSource('LITTERATURE');
        $personnage->addPersonnageLangues($ligneLangue);
        $this->em->persist($ligneLangue);
        $this->em->flush();
        static::assertContains(AnomalieType::LANGUES, $this->codes($personnage));

        $bonus = BonusFactory::createOne(['type' => BonusType::LANGUE->value, 'periode' => BonusPeriode::NATIVE->value]);
        $bonus->setJsonData(['langue' => $langue->getId()]);
        $lien = (new PersonnageBonus())
            ->setPersonnage($this->em->find(Personnage::class, $personnage->getId()))
            ->setBonus($bonus)
            ->setStatus('ACTIVE');
        $this->em->persist($lien);
        $this->em->flush();
        $this->em->clear();
        static::assertNotContains(AnomalieType::LANGUES, $this->codes($personnage));

        $this->em->getConnection()->executeStatement("UPDATE personnage_bonus SET status = 'DELETED' WHERE personnage_id = ?", [$personnage->getId()]);
        $this->em->clear();
        static::assertContains(AnomalieType::LANGUES, $this->codes($personnage));
    }

    #[Group('ANO-09')]
    public function testUnInitieSansApprentiEstUnNiveauSaute(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $this->donner($personnage, $this->competence('Cartographie test', 2));

        static::assertContains(AnomalieType::NIVEAU_SAUTE, $this->codes($personnage));
    }

    #[Group('ANO-09')]
    public function testApprentiPuisInitieNEstPasUnNiveauSaute(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $famille = CompetenceFamilyFactory::createOne(['label' => 'Cartographie suivie']);
        $this->donner($personnage, $this->competence($famille, 1));
        $this->donner($personnage, $this->competence($famille, 2));

        static::assertNotContains(AnomalieType::NIVEAU_SAUTE, $this->codes($personnage));
    }

    #[Group('ANO-09')]
    public function testSeulLeSoldatDuPersonnageSecondaireEstExclu(): void
    {
        $competence = $this->competence('Survie test', 2);
        $secondaire = PersonnageSecondaireFactory::createOne();
        $lien = (new PersonnageSecondaireCompetence())
            ->setPersonnageSecondaire($secondaire)
            ->setCompetence($competence);
        $this->em->persist($lien);
        $soldat = PersonnageFactory::createOne(['xp' => 0]);
        $this->donner($soldat, $competence);
        $participation = ParticipantFactory::createOne(['personnage' => $soldat, 'user' => $soldat->getUser()]);
        $participation->setPersonnageSecondaire($secondaire);
        $joueur = PersonnageFactory::createOne(['xp' => 0]);
        $this->donner($joueur, $competence);

        static::assertNotContains(AnomalieType::NIVEAU_SAUTE, $this->codes($soldat));
        static::assertContains(AnomalieType::NIVEAU_SAUTE, $this->codes($joueur));
    }

    #[Group('ANO-10')]
    public function testUneDepenseSansLaCompetenceNiRemboursementEstSignalee(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $this->depenser($personnage, $this->competence('Herboristerie test', 1), 4);

        $ligne = $this->ligne($personnage, AnomalieType::XP_SANS_COMPETENCE);
        static::assertSame(4, $ligne['reel']);
    }

    #[Group('ANO-10')]
    public function testUneDepenseRembourseeAuRetraitNEstPasSignalee(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $competence = $this->competence('Herboristerie remboursée', 1);
        $this->depenser($personnage, $competence, 4);
        $gain = (new ExperienceGain())
            ->setPersonnage($personnage)
            ->setXpGain(4)
            ->setOperationDate(new DateTime())
            ->setExplanation('Suppression de la compétence ' . $competence->getLabel());
        $this->em->persist($gain);
        $this->em->flush();

        static::assertNotContains(AnomalieType::XP_SANS_COMPETENCE, $this->codes($personnage));
    }

    #[Group('ANO-11')]
    public function testUnApprentissageEnAttenteSurUneCompetenceAcquiseEstSignale(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $competence = $this->competence('Torture test', 1);
        $this->donner($personnage, $competence);
        $apprentissage = (new PersonnageApprentissage())
            ->setPersonnage($personnage)
            ->setCompetence($competence)
            ->setEnseignant(PersonnageFactory::createOne())
            ->setCreatedAt(new DateTime());
        $this->em->persist($apprentissage);
        $this->em->flush();

        static::assertContains(AnomalieType::APPRENTISSAGE_INUTILE, $this->codes($personnage));
    }

    #[Group('ANO-12')]
    public function testUnChoixDePotionSansAlchimieEstOrphelin(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $this->declencheur($personnage, TriggerType::ALCHIMIE_APPRENTI);
        $this->declencheur($personnage, TriggerType::ALCHIMIE_APPRENTI);
        // Les langues ne sont pas vérifiées : l'origine et le groupe en donnent aussi.
        $this->declencheur($personnage, TriggerType::LANGUE_COURANTE);

        $ligne = $this->ligne($personnage, AnomalieType::DECLENCHEUR_ORPHELIN);
        static::assertSame([2, 'ALCHIMIE APPRENTI x2'], [$ligne['reel'], $ligne['detail']]);
    }

    #[Group('ANO-12')]
    public function testUnChoixDePotionAvecAlchimieNEstPasOrphelin(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $this->donner($personnage, $this->competence(CompetenceFamilyFactory::createOne(['label' => 'Alchimie']), 1));
        $this->declencheur($personnage, TriggerType::ALCHIMIE_APPRENTI);

        static::assertNotContains(AnomalieType::DECLENCHEUR_ORPHELIN, $this->codes($personnage));
    }

    #[Group('ANO-16')]
    public function testUnInscritAuGnActifSansGroupeEstSignaleSaufPnj(): void
    {
        $gn = GnFactory::createOne(['actif' => true]);
        $joueur = PersonnageFactory::createOne(['xp' => 0]);
        ParticipantFactory::createOne(['personnage' => $joueur, 'user' => $joueur->getUser(), 'gn' => $gn]);
        $pnj = PersonnageFactory::createOne(['xp' => 0]);
        ParticipantFactory::createOne([
            'personnage' => $pnj,
            'user' => $pnj->getUser(),
            'gn' => $gn,
            'billet' => BilletFactory::createOne(['label' => 'Billet PNJ', 'gn' => $gn]),
        ]);

        static::assertContains(AnomalieType::SANS_GROUPE, $this->codes($joueur));
        static::assertNotContains(AnomalieType::SANS_GROUPE, $this->codes($pnj));
    }

    #[Group('ANO-17')]
    public function testUnVivantSansCompteEstSignale(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $this->em->getConnection()->executeStatement('UPDATE personnage SET user_id = NULL WHERE id = ?', [$personnage->getId()]);

        static::assertContains(AnomalieType::SANS_COMPTE, $this->codes($personnage));
    }

    #[Group('ANO-18')]
    public function testUnAgeReelDansUneAutreTrancheEstSignale(): void
    {
        $jeune = AgeFactory::createOne(['label' => 'Tranche test 9000', 'minimumValue' => 9000]);
        AgeFactory::createOne(['label' => 'Tranche test 9010', 'minimumValue' => 9010]);
        $personnage = PersonnageFactory::createOne(['xp' => 0, 'age' => $jeune]);
        $personnage->setAgeReel(9015);
        $this->em->flush();

        static::assertSame('9015 ans : Tranche test 9000 au lieu de Tranche test 9010', $this->ligne($personnage, AnomalieType::TRANCHE_AGE)['detail']);
    }

    #[Group('ANO-19')]
    public function testUnJoueurDUneOrigineABonusSansDecisionEstSignale(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 0]);
        $origine = (new OrigineBonus())
            ->setTerritoire($personnage->getTerritoire())
            ->setBonus($bonus = BonusFactory::createOne(['periode' => BonusPeriode::NATIVE->value]))
            ->setStatus('ACTIVE');
        $this->em->persist($origine);
        $this->em->flush();
        $bonusId = $bonus->getId();
        $gn = GnFactory::createOne();
        ParticipantFactory::createOne([
            'personnage' => $personnage,
            'user' => $personnage->getUser(),
            'gn' => $gn,
            'groupeGn' => GroupeGnFactory::createOne(['gn' => $gn]),
        ]);

        static::assertSame(1, $this->ligne($personnage, AnomalieType::BONUS_ORIGINE_MANQUANT)['reel']);

        // Une décision, même refusée (ligne supprimée), suffit.
        $decision = (new PersonnageBonus())
            ->setPersonnage($this->em->find(Personnage::class, $personnage->getId()))
            ->setBonus($this->em->find(Bonus::class, $bonusId))
            ->setSource('ORIGINE')
            ->setStatus('DELETED');
        $this->em->persist($decision);
        $this->em->flush();

        static::assertNotContains(AnomalieType::BONUS_ORIGINE_MANQUANT, $this->codes($personnage));
    }

    private function competence(mixed $famille, int $niveau): Competence
    {
        return CompetenceFactory::createOne([
            'competenceFamily' => \is_string($famille) ? CompetenceFamilyFactory::createOne(['label' => $famille]) : $famille,
            'level' => LevelFactory::createOne(['index' => $niveau, 'label' => 'Niveau ' . $niveau]),
        ]);
    }

    private function donner(Personnage $personnage, Competence $competence): void
    {
        $competence->addPersonnage($personnage);
        $personnage->addCompetence($competence);
        $this->em->flush();
    }

    private function depenser(Personnage $personnage, Competence $competence, int $xp): void
    {
        $usage = (new ExperienceUsage())
            ->setPersonnage($personnage)
            ->setCompetence($competence)
            ->setXpUse($xp)
            ->setOperationDate(new DateTime());
        $this->em->persist($usage);
        $this->em->flush();
    }

    private function declencheur(Personnage $personnage, TriggerType $tag): void
    {
        $declencheur = (new PersonnageTrigger())
            ->setPersonnage($personnage)
            ->setTag($tag)
            ->setDone(false);
        $personnage->addPersonnageTrigger($declencheur);
        $this->em->persist($declencheur);
        $this->em->flush();
    }

    /** @return list<AnomalieType> */
    private function codes(Personnage $personnage): array
    {
        return array_map(static fn (array $ligne): AnomalieType => $ligne['code'], $this->service->calculer([(int) $personnage->getId()]));
    }

    /** @return array{personnage: int, code: AnomalieType, detail: string, attendu: ?int, reel: ?int} */
    private function ligne(Personnage $personnage, AnomalieType $code): array
    {
        foreach ($this->service->calculer([(int) $personnage->getId()]) as $ligne) {
            if ($code === $ligne['code']) {
                return $ligne;
            }
        }

        static::fail($code->value . ' non détectée');
    }
}
