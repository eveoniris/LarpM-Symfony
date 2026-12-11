<?php

declare(strict_types=1);

namespace App\Tests\Functional\Religion;

use App\Entity\Personnage;
use App\Entity\PersonnagesReligions;
use App\Entity\Priere;
use App\Entity\Religion;
use App\Entity\ReligionLevel;
use App\Entity\Sphere;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\CompetenceFamilyFactory;
use App\Tests\Factory\LevelFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\ReligionFactory;
use App\Tests\Factory\ReligionLevelFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Choix de religion d'un prêtre : les prières de la religion Fervent ou Fanatique choisie sont données tout de suite,
 * et un prêtre sans religion Fervent ni Fanatique ne peut choisir qu'à l'un de ces deux niveaux.
 */
#[Group('functional')]
// @mago-expect lint:too-many-methods
final class PretreReligionTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    /** @var array<int, ReligionLevel> niveaux de religion par index */
    private array $niveaux = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        foreach ([1, 2, 3] as $index) {
            $this->niveaux[$index] = ReligionLevelFactory::createOne(['index' => $index]);
        }
    }

    public function testLeChoixFanatiqueDonneLesPrieresDuNiveauAuPretre(): void
    {
        $personnage = $this->pretre();
        $religion = $this->religionAvecPrieres('Mitra');

        $this->choisir($personnage, $religion, 3);

        static::assertResponseRedirects();
        static::assertSame(['Mitra 1a', 'Mitra 1b'], $this->prieres($personnage));
    }

    public function testLePassageFanatiqueDonneLesPrieresDeLaNouvelleReligion(): void
    {
        $personnage = $this->pretre();
        $this->lier($personnage, $this->religionAvecPrieres('Set'), 1);
        $religion = $this->religionAvecPrieres('Mitra');

        $this->choisir($personnage, $religion, 3);

        static::assertResponseRedirects();
        static::assertSame(['Mitra 1a', 'Mitra 1b'], $this->prieres($personnage));
    }

    public function testLeChoixFerventApresUnePratiqueDonneLesPrieresDuFervent(): void
    {
        $personnage = $this->pretre();
        $this->lier($personnage, $this->religionAvecPrieres('Set'), 1);
        $religion = $this->religionAvecPrieres('Mitra');

        $this->choisir($personnage, $religion, 2);

        static::assertResponseRedirects();
        static::assertSame(['Mitra 1a', 'Mitra 1b'], $this->prieres($personnage));
    }

    public function testUnPretreSansFerveurNeVoitQueFerventEtFanatique(): void
    {
        $personnage = $this->pretre();
        $this->religionAvecPrieres('Mitra');

        $crawler = $this->client->request('GET', '/personnage/' . $personnage->getId() . '/addReligion');

        static::assertResponseIsSuccessful();
        $proposes = $crawler->filter('select[name="personnage_religion[religionLevel]"] option:not([value=""])')->each(static fn ($option): string => (string) $option->attr('value'));
        sort($proposes);
        $attendus = [(string) $this->niveaux[2]->getId(), (string) $this->niveaux[3]->getId()];
        sort($attendus);
        static::assertSame($attendus, $proposes);
        static::assertSelectorTextContains('.lm-callout', 'Fervent ou Fanatique');
    }

    public function testUnPretreSansFerveurNePeutPasChoisirPratiquant(): void
    {
        $personnage = $this->pretre();
        $religion = $this->religionAvecPrieres('Mitra');

        $this->choisir($personnage, $religion, 1);

        static::assertResponseStatusCodeSame(200);
        $this->em->clear();
        static::assertCount(0, $this->em->getRepository(PersonnagesReligions::class)->findBy(['personnage' => $personnage->getId()]));
    }

    public function testUnNonPretreGardeTousLesNiveaux(): void
    {
        $user = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $user]);
        $this->religionAvecPrieres('Mitra');
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/personnage/' . $personnage->getId() . '/addReligion');

        static::assertCount(3, $crawler->filter('select[name="personnage_religion[religionLevel]"] option:not([value=""])'));
        static::assertSelectorNotExists('.lm-callout');
    }

    /** Prêtre apprenti (Prêtrise niveau 1) sans religion, avec son joueur connecté. */
    private function pretre(): Personnage
    {
        $user = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $user]);
        $competence = CompetenceFactory::createOne([
            'competenceFamily' => CompetenceFamilyFactory::createOne(['label' => 'Prêtrise']),
            'level' => LevelFactory::createOne(['index' => 1]),
        ]);
        $competence->addPersonnage($personnage);
        $this->em->flush();
        $this->client->loginUser($user);

        return $personnage;
    }

    /** Religion à une sphère : deux prières de niveau 1, une de niveau 2. */
    private function religionAvecPrieres(string $nom): Religion
    {
        $religion = ReligionFactory::createOne(['label' => $nom]);
        $sphere = (new Sphere())->setLabel('Sphère ' . $nom);
        $sphere->addReligion($religion);
        $this->em->persist($sphere);
        foreach (['1a' => 1, '1b' => 1, '2' => 2] as $suffixe => $niveau) {
            $priere = (new Priere())
                ->setLabel($nom . ' ' . $suffixe)
                ->setNiveau($niveau)
                ->setSphere($sphere);
            $sphere->addPriere($priere);
            $this->em->persist($priere);
        }
        $this->em->flush();

        return $religion;
    }

    private function lier(Personnage $personnage, Religion $religion, int $niveau): void
    {
        $lien = (new PersonnagesReligions())
            ->setPersonnage($personnage)
            ->setReligion($religion)
            ->setReligionLevel($this->niveaux[$niveau]);
        $this->em->persist($lien);
        $this->em->flush();
    }

    private function choisir(Personnage $personnage, Religion $religion, int $niveau): void
    {
        $id = $personnage->getId();
        $this->em->clear();
        $crawler = $this->client->request('GET', '/personnage/' . $id . '/addReligion');
        $form = $crawler->selectButton('Valider votre religion')->form();
        // les options de religion sont indexées (0, 1...) : on retrouve la valeur par le libellé
        $valeur = $crawler->filter('select[name="personnage_religion[religion]"] option[data-label="' . $religion->getLabel() . '"]')->attr('value');
        // niveau envoyé même s'il n'est pas proposé (cas du Pratiquant refusé à un prêtre)
        $form->disableValidation();
        $this->client->submit($form, [
            'personnage_religion[religion]' => (string) $valeur,
            'personnage_religion[religionLevel]' => (string) $this->niveaux[$niveau]->getId(),
        ]);
    }

    /** @return list<string> libellés des prières du personnage, relus en base */
    private function prieres(Personnage $personnage): array
    {
        $this->em->clear();
        $relu = $this->em->find(Personnage::class, $personnage->getId());
        static::assertNotNull($relu);
        $libelles = array_map(static fn (Priere $priere): string => $priere->getLabel(), $relu->getPrieres()->toArray());
        sort($libelles);

        return array_values($libelles);
    }
}
