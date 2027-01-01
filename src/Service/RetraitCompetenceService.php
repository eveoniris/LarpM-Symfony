<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Competence;
use App\Entity\ExperienceGain;
use App\Entity\ExperienceUsage;
use App\Entity\Personnage;
use App\Entity\PersonnageTrigger;
use App\Enum\LangueSourceType;
use App\Enum\LogActionType;
use App\Enum\TriggerType;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ce qu'entraîne le retrait d'une compétence : aperçu en lecture seule et retrait des choix cochés.
 */
final class RetraitCompetenceService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DeletionLogContext $deletionLogContext,
    ) {
    }

    /**
     * Gains qu'une purge d'un ancien remboursement peut supprimer avec l'achat : même montant, et les autres
     * anciens remboursements restent les mêmes. Le premier est celui qu'on propose par défaut.
     *
     * @return list<ExperienceGain>
     */
    public function gainsPurgeables(Personnage $personnage, Competence $competence, ExperienceUsage $usage): array
    {
        $retraits = $personnage->getAnciensRetraits($competence);
        $rembourses = array_column($retraits, 0);
        if (!\in_array($usage, $rembourses, true)) {
            return [];
        }

        $restants = array_values(array_filter($rembourses, static fn (ExperienceUsage $autre): bool => $autre !== $usage));
        $gains = [];
        foreach ($personnage->getGainsDeRetrait($competence) as $gain) {
            if ($gain->getXpGain() !== $usage->getXpUse() || $gain->getOperationDate() < $usage->getOperationDate()) {
                continue;
            }

            $apres = array_column($personnage->getAnciensRetraits($competence, $usage, $gain), 0);
            if (\count($apres) !== \count($restants) || [] !== array_filter($restants, static fn (ExperienceUsage $autre): bool => !\in_array($autre, $apres, true))) {
                continue;
            }

            // Le gain déjà apparié à cette ligne est proposé en premier.
            if (\in_array([$usage, $gain], $retraits, true)) {
                array_unshift($gains, $gain);
            } else {
                $gains[] = $gain;
            }
        }

        return $gains;
    }

    /**
     * Supprime définitivement l'achat (et le gain compensatoire d'un ancien remboursement), sans toucher au solde.
     */
    public function purger(Personnage $personnage, ExperienceUsage $usage, ?ExperienceGain $gain = null): void
    {
        $trace = ['motif' => 'Purge d\'un achat de compétence', 'personnage_id' => $personnage->getId()];
        if (null !== $gain) {
            $this->deletionLogContext->annotate($gain, LogActionType::XP_RETRAIT, $trace);
            $personnage->removeExperienceGain($gain);
            $this->entityManager->remove($gain);
        }

        $this->deletionLogContext->annotate($usage, LogActionType::XP_RETRAIT, $trace);
        $personnage->removeExperienceUsage($usage);
        $this->entityManager->remove($usage);
        $this->entityManager->flush();
    }

    /**
     * Libellé du premier GN joué depuis l'acquisition de la compétence, null s'il n'y en a pas.
     */
    public function gnJoueDepuis(Personnage $personnage, Competence $competence, ?DateTimeInterface $maintenant = null, ?ExperienceUsage $usage = null): ?string
    {
        $acquisition = ($usage ?? $personnage->getUsageARembourser($competence))?->getOperationDate();
        if (null === $acquisition) {
            return null;
        }

        $maintenant ??= new DateTimeImmutable();
        foreach ($personnage->getParticipants() as $participant) {
            $gn = $participant->getGn();
            $debut = $gn->getDateDebut();
            if (null !== $debut && $debut > $acquisition && $debut <= $maintenant) {
                return (string) $gn->getLabel();
            }
        }

        return null;
    }

    /**
     * Aucun déclencheur n'est lié à l'achat (achat ancien, ou compétence sans choix).
     */
    public function choixNonRetrouvables(Personnage $personnage, Competence $competence, ?ExperienceUsage $usage = null): bool
    {
        return [] === $this->declencheursDeLachat($personnage, $competence, $usage);
    }

    /**
     * Choix faits grâce à cet achat et que le personnage possède encore, indexés par id de déclencheur.
     *
     * @return array<int, string> libellé par id de déclencheur
     */
    public function choix(Personnage $personnage, Competence $competence, ?ExperienceUsage $usage = null): array
    {
        $achat = $this->declencheursDeLachat($personnage, $competence, $usage);
        $choix = [];
        foreach ($achat as $trigger) {
            $objet = $this->objetChoisi($personnage, $trigger);
            if (null === $objet || $this->viseAilleurs($personnage, $trigger, $achat)) {
                continue;
            }

            $choix[$trigger->getId()] = \sprintf('%s : %s', $objet[0], $trigger->getChoiceLabel() ?? '?');
        }

        return $choix;
    }

    /**
     * Retire du personnage les choix cochés. À appeler avant de retirer la compétence.
     *
     * @param array<int> $ids ids de déclencheurs, limités à ceux que choix() propose
     */
    public function retirerChoix(Personnage $personnage, Competence $competence, array $ids, ?ExperienceUsage $usage = null): void
    {
        $proposes = $this->choix($personnage, $competence, $usage);
        foreach ($this->declencheursDeLachat($personnage, $competence, $usage) as $trigger) {
            if (!\in_array($trigger->getId(), $ids, true) || !isset($proposes[$trigger->getId()])) {
                continue;
            }

            $objet = $this->objetChoisi($personnage, $trigger);
            if (null !== $objet) {
                $objet[1]();
            }
        }
    }

    /**
     * Déclencheurs d'achat déjà rattachés à un GN : le retrait ne les annule pas.
     *
     * @return list<string> libellés des GN
     */
    public function gnDesDeclencheursConserves(Personnage $personnage, Competence $competence, ?ExperienceUsage $usage = null): array
    {
        $labels = [];
        foreach ($this->declencheursDeLachat($personnage, $competence, $usage) as $trigger) {
            if (PersonnageTrigger::SOURCE_ACHAT === $trigger->getSource() && null !== $trigger->getGn()) {
                $labels[] = (string) $trigger->getGn()->getLabel();
            }
        }

        return array_values(array_unique($labels));
    }

    /**
     * @return list<PersonnageTrigger>
     */
    private function declencheursDeLachat(Personnage $personnage, Competence $competence, ?ExperienceUsage $usage = null): array
    {
        $usage ??= $personnage->getUsageARembourser($competence);
        if (null === $usage) {
            return [];
        }

        return array_values(array_filter($personnage->getAllPersonnageTriggers()->toArray(), static fn (PersonnageTrigger $trigger): bool => $trigger->getExperienceUsage() === $usage));
    }

    /**
     * Le même objet a-t-il aussi été choisi par un autre déclencheur ? Il reste alors acquis.
     *
     * @param list<PersonnageTrigger> $achat
     */
    private function viseAilleurs(Personnage $personnage, PersonnageTrigger $choisi, array $achat): bool
    {
        foreach ($personnage->getAllPersonnageTriggers() as $autre) {
            if (\in_array($autre, $achat, true) || $this->cle($autre) !== $this->cle($choisi)) {
                continue;
            }

            return true;
        }

        return false;
    }

    private function cle(PersonnageTrigger $trigger): ?string
    {
        if (null !== $trigger->getSort()) {
            return 'sort-' . (int) $trigger->getSort()->getId();
        }

        if (null !== $trigger->getPotion()) {
            return 'potion-' . (int) $trigger->getPotion()->getId();
        }

        $id = $trigger->getChoixId();

        return (
            null === $id
                ? null
                : match ($this->tag($trigger)) {
                    TriggerType::LANGUE_COURANTE, TriggerType::LANGUE_ANCIENNE => 'langue-' . $id,
                    TriggerType::DOMAINE_MAGIE, TriggerType::MAGIE_EXPERT => 'domaine-' . $id,
                    TriggerType::TECHNOLOGIE => 'technologie-' . $id,
                    TriggerType::PRETRISE_INITIE => 'religion-' . $id,
                    default => null,
                }
        );
    }

    private function tag(PersonnageTrigger $trigger): ?TriggerType
    {
        $tag = $trigger->getTag();

        return $tag instanceof TriggerType ? $tag : TriggerType::tryFrom((string) $tag);
    }

    /**
     * Type de l'objet choisi et action qui le retire, null si le personnage ne le possède plus.
     *
     * @return array{string, \Closure(): void}|null
     */
    private function objetChoisi(Personnage $personnage, PersonnageTrigger $trigger): ?array
    {
        $sort = $trigger->getSort();
        if (null !== $sort) {
            return (
                $personnage->getSorts()->contains($sort)
                    ? [
                        'Sort',
                        static function () use ($personnage, $sort): void {
                            $personnage->removeSort($sort);
                        },
                    ]
                    : null
            );
        }

        $potion = $trigger->getPotion();
        if (null !== $potion) {
            return (
                $personnage->getPotions()->contains($potion)
                    ? [
                        'Potion',
                        static function () use ($personnage, $potion): void {
                            $personnage->removePotion($potion);
                        },
                    ]
                    : null
            );
        }

        $id = $trigger->getChoixId();
        if (null === $id) {
            return null;
        }

        return match ($this->tag($trigger)) {
            TriggerType::LANGUE_COURANTE, TriggerType::LANGUE_ANCIENNE => $this->langue($personnage, $id),
            TriggerType::DOMAINE_MAGIE, TriggerType::MAGIE_EXPERT => $this->domaine($personnage, $id),
            TriggerType::TECHNOLOGIE => $this->technologie($personnage, $id),
            TriggerType::PRETRISE_INITIE => $this->religion($personnage, $id),
            default => null,
        };
    }

    /** @return array{string, \Closure(): void}|null */
    private function langue(Personnage $personnage, int $id): ?array
    {
        foreach ($personnage->getPersonnageLangues() as $personnageLangue) {
            // Une langue venue d'ailleurs (origine, groupe, ajout manuel) n'est pas due à l'achat.
            if ($personnageLangue->getLangue()?->getId() === $id && LangueSourceType::LITTERATURE->value === $personnageLangue->getSource()) {
                return [
                    'Langue',
                    function () use ($personnage, $personnageLangue): void {
                        $personnage->removePersonnageLangues($personnageLangue);
                        $this->entityManager->remove($personnageLangue);
                    },
                ];
            }
        }

        return null;
    }

    /** @return array{string, \Closure(): void}|null */
    private function domaine(Personnage $personnage, int $id): ?array
    {
        foreach ($personnage->getDomaines() as $domaine) {
            if ($domaine->getId() === $id) {
                return [
                    'Domaine de magie',
                    static function () use ($personnage, $domaine): void {
                        $personnage->removeDomaine($domaine);
                    },
                ];
            }
        }

        return null;
    }

    /** @return array{string, \Closure(): void}|null */
    private function technologie(Personnage $personnage, int $id): ?array
    {
        foreach ($personnage->getTechnologies() as $technologie) {
            if ($technologie->getId() === $id) {
                return [
                    'Technologie',
                    static function () use ($personnage, $technologie): void {
                        $personnage->removeTechnologie($technologie);
                    },
                ];
            }
        }

        return null;
    }

    /** @return array{string, \Closure(): void}|null */
    private function religion(Personnage $personnage, int $id): ?array
    {
        foreach ($personnage->getReligions() as $religion) {
            if ($religion->getId() === $id) {
                return [
                    'Description de religion',
                    static function () use ($personnage, $religion): void {
                        $personnage->removeReligion($religion);
                    },
                ];
            }
        }

        return null;
    }
}
