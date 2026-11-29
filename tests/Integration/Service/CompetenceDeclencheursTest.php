<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Competence;
use App\Entity\Domaine;
use App\Entity\Personnage;
use App\Entity\PersonnagesReligions;
use App\Entity\PersonnageTrigger;
use App\Entity\Sort;
use App\Enum\TriggerType;
use App\Service\CompetenceService;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\ReligionFactory;
use App\Tests\Factory\ReligionLevelFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Déclencheurs (choix à faire par le joueur) donnés à l'achat d'un niveau de compétence, et retirés avec lui.
 *
 * Comportement actuel du code, en attente de règles du rulebook (brouillons COMP-03 à COMP-07, statut À confirmer).
 * Un déclencheur « en attente » n'est ni fait ni consommé ; au retrait de la compétence, les déclencheurs en attente
 * du niveau retiré sont consommés, ceux déjà utilisés restent tels quels.
 */
#[Group('integration')]
// @mago-expect lint:too-many-methods
final class CompetenceDeclencheursTest extends KernelTestCase
{
    private CompetenceService $competenceService;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->competenceService = static::getContainer()->get(CompetenceService::class);
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    /** @return array<string, array{string, int, array<string, int>}> */
    public static function declencheursProvider(): array
    {
        $alchimie = 'Alchimie';
        $artisanat = 'Artisanat';
        $magie = 'Magie';
        $litterature = 'Littérature';

        return [
            'COMP-03 Alchimie apprenti' => [$alchimie, 1, [TriggerType::ALCHIMIE_APPRENTI->value => 2]],
            'COMP-03 Alchimie initié' => [$alchimie, 2, [TriggerType::ALCHIMIE_INITIE->value => 1]],
            'COMP-03 Alchimie expert' => [$alchimie, 3, [TriggerType::ALCHIMIE_EXPERT->value => 1]],
            'COMP-03 Alchimie maître' => [$alchimie, 4, [TriggerType::ALCHIMIE_MAITRE->value => 1]],
            'COMP-04 Artisanat apprenti' => [$artisanat, 1, []],
            'COMP-04 Artisanat initié' => [$artisanat, 2, []],
            'COMP-04 Artisanat expert' => [$artisanat, 3, [TriggerType::TECHNOLOGIE->value => 1]],
            'COMP-04 Artisanat maître' => [$artisanat, 4, [TriggerType::TECHNOLOGIE->value => 1]],
            'COMP-05 Magie apprenti' => [$magie, 1, [TriggerType::DOMAINE_MAGIE->value => 1, TriggerType::SORT_APPRENTI->value => 1]],
            'COMP-05 Magie initié' => [$magie, 2, [TriggerType::SORT_INITIE->value => 1]],
            'COMP-05 Magie expert' => [$magie, 3, [TriggerType::MAGIE_EXPERT->value => 1, TriggerType::SORT_EXPERT->value => 1]],
            'COMP-05 Magie maître' => [$magie, 4, [TriggerType::SORT_MAITRE->value => 1]],
            'COMP-07 Littérature apprenti' => [$litterature, 1, [TriggerType::LANGUE_COURANTE->value => 2]],
            'COMP-07 Littérature initié' => [
                $litterature,
                2,
                [
                    TriggerType::LANGUE_COURANTE->value => 3,
                    TriggerType::SORT_APPRENTI->value => 1,
                    TriggerType::ALCHIMIE_APPRENTI->value => 1,
                ],
            ],
            'COMP-07 Littérature expert' => [
                $litterature,
                3,
                [
                    TriggerType::LANGUE_COURANTE->value => 3,
                    TriggerType::LANGUE_ANCIENNE->value => 1,
                    TriggerType::SORT_INITIE->value => 1,
                    TriggerType::ALCHIMIE_INITIE->value => 1,
                ],
            ],
            'COMP-07 Littérature maître' => [
                $litterature,
                4,
                [
                    TriggerType::LANGUE_COURANTE->value => 3,
                    TriggerType::LANGUE_ANCIENNE->value => 1,
                    TriggerType::SORT_EXPERT->value => 1,
                    TriggerType::ALCHIMIE_EXPERT->value => 1,
                ],
            ],
        ];
    }

    /** @param array<string, int> $attendus */
    #[DataProvider('declencheursProvider')]
    #[Group('COMP-03')]
    #[Group('COMP-04')]
    #[Group('COMP-05')]
    #[Group('COMP-07')]
    public function testLAchatDonneLesDeclencheursDuNiveau(string $famille, int $niveau, array $attendus): void
    {
        $this->creerUnSort();
        [$personnage] = $this->acheter($famille, $niveau);

        static::assertSame($attendus, $this->enAttente($personnage));
    }

    /** @param array<string, int> $attendus */
    #[DataProvider('declencheursProvider')]
    #[Group('COMP-03')]
    #[Group('COMP-04')]
    #[Group('COMP-05')]
    #[Group('COMP-07')]
    public function testLeRetraitConsommeLesDeclencheursEnAttenteDuNiveau(string $famille, int $niveau, array $attendus): void
    {
        $this->creerUnSort();
        [$personnage, $competence] = $this->acheter($famille, $niveau);

        $this->retirer($personnage, $competence);

        static::assertSame([], $this->enAttente($personnage), 'déclencheurs encore en attente après le retrait');
    }

    #[Group('COMP-03')]
    public function testLeRetraitNeTouchePasAuxChoixDejaFaitsNiAuxAutresDeclencheurs(): void
    {
        [$personnage, $competence] = $this->acheter('Alchimie', 1);

        // Le joueur a déjà choisi une de ses deux potions d'apprenti.
        $utilise = $this->triggers($personnage)[0];
        $utilise->consume('Potion choisie');
        // Un déclencheur sans lien avec l'Alchimie.
        $autre = (new PersonnageTrigger())
            ->setPersonnage($personnage)
            ->setTag(TriggerType::TECHNOLOGIE->value)
            ->setDone(false);
        $this->em->persist($autre);
        $this->em->flush();
        $utiliseId = $utilise->getId();

        $this->retirer($personnage, $competence);

        static::assertSame([TriggerType::TECHNOLOGIE->value => 1], $this->enAttente($personnage));
        static::assertSame('Potion choisie', $this->em->find(PersonnageTrigger::class, $utiliseId)?->getChoiceLabel());
    }

    #[Group('COMP-05')]
    #[Group('COMP-07')]
    public function testLeRetraitDeMagieGardeLeSortAcheteAvecLitterature(): void
    {
        $this->creerUnSort();
        [$personnage, $competence] = $this->acheter('Magie', 1);
        // Sort d'apprenti acheté avec Littérature initié, pas encore rattaché à un GN.
        $achat = (new PersonnageTrigger())
            ->setPersonnage($personnage)
            ->setTag(TriggerType::SORT_APPRENTI->value)
            ->setDone(false)
            ->setSource(PersonnageTrigger::SOURCE_ACHAT);
        $this->em->persist($achat);
        $this->em->flush();

        $this->retirer($personnage, $competence);

        static::assertSame([TriggerType::SORT_APPRENTI->value => 1], $this->enAttente($personnage));
        static::assertSame(PersonnageTrigger::SOURCE_ACHAT, $this->triggers($personnage)[2]->getSource());
    }

    #[Group('COMP-05')]
    public function testMagieNeDonneRienQuandToutesLesSortsSontConnus(): void
    {
        // Sans aucun sort en base, le personnage « connaît » déjà tous les sorts disponibles.
        $this->em->createQuery('DELETE FROM ' . Sort::class)->execute();

        [$personnage] = $this->acheter('Magie', 1);

        static::assertSame([], $this->enAttente($personnage));
    }

    /** @return array<string, array{int, array<string, int>}> */
    public static function pretriseProvider(): array
    {
        return [
            'apprenti' => [1, []],
            'initié' => [2, [TriggerType::PRETRISE_INITIE->value => 1]],
            'expert' => [3, [TriggerType::PRETRISE_INITIE->value => 2]],
            'maître' => [4, [TriggerType::PRETRISE_INITIE->value => 3]],
        ];
    }

    /** @param array<string, int> $attendus */
    #[DataProvider('pretriseProvider')]
    #[Group('COMP-06')]
    public function testPretriseDonneDesDescriptionsDeReligionAChoisir(int $niveau, array $attendus): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 1000, 'isCreation' => true]);
        $lien = (new PersonnagesReligions())
            ->setPersonnage($personnage)
            ->setReligion(ReligionFactory::createOne())
            ->setReligionLevel(ReligionLevelFactory::createOne(['index' => 2]));
        $this->em->persist($lien);
        $this->em->flush();
        $this->em->refresh($personnage);

        [$personnage, $competence] = $this->acheter('Prêtrise', $niveau, $personnage);
        static::assertSame($attendus, $this->enAttente($personnage));

        $this->retirer($personnage, $competence);
        static::assertSame([], $this->enAttente($personnage));
    }

    #[Group('COMP-06')]
    public function testPretriseSansReligionNeDonneAucunDeclencheur(): void
    {
        [$personnage] = $this->acheter('Prêtrise', 4);

        static::assertSame([], $this->enAttente($personnage));
    }

    /** @return array{Personnage, Competence} */
    private function acheter(string $famille, int $niveau, ?Personnage $personnage = null): array
    {
        $competence = CompetenceFactory::createOne([
            'competenceFamily' => CompetenceFamilyFactory::createOne(['label' => $famille]),
            'level' => LevelFactory::createOne(['index' => $niveau]),
        ]);
        $personnage ??= PersonnageFactory::createOne(['xp' => 1000]);

        $this->competenceService->getCompetenceService($competence)->setPersonnage($personnage)->addCompetence(0);
        $this->em->flush();

        return $this->recharger($personnage, $competence);
    }

    private function retirer(Personnage $personnage, Competence $competence): void
    {
        [$personnage, $competence] = $this->recharger($personnage, $competence);
        $this->competenceService->getCompetenceService($competence)->setPersonnage($personnage)->removeCompetence(0);
        $this->em->flush();
    }

    /** @return array{Personnage, Competence} */
    private function recharger(Personnage $personnage, Competence $competence): array
    {
        $personnageId = $personnage->getId();
        $competenceId = $competence->getId();
        $this->em->clear();

        $personnage = $this->em->find(Personnage::class, $personnageId);
        $competence = $this->em->find(Competence::class, $competenceId);
        static::assertNotNull($personnage);
        static::assertNotNull($competence);

        return [$personnage, $competence];
    }

    /** @return list<PersonnageTrigger> */
    private function triggers(Personnage $personnage): array
    {
        return $this->em->getRepository(PersonnageTrigger::class)->findBy(['personnage' => $personnage->getId()], ['id' => 'ASC']);
    }

    /** @return array<string, int> nombre de déclencheurs en attente par tag, dans l'ordre de création */
    private function enAttente(Personnage $personnage): array
    {
        $this->em->clear();
        $nombres = [];
        foreach ($this->triggers($personnage) as $trigger) {
            if ($trigger->isDone() || $trigger->isDeleted()) {
                continue;
            }
            $tag = $trigger->getTag();
            $tag = $tag instanceof TriggerType ? $tag->value : (string) $tag;
            $nombres[$tag] = ($nombres[$tag] ?? 0) + 1;
        }

        return $nombres;
    }

    private function creerUnSort(): void
    {
        $domaine = (new Domaine())->setLabel('Domaine de test');
        $sort = (new Sort())
            ->setLabel('Sort de test')
            ->setNiveau(1)
            ->setDomaine($domaine)
            ->setSecret(false);
        $this->em->persist($domaine);
        $this->em->persist($sort);
        $this->em->flush();
    }
}
