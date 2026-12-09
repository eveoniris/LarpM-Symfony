<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Gn;
use App\Entity\GnTimelineStep;
use App\Enum\GnTimelineType;
use App\Repository\GnTimelineStepRepository;
use App\Service\RetourJeuFenetreService;
use DateTime;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
final class RetourJeuFenetreServiceTest extends TestCase
{
    /** @param list<GnTimelineStep> $etapes */
    private function service(array $etapes = []): RetourJeuFenetreService
    {
        $repository = $this->createStub(GnTimelineStepRepository::class);
        $repository->method('findByGn')->willReturn($etapes);

        return new RetourJeuFenetreService($repository);
    }

    private function gn(?string $fin): Gn
    {
        return (new Gn())->setDateFin(null === $fin ? null : new DateTime($fin));
    }

    public function testSansEtapeLaLimiteEstLe31DecembreDeLAnneeDuGn(): void
    {
        $service = $this->service();
        $gn = $this->gn('2026-08-16 14:00');

        static::assertSame('2026-12-31 23:59:59', $service->cloture($gn)?->format('Y-m-d H:i:s'));
        static::assertFalse($service->estOuverte($gn, new DateTimeImmutable('2026-08-16 13:59')));
        static::assertTrue($service->estOuverte($gn, new DateTimeImmutable('2026-08-16 14:00')));
        static::assertTrue($service->estOuverte($gn, new DateTimeImmutable('2026-12-31 23:59:59')));
        static::assertFalse($service->estOuverte($gn, new DateTimeImmutable('2027-01-01 00:00')));
    }

    public function testUneEtapeDeClotureRemplaceLeDefaut(): void
    {
        $etape = (new GnTimelineStep())
            ->setType(GnTimelineType::CLOTURE_RETOUR)
            ->setDatePrevue(new DateTimeImmutable('2026-09-30 20:00'));
        $service = $this->service([$etape]);
        $gn = $this->gn('2026-08-16 14:00');

        static::assertTrue($service->estOuverte($gn, new DateTimeImmutable('2026-09-30 19:59')));
        static::assertFalse($service->estOuverte($gn, new DateTimeImmutable('2026-09-30 20:01')));
    }

    public function testUneEtapeDUnAutreTypeNeChangeRien(): void
    {
        $etape = (new GnTimelineStep())
            ->setType(GnTimelineType::INFO)
            ->setDatePrevue(new DateTimeImmutable('2026-09-30 20:00'));

        static::assertSame('2026-12-31', $this->service([$etape])->cloture($this->gn('2026-08-16 14:00'))?->format('Y-m-d'));
    }

    public function testSansDateDeFinRienNEstOuvert(): void
    {
        $service = $this->service();
        $gn = $this->gn(null);

        static::assertFalse($service->estOuverte($gn));
        static::assertStringContainsString('date de fin', $service->message($gn));
    }

    public function testLesMessagesDistinguentAvantEtApres(): void
    {
        $service = $this->service();
        $gn = $this->gn('2026-08-16 14:00');

        static::assertStringContainsString('ouvrira', $service->message($gn, new DateTimeImmutable('2026-08-01')));
        static::assertStringContainsString('terminée', $service->message($gn, new DateTimeImmutable('2027-02-01')));
    }
}
