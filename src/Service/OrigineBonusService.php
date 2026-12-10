<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Bonus;
use App\Entity\OrigineBonus;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\PersonnageBonus;
use App\Entity\Territoire;
use App\Enum\BonusPeriode;
use App\Enum\PersonnageBonusSource;
use App\Enum\Status;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Bonus d'origine : décidé une seule fois, à la première participation du personnage, puis figé dans personnage_bonus.
 *
 * La première participation est la plus ancienne qui engage le personnage, quel que soit son rôle (principal, relève
 * ou substitution) : la relève et la substitution suivent la même règle que le principal, avec leur propre origine.
 * Le bonus est acquis si le groupe de la première participation possède (fiefs) le territoire d'origine du personnage.
 * Sinon le personnage reçoit la langue du groupe et pas le bonus. Sans groupe, la décision est différée.
 * Une décision refusée est enregistrée (statut DELETED) pour ne jamais être réévaluée avec un état de fiefs ultérieur.
 */
class OrigineBonusService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PremiereParticipation $premiereParticipation,
    ) {
    }

    /**
     * true : le groupe de la première participation possède au moins un territoire situé dans la nation d'origine
     * du personnage (l'origine elle-même ou un territoire qui en dépend : nation > région > fief) ;
     * false : aucun ; null : décision impossible (pas de participation, pas de groupe ou pas d'origine).
     *
     * @param Participant|null $courante participation en cours d'enregistrement, pas encore en base
     */
    public function isEligible(Personnage $personnage, ?Participant $courante = null): ?bool
    {
        $origine = $personnage->getOrigine();
        $groupe = $this->premiereParticipation->getGroupe($personnage, $courante);
        if (null === $origine || null === $groupe) {
            return null;
        }

        return $groupe->getTerritoires()->exists(static fn (int $key, Territoire $fief): bool => $fief->isWithin($origine));
    }

    /**
     * Une décision a déjà été prise (acquise ou refusée).
     */
    public function hasDecision(Personnage $personnage): bool
    {
        return [] !== $this->getOrigineRows($personnage);
    }

    /**
     * Le bonus d'origine est acquis (décision prise et positive).
     */
    public function isGranted(Personnage $personnage): bool
    {
        return array_any($this->getOrigineRows($personnage), static fn (PersonnageBonus $row): bool => $row->isValid());
    }

    /**
     * Prend la décision et l'enregistre. Idempotent : sans effet si une décision existe déjà ou si elle est différée.
     *
     * @return list<PersonnageBonus> lignes créées
     */
    public function grant(Personnage $personnage, ?Participant $courante = null): array
    {
        if ($this->hasDecision($personnage)) {
            return [];
        }

        $eligible = $this->isEligible($personnage, $courante);
        $origine = $personnage->getOrigine();
        if (null === $eligible || null === $origine) {
            return [];
        }

        $created = [];
        foreach ($this->getNativeBonus($origine) as $bonus) {
            $row = (new PersonnageBonus())
                ->setBonus($bonus)
                ->setTerritoire($origine)
                ->setSource(PersonnageBonusSource::ORIGINE)
                ->setStatus($eligible ? Status::ACTIVE : Status::DELETED)
                ->setCreationDate(new DateTime());
            $personnage->addPersonnageBonus($row);
            $this->entityManager->persist($row);
            $created[] = $row;
        }

        return $created;
    }

    /**
     * Reprend la décision après le retrait de la participation qui l'avait fondée (changement de principal) : la
     * décision suit la participation restante la plus ancienne, effacée s'il n'y en a plus. Les lignes existantes
     * sont mises à jour sur place (même bonus, même origine), sans suppression suivie d'une recréation dans le même
     * flush, ce que la contrainte d'unicité refuserait.
     */
    public function reprendre(Personnage $personnage): void
    {
        $rows = $this->getOrigineRows($personnage);
        $eligible = $this->isEligible($personnage);
        if (null === $eligible || [] === $rows) {
            $this->revoke($personnage);
            $this->grant($personnage);

            return;
        }

        foreach ($rows as $row) {
            $row->setStatus($eligible ? Status::ACTIVE : Status::DELETED);
        }
    }

    /**
     * Efface la décision (ex. changement d'origine du personnage) pour qu'elle puisse être reprise.
     */
    public function revoke(Personnage $personnage): void
    {
        foreach ($this->getOrigineRows($personnage) as $row) {
            $personnage->removePersonnageBonus($row);
            $this->entityManager->remove($row);
        }
    }

    /**
     * Bonus NATIVE valides portés par l'origine, sans doublon.
     *
     * @return array<int, Bonus>
     */
    public function getNativeBonus(Territoire $origine): array
    {
        $bonuses = [];
        foreach ($origine->getOriginesBonus()->filter(static fn (OrigineBonus $origineBonus): bool => $origineBonus->isValid()) as $origineBonus) {
            $bonus = $origineBonus->getBonus();
            if (BonusPeriode::NATIVE === $bonus?->getPeriode()) {
                $bonuses[(int) $bonus->getId()] = $bonus;
            }
        }

        return $bonuses;
    }

    /**
     * @return list<PersonnageBonus>
     */
    private function getOrigineRows(Personnage $personnage): array
    {
        return $personnage->getOrigineBonusDecisions();
    }
}
