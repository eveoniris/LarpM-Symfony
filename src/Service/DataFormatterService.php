<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class DataFormatterService
{
    /** @var array<string, mixed> */
    private array $decorators = [];
    /** @var array<class-string, array<int, object|null>> null : entité introuvable, à ne pas redemander */
    private array $entities = [];
    private string $indentChar = '    '; // 4 espaces par défaut

    public function __construct(
        protected readonly EntityManagerInterface $entityManager,
        protected readonly FormFactoryInterface $formFactory,
        protected readonly UrlGeneratorInterface $urlGenerator,
        protected readonly CompetenceService $competenceService,
        protected readonly GroupeService $groupeService,
        protected readonly Security $security,
        protected readonly LoggerInterface $logger,
    ) {
    }

    public function addDecorator(string $key, callable $decorator): self
    {
        $this->decorators[$key] = $decorator;

        return $this;
    }

    /**
     * Charge en une requête par classe les entités référencées par plusieurs jeux de données avant leur formatage.
     *
     * @param iterable<array<array-key, mixed>|null> $datas
     */
    public function preload(iterable $datas): void
    {
        $this->entities = [];
        $ids = [];
        foreach ($datas as $data) {
            $this->collectIds($data ?? [], $ids);
        }

        foreach ($ids as $className => $classIds) {
            $this->loadEntities($className, array_keys($classIds));
        }
    }

    /** @param array<string, mixed> $data */
    public function format(array $data, int $level = 0): string
    {
        $output = '';
        $indent = str_repeat($this->indentChar, $level);

        foreach ($data as $key => $value) {
            $output .= $indent;

            $codeKey = $key;
            $displayKey = $key;

            if (!is_string($key)) {
                continue;
            }

            if (str_ends_with($codeKey, '_id')) {
                $codeKey = str_replace('_id', '', $codeKey);
                $displayKey = $codeKey;

                // Ajout du décorateur spécial
                if (!isset($this->decorators[$key])) {
                    $className = $this->getEntityClass($codeKey);

                    $this->decorators[$key] = function ($value) use ($codeKey, $className) {
                        $prettyValue = $value;
                        if ($className && ($entity = $this->findEntity($className, $value))) {
                            if (method_exists($entity, 'getLabel')) {
                                $prettyValue = $entity->getLabel();
                            } elseif (method_exists($entity, 'getPrintLabel')) {
                                $prettyValue = $entity->getPrintLabel();
                            } elseif (method_exists($entity, 'getNom')) {
                                $prettyValue = $entity->getNom();
                            } elseif (method_exists($entity, 'getTitre')) {
                                $prettyValue = $entity->getTitre();
                            }
                        }

                        try {
                            $string = \sprintf(
                                '<a href="%s" id="entity_%s">%s</a>',
                                $this->e($this->urlGenerator->generate($codeKey . '.detail', [$codeKey => $value])),
                                $this->e($value),
                                $this->e($prettyValue),
                            );
                        } catch (Exception $e) {
                            $this->logger->warning($e);
                            $string = $this->e($prettyValue);
                        }

                        return $string;
                    };
                }
            }

            // Formatage de la clé
            $output .= $this->e($displayKey) . ': ';

            // Application du décorateur si disponible
            if (isset($this->decorators[$key]) && !\is_array($value)) {
                $output .= $this->decorators[$key]($value);
            } elseif (\is_array($value)) {
                // Traitement récursif pour les tableaux
                $output .= "\n" . $this->format($value, $level + 1);
            } else {
                // Valeur simple
                $output .= $this->formatValue($value);
            }

            $output .= "\n";
        }

        return rtrim($output);
    }

    /** @return class-string|null */
    private function getEntityClass(string $codeKey): ?string
    {
        $entityKey = match ($codeKey) {
            'enseignant', 'scenariste' => 'user',
            default => $codeKey,
        };

        try {
            /** @var class-string $className */
            $className = 'App\\Entity\\' . ucfirst($entityKey);

            return $this->entityManager->getClassMetadata($className)->getName();
        } catch (Exception $e) {
            $this->logger->info($e);

            return null;
        }
    }

    /**
     * @param array<array-key, mixed>              $data
     * @param array<class-string, array<int, true>> $ids
     */
    private function collectIds(array $data, array &$ids): void
    {
        foreach ($data as $key => $value) {
            if (!is_string($key)) {
                continue;
            }

            if (\is_array($value)) {
                $this->collectIds($value, $ids);
                continue;
            }

            if (!str_ends_with($key, '_id') || !$this->isId($value)) {
                continue;
            }

            $className = $this->getEntityClass(str_replace('_id', '', $key));
            if ($className) {
                $ids[$className][(int) $value] = true;
            }
        }
    }

    /** @phpstan-assert-if-true int|string $value */
    private function isId(mixed $value): bool
    {
        return \is_int($value) || \is_string($value) && ctype_digit($value);
    }

    /** @param class-string $className */
    private function findEntity(string $className, mixed $value): ?object
    {
        if (!$this->isId($value)) {
            return null;
        }

        $id = (int) $value;
        if (!\array_key_exists($id, $this->entities[$className] ?? [])) {
            $this->loadEntities($className, [$id]);
        }

        return $this->entities[$className][$id] ?? null;
    }

    /**
     * @param class-string $className
     * @param list<int>    $ids
     */
    private function loadEntities(string $className, array $ids): void
    {
        try {
            $metadata = $this->entityManager->getClassMetadata($className);
            $found = $this->entityManager->getRepository($className)->findBy(['id' => $ids]);
        } catch (Exception $e) {
            $this->logger->warning($e);

            return;
        }

        foreach ($ids as $id) {
            $this->entities[$className][$id] = null;
        }

        foreach ($found as $entity) {
            $this->entities[$className][(int) $metadata->getIdentifierValues($entity)['id']] = $entity;
        }
    }

    private function formatValue(mixed $value): string
    {
        if (\is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (null === $value) {
            return 'null';
        }

        if (\is_string($value)) {
            return '"' . $this->e($value) . '"';
        }

        return $this->e($value);
    }

    /**
     * Le résultat est affiché en |raw dans le journal admin : toute donnée saisie (nom, texte) est échappée.
     */
    private function e(mixed $value): string
    {
        return htmlspecialchars(\is_scalar($value) ? (string) $value : '', \ENT_QUOTES | \ENT_SUBSTITUTE, encoding: 'UTF-8');
    }
}
