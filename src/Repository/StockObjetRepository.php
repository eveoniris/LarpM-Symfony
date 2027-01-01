<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StockObjet;
use App\Entity\StockPanier;
use App\Entity\StockPanierObjet;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StockObjet>
 */
class StockObjetRepository extends ServiceEntityRepository
{
    /**
     * Formule SQL de la quantité restante d'une ligne d'emprunt :
     * empruntée - retournée - régularisée, jamais négative.
     *
     * ATTENTION : cette règle existe à trois endroits qui doivent rester identiques :
     * - cette constante (SQL),
     * - getQuantiteEmprunteeVerrouillee() (calcul en PHP),
     * - l'entité StockObjet (calcul de la quantité empruntée).
     */
    private const SQL_RESTANT = 'GREATEST(CAST(quantite_empruntee AS SIGNED) - CAST(quantite_retournee AS SIGNED) - CAST(quantite_regularisee AS SIGNED), 0)';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StockObjet::class);
    }

    /**
     * Plus grand compteur parmi les numéros d'inventaire formés de ce début suivi uniquement de chiffres (0 si aucun).
     */
    public function dernierCompteur(string $debut): int
    {
        /** @var list<string> $numeros */
        $numeros = $this
            ->createQueryBuilder('o')
            ->select('o.numero')
            ->andWhere('o.numero LIKE :debut')
            ->setParameter('debut', addcslashes($debut, '%_\\') . '%')
            ->getQuery()
            ->getSingleColumnResult();

        $dernier = 0;
        foreach ($numeros as $numero) {
            $fin = substr($numero, strlen($debut));
            if (ctype_digit($fin)) {
                $dernier = max($dernier, (int) $fin);
            }
        }

        return $dernier;
    }

    /**
     * Calcule la quantité actuellement empruntée pour un objet.
     * Les restitutions partielles et régularisations sont déduites automatiquement.
     * Lecture SANS verrou : pour l'affichage uniquement.
     */
    public function getQuantiteEmpruntee(int $objetId): int
    {
        $resultat = $this
            ->getEntityManager()
            ->getConnection()
            ->executeQuery('SELECT COALESCE(SUM(' . self::SQL_RESTANT . '), 0)
                 FROM stock_emprunt_objet
                 WHERE objet_id = ?', [$objetId])
            ->fetchOne();

        return max(0, (int) $resultat);
    }

    /**
     * Calcule les quantités empruntées de plusieurs objets en une seule requête.
     * Utile pour les listes (évite une requête par objet).
     * Lecture SANS verrou : pour l'affichage uniquement.
     *
     * @param int[] $objetIds
     *
     * @return array<int, int> Tableau [id de l'objet => quantité empruntée].
     *                         Un objet sans emprunt est présent avec la valeur 0.
     */
    public function getQuantitesEmpruntees(array $objetIds): array
    {
        $objetIds = array_values(array_unique(array_map('intval', $objetIds)));

        if ($objetIds === []) {
            return [];
        }

        $resultat = array_fill_keys($objetIds, 0);
        $marqueurs = implode(',', array_fill(0, count($objetIds), '?'));

        $lignes = $this
            ->getEntityManager()
            ->getConnection()
            ->executeQuery('SELECT objet_id, COALESCE(SUM(' . self::SQL_RESTANT . '), 0) AS total
                 FROM stock_emprunt_objet
                 WHERE objet_id IN (' . $marqueurs . ')
                 GROUP BY objet_id', $objetIds)
            ->fetchAllAssociative();

        foreach ($lignes as $ligne) {
            $resultat[(int) $ligne['objet_id']] = max(0, (int) $ligne['total']);
        }

        return $resultat;
    }

    /**
     * Quantités demandées et pas encore traitées par la logistique. Information seulement : une demande ne réserve rien.
     *
     * @param int[] $objetIds
     *
     * @return array<int, int> id de l'objet => quantité (les objets sans demande sont absents)
     */
    public function getQuantitesDemandees(array $objetIds, ?StockPanier $sauf = null): array
    {
        $lignes = $this
            ->getEntityManager()
            ->createQuery(
                'SELECT IDENTITY(l.objet) AS objet, SUM(l.quantite) AS total FROM '
                . StockPanierObjet::class
                . ' l JOIN l.panier p WHERE p.statut = :statut AND p.id <> :sauf AND l.objet IN (:objets) GROUP BY l.objet',
            )
            ->setParameters(['statut' => StockPanier::STATUT_DEMANDE, 'sauf' => $sauf?->getId() ?? 0, 'objets' => [0, ...$objetIds]])
            ->getArrayResult();

        return array_map(intval(...), array_column($lignes, 'total', 'objet'));
    }

    /**
     * Calcule la quantité disponible pour un nouvel emprunt.
     * Lecture SANS verrou : ne pas utiliser pour valider un emprunt
     * (voir getQuantiteDisponibleVerrouillee()).
     */
    public function getQuantiteDisponiblePourEmprunt(StockObjet $objet): int
    {
        if ($objet->getStatut() === 'Hors stock') {
            return 0;
        }

        if ($objet->getId() === null) {
            return max(0, $objet->getNombre());
        }

        $quantiteEmpruntee = $this->getQuantiteEmpruntee($objet->getId());

        return max(0, $objet->getNombre() - $quantiteEmpruntee);
    }

    /**
     * Vérifie si une quantité peut être empruntée.
     * Lecture SANS verrou : ne pas utiliser pour valider un emprunt
     * (voir verifierDisponibiliteVerrouillee()).
     */
    public function verifierDisponibilite(
        StockObjet $objet,
        int $quantiteDemandee,
    ): bool {
        if ($quantiteDemandee <= 0) {
            return false;
        }

        return $quantiteDemandee <= $this->getQuantiteDisponiblePourEmprunt($objet);
    }

    /**
     * Calcule la quantité disponible en verrouillant d'abord l'objet,
     * puis ses lignes d'emprunt (même ordre que le service de retour).
     *
     * À utiliser dans une transaction, pour créer ou modifier un emprunt.
     * Attention : l'objet est rechargé depuis la base (les modifications
     * non enregistrées sur cet objet sont perdues).
     */
    public function getQuantiteDisponibleVerrouillee(StockObjet $objet): int
    {
        if ($objet->getId() === null) {
            return max(0, $objet->getNombre());
        }

        $this->exigerTransaction();

        // 1) Verrou de l'objet, avec rechargement des valeurs actuelles.
        $this->getEntityManager()->refresh($objet, LockMode::PESSIMISTIC_WRITE);

        if ($objet->getStatut() === 'Hors stock') {
            return 0;
        }

        // 2) Verrou des lignes d'emprunt de cet objet.
        $quantiteEmpruntee = $this->getQuantiteEmprunteeVerrouillee((int) $objet->getId());

        return max(0, $objet->getNombre() - $quantiteEmpruntee);
    }

    /**
     * Vérifie, avec verrouillage, si une quantité peut être empruntée.
     * À utiliser dans une transaction.
     */
    public function verifierDisponibiliteVerrouillee(
        StockObjet $objet,
        int $quantiteDemandee,
    ): bool {
        if ($quantiteDemandee <= 0) {
            return false;
        }

        return $quantiteDemandee <= $this->getQuantiteDisponibleVerrouillee($objet);
    }

    /**
     * Lecture verrouillée des quantités empruntées.
     * À utiliser uniquement dans une transaction (vérifié par le code).
     */
    public function getQuantiteEmprunteeVerrouillee(int $objetId): int
    {
        $this->exigerTransaction();

        $connexion = $this->getEntityManager()->getConnection();

        $lignes = $connexion->executeQuery('SELECT quantite_empruntee, quantite_retournee, quantite_regularisee
             FROM stock_emprunt_objet
             WHERE objet_id = ?
             ORDER BY id
             FOR UPDATE', [$objetId])->fetchAllAssociative();

        $total = 0;

        foreach ($lignes as $ligne) {
            $restante = (int) $ligne['quantite_empruntee'] - (int) $ligne['quantite_retournee'] - (int) $ligne['quantite_regularisee'];

            $total += max(0, $restante);
        }

        return $total;
    }

    /**
     * Refuse de continuer si aucune transaction n'est ouverte :
     * hors transaction, un verrou serait relâché immédiatement.
     */
    private function exigerTransaction(): void
    {
        if (!$this->getEntityManager()->getConnection()->isTransactionActive()) {
            throw new \LogicException('Cette opération de lecture verrouillée doit être exécutée dans une transaction.');
        }
    }
}
