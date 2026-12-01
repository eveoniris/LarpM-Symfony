<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Enum\LogActionType;
use App\Service\DeletionLabelResolver;
use App\Service\DeletionLogContext;
use App\Service\DeletionSnapshotBuilder;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Stringable;

/**
 * Contenu d'une entrée de journal de suppression : libellé, instantané sérialisable, annotation de l'appelant.
 */
#[Group('unit')]
final class DeletionSnapshotTest extends TestCase
{
    public function testLInstantaneEstSerialisableEnJson(): void
    {
        $propre = $this->builder()->sanitize([
            'nom' => 'Fief du Gué',
            'niveau' => 3,
            'actif' => true,
            'vide' => null,
            'date' => new DateTimeImmutable('2026-12-01 10:00:00+01:00'),
            'type' => LogActionType::OTHER,
            'objet' => new class implements Stringable {
                public function __toString(): string
                {
                    return 'Baronnie';
                }
            },
            'opaque' => new stdClass(),
            'liste' => ['date' => new DateTimeImmutable('2026-01-02 00:00:00+00:00')],
        ]);

        static::assertSame(
            [
                'nom' => 'Fief du Gué',
                'niveau' => 3,
                'actif' => true,
                'vide' => null,
                'date' => '2026-12-01T10:00:00+01:00',
                'type' => LogActionType::OTHER->value,
                'objet' => 'Baronnie',
                'opaque' => null,
                'liste' => ['date' => '2026-01-02T00:00:00+00:00'],
            ],
            $propre,
        );
        static::assertJson((string) json_encode($propre));
    }

    /** Une entité qui décrit elle-même ses données (toLog) n'a pas besoin des métadonnées Doctrine. */
    public function testToLogRemplaceLInstantaneGenerique(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(static::never())->method('getClassMetadata');

        $entite = new class {
            /** @return array<string, mixed> */
            public function toLog(): array
            {
                return ['explication' => 'Haut fait', 'date' => new DateTimeImmutable('2026-12-01 00:00:00+00:00')];
            }
        };

        static::assertSame(['explication' => 'Haut fait', 'date' => '2026-12-01T00:00:00+00:00'], $this->builder()->snapshot($em, $entite));
    }

    /** toLog() en échec (chargement paresseux impossible) : repli sur les métadonnées Doctrine. */
    public function testToLogEnEchecRetombeSurLInstantaneGenerique(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(static::once())->method('getClassMetadata')->willThrowException(new RuntimeException('repli générique'));

        $entite = new class {
            /** @return array<string, mixed> */
            public function toLog(): array
            {
                throw new LogicException('personnage absent');
            }
        };

        $this->expectExceptionMessage('repli générique');
        $this->builder()->snapshot($em, $entite);
    }

    public function testLeLibelleSuitLOrdreDesAccesseurs(): void
    {
        $libelles = new DeletionLabelResolver();

        static::assertSame('Le label', $libelles->label(new class {
            public function getLabel(): string
            {
                return 'Le label';
            }

            public function getNom(): string
            {
                return 'Le nom';
            }
        }));
        // Label vide : on passe au nom
        static::assertSame('Le nom', $libelles->label(new class {
            public function getLabel(): string
            {
                return '';
            }

            public function getNom(): string
            {
                return 'Le nom';
            }
        }));
    }

    public function testLeLibelleSeRabatSurToStringPuisSurRien(): void
    {
        $libelles = new DeletionLabelResolver();

        static::assertSame('Baronnie', $libelles->label(new class implements Stringable {
            public function getNom(): ?string
            {
                return null;
            }

            public function __toString(): string
            {
                return 'Baronnie';
            }
        }));
        static::assertNull($libelles->label(new stdClass()));
    }

    /** Un accesseur qui échoue ne fait pas échouer la suppression. */
    public function testUnAccesseurEnEchecEstIgnore(): void
    {
        static::assertSame('Le titre', (new DeletionLabelResolver())->label(new class {
            public function getNom(): string
            {
                throw new LogicException('relation absente');
            }

            public function getTitre(): string
            {
                return 'Le titre';
            }
        }));
    }

    public function testLeLibelleEstTronqueA255Caracteres(): void
    {
        $libelle = (new DeletionLabelResolver())->label(new class {
            public function getNom(): string
            {
                return str_repeat('é', times: 300);
            }
        });

        static::assertSame(255, mb_strlen((string) $libelle));
    }

    /** Deux annotations successives se cumulent ; l'annotation n'est lue qu'une fois. */
    public function testLesAnnotationsSeCumulentEtSeConsommentUneFois(): void
    {
        $contexte = new DeletionLogContext();
        $entite = new stdClass();

        $contexte->annotate($entite, LogActionType::XP_RETRAIT, ['raison' => 'erreur de saisie']);
        $contexte->annotate($entite, extra: ['montant' => 3]);

        static::assertSame(['type' => LogActionType::XP_RETRAIT, 'extra' => ['raison' => 'erreur de saisie', 'montant' => 3]], $contexte->consume($entite));
        static::assertNull($contexte->consume($entite));
        static::assertNull($contexte->consume(new stdClass()), 'Entité jamais annotée');
    }

    private function builder(): DeletionSnapshotBuilder
    {
        return new DeletionSnapshotBuilder(new DeletionLabelResolver());
    }
}
