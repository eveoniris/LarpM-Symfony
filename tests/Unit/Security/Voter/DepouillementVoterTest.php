<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Entity\Conception;
use App\Entity\Depouillement;
use App\Entity\Gn;
use App\Entity\GroupeGn;
use App\Entity\Participant;
use App\Entity\User;
use App\Enum\DepouillementType;
use App\Enum\Role;
use App\Security\Voter\DepouillementVoter;
use App\Service\RetourJeuFenetreService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[Group('unit')]
// @mago-expect lint:too-many-methods
final class DepouillementVoterTest extends TestCase
{
    private const int JOUEUR = 1;
    private const int AUTRE = 2;
    private const int TITULAIRE = 3;

    /** @return array<string, array{Role, string, int}> */
    public static function staffProvider(): array
    {
        $cas = [];
        foreach ([Role::SCENARISTE, Role::WARGAME, Role::ADMIN] as $role) {
            foreach ([DepouillementVoter::VOIR, DepouillementVoter::SAISIR, DepouillementVoter::CONTENU, DepouillementVoter::VALIDER] as $attribut) {
                $cas[$role->name . ' ' . $attribut] = [$role, $attribut, VoterInterface::ACCESS_GRANTED];
            }
        }

        return $cas;
    }

    #[DataProvider('staffProvider')]
    public function testLeStaffAToutSurUnDossierReel(Role $role, string $attribut, int $attendu): void
    {
        $dossier = $this->dossierJoueur(proprietaire: self::JOUEUR);

        static::assertSame($attendu, $this->vote([$role], self::AUTRE, $dossier, $attribut));
    }

    /** @return array<string, array{list<Role>, int}> */
    public static function ordresProvider(): array
    {
        return [
            'wargame' => [[Role::WARGAME], VoterInterface::ACCESS_GRANTED],
            'admin' => [[Role::ADMIN], VoterInterface::ACCESS_GRANTED],
            'scénariste' => [[Role::SCENARISTE], VoterInterface::ACCESS_DENIED],
            'joueur' => [[], VoterInterface::ACCESS_DENIED],
        ];
    }

    /** @param list<Role> $roles */
    #[DataProvider('ordresProvider')]
    public function testLesOrdresDeConqueteSontValidesParLeWargameOuLAdmin(array $roles, int $attendu): void
    {
        $dossier = $this->dossierJoueur(proprietaire: self::JOUEUR);

        static::assertSame($attendu, $this->vote($roles, self::JOUEUR, $dossier, DepouillementVoter::VALIDER_ORDRES));
    }

    public function testUneSimulationEstOuverteATousSaufLaValidation(): void
    {
        $simulation = $this->dossierJoueur(proprietaire: self::JOUEUR)->setSimulation(true);

        foreach ([DepouillementVoter::VOIR, DepouillementVoter::SAISIR, DepouillementVoter::CONTENU] as $attribut) {
            static::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([], self::AUTRE, $simulation, $attribut), $attribut);
        }

        static::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([], self::AUTRE, $simulation, DepouillementVoter::VALIDER));
    }

    public function testLeJoueurProprietaireVoitEtSaisitSonDossierSansToucherAuContenu(): void
    {
        $dossier = $this->dossierJoueur(proprietaire: self::JOUEUR);

        static::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([], self::JOUEUR, $dossier, DepouillementVoter::VOIR));
        static::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([], self::JOUEUR, $dossier, DepouillementVoter::SAISIR));
        static::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([], self::JOUEUR, $dossier, DepouillementVoter::CONTENU));
        static::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([], self::JOUEUR, $dossier, DepouillementVoter::VALIDER));
    }

    public function testUnAutreJoueurNAccedePasAuDossier(): void
    {
        $dossier = $this->dossierJoueur(proprietaire: self::JOUEUR);

        static::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([], self::AUTRE, $dossier, DepouillementVoter::VOIR));
        static::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([], self::AUTRE, $dossier, DepouillementVoter::SAISIR));
    }

    public function testHorsPeriodeLeJoueurConsulteSansSaisirNiLeStaff(): void
    {
        $dossier = $this->dossierJoueur(proprietaire: self::JOUEUR);

        static::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([], self::JOUEUR, $dossier, DepouillementVoter::VOIR, periodeOuverte: false));
        static::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([], self::JOUEUR, $dossier, DepouillementVoter::SAISIR, periodeOuverte: false));
        static::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([Role::SCENARISTE], self::AUTRE, $dossier, DepouillementVoter::SAISIR, periodeOuverte: false));
    }

    public function testLeJoueurPerdLaSaisieQuandUnTiersAPrisLeRelais(): void
    {
        $dossier = $this->dossierJoueur(proprietaire: self::JOUEUR)->setDepouilleur($this->user(self::AUTRE));

        static::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([], self::JOUEUR, $dossier, DepouillementVoter::VOIR));
        static::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([], self::JOUEUR, $dossier, DepouillementVoter::SAISIR));
    }

    public function testLeJoueurGardeLaSaisieQuandIlEstLuiMemeLeDepouilleur(): void
    {
        $dossier = $this->dossierJoueur(proprietaire: self::JOUEUR)->setDepouilleur($this->user(self::JOUEUR));

        static::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([], self::JOUEUR, $dossier, DepouillementVoter::SAISIR));
    }

    public function testUnRetourDeGroupeResteAuxTitulairesEntreEux(): void
    {
        // Un titulaire a commencé la saisie : un autre titulaire du groupe garde la main.
        $dossier = $this->dossierGroupe()->setDepouilleur($this->user(self::TITULAIRE));

        static::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([], self::JOUEUR, $dossier, DepouillementVoter::SAISIR));
        static::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([], self::AUTRE, $dossier, DepouillementVoter::VOIR));
    }

    public function testUnRetourDeGroupeRepriseParLeStaffPasseEnLecturePourLesTitulaires(): void
    {
        $dossier = $this->dossierGroupe()->setDepouilleur($this->user(self::AUTRE));

        static::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([], self::JOUEUR, $dossier, DepouillementVoter::VOIR));
        static::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([], self::JOUEUR, $dossier, DepouillementVoter::SAISIR));
    }

    public function testUnVisiteurAnonymeNAccedePasAUnDossierReel(): void
    {
        $voter = new DepouillementVoter($this->security([]), $this->fenetre(true));
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn(null);

        $dossier = $this->dossierJoueur(proprietaire: self::JOUEUR);
        static::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $dossier, [DepouillementVoter::VOIR]));
    }

    public function testValiderPorteAussiSurUneConceptionEtUnGn(): void
    {
        foreach ([$this->createStub(Conception::class), $this->createStub(Gn::class)] as $sujet) {
            static::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([Role::SCENARISTE], self::AUTRE, $sujet, DepouillementVoter::VALIDER));
            static::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([], self::JOUEUR, $sujet, DepouillementVoter::VALIDER));
            static::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote([Role::ADMIN], self::AUTRE, $sujet, DepouillementVoter::VOIR));
        }
    }

    public function testAbstentionHorsDeSesAttributs(): void
    {
        $dossier = $this->dossierJoueur(proprietaire: self::JOUEUR);

        static::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote([Role::ADMIN], self::AUTRE, $dossier, 'AUTRE_DROIT'));
        static::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote([Role::ADMIN], self::AUTRE, new \stdClass(), DepouillementVoter::VOIR));
    }

    /** @param list<Role> $roles */
    private function vote(array $roles, int $utilisateur, mixed $sujet, string $attribut, bool $periodeOuverte = true): int
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($this->user($utilisateur));

        return (new DepouillementVoter($this->security($roles), $this->fenetre($periodeOuverte)))->vote($token, $sujet, [$attribut]);
    }

    private function fenetre(bool $ouverte): RetourJeuFenetreService
    {
        $fenetre = $this->createStub(RetourJeuFenetreService::class);
        $fenetre->method('estOuverte')->willReturn($ouverte);

        return $fenetre;
    }

    /** @param list<Role> $roles */
    private function security(array $roles): Security
    {
        $valeurs = array_map(static fn (Role $role): string => $role->value, $roles);
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn (mixed $attribut): bool => \in_array($attribut, $valeurs, strict: true));

        return $security;
    }

    private function user(int $id): User
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn($id);

        return $user;
    }

    private function dossierJoueur(int $proprietaire): Depouillement
    {
        $participant = $this->createStub(Participant::class);
        $participant->method('getUser')->willReturn($this->user($proprietaire));

        return (new Depouillement())
            ->setGn(new Gn())
            ->setType(DepouillementType::JOUEUR)
            ->setParticipant($participant);
    }

    /** Retour de groupe dont JOUEUR et TITULAIRE sont titulaires, AUTRE non. */
    private function dossierGroupe(): Depouillement
    {
        $groupeGn = $this->createStub(GroupeGn::class);
        $groupeGn
            ->method('peutSaisirRetour')
            ->willReturnCallback(static fn (User $user): bool => \in_array($user->getId(), [self::JOUEUR, self::TITULAIRE], strict: true));

        return (new Depouillement())
            ->setGn(new Gn())
            ->setType(DepouillementType::GROUPE)
            ->setGroupeGn($groupeGn);
    }
}
