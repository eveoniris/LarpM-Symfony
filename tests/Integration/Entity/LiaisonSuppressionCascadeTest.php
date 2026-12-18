<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\ExperienceGain;
use App\Entity\Groupe;
use App\Entity\GroupeHasIngredient;
use App\Entity\GroupeHasRessource;
use App\Entity\Ingredient;
use App\Entity\Langue;
use App\Entity\Monnaie;
use App\Entity\Personnage;
use App\Entity\PersonnageLangues;
use App\Entity\PersonnageRessource;
use App\Entity\Quality;
use App\Entity\QualityValeur;
use App\Entity\Ressource;
use App\Tests\Factory\ExperienceGainFactory;
use App\Tests\Factory\LangueFactory;
use App\Tests\Factory\PersonnageFactory;
use PHPUnit\Framework\Attributes\Group;

/**
 * Supprimer une ligne de liaison (ressource ou ingrédient d'un groupe, ressource d'un personnage, valeur d'une
 * qualité) ou un compte ne supprime que cette ligne : jamais le parent ni la cible.
 */
#[Group('integration')]
class LiaisonSuppressionCascadeTest extends LiaisonSuppressionTestCase
{
    public function testRetirerUnIngredientDuGroupeGardeLeGroupeEtLIngredient(): void
    {
        $groupe = $this->groupe();
        $ingredient = (new Ingredient())
            ->setLabel('Sel')
            ->setNiveau(1)
            ->setDose('1');
        $liaison = (new GroupeHasIngredient())
            ->setGroupe($groupe)
            ->setIngredient($ingredient)
            ->setQuantite(2);
        $this->persister($ingredient, $liaison);
        $attendus = [Groupe::class => (int) $groupe->getId(), Ingredient::class => (int) $ingredient->getId()];

        $this->supprimer($liaison);

        $this->assertExistent($attendus);
    }

    public function testRetirerUneRessourceDuGroupeGardeLeGroupeEtLaRessource(): void
    {
        $groupe = $this->groupe();
        $ressource = $this->ressource();
        $liaison = (new GroupeHasRessource())
            ->setGroupe($groupe)
            ->setRessource($ressource)
            ->setQuantite(2);
        $this->persister($liaison);
        $attendus = [Groupe::class => (int) $groupe->getId(), Ressource::class => (int) $ressource->getId()];

        $this->supprimer($liaison);

        $this->assertExistent($attendus);
    }

    public function testRetirerUneRessourceDuPersonnageGardeLePersonnageEtLaRessource(): void
    {
        $personnage = $this->personnage();
        $ressource = $this->ressource();
        $liaison = (new PersonnageRessource())
            ->setPersonnage($personnage)
            ->setRessource($ressource)
            ->setNombre(1);
        $this->persister($liaison);
        $attendus = [Personnage::class => (int) $personnage->getId(), Ressource::class => (int) $ressource->getId()];

        $this->supprimer($liaison);

        $this->assertExistent($attendus);
    }

    /**
     * Rejoue PersonnageRessourceController::adminUpdateRessourceAction : le persist final du personnage le sauvait,
     * mais ses collections en cascade remove seule (gains d'XP, langues...) restaient supprimées.
     */
    public function testRetirerUneRessourceDuPersonnageGardeSesGainsDXpEtSesLangues(): void
    {
        $em = $this->em();
        $personnageId = (int) PersonnageFactory::createOne()->getId();
        ExperienceGainFactory::createOne(['personnage' => $em->find(Personnage::class, $personnageId)]);
        $personnage = $em->find(Personnage::class, $personnageId);
        $langue = (new PersonnageLangues())
            ->setPersonnage($personnage)
            ->setLangue($em->find(Langue::class, (int) LangueFactory::createOne()->getId()))
            ->setSource('test');
        $liaison = (new PersonnageRessource())
            ->setPersonnage($personnage)
            ->setRessource($this->ressource())
            ->setNombre(1);
        $this->persister($langue, $liaison);
        $em->clear();

        $personnage = $em->find(Personnage::class, $personnageId);
        static::assertInstanceOf(Personnage::class, $personnage);
        foreach ($personnage->getPersonnageRessources()->toArray() as $ancienne) {
            $personnage->getPersonnageRessources()->removeElement($ancienne);
            $em->remove($ancienne);
        }
        $em->persist($personnage);
        $em->flush();
        $em->clear();

        static::assertCount(1, $em->getRepository(ExperienceGain::class)->findBy(['personnage' => $personnageId]));
        static::assertCount(1, $em->getRepository(PersonnageLangues::class)->findBy(['personnage' => $personnageId]));
        static::assertCount(0, $em->getRepository(PersonnageRessource::class)->findBy(['personnage' => $personnageId]));
    }

    public function testRetirerUneValeurDeQualiteGardeLaQualiteEtLaMonnaie(): void
    {
        $monnaie = (new Monnaie())
            ->setLabel('Pièce')
            ->setDescription('description');
        $quality = (new Quality())->setLabel('Qualité de test');
        $valeur = $quality->getQualityValeurs()->first();
        static::assertInstanceOf(QualityValeur::class, $valeur);
        $valeur->setQuality($quality)->setMonnaie($monnaie)->setNombre(3);
        $this->persister($monnaie, $quality);
        $attendus = [Quality::class => (int) $quality->getId(), Monnaie::class => (int) $monnaie->getId()];

        $quality->getQualityValeurs()->removeElement($valeur);
        $this->supprimer($valeur);

        $this->assertExistent($attendus);
    }

    /**
     * user.personnage_id est le personnage principal du compte (le personnage par défaut, pas la propriété :
     * personnage.user_id). Supprimer un compte ne doit pas supprimer ce personnage.
     */
    public function testSupprimerUnCompteGardeSonPersonnagePrincipal(): void
    {
        $personnage = $this->personnage();
        $compte = $this->user();
        $compte->setPersonnage($personnage);
        $this->persister($compte);
        $attendus = [Personnage::class => (int) $personnage->getId()];

        $this->supprimer($compte);

        $this->assertExistent($attendus);
    }
}
