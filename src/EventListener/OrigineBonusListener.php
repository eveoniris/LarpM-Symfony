<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Participant;
use App\Entity\Personnage;
use App\Entity\PersonnageBonus;
use App\Service\OrigineBonusService;
use App\Service\PremiereParticipation;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Décide (et fige) le bonus d'origine dès que la première participation d'un personnage est complète.
 *
 * Déclencheurs, quel que soit le chemin applicatif : création ou rattachement de la première participation,
 * attribution ou changement de son groupe, changement d'origine du personnage (décision reprise).
 * Les participations suivantes ne déclenchent rien : le bonus se décide une seule fois.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class OrigineBonusListener
{
    /** Champs d'une participation dont le changement peut fonder une décision. */
    private const array CHAMPS_PARTICIPANT = ['groupeGn' => true, 'personnage' => true, 'personnageReleve' => true, 'personnageSubstitution' => true];

    public function __construct(
        private readonly OrigineBonusService $service,
        private readonly PremiereParticipation $premiereParticipation,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();

        $personnages = [];
        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            $this->collect($personnages, $entity, []);
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            $this->collect($personnages, $entity, $uow->getEntityChangeSet($entity));
        }

        foreach ($personnages as [$personnage, $participant]) {
            $this->service->grant($personnage, $participant);
            $this->computeNewRows($em, $personnage);
        }
    }

    /**
     * Retient les personnages dont la décision doit être prise (ou reprise) suite à cette modification : le principal,
     * la relève et la substitution d'une participation, quand elle est leur première participation.
     * Une insertion est passée avec un changeset vide : tout participant inséré compte comme modifié.
     *
     * @param array<int, array{Personnage, Participant|null}> $personnages
     * @param array<string, mixed>                            $changes
     */
    private function collect(array &$personnages, object $entity, array $changes): void
    {
        if ($entity instanceof Personnage && array_key_exists('territoire', $changes)) {
            $this->service->revoke($entity);
            $personnages[spl_object_id($entity)] = [$entity, null];

            return;
        }

        if (!$entity instanceof Participant || [] !== $changes && [] === array_intersect_key($changes, self::CHAMPS_PARTICIPANT)) {
            return;
        }

        $principal = $entity->getPersonnage();
        if (null !== $principal && !$principal->getParticipants()->contains($entity)) {
            // l'inverse n'est pas toujours synchronisé
            $principal->getParticipants()->add($entity);
        }

        foreach ([$principal, $entity->getPersonnageReleve(), $entity->getPersonnageSubstitution()] as $personnage) {
            if (null === $personnage || $this->premiereParticipation->getFirstEngagement($personnage, $entity) !== $entity) {
                continue;
            }

            $personnages[spl_object_id($personnage)] ??= [$personnage, $entity];
        }
    }

    /**
     * Les lignes persistées pendant onFlush doivent avoir leur changeset calculé pour être insérées.
     */
    private function computeNewRows(EntityManagerInterface $em, Personnage $personnage): void
    {
        $uow = $em->getUnitOfWork();
        $metadata = $em->getClassMetadata(PersonnageBonus::class);

        foreach ($personnage->getPersonnageBonus()?->filter($uow->isScheduledForInsert(...)) ?? [] as $row) {
            $uow->computeChangeSet($metadata, $row);
        }
    }
}
