<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Gn;
use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\User;
use App\Enum\CompetenceFamilyType;
use App\Service\CarteAlchimisteService;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Cartes alchimiste et herboriste : code EAN-13 [GN sur 3][2][joueur sur 5][carte sur 3][contrôle],
 * une carte par participant ayant Alchimie ou Herboristerie, numérotée dans l'ordre des participants.
 */
#[Group('unit')]
final class CarteAlchimisteServiceTest extends TestCase
{
    public function testLeCodeSuitLeFormatAvecSonChiffreDeControle(): void
    {
        // Chiffre de contrôle calculé à la main : 0+1*3+2+2*3+0+0*3+3+4*3+5+0*3+0+7*3 = 52, (10 - 2) % 10 = 8.
        static::assertSame('0122003450078', (new CarteAlchimisteService())->generateEan(12, 345, 7));
        static::assertSame('9992999999995', (new CarteAlchimisteService())->generateEan(999, 99_999, 999));
    }

    public function testLeCodeEstAccepteParLeGenerateurDeCodeBarre(): void
    {
        $service = new CarteAlchimisteService();

        // Le générateur refuse un EAN-13 dont le chiffre de contrôle est faux.
        foreach ([[1, 1, 1], [42, 1234, 3], [7, 80_000, 12]] as [$gn, $joueur, $carte]) {
            static::assertStringStartsWith('<?xml', $service->generateBarcodeSvgLabel($service->generateEan($gn, $joueur, $carte)));
        }
    }

    public function testLesLibellesSuiventLesCompetencesDuPersonnage(): void
    {
        $service = new CarteAlchimisteService();

        static::assertSame(['Alchimiste', 'Herboriste'], $service->getCompetenceLabels($this->personnage([CompetenceFamilyType::ALCHEMY, CompetenceFamilyType::HERBALISM])));
        static::assertSame(['Herboriste'], $service->getCompetenceLabels($this->personnage([CompetenceFamilyType::HERBALISM])));
        static::assertFalse($service->hasCarteAlchimisteCompetence($this->personnage([CompetenceFamilyType::NOBILITY])));
    }

    public function testUneCarteParParticipantEligibleNumeroteeDansLOrdre(): void
    {
        $gn = $this->createStub(Gn::class);
        $gn->method('getId')->willReturn(5);
        $gn
            ->method('getParticipants')
            ->willReturn(new ArrayCollection([
                $this->participant($this->personnage([CompetenceFamilyType::ALCHEMY], userId: 10)),
                $this->participant($this->personnage([CompetenceFamilyType::NOBILITY], userId: 11)),
                $this->participant(null),
                $this->participant($this->personnage([CompetenceFamilyType::HERBALISM], userId: null)),
                $this->participant($this->personnage([CompetenceFamilyType::HERBALISM], userId: 12)),
            ]));

        $cartes = (new CarteAlchimisteService())->getCartesForGn($gn);

        static::assertCount(2, $cartes);
        static::assertSame('005200010001', substr($cartes[0]['ean'], offset: 0, length: 12));
        static::assertSame(['Alchimiste'], $cartes[0]['competences']);
        static::assertSame('005200012002', substr($cartes[1]['ean'], offset: 0, length: 12));
        static::assertSame(['Herboriste'], $cartes[1]['competences']);
    }

    /** @param list<CompetenceFamilyType> $familles */
    private function personnage(array $familles, ?int $userId = 1): Personnage
    {
        $personnage = $this->createStub(Personnage::class);
        $personnage->method('hasCompetence')->willReturnCallback(static fn (string|CompetenceFamilyType $type): bool => \in_array($type, $familles, strict: true));

        $user = null;
        if (null !== $userId) {
            $user = $this->createStub(User::class);
            $user->method('getId')->willReturn($userId);
        }
        $personnage->method('getUser')->willReturn($user);

        return $personnage;
    }

    private function participant(?Personnage $personnage): Participant
    {
        $participant = $this->createStub(Participant::class);
        $participant->method('getPersonnage')->willReturn($personnage);

        return $participant;
    }
}
