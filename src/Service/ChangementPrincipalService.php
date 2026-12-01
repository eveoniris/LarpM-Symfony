<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\PersonnageChronologie;
use App\Enum\PersonnageRoleType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Change le personnage principal d'une participation et remet d'aplomb ce qui dépend de lui, pour que ni le joueur
 * ni les scénaristes n'aient à corriger à la main :
 * - échange de rôles : si le nouveau principal était la relève ou la substitution de cette participation, l'ancien
 *   principal prend sa place (un personnage n'occupe jamais deux rôles) ;
 * - chronologie : l'événement « Participation <GN> » passe de l'ancien au nouveau principal ;
 * - bonus d'origine : la décision de l'ancien principal est effacée si elle venait de cette participation (sa
 *   première), elle sera reprise à sa vraie première participation. Celle du nouveau est prise par
 *   OrigineBonusListener au flush.
 *
 * Le contrôle des droits et du verrouillage du groupe reste à l'appelant.
 */
final readonly class ChangementPrincipalService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrigineBonusService $origineBonus,
    ) {
    }

    /**
     * @return PersonnageRoleType|null rôle quitté par le nouveau principal (repris par l'ancien), null sans échange
     */
    public function changer(Participant $participant, ?Personnage $nouveau): ?PersonnageRoleType
    {
        $ancien = $participant->getPersonnage();
        if ($ancien === $nouveau) {
            return null;
        }

        $roleEchange = null === $nouveau ? null : $this->echangerRoles($participant, $ancien, $nouveau);

        if (null !== $ancien) {
            $this->retirerParticipation($participant, $ancien);
        }

        $participant->setPersonnage($nouveau);

        if (null !== $nouveau) {
            if (null === $nouveau->getUser()) {
                $nouveau->setUser($participant->getUser());
            }
            $this->ajouterEvenementParticipation($participant, $nouveau);
        }

        return $roleEchange;
    }

    /** Le nouveau principal quitte son rôle de relève ou de substitution, que l'ancien principal reprend. */
    private function echangerRoles(Participant $participant, ?Personnage $ancien, Personnage $nouveau): ?PersonnageRoleType
    {
        if ($participant->getPersonnageReleve() === $nouveau) {
            $participant->setPersonnageReleve($ancien);

            return PersonnageRoleType::RELEVE;
        }

        if ($participant->getPersonnageSubstitution() === $nouveau) {
            $participant->setPersonnageSubstitution($ancien);

            return PersonnageRoleType::SUBSTITUTION;
        }

        return null;
    }

    public static function evenementParticipation(Participant $participant): string
    {
        return 'Participation ' . $participant->getGn()->getLabel();
    }

    private function retirerParticipation(Participant $participant, Personnage $ancien): void
    {
        // Décision du bonus d'origine prise sur cette participation : à reprendre plus tard.
        if ($ancien->getFirstParticipant() === $participant) {
            $this->origineBonus->revoke($ancien);
        }
        $ancien->getParticipants()->removeElement($participant);

        $evenement = self::evenementParticipation($participant);
        foreach ($ancien->getPersonnageChronologie()->toArray() as $chronologie) {
            if ($chronologie->getEvenement() !== $evenement) {
                continue;
            }

            $ancien->getPersonnageChronologie()->removeElement($chronologie);
            $this->entityManager->remove($chronologie);
        }
    }

    private function ajouterEvenementParticipation(Participant $participant, Personnage $nouveau): void
    {
        $annee = $participant->getGn()->getDateJeu();
        if (null === $annee) {
            return;
        }

        $evenement = self::evenementParticipation($participant);
        foreach ($nouveau->getPersonnageChronologie() as $chronologie) {
            if ($chronologie->getEvenement() === $evenement) {
                return;
            }
        }

        $chronologie = (new PersonnageChronologie())
            ->setAnnee($annee)
            ->setEvenement($evenement)
            ->setPersonnage($nouveau);
        $nouveau->getPersonnageChronologie()->add($chronologie);
        $this->entityManager->persist($chronologie);
    }
}
