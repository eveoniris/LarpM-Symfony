<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Groupe;
use App\Entity\GroupeGn;
use App\Entity\GroupeGnDemande;
use App\Entity\Participant;
use App\Enum\GroupeGnDemandeType;

/**
 * @extends BaseRepository<GroupeGnDemande>
 */
class GroupeGnDemandeRepository extends BaseRepository
{
    /**
     * Toutes les demandes en attente pour une session de groupe.
     *
     * @return array<int, GroupeGnDemande>
     */
    public function findByGroupeGn(GroupeGn $groupeGn): array
    {
        /** @var array<int, GroupeGnDemande> */
        return $this->findBy(['groupeGn' => $groupeGn], ['date' => 'ASC']);
    }

    /**
     * Les candidatures en attente (émises par des joueurs) de toutes les sessions d'un groupe, avec leur joueur.
     *
     * @return array<int, list<GroupeGnDemande>> indexées par id de session
     */
    public function findCandidaturesByGroupe(Groupe $groupe): array
    {
        /** @var list<GroupeGnDemande> $demandes */
        $demandes = $this
            ->createQueryBuilder('d')
            ->addSelect('p', 'u', 'ec')
            ->innerJoin('d.groupeGn', 'gg')
            ->innerJoin('d.participant', 'p')
            ->leftJoin('p.user', 'u')
            ->leftJoin('u.etatCivil', 'ec')
            ->andWhere('gg.groupe = :groupe')
            ->andWhere('d.type = :type')
            ->setParameter('groupe', $groupe)
            ->setParameter('type', GroupeGnDemandeType::CANDIDATURE)
            ->orderBy('d.date', 'ASC')
            ->getQuery()
            ->getResult();

        $candidatures = [];
        foreach ($demandes as $demande) {
            $candidatures[(int) $demande->getGroupeGn()->getId()][] = $demande;
        }

        return $candidatures;
    }

    /**
     * Les invitations en attente reçues par un participant (émises par des chefs).
     *
     * @return array<int, GroupeGnDemande>
     */
    public function findInvitationsForParticipant(Participant $participant): array
    {
        /** @var array<int, GroupeGnDemande> */
        return $this->findBy(['participant' => $participant, 'type' => GroupeGnDemandeType::INVITATION], ['date' => 'ASC']);
    }

    public function findOneByParticipantAndGroupeGn(Participant $participant, GroupeGn $groupeGn): ?GroupeGnDemande
    {
        /** @var GroupeGnDemande|null */
        return $this->findOneBy(['participant' => $participant, 'groupeGn' => $groupeGn]);
    }
}
