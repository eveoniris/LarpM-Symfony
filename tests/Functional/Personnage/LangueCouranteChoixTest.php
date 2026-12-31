<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use App\Entity\PersonnageTrigger;
use App\Enum\TriggerType;
use App\Tests\Factory\LangueFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Choix d'une langue courante depuis la fiche : le déclencheur consommé garde la langue choisie.
 */
#[Group('functional')]
final class LangueCouranteChoixTest extends WebTestCase
{
    public function testLeChoixEstGardeSurLeDeclencheur(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = UserFactory::createOne();
        $personnage = PersonnageFactory::createOne(['user' => $user]);
        $trigger = new PersonnageTrigger();
        $trigger->setPersonnage($personnage);
        $trigger->setTag(TriggerType::LANGUE_COURANTE->value);
        $trigger->setDone(false);
        $em->persist($trigger);
        $em->flush();
        $langue = LangueFactory::createOne(['diffusion' => 1, 'secret' => false, 'label' => 'Langue du test de choix']);
        $em->clear();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/personnage/' . $personnage->getId() . '/langueCourante');
        $form = $crawler->selectButton('Valider votre nouvelle langue')->form();
        // Les boutons radio portent le rang du choix, pas l'identifiant : on passe par le libellé.
        $radio = $crawler->filter('label:contains("' . $langue->getLabel() . '")')->attr('for');
        $form['form[langue]']->select((string) $crawler->filter('#' . $radio)->attr('value'));
        $client->submit($form);

        static::assertResponseRedirects();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $consomme = $em->getRepository(PersonnageTrigger::class)->find($trigger->getId());
        static::assertInstanceOf(PersonnageTrigger::class, $consomme);
        static::assertTrue($consomme->isDeleted());
        static::assertSame($langue->getId(), $consomme->getChoixId());
    }
}
