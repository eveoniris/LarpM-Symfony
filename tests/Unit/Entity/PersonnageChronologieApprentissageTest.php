<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Personnage;
use App\Entity\PersonnageApprentissage;
use App\Entity\PersonnageChronologie;
use DateTime;
use PHPUnit\Framework\TestCase;

class PersonnageChronologieApprentissageTest extends TestCase
{
    public function testFusionTrieeParAnneeSansLesSupprimes(): void
    {
        $personnage = new Personnage();
        $evenement = new PersonnageChronologie();
        $evenement->setAnnee(12);
        $evenement->setEvenement('Bataille');
        $personnage->getPersonnageChronologie()->add($evenement);

        $sansAnnee = $this->apprentissage(null);
        $utilise = $this->apprentissage(12);
        $utilise->setDateUsage(new DateTime());
        $ancien = $this->apprentissage(5);
        $supprime = $this->apprentissage(1);
        $supprime->setDeletedAt(new DateTime());
        foreach ([$sansAnnee, $utilise, $ancien, $supprime] as $apprentissage) {
            $personnage->addApprentissage($apprentissage);
        }

        $lignes = $personnage->getChronologieAvecApprentissages();

        static::assertSame([5, 12, 12, null], array_column($lignes, 'annee'));
        static::assertSame($ancien, $lignes[0]['apprentissage']);
        static::assertSame($evenement, $lignes[1]['evenement']);
        static::assertSame($utilise, $lignes[2]['apprentissage']);
        static::assertSame($sansAnnee, $lignes[3]['apprentissage']);
    }

    public function testApprentissagesDonnesSansLesSupprimes(): void
    {
        $personnage = new Personnage();
        $garde = $this->apprentissage(3);
        $supprime = $this->apprentissage(4);
        $supprime->setDeletedAt(new DateTime());
        $personnage->addPersonnageApprentissage($supprime);
        $personnage->addPersonnageApprentissage($garde);

        static::assertSame([$garde], $personnage->getApprentissagesDonnes());
    }

    private function apprentissage(?int $annee): PersonnageApprentissage
    {
        $apprentissage = new PersonnageApprentissage();
        if (null !== $annee) {
            $apprentissage->setDateEnseignement($annee);
        }

        return $apprentissage;
    }
}
