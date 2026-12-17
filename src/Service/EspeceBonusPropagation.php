<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Bonus;
use App\Entity\Espece;
use App\Entity\EspeceBonus;
use App\Entity\Personnage;
use App\Entity\PersonnageBonus;
use App\Enum\PersonnageBonusSource;
use App\Enum\Status;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Règle : un bonus ajouté à une espèce profite à tous ses membres vivants ; un bonus retiré l'est pour tous.
 *
 * Requêtes groupées : une espèce comme « Humain » compte des milliers de personnages.
 */
class EspeceBonusPropagation
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Nombre de membres vivants qui recevraient le bonus (simulation).
     */
    public function compterAjout(EspeceBonus $especeBonus): int
    {
        return \count($this->beneficiaires($especeBonus));
    }

    /**
     * Donne le bonus à tous les membres vivants de l'espèce qui ne l'ont pas encore, en une requête
     * (pas d'objets en mémoire : une espèce peut compter des milliers de personnages).
     *
     * @return int nombre de personnages qui ont reçu le bonus
     */
    public function propagerAjout(EspeceBonus $especeBonus): int
    {
        $espece = $especeBonus->getEspece();
        $bonus = $especeBonus->getBonus();
        if (!$espece instanceof Espece || !$bonus instanceof Bonus || !$especeBonus->isValid()) {
            return 0;
        }

        return (int) $this->entityManager->getConnection()->executeStatement('INSERT INTO personnage_bonus (personnage_id, bonus_id, espece_id, source, status, creation_date)
             SELECT p.id, :bonus, :espece, :source, :statut, NOW()
             FROM personnage p
             JOIN espece_personnage ep ON ep.personnage_id = p.id AND ep.espece_id = :espece
             WHERE p.vivant = 1
             AND NOT EXISTS (
                 SELECT 1 FROM personnage_bonus pb
                 WHERE pb.personnage_id = p.id AND pb.espece_id = :espece AND pb.bonus_id = :bonus
             )', [
            'bonus' => $bonus->getId(),
            'espece' => $espece->getId(),
            'source' => PersonnageBonusSource::ESPECE->value,
            'statut' => Status::ACTIVE->value,
        ]);
    }

    /**
     * Nombre de lignes que le retrait supprimerait (simulation).
     */
    public function compterRetrait(Espece $espece, Bonus $bonus): int
    {
        return (int) $this->entityManager
            ->createQuery('SELECT COUNT(pb.id) FROM ' . PersonnageBonus::class . ' pb WHERE pb.espece = :espece AND pb.bonus = :bonus AND (pb.source = :source OR pb.source IS NULL)')
            ->setParameters(['espece' => $espece, 'bonus' => $bonus, 'source' => PersonnageBonusSource::ESPECE->value])
            ->getSingleScalarResult();
    }

    /**
     * Retire le bonus de tous les membres de l'espèce (vivants ou non), par requête directe.
     * Seules les lignes d'espèce sont visées (source ESPECE, ou vide pour les plus anciennes).
     *
     * @return int nombre de lignes personnage_bonus retirées
     */
    public function propagerRetrait(Espece $espece, Bonus $bonus): int
    {
        return (int) $this->entityManager
            ->createQuery('DELETE FROM ' . PersonnageBonus::class . ' pb WHERE pb.espece = :espece AND pb.bonus = :bonus AND (pb.source = :source OR pb.source IS NULL)')
            ->setParameters(['espece' => $espece, 'bonus' => $bonus, 'source' => PersonnageBonusSource::ESPECE->value])
            ->execute();
    }

    /**
     * Membres vivants de l'espèce qui n'ont pas encore ce bonus d'espèce (vide si le bonus d'espèce est inactif).
     *
     * @return list<int>
     */
    private function beneficiaires(EspeceBonus $especeBonus): array
    {
        $espece = $especeBonus->getEspece();
        $bonus = $especeBonus->getBonus();
        if (!$espece instanceof Espece || !$bonus instanceof Bonus || !$especeBonus->isValid()) {
            return [];
        }

        /** @var list<int|string> $ids */
        $ids = $this->entityManager
            ->createQuery('SELECT p.id FROM ' . Personnage::class . ' p JOIN p.especes e
                 WHERE e = :espece AND p.vivant = true
                 AND NOT EXISTS (
                     SELECT pb.id FROM ' . PersonnageBonus::class . ' pb
                     WHERE pb.personnage = p AND pb.espece = :espece AND pb.bonus = :bonus
                 )')
            ->setParameters(['espece' => $espece, 'bonus' => $bonus])
            ->getSingleColumnResult();

        return array_values(array_map(intval(...), $ids));
    }
}
