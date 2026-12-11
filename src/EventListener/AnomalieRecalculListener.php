<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Personnage;
use App\Service\AnomalieService;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\PersistentCollection;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

/**
 * Recalcule les anomalies des seuls personnages modifiés pendant une requête HTTP (lot 2 de la page /anomalies).
 *
 * Les personnages touchés sont relevés au flush : le personnage lui-même, toute entité qui a un getPersonnage()
 * (gains et dépenses d'XP, renommée, langues, participations, religions...) et les collections liées (compétences,
 * prières, potions, sorts). Le recalcul a lieu après l'envoi de la réponse (kernel.terminate), le joueur n'attend
 * pas. Les commandes ne déclenchent rien : le calcul complet de la nuit les rattrape.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
// @mago-expect lint:kan-defect
// @mago-expect lint:cyclomatic-complexity
final class AnomalieRecalculListener implements ResetInterface
{
    /** Personnages recalculés ensemble (le calcul vide l'EntityManager à chaque lot). */
    private const int LOT = 200;

    /** Au-delà, une même requête a touché trop de personnages : le calcul de la nuit s'en charge. */
    private const int MAXIMUM = 1000;

    /** @var array<int, Personnage> personnages relevés au flush, par spl_object_id */
    private array $enAttente = [];

    /** @var array<class-string, bool> classe => a un getPersonnage() sans argument */
    private array $avecPersonnage = [];

    /** @var array<int, true> */
    private array $ids = [];

    public function __construct(
        private readonly AnomalieService $anomalies,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        #[Autowire(param: 'kernel.environment')]
        private readonly string $environnement,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        // Un relevé en échec ne doit jamais faire échouer le flush métier : la nuit rattrapera.
        try {
            $uow = $args->getObjectManager()->getUnitOfWork();
            foreach ([...$uow->getScheduledEntityInsertions(), ...$uow->getScheduledEntityDeletions()] as $entite) {
                $this->relever($entite);
            }

            foreach ($uow->getScheduledEntityUpdates() as $entite) {
                $this->relever($entite);
                // Réaffectation (substitution, relève) : l'ancien personnage change aussi.
                foreach ($uow->getEntityChangeSet($entite) as $changement) {
                    $this->releverPersonnage($changement[0] ?? null);
                    $this->releverPersonnage($changement[1] ?? null);
                }
            }

            foreach ([...$uow->getScheduledCollectionUpdates(), ...$uow->getScheduledCollectionDeletions()] as $collection) {
                $this->releverCollection($collection);
            }
        } catch (Throwable $exception) {
            $this->logger->warning('Anomalies : relevé des personnages modifiés impossible : {message}', ['message' => $exception->getMessage()]);
        }
    }

    public function reset(): void
    {
        $this->enAttente = [];
        $this->ids = [];
    }

    /** Les identifiants des personnages créés ne sont connus qu'après le flush. */
    public function postFlush(): void
    {
        foreach ($this->enAttente as $personnage) {
            $id = $personnage->getId();
            if (null !== $id) {
                $this->ids[$id] = true;
            }
        }
        $this->enAttente = [];
    }

    // En dernier : le clear() ne doit pas détacher les entités des autres traitements différés (Discord).
    #[AsEventListener(event: KernelEvents::TERMINATE, priority: -1024)]
    public function onTerminate(TerminateEvent $event): void
    {
        // Les tests fonctionnels gardent leurs entités en mémoire après la requête : pas de recalcul automatique.
        if ('test' === $this->environnement) {
            return;
        }

        $this->recalculer();
    }

    /** @return list<int> personnages recalculés */
    public function recalculer(): array
    {
        $ids = array_keys($this->ids);
        $this->ids = [];
        if ([] === $ids) {
            return [];
        }
        if (\count($ids) > self::MAXIMUM) {
            $this->logger->warning('Anomalies : {nombre} personnages modifiés, recalcul laissé au calcul de la nuit.', ['nombre' => \count($ids)]);

            return [];
        }

        try {
            // Relire depuis la base : les collections en mémoire ne sont pas toujours synchronisées des deux côtés.
            $this->entityManager->clear();
            foreach (array_chunk($ids, self::LOT) as $lot) {
                $this->anomalies->enregistrer($this->anomalies->calculer($lot), $lot);
            }
        } catch (Throwable $exception) {
            $this->logger->error('Anomalies : recalcul impossible pour {ids} : {message}', ['ids' => implode(',', $ids), 'message' => $exception->getMessage()]);

            return [];
        }

        return $ids;
    }

    private function relever(object $entite): void
    {
        if ($entite instanceof Personnage) {
            $this->enAttente[spl_object_id($entite)] = $entite;

            return;
        }

        if ($this->aUnPersonnage($entite)) {
            // @mago-expect analysis:ambiguous-object-method-access
            $this->releverPersonnage($entite->getPersonnage());
        }
    }

    private function releverPersonnage(mixed $valeur): void
    {
        if ($valeur instanceof Personnage) {
            $this->enAttente[spl_object_id($valeur)] = $valeur;
        }
    }

    /** @param PersistentCollection<array-key, object> $collection */
    private function releverCollection(PersistentCollection $collection): void
    {
        $proprietaire = $collection->getOwner();
        if (null !== $proprietaire) {
            $this->relever($proprietaire);
        }

        // Collection dont le propriétaire n'est pas un personnage : les personnages ajoutés ou retirés.
        // @mago-expect analysis:mixed-assignment
        foreach ([...$collection->getInsertDiff(), ...$collection->getDeleteDiff()] as $element) {
            $this->releverPersonnage($element);
        }
    }

    /**
     * Les entités liées à un personnage par un getPersonnage() sans aucun paramètre : Groupe::getPersonnage(int) et
     * User::getPersonnage(?Gn) (personnage principal, chargerait des collections pendant le flush) sont exclus.
     */
    private function aUnPersonnage(object $entite): bool
    {
        $classe = $entite::class;
        if (!\array_key_exists($classe, $this->avecPersonnage)) {
            $this->avecPersonnage[$classe] = method_exists($entite, 'getPersonnage') && 0 === (new ReflectionMethod($entite, 'getPersonnage'))->getNumberOfParameters();
        }

        return $this->avecPersonnage[$classe];
    }
}
