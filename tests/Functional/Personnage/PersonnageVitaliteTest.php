<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Enum\CompetenceFamilyType;
use App\Tests\Factory\AgeFactory;
use App\Tests\Factory\CompetenceFactory;
use App\Entity\CompetenceFamily;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * À partir de 55 ans la vitalité est de 0, avec blessure permanente sans la compétence Survie.
 */
#[Group('functional')]
#[Group('PERS-01')]
class PersonnageVitaliteTest extends WebTestCase
{
    public function testVieuxVitaliteZero(): void
    {
        $contenu = $this->afficherFiche(55, false);

        static::assertStringContainsString('vitalité est de 0', $contenu);
        static::assertStringContainsString('blessé permanent', $contenu);
    }

    public function testVieuxAvecSurvieNEstPasBlesse(): void
    {
        $contenu = $this->afficherFiche(60, true);

        static::assertStringContainsString('vitalité est de 0', $contenu);
        static::assertStringNotContainsString('blessé permanent', $contenu);
    }

    public function testPlusJeuneGardeSaVitalite(): void
    {
        static::assertStringNotContainsString('vitalité est de 0', $this->afficherFiche(54, false));
    }

    private function afficherFiche(int $age, bool $survie): string
    {
        $client = static::createClient();

        // La fiche d'un personnage suppose que l'espèce « Humain » existe.
        EspeceFactory::createOne(['nom' => 'Humain']);

        $user = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne([
            'user' => $user,
            'age' => AgeFactory::createOne(['minimumValue' => $age]),
        ]);
        if ($survie) {
            // La famille est reconnue par son id (CompetenceFamilyType::getId()), pas par son libellé.
            $id = CompetenceFamilyType::SURVIVAL->getId();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $em->getConnection()->insert('competence_family', ['id' => $id, 'label' => 'Survie', 'discr' => 'extended']);
            $competence = CompetenceFactory::createOne(['competenceFamily' => $em->find(CompetenceFamily::class, $id)]);
            $personnage->addCompetence($competence);
            $competence->addPersonnage($personnage);
            $em->flush();
        }

        $client->loginUser($user);
        $client->request('GET', '/personnage/' . (string) $personnage->getId());
        static::assertResponseIsSuccessful();

        return (string) $client->getResponse()->getContent();
    }
}
