<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ExperienceGain;
use App\Entity\ExperienceUsage;
use App\Entity\LogAction;
use App\Entity\Personnage;
use App\Entity\User;
use App\Entity\XpReport;
use App\Enum\LogActionType;
use App\Repository\XpReportRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Report du bonus d'XP d'un personnage mort vers un autre personnage (règles XP-05 à XP-07).
 *
 * Les droits (qui a le droit de désigner un héritier, de forcer) sont décidés par l'appelant :
 * ce service contrôle les règles métier et refuse avec une XpReportException.
 */
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:kan-defect
final readonly class XpReportService
{
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        private EntityManagerInterface $entityManager,
        private XpReportCalculateur $calculateur,
        private XpReportRepository $repository,
        private PersonnageParticipation $participation,
        private RetraitXpService $retraitXpService,
        private DeletionLogContext $deletionLogContext,
    ) {
    }

    /**
     * @param bool $forcer vrai pour passer outre un bénéficiaire qui a déjà participé (motif obligatoire)
     *
     * @throws XpReportException
     */
    // @mago-expect lint:excessive-parameter-list
    public function reporter(
        Personnage $mort,
        Personnage $beneficiaire,
        string $mode,
        ?User $auteur,
        bool $forcer = false,
        ?string $motif = null,
    ): XpReport {
        $motif = null === $motif ? null : trim($motif);
        $this->controler($mort, $beneficiaire, $mode, $forcer, $motif);

        $montants = $this->calculateur->montants($mort);
        $xp = $montants[$mode];
        if ($xp <= 0) {
            throw new XpReportException(\sprintf('%s n\'a aucun XP à transmettre.', $mort->getIdentity()));
        }

        $gain = (new ExperienceGain())
            ->setExplanation($this->libelleGain($mort, $mode))
            ->setOperationDate(new DateTime())
            ->setXpGain($xp)
            ->setPersonnage($beneficiaire);
        $beneficiaire->addExperienceGain($gain);
        $beneficiaire->setXp($beneficiaire->getXp() + $xp);

        // Le mort transmet son bonus : son XP restant est vidé, tracé par un usage qui nomme le bénéficiaire.
        $xpVide = max(0, $mort->getXp());
        $debit = null;
        if ($xpVide > 0) {
            $debit = (new ExperienceUsage())
                ->setExplanation($this->libelleDebit($beneficiaire))
                ->setOperationDate(new DateTime())
                ->setXpUse($xpVide)
                ->setPersonnageDonataire($beneficiaire)
                ->setPersonnage($mort);
            $mort->addExperienceUsage($debit);
            $mort->setXp(0);
            $this->entityManager->persist($debit);
        }

        $report = (new XpReport())
            ->setPersonnageMort($mort)
            ->setPersonnageBeneficiaire($beneficiaire)
            ->setMode($mode)
            ->setXpBase($montants['base'])
            ->setXpReporte($xp)
            ->setExperienceGain($gain)
            ->setExperienceUsage($debit)
            ->setXpVide(null === $debit ? null : $xpVide)
            ->setForce($forcer)
            ->setMotif('' === $motif ? null : $motif)
            ->setAuteur($auteur);

        $this->entityManager->persist($gain);
        $this->entityManager->persist($report);
        $this->journaliser(LogActionType::XP_REPORT, $auteur, [
            'mort_id' => $mort->getId(),
            'beneficiaire_id' => $beneficiaire->getId(),
            'mode' => $mode,
            'xp_base' => $montants['base'],
            'xp_reporte' => $xp,
            'xp_vide' => $xpVide,
            'force' => $forcer,
            'motif' => $motif,
        ]);
        $this->entityManager->flush();

        return $report;
    }

    /**
     * Déclare un report déjà effectué à la main : aucun gain ni solde n'est touché, mais le mort compte comme ayant
     * transmis et le bénéficiaire comme ayant reçu (les unicités empêchent un second report). Montant libre.
     *
     * @throws XpReportException
     */
    // @mago-expect lint:excessive-parameter-list
    public function declarer(Personnage $mort, Personnage $beneficiaire, string $mode, int $xp, string $motif, ?User $auteur): XpReport
    {
        $motif = trim($motif);
        if (!\in_array($mode, [XpReportCalculateur::MODE_TIERS, XpReportCalculateur::MODE_MOITIE], strict: true)) {
            throw new XpReportException('Mode de report inconnu.');
        }
        if ($mort === $beneficiaire) {
            throw new XpReportException('Un personnage ne peut pas se transmettre son propre bonus.');
        }
        if ($mort->getVivant()) {
            throw new XpReportException(\sprintf('%s est vivant : son bonus ne peut être déclaré qu\'après sa mort.', $mort->getIdentity()));
        }
        if ($xp <= 0) {
            throw new XpReportException('Le montant déclaré doit être supérieur à 0.');
        }
        if ('' === $motif) {
            throw new XpReportException('Le motif de la déclaration est obligatoire.');
        }
        if (null !== $this->repository->findOneByMort($mort)) {
            throw new XpReportException(\sprintf('%s a déjà transmis son bonus d\'XP.', $mort->getIdentity()));
        }
        if (null !== $this->repository->findOneByBeneficiaire($beneficiaire)) {
            throw new XpReportException(\sprintf('%s a déjà reçu un bonus d\'XP.', $beneficiaire->getIdentity()));
        }

        $montants = $this->calculateur->montants($mort);
        $report = (new XpReport())
            ->setPersonnageMort($mort)
            ->setPersonnageBeneficiaire($beneficiaire)
            ->setMode($mode)
            ->setXpBase($montants['base'])
            ->setXpReporte($xp)
            ->setDeclare(true)
            ->setMotif($motif)
            ->setAuteur($auteur);

        $this->entityManager->persist($report);
        $this->journaliser(LogActionType::XP_REPORT, $auteur, [
            'mort_id' => $mort->getId(),
            'beneficiaire_id' => $beneficiaire->getId(),
            'mode' => $mode,
            'xp_base' => $montants['base'],
            'xp_reporte' => $xp,
            'declare' => true,
            'motif' => $motif,
        ]);
        $this->entityManager->flush();

        return $report;
    }

    /**
     * Libellé du gain, avec le numéro du défunt et la qualité du bénéficiaire (héritier ou non, le bonus diffère). Le nom
     * est raccourci au besoin : la colonne est limitée à 100 octets et la fin du libellé doit rester entière.
     */
    private function libelleGain(Personnage $mort, string $mode): string
    {
        $qualite = XpReportCalculateur::MODE_MOITIE === $mode ? 'héritier, moitié' : 'tiers';
        $numeros = \sprintf(' (perso %d, %s)', $mort->getId(), $qualite);
        $place = 100 - \strlen(XpReportCalculateur::PREFIXE_REPORT) - \strlen($numeros);

        return XpReportCalculateur::PREFIXE_REPORT . mb_strcut($mort->getIdentity(withId: false), start: 0, length: $place) . $numeros;
    }

    /** Libellé de l'usage qui vide l'XP du mort, raccourci comme celui du gain pour tenir en 100 octets. */
    private function libelleDebit(Personnage $beneficiaire): string
    {
        $prefixe = 'Report d\'XP vers ';
        $numero = null === $beneficiaire->getId() ? '' : \sprintf(' (perso %d)', $beneficiaire->getId());
        $place = 100 - \strlen($prefixe) - \strlen($numero);

        return $prefixe . mb_strcut($beneficiaire->getIdentity(withId: false), start: 0, length: $place) . $numero;
    }

    /**
     * Annule un report : le gain est retiré (suppression logique), le solde corrigé, l'XP vidé rendu au mort,
     * la ligne xp_report supprimée.
     * Le mort peut alors transmettre à nouveau et le bénéficiaire en recevoir un autre.
     *
     * @throws XpReportException
     */
    public function annuler(XpReport $report, ?User $auteur, string $motif): void
    {
        $motif = trim($motif);
        if ('' === $motif) {
            throw new XpReportException('Le motif de l\'annulation est obligatoire.');
        }

        $xpRestaure = $report->getXpVide() ?? 0;
        // Avant le retrait du gain, qui peut retrouver ce report et le restaurer lui-même (sans effet la seconde fois).
        $this->retraitXpService->restaurerDonateur($report, 'Annulation du report d\'XP : ' . $motif);

        $gain = $report->getExperienceGain();
        if (null !== $gain && !$gain->isDeleted()) {
            // Détaché d'abord : le retrait d'un gain supprime sinon lui-même le report, qui l'est ici avec son propre log.
            $report->setExperienceGain(null);
            $this->retraitXpService->retirer($gain, RetraitXpService::MODE_SOFT, 'Annulation du report d\'XP : ' . $motif);
        }

        // L'entrée de log est écrite par DeletionLogListener à la suppression, enrichie ici.
        $this->deletionLogContext->annotate($report, LogActionType::XP_REPORT_ANNULE, [
            'mort_id' => $report->getPersonnageMort()->getId(),
            'beneficiaire_id' => $report->getPersonnageBeneficiaire()->getId(),
            'xp_retire' => $report->isDeclare() ? 0 : $report->getXpReporte(),
            'xp_restaure' => $xpRestaure,
            'declare' => $report->isDeclare(),
            'motif' => $motif,
        ]);
        $this->entityManager->remove($report);
        $this->entityManager->flush();
    }

    /** @throws XpReportException */
    // @mago-expect lint:no-boolean-flag-parameter
    private function controler(Personnage $mort, Personnage $beneficiaire, string $mode, bool $forcer, ?string $motif): void
    {
        if (!\in_array($mode, [XpReportCalculateur::MODE_TIERS, XpReportCalculateur::MODE_MOITIE], strict: true)) {
            throw new XpReportException('Mode de report inconnu.');
        }
        if ($mort === $beneficiaire) {
            throw new XpReportException('Un personnage ne peut pas se transmettre son propre bonus.');
        }
        if ($mort->getVivant()) {
            throw new XpReportException(\sprintf('%s est vivant : son bonus ne peut être transmis qu\'après sa mort.', $mort->getIdentity()));
        }
        if (null !== $this->repository->findOneByMort($mort)) {
            throw new XpReportException(\sprintf('%s a déjà transmis son bonus d\'XP.', $mort->getIdentity()));
        }
        if (null !== $this->repository->findOneByBeneficiaire($beneficiaire)) {
            throw new XpReportException(\sprintf('%s a déjà reçu un bonus d\'XP.', $beneficiaire->getIdentity()));
        }
        if (!$beneficiaire->getVivant()) {
            throw new XpReportException(\sprintf('%s est mort : il ne peut pas recevoir de bonus.', $beneficiaire->getIdentity()));
        }

        // Le tiers reste dans le compte du joueur ; seul l'héritage (moitié) peut passer à un autre compte.
        if (XpReportCalculateur::MODE_TIERS === $mode) {
            $joueur = $mort->getUser();
            if (null === $joueur || $joueur !== $beneficiaire->getUser()) {
                throw new XpReportException('Le bonus du tiers ne peut aller qu\'à un personnage du même joueur.');
            }
        }

        if ($this->participation->aDejaParticipe($beneficiaire)) {
            if (!$forcer) {
                throw new XpReportException(\sprintf('%s a déjà participé à un GN : le bonus ne peut plus lui être ajouté sans forcer.', $beneficiaire->getIdentity()));
            }
            if (null === $motif || '' === $motif) {
                throw new XpReportException('Un motif est obligatoire pour forcer le report.');
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function journaliser(LogActionType $type, ?User $auteur, array $data): void
    {
        $log = new LogAction();
        $log->setDate(new DateTime());
        $log->setUser($auteur);
        $log->setType($type);
        $log->setData(['data' => $data]);
        $this->entityManager->persist($log);
    }
}
