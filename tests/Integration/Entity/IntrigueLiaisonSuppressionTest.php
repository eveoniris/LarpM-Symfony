<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\Document;
use App\Entity\Evenement;
use App\Entity\Groupe;
use App\Entity\Intrigue;
use App\Entity\IntrigueHasDocument;
use App\Entity\IntrigueHasEvenement;
use App\Entity\IntrigueHasGroupe;
use App\Entity\IntrigueHasGroupeSecondaire;
use App\Entity\IntrigueHasLieu;
use App\Entity\IntrigueHasModification;
use App\Entity\IntrigueHasObjectif;
use App\Entity\Lieu;
use App\Entity\Objectif;
use App\Entity\Relecture;
use App\Entity\SecondaryGroup;
use App\Entity\SecondaryGroupType;
use PHPUnit\Framework\Attributes\Group;

/**
 * Supprimer un élément d'une intrigue (groupe, lieu, document, événement, objectif, modification, relecture) ne
 * supprime que la liaison. Supprimer une intrigue ne supprime que ses liaisons : ni les groupes, lieux, événements,
 * objectifs.
 */
#[Group('integration')]
class IntrigueLiaisonSuppressionTest extends LiaisonSuppressionTestCase
{
    public function testRetirerUnDocumentDeLIntrigueGardeLIntrigueEtLeDocument(): void
    {
        $intrigue = $this->intrigue();
        $document = (new Document())
            ->setCode('DOC-T')
            ->setTitre('Document de test')
            ->setDocumentUrl('test.pdf')
            ->setCryptage(false)
            ->setImpression(false)
            ->setUser($this->user());
        $liaison = (new IntrigueHasDocument())
            ->setIntrigue($intrigue)
            ->setDocument($document);
        $this->persister($document, $liaison);
        $attendus = [Intrigue::class => (int) $intrigue->getId(), Document::class => (int) $document->getId()];

        $this->supprimer($liaison);

        $this->assertExistent($attendus);
    }

    public function testRetirerUnEvenementDeLIntrigueGardeLIntrigueEtLEvenement(): void
    {
        $intrigue = $this->intrigue();
        $evenement = (new Evenement())
            ->setText('Événement de test')
            ->setDate('an 1');
        $liaison = (new IntrigueHasEvenement())
            ->setIntrigue($intrigue)
            ->setEvenement($evenement);
        $this->persister($evenement, $liaison);
        $attendus = [Intrigue::class => (int) $intrigue->getId(), Evenement::class => (int) $evenement->getId()];

        $this->supprimer($liaison);

        $this->assertExistent($attendus);
    }

    public function testRetirerUnGroupeDeLIntrigueGardeLIntrigueEtLeGroupe(): void
    {
        $intrigue = $this->intrigue();
        $groupe = $this->groupe();
        $liaison = (new IntrigueHasGroupe())
            ->setIntrigue($intrigue)
            ->setGroupe($groupe);
        $this->persister($liaison);
        $attendus = [Intrigue::class => (int) $intrigue->getId(), Groupe::class => (int) $groupe->getId()];

        $this->supprimer($liaison);

        $this->assertExistent($attendus);
    }

    public function testRetirerUnGroupeSecondaireDeLIntrigueGardeLIntrigueEtLeGroupeSecondaire(): void
    {
        $intrigue = $this->intrigue();
        $type = (new SecondaryGroupType())->setLabel('Type de test');
        $secondaire = (new SecondaryGroup())
            ->setLabel('Guilde de test')
            ->setSecondaryGroupType($type);
        $liaison = (new IntrigueHasGroupeSecondaire())
            ->setIntrigue($intrigue)
            ->setSecondaryGroup($secondaire);
        $this->persister($type, $secondaire, $liaison);
        $attendus = [Intrigue::class => (int) $intrigue->getId(), SecondaryGroup::class => (int) $secondaire->getId()];

        $this->supprimer($liaison);

        $this->assertExistent($attendus);
    }

    public function testRetirerUnLieuDeLIntrigueGardeLIntrigueEtLeLieu(): void
    {
        $intrigue = $this->intrigue();
        $lieu = (new Lieu())->setNom('Lieu de test');
        $liaison = (new IntrigueHasLieu())
            ->setIntrigue($intrigue)
            ->setLieu($lieu);
        $this->persister($lieu, $liaison);
        $attendus = [Intrigue::class => (int) $intrigue->getId(), Lieu::class => (int) $lieu->getId()];

        $this->supprimer($liaison);

        $this->assertExistent($attendus);
    }

    public function testRetirerUnObjectifDeLIntrigueGardeLIntrigueEtLObjectif(): void
    {
        $intrigue = $this->intrigue();
        $objectif = new Objectif();
        $objectif->setText('Objectif de test');
        $liaison = (new IntrigueHasObjectif())
            ->setIntrigue($intrigue)
            ->setObjectif($objectif);
        $this->persister($objectif, $liaison);
        $attendus = [Intrigue::class => (int) $intrigue->getId(), Objectif::class => (int) $objectif->getId()];

        $this->supprimer($liaison);

        $this->assertExistent($attendus);
    }

    public function testSupprimerUneModificationGardeLIntrigue(): void
    {
        $intrigue = $this->intrigue();
        $modification = (new IntrigueHasModification())
            ->setIntrigue($intrigue)
            ->setUser($this->user());
        $this->persister($modification);
        $attendus = [Intrigue::class => (int) $intrigue->getId()];

        $this->supprimer($modification);

        $this->assertExistent($attendus);
    }

    public function testSupprimerUneRelectureGardeLIntrigue(): void
    {
        $intrigue = $this->intrigue();
        $relecture = (new Relecture())
            ->setIntrigue($intrigue)
            ->setUser($this->user())
            ->setStatut('Validé');
        $this->persister($relecture);
        $attendus = [Intrigue::class => (int) $intrigue->getId()];

        $this->supprimer($relecture);

        $this->assertExistent($attendus);
    }

    /**
     * Le chemin le plus grave : la cascade OneToMany Intrigue -> liaison enchaînait la cascade liaison -> cible.
     */
    public function testSupprimerUneIntrigueGardeSesGroupesLieuxEvenementsEtObjectifs(): void
    {
        $intrigue = $this->intrigue();
        $groupe = $this->groupe();
        $lieu = (new Lieu())->setNom('Lieu de test');
        $evenement = (new Evenement())
            ->setText('Événement de test')
            ->setDate('an 1');
        $objectif = new Objectif();
        $objectif->setText('Objectif de test');
        $liaisons = [
            (new IntrigueHasGroupe())
                ->setIntrigue($intrigue)
                ->setGroupe($groupe),
            (new IntrigueHasLieu())
                ->setIntrigue($intrigue)
                ->setLieu($lieu),
            (new IntrigueHasEvenement())
                ->setIntrigue($intrigue)
                ->setEvenement($evenement),
            (new IntrigueHasObjectif())
                ->setIntrigue($intrigue)
                ->setObjectif($objectif),
        ];
        $intrigue->addIntrigueHasGroupe($liaisons[0]);
        $intrigue->addIntrigueHasLieu($liaisons[1]);
        $intrigue->addIntrigueHasEvenement($liaisons[2]);
        $intrigue->addIntrigueHasObjectif($liaisons[3]);
        $this->persister($lieu, $evenement, $objectif, ...$liaisons);
        $intrigueId = (int) $intrigue->getId();
        $attendus = [
            Groupe::class => (int) $groupe->getId(),
            Lieu::class => (int) $lieu->getId(),
            Evenement::class => (int) $evenement->getId(),
            Objectif::class => (int) $objectif->getId(),
        ];

        $this->supprimer($intrigue);

        static::assertNull($this->em()->find(Intrigue::class, $intrigueId));
        $this->assertExistent($attendus);
    }
}
