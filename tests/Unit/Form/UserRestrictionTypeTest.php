<?php

declare(strict_types=1);

namespace App\Tests\Unit\Form;

use App\Entity\Restriction;
use App\Form\UserRestrictionType;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class UserRestrictionTypeTest extends TestCase
{
    public function testAucunChoixEstRefuse(): void
    {
        static::assertSame(1, $this->violations([]));
        static::assertSame(1, $this->violations(null));
    }

    public function testAucuneSeuleEstAcceptee(): void
    {
        static::assertSame(0, $this->violations([$this->restriction(Restriction::CODE_AUCUNE)]));
    }

    public function testAucuneAvecUneRestrictionEstRefusee(): void
    {
        static::assertSame(1, $this->violations([$this->restriction(Restriction::CODE_AUCUNE), $this->restriction(null)]));
    }

    public function testPlusieursRestrictionsDontAutreSontAcceptees(): void
    {
        static::assertSame(0, $this->violations([$this->restriction(null), $this->restriction(Restriction::CODE_AUTRE)]));
    }

    /** @param list<Restriction>|null $choix */
    private function violations(?array $choix): int
    {
        $nb = 0;
        $context = $this->createStub(ExecutionContextInterface::class);
        $context
            ->method('addViolation')
            ->willReturnCallback(static function () use (&$nb): void {
                ++$nb;
            });

        UserRestrictionType::validerChoix(null === $choix ? null : new ArrayCollection($choix), $context);

        return $nb;
    }

    private function restriction(?string $code): Restriction
    {
        return (new Restriction())
            ->setLabel($code ?? 'Lactose')
            ->setCode($code);
    }
}
