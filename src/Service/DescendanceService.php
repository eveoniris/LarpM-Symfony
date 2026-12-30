<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Lignee;
use App\Entity\Personnage;
use App\Entity\PersonnageLignee;
use App\Enum\FiliationVisibilite;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Saisie d'un héritier depuis la fiche de son parent.
 *
 * Le lien est porté par la ligne de filiation de l'héritier : on complète la place libre
 * d'une ligne existante avant d'en créer une nouvelle.
 */
final readonly class DescendanceService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws \DomainException message destiné à l'utilisateur
     */
    public function rattacher(
        Personnage $parent,
        Personnage $heritier,
        ?Lignee $lignee,
        FiliationVisibilite $visibilite,
    ): PersonnageLignee {
        if ($parent === $heritier) {
            throw new \DomainException('Un personnage ne peut pas être son propre héritier.');
        }

        $liens = $this->filiationDe($heritier);

        foreach ($liens as $lien) {
            if ($lien->getParent1() === $parent || $lien->getParent2() === $parent) {
                throw new \DomainException('Ce personnage est déjà enregistré comme héritier.');
            }
        }

        if ($this->estAscendant($heritier, $parent)) {
            throw new \DomainException('Ce personnage est un ascendant : la filiation formerait une boucle.');
        }

        $cote = $this->cote($parent, $liens);

        $lien = null;
        foreach ($liens as $existant) {
            $occupant = 1 === $cote ? $existant->getParent1() : $existant->getParent2();
            if ($occupant) {
                throw new \DomainException('La place de ce parent est déjà occupée pour cet héritier.');
            }

            $lien ??= $existant;
        }

        if ($lignee && $lien?->getLignee() && $lien->getLignee() !== $lignee) {
            throw new \DomainException('Cet héritier est déjà rattaché à une autre lignée.');
        }

        if (!$lien) {
            $lien = new PersonnageLignee();
            $lien->setPersonnage($heritier);
            $this->entityManager->persist($lien);
        }

        if (1 === $cote) {
            $lien->setParent1($parent)->setParent1Visibilite($visibilite);
        } else {
            $lien->setParent2($parent)->setParent2Visibilite($visibilite);
        }

        if (!$lien->getLignee() && $lignee) {
            $lien->setLignee($lignee);
        }

        $this->entityManager->flush();

        return $lien;
    }

    /**
     * @return PersonnageLignee[] lignes où le personnage est l'héritier
     */
    private function filiationDe(Personnage $personnage): array
    {
        return $this->entityManager->getRepository(PersonnageLignee::class)->findBy(['personnage' => $personnage]);
    }

    /**
     * Place du parent (1 ou 2) selon son genre ; genre ambigu : la place libre.
     *
     * @param PersonnageLignee[] $liens filiation existante de l'héritier
     */
    private function cote(Personnage $parent, array $liens): int
    {
        $genre = $parent->getGenre()->getId();
        if (1 === $genre || 2 === $genre) {
            return $genre;
        }

        foreach ($liens as $lien) {
            if ($lien->getParent1()) {
                return 2;
            }
        }

        return 1;
    }

    /**
     * Vrai si $ascendant figure parmi les ancêtres de $personnage, quelle que soit la visibilité.
     */
    private function estAscendant(Personnage $ascendant, Personnage $personnage): bool
    {
        $aVisiter = [$personnage];
        $visites = [];

        while ($courant = array_pop($aVisiter)) {
            if (isset($visites[spl_object_id($courant)])) {
                continue;
            }
            $visites[spl_object_id($courant)] = true;

            foreach ($this->filiationDe($courant) as $lien) {
                foreach ([$lien->getParent1(), $lien->getParent2()] as $parent) {
                    if ($parent === $ascendant) {
                        return true;
                    }
                    if ($parent) {
                        $aVisiter[] = $parent;
                    }
                }
            }
        }

        return false;
    }
}
