<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Entity\Personnage;
use App\Entity\PersonnageApprentissage;
use App\Tests\Factory\CompetenceFactory;
use App\Tests\Factory\EspeceFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ApprentissageFicheTest extends WebTestCase
{
    public function testLeJoueurVoitQuiLuiAEnseigne(): void
    {
        $client = static::createClient();
        $user = UserFactory::createOne();
        [$eleve] = $this->apprentissage($user);
        $client->loginUser($user);

        $client->request('GET', '/personnage/' . $eleve . '/detail/competences');
        static::assertResponseIsSuccessful();
        $this->assertPhrase($client, 'Maîtresse Zelata vous a enseigné en 1234 la compétence');
        static::assertStringNotContainsString('/apprentissage/', $this->contenu($client));
        static::assertStringNotContainsString('A enseigné à', $this->contenu($client));

        // Présent dans la chronologie même sans évènement saisi.
        $client->request('GET', '/personnage/' . $eleve . '/detail/biographie');
        static::assertResponseIsSuccessful();
        $this->assertPhrase($client, 'Maîtresse Zelata vous a enseigné en 1234 la compétence');
        static::assertStringNotContainsString("n'a pas de chronologie", $this->contenu($client));
    }

    /** @return iterable<string, array{string}> */
    public static function rolesStaff(): iterable
    {
        yield 'scénariste' => ['ROLE_SCENARISTE'];
        yield 'orga' => ['ROLE_ORGA'];
    }

    #[DataProvider('rolesStaff')]
    public function testLeStaffVoitLesDeuxSens(string $role): void
    {
        $client = static::createClient();
        [$eleve, $enseignant, $apprentissage] = $this->apprentissage(UserFactory::createOne());
        $client->loginUser(UserFactory::createOne(['roles' => [$role]]));
        $detail = '/personnage/' . $eleve . '/apprentissage/' . $apprentissage . '/detail';

        $client->request('GET', '/personnage/' . $eleve . '/detail/competences');
        static::assertResponseIsSuccessful();
        $this->assertPhrase($client, 'Maîtresse Zelata a enseigné à Élève Conan en 1234 la compétence');
        $this->assertPhrase($client, 'Maîtresse Zelata, en 1234, utilisé le');
        static::assertStringContainsString($detail, $this->contenu($client));

        $client->request('GET', '/personnage/' . $enseignant . '/detail/competences');
        static::assertResponseIsSuccessful();
        $this->assertPhrase($client, 'Élève Conan, en 1234, utilisé le');
        static::assertStringContainsString($detail, $this->contenu($client));
    }

    /**
     * Un apprentissage déjà utilisé, pour vérifier qu'il reste affiché.
     *
     * @return array{int, int, int} élève, enseignant, apprentissage
     */
    private function apprentissage(object $user): array
    {
        // La fiche d'un personnage suppose que l'espèce « Humain » existe.
        EspeceFactory::createOne(['nom' => 'Humain']);
        $eleve = PersonnageFactory::createOne(['user' => $user, 'nom' => 'Élève Conan', 'surnom' => null]);
        $enseignant = PersonnageFactory::createOne(['nom' => 'Maîtresse Zelata', 'surnom' => null]);
        $competence = CompetenceFactory::createOne();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $apprentissage = new PersonnageApprentissage();
        $apprentissage->setPersonnage($em->getReference(Personnage::class, $eleve->getId()));
        $apprentissage->setEnseignant($em->getReference(Personnage::class, $enseignant->getId()));
        $apprentissage->setCompetence($competence);
        $apprentissage->setDateEnseignement(1234);
        $apprentissage->setDateUsage(new DateTime());
        $apprentissage->setCreatedAt(new DateTime());
        $em->persist($apprentissage);
        $em->flush();
        $ids = [(int) $eleve->getId(), (int) $enseignant->getId(), (int) $apprentissage->getId()];
        $em->clear();

        return $ids;
    }

    private function contenu(KernelBrowser $client): string
    {
        return (string) $client->getResponse()->getContent();
    }

    private function assertPhrase(KernelBrowser $client, string $phrase): void
    {
        $texte = html_entity_decode(strip_tags($this->contenu($client)), ENT_QUOTES | ENT_HTML5);

        static::assertStringContainsString($phrase, (string) preg_replace('/\s+/u', ' ', $texte));
    }
}
