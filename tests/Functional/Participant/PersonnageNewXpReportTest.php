<?php

declare(strict_types=1);

namespace App\Tests\Functional\Participant;

use App\Entity\User;
use App\Entity\Participant;
use App\Entity\XpReport;
use App\Tests\Factory\AgeFactory;
use App\Tests\Factory\BilletFactory;
use App\Tests\Factory\ClasseFactory;
use App\Tests\Factory\ExperienceGainFactory;
use App\Tests\Factory\GenreFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('functional')]
#[Group('rulebook')]
#[Group('XP-05')]
class PersonnageNewXpReportTest extends WebTestCase
{
    /**
     * @param User $joueur
     */
    private function participant(object $joueur): Participant
    {
        $gn = GnFactory::createOne();

        return ParticipantFactory::createOne([
            'gn' => $gn,
            'user' => $joueur,
            'billet' => BilletFactory::createOne(['gn' => $gn, 'user' => $joueur]),
            'groupeGn' => GroupeGnFactory::createOne(['gn' => $gn]),
        ]);
    }

    /** Fermé aux joueurs : le formulaire de création ne propose plus le bonus d'un mort. */
    public function testLeFormulaireDuJoueurNeProposePlusLeBonusDUnMort(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne();
        ExperienceGainFactory::createOne(['personnage' => PersonnageFactory::createOne(['user' => $joueur, 'vivant' => false]), 'explanation' => 'Participation', 'xp_gain' => 8]);
        $participant = $this->participant($joueur);
        $client->loginUser($joueur);

        $crawler = $client->request('GET', \sprintf('/participant/%d/personnageNew', $participant->getId()));

        static::assertResponseIsSuccessful();
        static::assertCount(0, $crawler->filter('select[name$="[xpReportMort]"]'));
    }

    /** Un joueur qui ajoute à la main le champ du bonus dans la requête ne déclenche aucun report. */
    public function testUnChampDeBonusForgeParLeJoueurEstSansEffet(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne();
        $mort = PersonnageFactory::createOne(['user' => $joueur, 'vivant' => false]);
        ExperienceGainFactory::createOne(['personnage' => $mort, 'explanation' => 'Participation', 'xp_gain' => 8]);
        $participant = $this->participant($joueur);
        $age = AgeFactory::createOne(['enableCreation' => true]);
        $genre = GenreFactory::createOne();
        $territoire = TerritoireFactory::createOne(['allowed_in_character_creation' => true]);
        $classe = ClasseFactory::createOne(['creation' => true]);
        $client->loginUser($joueur);

        $crawler = $client->request('GET', \sprintf('/participant/%d/personnageNew', $participant->getId()));
        $form = $crawler->selectButton('Valider mon personnage')->form();
        $nom = $form->getFormNode()->getAttribute('name');
        $form[$nom . '[nom]'] = 'Personnage sans bonus';
        $form[$nom . '[age]']->select((string) $age->getId());
        $form[$nom . '[genre]']->select((string) $genre->getId());
        $form[$nom . '[territoire]']->select((string) $territoire->getId());
        $form[$nom . '[classe]']->select((string) $classe->getId());
        $valeurs = $form->getPhpValues();
        $valeurs[$nom]['xpReportMort'] = (string) $mort->getId();
        $client->request('POST', $form->getUri(), $valeurs);

        static::assertNull(static::getContainer()->get(EntityManagerInterface::class)->getRepository(XpReport::class)->findOneBy([]));
    }

    public function testRienNEstProposeSansMortDisponible(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne();
        $participant = $this->participant($joueur);
        $client->loginUser($joueur);

        $crawler = $client->request('GET', \sprintf('/participant/%d/personnageNew', $participant->getId()));

        static::assertResponseIsSuccessful();
        static::assertCount(0, $crawler->filter('select[name$="[xpReportMort]"]'));
    }

    public function testLaRouteOrgaProposeAussiLeBonusDUnMort(): void
    {
        $client = static::createClient();
        $joueur = UserFactory::createOne();
        $mort = PersonnageFactory::createOne(['user' => $joueur, 'vivant' => false]);
        ExperienceGainFactory::createOne(['personnage' => $mort, 'explanation' => 'Participation', 'xp_gain' => 8]);
        $participant = $this->participant($joueur);
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER', 'ROLE_ORGA']]));

        $crawler = $client->request('GET', \sprintf('/participant/%d/personnageNew/admin', $participant->getId()));

        static::assertResponseIsSuccessful();
        $options = $crawler->filter('select[name$="[xpReportMort]"] option');
        static::assertCount(2, $options);
        static::assertStringContainsString('3 XP', $options->eq(1)->text());
    }
}
