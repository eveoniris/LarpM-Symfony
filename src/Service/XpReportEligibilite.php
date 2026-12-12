<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Personnage;
use App\Entity\User;
use App\Entity\XpReport;
use App\Repository\XpReportRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Qui peut transmettre un bonus d'XP, et qui peut le recevoir (règles XP-05 à XP-07).
 *
 * Mort disponible : personnage mort d'un joueur dont le bonus n'a pas encore été transmis et qui laisse au moins 1 XP.
 * Bénéficiaire possible : personnage vivant du joueur, qui n'a reçu aucun bonus et n'a pas encore participé à un GN
 * (une inscription à un GN futur ne compte pas).
 */
final readonly class XpReportEligibilite
{
    /** La transmission est réservée à l'équipe : un joueur ne peut plus la déclencher lui-même. */
    public const string MESSAGE_RESERVE_ORGANISATION = 'Le bonus d\'XP d\'un personnage mort est attribué par l\'organisation : contactez un scénariste ou un orga.';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private XpReportCalculateur $calculateur,
        private PersonnageParticipation $participation,
        private XpReportRepository $xpReportRepository,
    ) {
    }

    /**
     * @return list<array{mort: Personnage, tiers: int, moitie: int}>
     */
    public function mortsDisponibles(User $joueur): array
    {
        /** @var list<Personnage> $morts */
        $morts = $this->entityManager
            ->createQueryBuilder()
            ->select('p')
            ->from(Personnage::class, 'p')
            ->where('p.user = :joueur')
            ->andWhere('p.vivant = false')
            ->andWhere('NOT EXISTS (SELECT 1 FROM ' . XpReport::class . ' r WHERE r.personnageMort = p)')
            ->orderBy('p.id', 'ASC')
            ->setParameter('joueur', $joueur)
            ->getQuery()
            ->getResult();

        $disponibles = [];
        foreach ($morts as $mort) {
            $montants = $this->calculateur->montants($mort);
            if ($montants[XpReportCalculateur::MODE_TIERS] > 0) {
                $disponibles[] = [
                    'mort' => $mort,
                    XpReportCalculateur::MODE_TIERS => $montants[XpReportCalculateur::MODE_TIERS],
                    XpReportCalculateur::MODE_MOITIE => $montants[XpReportCalculateur::MODE_MOITIE],
                ];
            }
        }

        return $disponibles;
    }

    /** Vrai si ce personnage peut encore recevoir un bonus sans forcer. */
    public function peutRecevoir(Personnage $personnage): bool
    {
        if (!$personnage->getVivant() || null === $personnage->getId()) {
            return false;
        }

        $dejaServi = null !== $this->xpReportRepository
            ->findOneBy(['personnageBeneficiaire' => $personnage]);

        return !$dejaServi && !$this->participation->aDejaParticipe($personnage);
    }

    /**
     * Personnages vivants du joueur qui n'ont encore reçu aucun bonus, avec l'indication qu'ils ont déjà participé
     * (le scénariste peut alors forcer le report). Sert à l'écran du scénariste.
     *
     * @return list<array{personnage: Personnage, aParticipe: bool}>
     */
    public function candidatsDuJoueur(User $joueur): array
    {
        /** @var list<Personnage> $vivants */
        $vivants = $this->entityManager
            ->createQueryBuilder()
            ->select('p')
            ->from(Personnage::class, 'p')
            ->where('p.user = :joueur')
            ->andWhere('p.vivant = true')
            ->andWhere('NOT EXISTS (SELECT 1 FROM ' . XpReport::class . ' r WHERE r.personnageBeneficiaire = p)')
            ->orderBy('p.id', 'ASC')
            ->setParameter('joueur', $joueur)
            ->getQuery()
            ->getResult();

        return array_map(fn (Personnage $personnage): array => ['personnage' => $personnage, 'aParticipe' => $this->participation->aDejaParticipe($personnage)], $vivants);
    }

    /**
     * Personnages vivants du joueur qui peuvent recevoir un bonus.
     *
     * @return list<Personnage>
     */
    public function beneficiairesPossibles(User $joueur): array
    {
        /** @var list<Personnage> $vivants */
        $vivants = $this->entityManager
            ->createQueryBuilder()
            ->select('p')
            ->from(Personnage::class, 'p')
            ->where('p.user = :joueur')
            ->andWhere('p.vivant = true')
            ->orderBy('p.id', 'ASC')
            ->setParameter('joueur', $joueur)
            ->getQuery()
            ->getResult();

        return array_values(array_filter($vivants, $this->peutRecevoir(...)));
    }
}
