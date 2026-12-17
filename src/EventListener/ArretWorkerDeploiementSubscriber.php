<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Service\ModeMaintenance;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;

/**
 * Arrête le worker Messenger dès qu'un déploiement commence : resté actif, il chercherait
 * ses services dans un cache remplacé entre-temps et se terminerait en erreur fatale.
 * Le déploiement attend 10 secondes avant de toucher au code.
 */
final readonly class ArretWorkerDeploiementSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private ModeMaintenance $maintenance,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Émis après chaque message, et chaque seconde quand la file est vide.
        return [WorkerRunningEvent::class => 'onWorkerRunning'];
    }

    public function onWorkerRunning(WorkerRunningEvent $event): void
    {
        if ($this->maintenance->estActif()) {
            $event->getWorker()->stop();
        }
    }
}
