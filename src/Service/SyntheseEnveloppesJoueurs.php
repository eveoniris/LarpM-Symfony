<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Gn;
use App\Entity\GroupeGn;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\Restauration;
use App\Enum\CompetenceFamilyType;
use App\Repository\ParticipantRepository;
use Closure;

/**
 * Ce qu'il faut préparer pour les enveloppes des joueurs : restaurations prises, bons à glisser dans l'enveloppe et petit
 * matériel qui se compte. Mêmes règles que la fiche d'enveloppe (templates/personnage/fragment/enveloppe.twig).
 */
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:kan-defect
final readonly class SyntheseEnveloppesJoueurs
{
    public function __construct(
        private ParticipantRepository $participantRepository,
        private PersonnageService $personnageService,
    ) {
    }

    /** @return list<Participant> */
    public function participantsDuGn(?Gn $gn): array
    {
        return $gn instanceof Gn ? $this->participantRepository->findAvecRestaurations($gn) : [];
    }

    /** @return list<Participant> */
    public function participantsDeSession(?GroupeGn $session): array
    {
        $gn = $session?->getGn();

        return $gn instanceof Gn ? $this->participantRepository->findAvecRestaurations($gn, $session) : [];
    }

    /**
     * Restaurations prises, additionnées sur les participants et détaillées pour chacun. Une personne peut en prendre
     * plusieurs exemplaires (cartes de boissons).
     *
     * @param iterable<Participant>              $participants
     * @param (Closure(Restauration): bool)|null $filtre       restaurations à retenir, toutes par défaut
     *
     * @return array{totaux: array<string, int>, lignes: list<array{participant: Participant, restaurations: array<string, int>}>, sans: int}
     */
    public function restaurations(iterable $participants, ?Closure $filtre = null): array
    {
        $synthese = ['totaux' => [], 'lignes' => [], 'sans' => 0];
        foreach ($participants as $participant) {
            $restaurations = [];
            foreach ($participant->getParticipantHasRestaurations() as $prise) {
                $restauration = $prise->getRestauration();
                if ($filtre instanceof Closure && !$filtre($restauration)) {
                    continue;
                }

                $label = $restauration->getLabel();
                $restaurations[$label] = ($restaurations[$label] ?? 0) + 1;
                $synthese['totaux'][$label] = ($synthese['totaux'][$label] ?? 0) + 1;
            }

            ksort($restaurations);
            $synthese['sans'] += (int) ([] === $restaurations);
            $synthese['lignes'][] = ['participant' => $participant, 'restaurations' => $restaurations];
        }
        ksort($synthese['totaux']);

        return $synthese;
    }

    /**
     * Petit matériel des enveloppes : un participant sans personnage n'a pas d'enveloppe de joueur.
     *
     * @param iterable<Participant> $participants
     *
     * @return array<string, int> quantité par objet
     */
    public function petitMateriel(iterable $participants): array
    {
        $materiel = [];
        foreach ($participants as $participant) {
            $personnage = $participant->getPersonnage();
            if (!$personnage instanceof Personnage) {
                continue;
            }

            foreach ($this->materielDe($personnage) as $objet) {
                $materiel[$objet] = ($materiel[$objet] ?? 0) + 1;
            }
        }
        ksort($materiel);

        return $materiel;
    }

    /**
     * Bons et petit matériel d'un ensemble de participants.
     *
     * @param list<Participant> $participants
     *
     * @return array{bons: array{totaux: array<string, int>, lignes: list<array{participant: Participant, restaurations: array<string, int>}>, sans: int}, materiel: array<string, int>}
     */
    public function enveloppes(array $participants): array
    {
        return [
            'bons' => $this->restaurations($participants, static fn (Restauration $r): bool => $r->isVisibleOnMaterielEnveloppe()),
            'materiel' => $this->petitMateriel($participants),
        ];
    }

    /**
     * Additionne des synthèses déjà calculées, sans relire les personnages.
     *
     * @param iterable<array{bons: array{totaux: array<string, int>, ...}, materiel: array<string, int>}> $enveloppes
     *
     * @return array{bons: array{totaux: array<string, int>}, materiel: array<string, int>}
     */
    public function total(iterable $enveloppes): array
    {
        $bons = [];
        $materiel = [];
        foreach ($enveloppes as $enveloppe) {
            foreach ($enveloppe['bons']['totaux'] as $label => $quantite) {
                $bons[$label] = ($bons[$label] ?? 0) + $quantite;
            }
            foreach ($enveloppe['materiel'] as $label => $quantite) {
                $materiel[$label] = ($materiel[$label] ?? 0) + $quantite;
            }
        }
        ksort($bons);
        ksort($materiel);

        return ['bons' => ['totaux' => $bons], 'materiel' => $materiel];
    }

    /** @return list<string> */
    private function materielDe(Personnage $personnage): array
    {
        $materiel = ['Bandeau blanc', 'Bandeau rougeâtre (ou blanc tâché de rouge)', ...$this->bracelets($personnage)];
        if ($personnage->hasCompetence(CompetenceFamilyType::ALCHEMY) || $personnage->hasCompetence(CompetenceFamilyType::HERBALISM)) {
            $materiel[] = 'Carte Alchimiste / Herboriste';
        }
        if ($personnage->isSensible()) {
            $materiel[] = 'Brassard jaune avec un poing gravé';
        }

        return $materiel;
    }

    /**
     * Un bracelet par couleur de langue non secrète, sauf si le joueur gère les siens.
     *
     * @return list<string>
     */
    private function bracelets(Personnage $personnage): array
    {
        if ($personnage->isBracelet()) {
            return [];
        }

        $bracelets = [];
        foreach ($this->personnageService->getAllLangues($personnage) as $personnageLangue) {
            $langue = $personnageLangue->getLangue();
            if (null === $langue || ($langue->getDiffusion() ?? 0) <= 0 || $langue->getSecret()) {
                continue;
            }

            $groupe = $langue->getGroupeLangue();
            $bracelets[$groupe->getCouleur()] = 'Bracelet ' . $groupe->getCouleur() . ' (' . $groupe->getLabel() . ')';
        }

        return array_values($bracelets);
    }
}
