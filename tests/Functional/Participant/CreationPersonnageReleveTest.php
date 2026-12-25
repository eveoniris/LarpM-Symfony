<?php

declare(strict_types=1);

namespace App\Tests\Functional\Participant;

use App\Tests\Support\NonNull;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Tests\Factory\AgeFactory;
use App\Tests\Factory\BilletFactory;
use App\Tests\Factory\ClasseFactory;
use App\Tests\Factory\GenreFactory;
use App\Tests\Factory\GnFactory;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\GroupeGnFactory;
use App\Tests\Factory\ParticipantFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\TerritoireFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Un joueur qui a déjà son personnage principal sur un GN peut créer un
 * personnage de relève ou de substitution depuis sa participation (ou depuis la
 * page de ses personnages), dans la limite de 3 personnages vivants.
 */
#[Group('functional')]
final class CreationPersonnageReleveTest extends WebTestCase
{
    use NonNull;

    /**
     * Soumission réelle du formulaire : relève pour un joueur qui a déjà son
     * principal, et non-régression de la création du principal.
     */
    #[TestWith(['releve'])]
    #[TestWith(['principal'])]
    public function testLaCreationEnregistreLePersonnageDansLeBonRole(string $role): void
    {
        $client = static::createClient();
        $releve = 'releve' === $role;
        [$participant, $principal] = $this->contexte($client, avecPrincipal: $releve);
        $age = AgeFactory::createOne(['enableCreation' => true]);
        $genre = GenreFactory::createOne();
        $territoire = TerritoireFactory::createOne(['allowed_in_character_creation' => true]);
        $classe = ClasseFactory::createOne(['creation' => true]);

        $url = \sprintf('/participant/%d/personnageNew', $participant->getId()) . ($releve ? '?role=releve' : '');
        $crawler = $client->request('GET', $url);
        static::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Valider mon personnage')->form();
        $nom = $form->getFormNode()->getAttribute('name');
        $form[$nom . '[nom]'] = 'Nouveau personnage de test';
        $form[$nom . '[age]']->select((string) $age->getId());
        $form[$nom . '[genre]']->select((string) $genre->getId());
        $form[$nom . '[territoire]']->select((string) $territoire->getId());
        $form[$nom . '[classe]']->select((string) $classe->getId());
        $client->submit($form);

        static::assertResponseRedirects(
            $releve
                ? \sprintf('/participant/%d/index', $participant->getId())
                : \sprintf('/gn/%d', $participant->getGn()->getId()),
        );

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $recharge = $em->find(Participant::class, $participant->getId());
        static::assertNotNull($recharge);
        $cree = $releve ? $recharge->getPersonnageReleve() : $recharge->getPersonnage();
        static::assertSame('Nouveau personnage de test', $cree?->getNom());
        static::assertSame(self::nonNull($participant->getUser())->getId(), $cree->getUser()?->getId());
        if ($releve) {
            static::assertNotNull($principal);
            static::assertSame($principal->getId(), $recharge->getPersonnage()?->getId());
        }

        // Seul le principal reçoit l'événement « Participation » du GN.
        $evenements = $em->getConnection()->fetchFirstColumn('SELECT evenement FROM personnages_chronologie WHERE personnage_id = ?', [$cree->getId()]);
        static::assertContains('Naissance', $evenements);
        static::assertSame(!$releve, \in_array('Participation ' . $recharge->getGn()->getLabel(), $evenements, strict: true));
    }

    /**
     * Le joueur peut fixer l'année de naissance dans la tranche choisie (GN en 800, Jeune de 15 à 24 ans : 776 à 785).
     * Sans date de naissance du joueur, aucun malus : XP de création du GN seule (tranche sans bonus).
     */
    #[TestWith(['780', true])]
    #[TestWith(['790', false])]
    public function testLAnneeDeNaissanceSeChoisitDansLaTranche(string $annee, bool $acceptee): void
    {
        $client = static::createClient();
        [$participant] = $this->contexte($client, avecPrincipal: false);
        $jeune = AgeFactory::createOne(['enableCreation' => true, 'minimumValue' => 15, 'label' => 'Jeune']);
        AgeFactory::createOne(['enableCreation' => true, 'minimumValue' => 25]);
        $genre = GenreFactory::createOne();
        $territoire = TerritoireFactory::createOne(['allowed_in_character_creation' => true]);
        $classe = ClasseFactory::createOne(['creation' => true]);

        $crawler = $client->request('GET', \sprintf('/participant/%d/personnageNew', $participant->getId()));
        static::assertSelectorTextContains('body', 'Jeune : de 776 à 785');

        $form = $crawler->selectButton('Valider mon personnage')->form();
        $nom = $form->getFormNode()->getAttribute('name');
        $form[$nom . '[nom]'] = 'Né en ' . $annee;
        $form[$nom . '[age]']->select((string) $jeune->getId());
        $form[$nom . '[anneeNaissance]'] = $annee;
        $form[$nom . '[genre]']->select((string) $genre->getId());
        $form[$nom . '[territoire]']->select((string) $territoire->getId());
        $form[$nom . '[classe]']->select((string) $classe->getId());
        $client->submit($form);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $cree = $em->find(Participant::class, $participant->getId())?->getPersonnage();

        if (!$acceptee) {
            static::assertResponseIsSuccessful();
            static::assertSelectorTextContains('body', 'comprise entre 776 et 785');
            static::assertNull($cree);

            return;
        }

        static::assertResponseRedirects(\sprintf('/gn/%d', $participant->getGn()->getId()));
        static::assertSame(20, $cree?->getAgeReel());
        static::assertSame(20, $cree->getXp());
        static::assertSame(
            [780],
            array_map(intval(...), $em->getConnection()->fetchFirstColumn("SELECT annee FROM personnages_chronologie WHERE personnage_id = ? AND evenement = 'Naissance'", [$cree->getId()])),
        );
    }

    public function testLaCreationDuPrincipalResteRefuseeQuandIlExiste(): void
    {
        $client = static::createClient();
        [$participant] = $this->contexte($client);

        $client->request('GET', \sprintf('/participant/%d/personnageNew', $participant->getId()));

        static::assertResponseRedirects(\sprintf('/gn/%d', $participant->getGn()->getId()));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testLaSubstitutionDependDeLOpus(bool $substitution): void
    {
        $client = static::createClient();
        [$participant] = $this->contexte($client, substitution: $substitution);

        $client->request('GET', \sprintf('/participant/%d/personnageNew?role=substitution', $participant->getId()));

        if (!$substitution) {
            static::assertResponseRedirects(\sprintf('/participant/%d/index', $participant->getId()));

            return;
        }

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', 'personnage de substitution');
    }

    #[TestWith([false, false])]
    #[TestWith([true, true])]
    public function testLaReleveEstRefuseeSansPrincipalOuGroupeVerrouille(bool $avecPrincipal, bool $verrouille): void
    {
        $client = static::createClient();
        [$participant] = $this->contexte($client, avecPrincipal: $avecPrincipal, verrouille: $verrouille);

        $client->request('GET', \sprintf('/participant/%d/personnageNew?role=releve', $participant->getId()));

        static::assertResponseRedirects(\sprintf('/gn/%d', $participant->getGn()->getId()));
    }

    public function testUnQuatriemeVivantEstRefuseSurLaReleve(): void
    {
        $client = static::createClient();
        [$participant] = $this->contexte($client, autresVivants: 2);

        $client->request('GET', \sprintf('/participant/%d/personnageNew?role=releve', $participant->getId()));

        static::assertResponseIsSuccessful();
        static::assertSelectorTextContains('body', '3 personnages vivants');
    }

    #[TestWith(['archetype'])]
    #[TestWith(['inconnu'])]
    public function testUnRoleNonPrevuEstIntrouvable(string $role): void
    {
        $client = static::createClient();
        [$participant] = $this->contexte($client);

        $client->request('GET', \sprintf('/participant/%d/personnageNew?role=%s', $participant->getId(), $role));

        static::assertResponseStatusCodeSame(404);
    }

    public function testUnAutreJoueurNePeutPasCreerLaReleve(): void
    {
        $client = static::createClient();
        [$participant] = $this->contexte($client);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', \sprintf('/participant/%d/personnageNew?role=releve', $participant->getId()));

        static::assertResponseRedirects('/access_denied');
    }

    public function testLaPageDeSesPersonnagesProposeDePrendreOuCreer(): void
    {
        $client = static::createClient();
        [$participant] = $this->contexte($client);

        $crawler = $client->request('GET', \sprintf('/user/%d/personage/list', self::nonNull($participant->getUser())->getId()));

        static::assertResponseIsSuccessful();
        static::assertCount(1, $crawler->filter(\sprintf('a[href="/participant/%d/personnageReleve"]', $participant->getId())));
    }

    public function testLaPageDeChoixDeLaReleveProposeLaCreation(): void
    {
        $client = static::createClient();
        [$participant] = $this->contexte($client);

        $crawler = $client->request('GET', \sprintf('/participant/%d/personnageReleve', $participant->getId()));

        static::assertResponseIsSuccessful();
        static::assertGreaterThanOrEqual(1, $crawler->filter(\sprintf('a[href="/participant/%d/personnageNew?role=releve"]', $participant->getId()))->count());
    }

    /**
     * @return array{0: Participant, 1: Personnage|null}
     */
    private function contexte(
        KernelBrowser $client,
        bool $avecPrincipal = true,
        bool $verrouille = false,
        bool $substitution = false,
        int $autresVivants = 0,
    ): array {
        $gn = GnFactory::createOne([
            'substitutionActive' => $substitution,
            'date_fin' => new \DateTime('+2 months'),
        ]);
        $user = UserFactory::createOne();
        $groupe = GroupeFactory::createOne(['lock' => $verrouille]);
        $principal = $avecPrincipal ? PersonnageFactory::createOne(['user' => $user, 'vivant' => true]) : null;

        if ($autresVivants > 0) {
            PersonnageFactory::createMany($autresVivants, ['user' => $user, 'vivant' => true]);
        }

        $participant = ParticipantFactory::createOne([
            'gn' => $gn,
            'user' => $user,
            'groupeGn' => GroupeGnFactory::createOne(['groupe' => $groupe, 'gn' => $gn]),
            'billet' => BilletFactory::createOne(['gn' => $gn, 'user' => $user]),
            'personnage' => $principal,
        ]);

        $client->loginUser($user);

        return [$participant, $principal];
    }
}
