<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Gn;
use App\Enum\GnTimelineType;
use App\Repository\GnTimelineStepRepository;
use DateTimeImmutable;

/**
 * Période pendant laquelle un joueur peut saisir son retour de jeu : de la date et heure de fin du GN jusqu'à une date limite.
 * La limite est celle de l'étape technique « Clôture du retour de jeu » de la chronologie du GN, à défaut le 31 décembre de
 * l'année du GN. Hors de cette période le joueur ne fait que consulter ; le staff n'est jamais concerné (voir DepouillementVoter).
 */
readonly class RetourJeuFenetreService
{
    public function __construct(
        private GnTimelineStepRepository $etapes,
    ) {
    }

    /**
     * Début de la période : la fin du GN. Null si elle n'est pas renseignée (rien n'est alors ouvert).
     */
    public function ouverture(Gn $gn): ?DateTimeImmutable
    {
        $fin = $gn->getDateFin();

        return null === $fin ? null : DateTimeImmutable::createFromInterface($fin);
    }

    /**
     * Fin de la période : l'étape de clôture si elle existe, sinon le 31 décembre (23 h 59 min 59 s) de l'année de fin du GN.
     */
    public function cloture(Gn $gn): ?DateTimeImmutable
    {
        foreach ($this->etapes->findByGn($gn) as $etape) {
            if (GnTimelineType::CLOTURE_RETOUR === $etape->getType() && null !== $etape->getDatePrevue()) {
                return $etape->getDatePrevue();
            }
        }

        $ouverture = $this->ouverture($gn);

        return null === $ouverture ? null : $ouverture->setDate((int) $ouverture->format('Y'), 12, 31)->setTime(23, 59, 59);
    }

    public function estOuverte(Gn $gn, ?DateTimeImmutable $maintenant = null): bool
    {
        $maintenant ??= new DateTimeImmutable();
        $ouverture = $this->ouverture($gn);
        $cloture = $this->cloture($gn);

        return null !== $ouverture && null !== $cloture && $maintenant >= $ouverture && $maintenant <= $cloture;
    }

    /**
     * Phrase à montrer au joueur quand la saisie est fermée.
     */
    public function message(Gn $gn, ?DateTimeImmutable $maintenant = null): string
    {
        $maintenant ??= new DateTimeImmutable();
        $ouverture = $this->ouverture($gn);
        $cloture = $this->cloture($gn);

        if (null === $ouverture || null === $cloture) {
            return "Le retour de jeu n'est pas encore ouvert : la date de fin du GN n'est pas renseignée.";
        }

        if ($maintenant < $ouverture) {
            return \sprintf('Le retour de jeu ouvrira à la fin du GN, le %s.', $ouverture->format('d/m/Y à H:i'));
        }

        return \sprintf('La période de retour de jeu est terminée depuis le %s : vous pouvez consulter votre retour mais plus le modifier.', $cloture->format('d/m/Y à H:i'));
    }
}
