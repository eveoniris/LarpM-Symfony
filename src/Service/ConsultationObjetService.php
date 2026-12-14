<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Item;
use App\Entity\Personnage;
use App\Entity\QrCodeScanLog;
use App\Entity\User;
use App\Enum\CompetenceFamilyType;
use App\Enum\LevelType;
use Carbon\Carbon;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Consultation d'un objet de jeu par un personnage (page du site et application mobile) : droit d'accès et journal des scans.
 */
final readonly class ConsultationObjetService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GroupeService $groupeService,
    ) {
    }

    /**
     * Autorisé si le personnage connaît l'objet, ou s'il est Ritualiste initié pendant les dates du GN.
     * Chaque appel écrit une ligne au journal des scans, que l'accès soit accordé ou non.
     */
    public function consulter(Personnage $personnage, Item $item, User $user): bool
    {
        $autorise = $personnage->isKnownItem($item) || $this->ritualistePendantLeGn($personnage);

        $log = new QrCodeScanLog();
        $log->setUser($user);
        $log->setDate(new DateTime('NOW'));
        $log->setItem($item);
        $log->setParticipant($personnage->getLastParticipant());
        $log->setAllowed($autorise);
        $this->entityManager->persist($log);
        $this->entityManager->flush();

        return $autorise;
    }

    private function ritualistePendantLeGn(Personnage $personnage): bool
    {
        if (!$personnage->hasCompetenceLevel(CompetenceFamilyType::RITUALISM, LevelType::INITIATED)) {
            return false;
        }

        $gn = $this->groupeService->getNextSessionGn();
        $debut = $gn?->getDateDebut();
        $fin = $gn?->getDateFin();
        if (null === $debut || null === $fin) {
            return false;
        }

        return Carbon::now()->between($debut, $fin, false);
    }
}
