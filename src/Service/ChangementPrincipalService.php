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
 *   première), puis reprise aussitôt sur sa participation restante la plus ancienne s'il en a une (sinon à sa
 *   prochaine participation). Celle du nouveau est prise par OrigineBonusListener au flush ;
 * - groupe du personnage et personnage actif du joueur suivent le nouveau principal.
 *
 * Le contrôle des droits et du verrouillage du groupe reste à l'appelant.
 */
final readonly class ChangementPrincipalService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrigineBonusService $origineBonus,
        private PremiereParticipation $premiereParticipation,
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

        $joueur = $participant->getUser();
        if (null !== $joueur && \in_array($joueur->getPersonnage(onlyActive: true), [null, $ancien], strict: true)) {
            $joueur->setPersonnage($nouveau);
        }

        if (null !== $nouveau) {
            if (null === $nouveau->getUser()) {
                $nouveau->setUser($joueur);
            }
            $nouveau->setGroupe($participant->getGroupeGn()?->getGroupe());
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
        // Décision du bonus d'origine prise sur cette participation : reprise sur la participation restante la plus
        // ancienne (grant est sans effet s'il n'y en a pas, la décision sera prise à la prochaine participation).
        // Après un échange de rôles, l'ancien principal reste engagé (relève ou substitution) : la décision ne bouge pas.
        $reprendre = $this->premiereParticipation->fondeEtQuitte($ancien, $participant);
        $ancien->getParticipants()->removeElement($participant);
        if ($reprendre) {
            $this->origineBonus->reprendre($ancien);
        }

        foreach ($this->evenementsParticipation($participant, $ancien) as $chronologie) {
            $ancien->getPersonnageChronologie()->removeElement($chronologie);
            $this->entityManager->remove($chronologie);
        }
    }

    private function ajouterEvenementParticipation(Participant $participant, Personnage $nouveau): void
    {
        $annee = $participant->getGn()->getDateJeu();
        if (null === $annee || [] !== $this->evenementsParticipation($participant, $nouveau)) {
            return;
        }

        $chronologie = (new PersonnageChronologie())
            ->setAnnee($annee)
            ->setEvenement(self::evenementParticipation($participant))
            ->setPersonnage($nouveau);
        $nouveau->getPersonnageChronologie()->add($chronologie);
        $this->entityManager->persist($chronologie);
    }

    /**
     * Événements « Participation <GN> » de ce GN (même libellé et même année de jeu) dans la chronologie du
     * personnage. Aucun si la date de jeu du GN est inconnue.
     *
     * @return list<PersonnageChronologie>
     */
    private function evenementsParticipation(Participant $participant, Personnage $personnage): array
    {
        $annee = $participant->getGn()->getDateJeu();
        $evenement = self::evenementParticipation($participant);

        return array_values(array_filter(
            $personnage->getPersonnageChronologie()->toArray(),
            static fn (PersonnageChronologie $c): bool => null !== $annee && $c->getEvenement() === $evenement && $c->getAnnee() === $annee,
        ));
    }
}
