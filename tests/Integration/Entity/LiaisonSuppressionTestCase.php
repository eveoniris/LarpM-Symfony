<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\Groupe;
use App\Entity\Intrigue;
use App\Entity\Personnage;
use App\Entity\Rarete;
use App\Entity\Ressource;
use App\Entity\User;
use App\Tests\Factory\GroupeFactory;
use App\Tests\Factory\PersonnageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Outils communs aux tests de suppression de liaisons : la ligne supprimée ne doit pas emporter son parent.
 *
 * DAMA bundle annule chaque test.
 */
abstract class LiaisonSuppressionTestCase extends KernelTestCase
{
    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function supprimer(object $entite): void
    {
        $em = $this->em();
        $em->remove($entite);
        $em->flush();
        $em->clear();
    }

    /**
     * @param array<class-string, int> $attendus
     */
    protected function assertExistent(array $attendus): void
    {
        foreach ($attendus as $classe => $id) {
            static::assertNotNull($this->em()->find($classe, $id), $classe . ' #' . $id . ' a été supprimé');
        }
    }

    protected function persister(object ...$entites): void
    {
        $em = $this->em();
        foreach ($entites as $entite) {
            $em->persist($entite);
        }
        $em->flush();
    }

    protected function user(): User
    {
        $user = $this->em()->find(User::class, (int) UserFactory::createOne()->getId());
        static::assertInstanceOf(User::class, $user);

        return $user;
    }

    protected function groupe(): Groupe
    {
        $groupe = $this->em()->find(Groupe::class, (int) GroupeFactory::createOne()->getId());
        static::assertInstanceOf(Groupe::class, $groupe);

        return $groupe;
    }

    protected function personnage(): Personnage
    {
        $personnage = $this->em()->find(Personnage::class, (int) PersonnageFactory::createOne()->getId());
        static::assertInstanceOf(Personnage::class, $personnage);

        return $personnage;
    }

    protected function intrigue(): Intrigue
    {
        $intrigue = (new Intrigue())
            ->setTitre('Intrigue de test')
            ->setDescription('description')
            ->setText('texte')
            ->setResolution('résolution')
            ->setUser($this->user());
        $this->persister($intrigue);

        return $intrigue;
    }

    protected function ressource(): Ressource
    {
        $rarete = (new Rarete())
            ->setLabel('Commune')
            ->setValue(1);
        $ressource = (new Ressource())
            ->setLabel('Bois')
            ->setRarete($rarete);
        $this->persister($rarete, $ressource);

        return $ressource;
    }
}
