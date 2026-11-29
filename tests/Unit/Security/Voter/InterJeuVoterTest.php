<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Entity\InterJeu;
use App\Entity\User;
use App\Enum\Role;
use App\Security\Voter\InterJeuVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[Group('unit')]
final class InterJeuVoterTest extends TestCase
{
    private const int ORGA = 1;
    private const int AUTRE = 2;

    /** @return array<string, array{list<Role>, int, string, int}> */
    public static function droitsProvider(): array
    {
        $oui = VoterInterface::ACCESS_GRANTED;
        $non = VoterInterface::ACCESS_DENIED;

        return [
            'inter-jeu gère' => [[Role::INTER_JEU], self::AUTRE, InterJeuVoter::MANAGE, $oui],
            'inter-jeu voit' => [[Role::INTER_JEU], self::AUTRE, InterJeuVoter::VIEW, $oui],
            'inter-jeu ne propose pas' => [[Role::INTER_JEU], self::AUTRE, InterJeuVoter::PROPOSE, $non],
            'admin gère' => [[Role::ADMIN], self::AUTRE, InterJeuVoter::MANAGE, $oui],
            'admin orga ne propose pas' => [[Role::ADMIN], self::ORGA, InterJeuVoter::PROPOSE, $non],
            'orga validé voit' => [[], self::ORGA, InterJeuVoter::VIEW, $oui],
            'orga validé propose' => [[], self::ORGA, InterJeuVoter::PROPOSE, $oui],
            'orga validé ne gère pas' => [[], self::ORGA, InterJeuVoter::MANAGE, $non],
            'autre joueur ne voit pas' => [[], self::AUTRE, InterJeuVoter::VIEW, $non],
            'autre joueur ne propose pas' => [[], self::AUTRE, InterJeuVoter::PROPOSE, $non],
            'scénariste ne gère pas' => [[Role::SCENARISTE], self::AUTRE, InterJeuVoter::MANAGE, $non],
        ];
    }

    /** @param list<Role> $roles */
    #[DataProvider('droitsProvider')]
    public function testDroits(array $roles, int $utilisateur, string $attribut, int $attendu): void
    {
        static::assertSame($attendu, $this->voter($roles)->vote($this->token($this->user($utilisateur)), $this->interJeu(), [$attribut]));
    }

    public function testUnVisiteurAnonymeNAAucunDroit(): void
    {
        foreach ([InterJeuVoter::VIEW, InterJeuVoter::PROPOSE, InterJeuVoter::MANAGE] as $attribut) {
            static::assertSame(VoterInterface::ACCESS_DENIED, $this->voter([Role::ADMIN])->vote($this->token(null), $this->interJeu(), [$attribut]));
        }
    }

    public function testAbstentionHorsDeSonSujet(): void
    {
        $token = $this->token($this->user(self::ORGA));

        static::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter([Role::ADMIN])->vote($token, new \stdClass(), [InterJeuVoter::VIEW]));
        static::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter([Role::ADMIN])->vote($token, $this->interJeu(), ['AUTRE_DROIT']));
    }

    private function interJeu(): InterJeu
    {
        $interJeu = new InterJeu();
        $interJeu->addOrga($this->user(self::ORGA));

        return $interJeu;
    }

    /** @param list<Role> $roles */
    private function voter(array $roles): InterJeuVoter
    {
        $valeurs = array_map(static fn (Role $role): string => $role->value, $roles);
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn (mixed $attribut): bool => \in_array($attribut, $valeurs, strict: true));

        return new InterJeuVoter($security);
    }

    private function token(?User $user): TokenInterface
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $token;
    }

    private function user(int $id): User
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn($id);

        return $user;
    }
}
