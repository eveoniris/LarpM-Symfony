<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Groupe;
use App\Entity\Participant;
use App\Entity\Personnage;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Première participation d'un personnage, tous rôles confondus (principal, relève ou substitution) : celle qui fonde
 * la décision du bonus d'origine. Les rôles sont lus sur l'état en mémoire des participations, pour qu'un échange de
 * rôles ou une participation pas encore enregistrés soient pris en compte.
 */
class PremiereParticipation
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param Participant|null $courante participation en cours d'enregistrement, pas encore en base
     */
    public function getFirstEngagement(Personnage $personnage, ?Participant $courante = null): ?Participant
    {
        $first = null;
        foreach ($this->candidates($personnage, $courante) as $candidate) {
            if (null !== $first && !$personnage->isParticipantOlder($candidate, $first)) {
                continue;
            }

            $first = $candidate;
        }

        return $first;
    }

    /**
     * Groupe de la première participation, si ce groupe est bien inscrit sur le GN de cette participation.
     */
    public function getGroupe(Personnage $personnage, ?Participant $courante = null): ?Groupe
    {
        $participant = $this->getFirstEngagement($personnage, $courante);
        $groupeGn = $participant?->getGroupeGn();
        if (null === $participant || $participant->getGn()->getLabel() !== $groupeGn?->getGn()?->getLabel()) {
            return null;
        }

        return $groupeGn->getGroupe();
    }

    /**
     * Le principal quitte cette participation, qui fondait sa décision, sans y rester relève ou substitution
     * (après un échange de rôles, il reste engagé et sa décision ne bouge pas).
     */
    public function fondeEtQuitte(Personnage $ancien, Participant $participant): bool
    {
        return !\in_array($ancien, [$participant->getPersonnageReleve(), $participant->getPersonnageSubstitution()], strict: true) && $this->getFirstEngagement($ancien) === $participant;
    }

    public function engage(Participant $participant, Personnage $personnage): bool
    {
        return \in_array(
            $personnage,
            [
                $participant->getPersonnage(),
                $participant->getPersonnageReleve(),
                $participant->getPersonnageSubstitution(),
            ],
            strict: true,
        );
    }

    /**
     * Participations du personnage (sa collection fait foi, sauf si une participation désigne désormais un autre
     * principal) et participations où il tient, en mémoire, un rôle de principal, relève ou substitution.
     *
     * @return list<Participant>
     */
    private function candidates(Personnage $personnage, ?Participant $courante): array
    {
        $autres = null === $courante ? [] : [$courante];
        if (null !== $personnage->getId()) {
            $repository = $this->entityManager->getRepository(Participant::class);
            $autres = [
                ...$autres,
                ...$repository->findBy(['personnageReleve' => $personnage]),
                ...$repository->findBy(['personnageSubstitution' => $personnage]),
            ];
        }

        return [
            ...array_filter($personnage->getParticipants()->toArray(), fn (Participant $participant): bool => null === $participant->getPersonnage() || $this->engage($participant, $personnage)),
            ...array_filter($autres, fn (Participant $participant): bool => $this->engage($participant, $personnage)),
        ];
    }
}
