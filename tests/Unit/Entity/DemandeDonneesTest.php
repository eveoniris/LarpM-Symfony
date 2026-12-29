<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\DemandeDonnees;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;

// @mago-expect lint:too-many-methods
final class DemandeDonneesTest extends TestCase
{
    private function demande(DemandeDonneesType $type = DemandeDonneesType::EFFACEMENT_TOTAL): DemandeDonnees
    {
        return new DemandeDonnees($type, str_repeat('a', 64), null, new DateTimeImmutable('2026-12-15 10:00:00'));
    }

    public function testEcheanceUnMoisApresLaDemande(): void
    {
        $demande = $this->demande();

        self::assertSame('2027-01-15 10:00:00', $demande->getEcheanceLe()->format('Y-m-d H:i:s'));
        self::assertSame(DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION, $demande->getStatut());
        self::assertSame('DD-000000', $demande->getReference());
    }

    public function testRetractationDe24hAvantExecutionDUnEffacement(): void
    {
        $demande = $this->demande()->confirmer(new DateTimeImmutable('2026-12-15 12:00:00'));

        self::assertFalse($demande->peutEtreExecutee(new DateTimeImmutable('2026-12-16 11:59:59')));
        self::assertTrue($demande->peutEtreExecutee(new DateTimeImmutable('2026-12-16 12:00:00')));
    }

    public function testUnExportSeulNAPasDeRetractation(): void
    {
        $demande = $this->demande(DemandeDonneesType::EXPORT)->confirmer(new DateTimeImmutable('2026-12-15 12:00:00'));

        self::assertTrue($demande->peutEtreExecutee(new DateTimeImmutable('2026-12-15 12:00:00')));
    }

    public function testNonConfirmeeNePeutPasEtreExecutee(): void
    {
        self::assertFalse($this->demande()->peutEtreExecutee(new DateTimeImmutable('2027-01-01')));
    }

    public function testSuspensionProgrammeLaRelanceASeptJours(): void
    {
        $demande = $this->demande()->confirmer(new DateTimeImmutable('2026-12-15 12:00:00'));
        $demande->suspendre(new DateTimeImmutable('2026-12-16 09:00:00'));

        self::assertSame(DemandeDonneesStatut::SUSPENDUE, $demande->getStatut());
        self::assertSame('2026-12-23 09:00:00', $demande->getRelanceLe()?->format('Y-m-d H:i:s'));
        self::assertFalse($demande->estARelancer(new DateTimeImmutable('2026-12-22 23:59:59')));
        self::assertTrue($demande->estARelancer(new DateTimeImmutable('2026-12-23 09:00:00')));
    }

    public function testExecutionEffaceLaRelance(): void
    {
        $demande = $this->demande()->confirmer(new DateTimeImmutable('2026-12-15 12:00:00'));
        $demande->suspendre(new DateTimeImmutable('2026-12-16 09:00:00'));
        $demande->marquerExecutee(true, null, new DateTimeImmutable('2026-12-30 09:00:00'));

        self::assertSame(DemandeDonneesStatut::EXECUTEE_PARTIELLEMENT, $demande->getStatut());
        self::assertNull($demande->getRelanceLe());
        self::assertFalse($demande->estARelancer(new DateTimeImmutable('2027-01-01')));
    }

    public function testRefusEnregistreLeMotif(): void
    {
        $demande = $this->demande()->refuser('Identité non vérifiée');

        self::assertSame(DemandeDonneesStatut::REFUSEE, $demande->getStatut());
        self::assertSame('Identité non vérifiée', $demande->getMotifRefus());
    }

    public function testUneDemandeTermineeNeChangePlusDeStatut(): void
    {
        $demande = $this->demande()->annuler();

        $this->expectException(LogicException::class);
        $demande->refuser('trop tard');
    }

    public function testTransitionInterditeDepuisAttenteDeConfirmation(): void
    {
        $this->expectException(LogicException::class);
        $this->demande()->suspendre();
    }

    public function testEnumsPortentLesBonsLibellesEtRegles(): void
    {
        self::assertTrue(DemandeDonneesType::EFFACEMENT_PARTIEL->efface());
        self::assertFalse(DemandeDonneesType::EXPORT->efface());
        self::assertTrue(DemandeDonneesStatut::ANNULEE->estTerminee());
        self::assertFalse(DemandeDonneesStatut::SUSPENDUE->estTerminee());
    }

    public function testSansReponseSeulementApresLeDelaiDuDernierEnvoi(): void
    {
        $demande = new DemandeDonnees(DemandeDonneesType::EFFACEMENT_TOTAL, str_repeat('a', 64), new User(), new DateTimeImmutable('2026-12-15 10:00:00'));

        // Aucun envoi enregistré : rien à lancer, même longtemps après la demande.
        static::assertFalse($demande->peutEtreValideeSansReponse(new DateTimeImmutable('2026-12-30 10:00:00')));

        $demande->noterEnvoiConfirmation(new DateTimeImmutable('2026-12-20 10:00:00'));

        static::assertFalse($demande->peutEtreValideeSansReponse(new DateTimeImmutable('2026-12-21 10:00:00')));
        static::assertFalse($demande->peutEtreValideeSansReponse(new DateTimeImmutable('2026-12-22 10:00:00')));
        static::assertTrue($demande->peutEtreValideeSansReponse(new DateTimeImmutable('2026-12-22 10:00:01')));
    }

    public function testSansReponseRefuseeSansCompteOuHorsEffacement(): void
    {
        $now = new DateTimeImmutable('2026-12-30 10:00:00');

        static::assertFalse($this->demande()->peutEtreValideeSansReponse($now));
        foreach ([DemandeDonneesType::EXPORT, DemandeDonneesType::DESACTIVATION, DemandeDonneesType::INACTIVITE] as $type) {
            $demande = new DemandeDonnees($type, str_repeat('a', 64), new User(), new DateTimeImmutable('2026-12-15 10:00:00'));
            $demande->noterEnvoiConfirmation(new DateTimeImmutable('2026-12-15 10:00:00'));
            static::assertFalse($demande->peutEtreValideeSansReponse($now));
        }

        $this->expectException(LogicException::class);
        $this->demande()->validerSansReponse($now);
    }
}
