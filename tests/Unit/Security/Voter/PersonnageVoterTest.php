<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Entity\Personnage;
use App\Entity\User;
use App\Security\Voter\PersonnageVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[Group('unit')]
class PersonnageVoterTest extends TestCase
{
    private function makeToken(?User $user): TokenInterface
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $token;
    }

    private function makeUser(bool $complet): User
    {
        $user = $this->createStub(User::class);
        $user->method('isEtatCivilComplet')->willReturn($complet);

        return $user;
    }

    /** @return array<string, array{bool}> */
    public static function dataProvider(): array
    {
        return [
            'complet' => [true],
            'incomplet' => [false],
        ];
    }

    #[DataProvider('dataProvider')]
    public function testPersonnageCreate(bool $complet): void
    {
        $voter = new PersonnageVoter();
        $user = $this->makeUser($complet);
        $token = $this->makeToken($user);

        $expected = $complet ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;
        $this->assertSame($expected, $voter->vote($token, null, [PersonnageVoter::PERSONNAGE_CREATE]));
    }

    public function testPersonnageCreateWithAnonymous(): void
    {
        $voter = new PersonnageVoter();
        $token = $this->makeToken(null);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, null, [PersonnageVoter::PERSONNAGE_CREATE]));
    }

    public function testSupportsOnlyCreate(): void
    {
        $voter = new PersonnageVoter();
        $user = $this->makeUser(true);
        $token = $this->makeToken($user);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, null, ['OTHER_ATTRIBUTE']));
    }

    private function makeUserAvecId(?int $id): User
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn($id);

        return $user;
    }

    private function makePersonnage(?User $joueur): Personnage
    {
        $personnage = $this->createStub(Personnage::class);
        $personnage->method('getUser')->willReturn($joueur);

        return $personnage;
    }

    public function testLeJoueurDuPersonnageEstReconnu(): void
    {
        $voter = new PersonnageVoter();
        $personnage = $this->makePersonnage($this->makeUserAvecId(7));

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->makeToken($this->makeUserAvecId(7)), $personnage, [PersonnageVoter::JOUEUR]));
    }

    public function testUnAutreUtilisateurNEstPasLeJoueur(): void
    {
        $voter = new PersonnageVoter();
        $personnage = $this->makePersonnage($this->makeUserAvecId(7));

        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->makeToken($this->makeUserAvecId(8)), $personnage, [PersonnageVoter::JOUEUR]));
    }

    public function testUnPersonnageSansJoueurNAppartientAPersonne(): void
    {
        $voter = new PersonnageVoter();

        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->makeToken($this->makeUserAvecId(7)), $this->makePersonnage(null), [PersonnageVoter::JOUEUR]));
    }

    public function testUnUtilisateurSansIdentifiantNEstJamaisLeJoueur(): void
    {
        $voter = new PersonnageVoter();
        $personnage = $this->makePersonnage($this->makeUserAvecId(null));

        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->makeToken($this->makeUserAvecId(null)), $personnage, [PersonnageVoter::JOUEUR]));
    }

    public function testUnAnonymeNEstPasLeJoueur(): void
    {
        $voter = new PersonnageVoter();

        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->makeToken(null), $this->makePersonnage($this->makeUserAvecId(7)), [PersonnageVoter::JOUEUR]));
    }

    public function testJoueurSansPersonnageEstIgnore(): void
    {
        $voter = new PersonnageVoter();

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($this->makeToken($this->makeUserAvecId(7)), null, [PersonnageVoter::JOUEUR]));
    }
}
