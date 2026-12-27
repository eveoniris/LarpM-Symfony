<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Twig\StockExtension;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Noms de personnes saisis librement dans le module stock (responsable de sortie, responsable d'un achat) :
 * si le nom est celui d'un compte du site, c'est le compte qui est retenu, sinon le texte est gardé tel quel.
 */
final readonly class StockPersonneService
{
    private const int LONGUEUR_MAX = 150;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Texte nettoyé, ou null s'il est vide.
     */
    public function normaliser(?string $saisie): ?string
    {
        $nom = trim((string) preg_replace('/\s+/u', ' ', (string) $saisie));
        if (mb_strlen($nom) > self::LONGUEUR_MAX) {
            throw new \InvalidArgumentException(sprintf('Un nom ne peut pas dépasser %d caractères.', self::LONGUEUR_MAX));
        }

        return '' === $nom ? null : $nom;
    }

    /**
     * Compte dont le pseudo, « Prénom Nom » ou « Nom Prénom » correspond, sans tenir compte des majuscules.
     * En cas d'homonymes, aucun compte n'est retenu : on ne devine pas.
     */
    public function reconnaitre(string $nom): ?User
    {
        $nom = mb_strtolower($nom);
        $parPseudo = $this->chercher('LOWER(u.username) = :nom', $nom);
        if (1 === count($parPseudo)) {
            return $parPseudo[0];
        }

        $parIdentite = $this->chercher("LOWER(CONCAT(e.prenom, ' ', e.nom)) = :nom OR LOWER(CONCAT(e.nom, ' ', e.prenom)) = :nom", $nom);

        return 1 === count($parIdentite) ? $parIdentite[0] : null;
    }

    /**
     * LOWER est nécessaire : la colonne des pseudos distingue les majuscules.
     *
     * @return list<User>
     */
    private function chercher(string $condition, string $nom): array
    {
        /** @var list<User> $comptes */
        $comptes = $this->entityManager
            ->createQuery('SELECT u FROM ' . User::class . ' u LEFT JOIN u.etatCivil e WHERE ' . $condition)
            ->setParameter('nom', $nom)
            ->setMaxResults(2)
            ->getResult();

        return $comptes;
    }

    /**
     * « Prénom Nom » si l'état civil est renseigné, sinon le pseudo.
     */
    public static function nom(?User $utilisateur): string
    {
        $etatCivil = $utilisateur?->getEtatCivil();
        $nom = trim($etatCivil?->getPrenom() . ' ' . $etatCivil?->getNom());

        return '' === $nom ? StockExtension::libelleUtilisateur($utilisateur) : $nom;
    }

    /**
     * Noms proposés pendant la saisie : le pseudo de chaque compte, et « Prénom Nom » pour l'équipe seulement
     * (comptes ayant un rôle particulier), afin de ne pas exposer l'identité de tous les joueurs.
     * Tous les comptes restent reconnus à l'enregistrement, par pseudo ou par nom.
     *
     * @return list<string>
     */
    public function suggestions(): array
    {
        /** @var list<array{username: string|null, roles: list<string>|null, prenom: string|null, nom: string|null}> $comptes */
        $comptes = $this->entityManager
            ->createQuery('SELECT u.username, u.roles, e.prenom, e.nom FROM ' . User::class . ' u LEFT JOIN u.etatCivil e')
            ->getArrayResult();

        $noms = [];
        foreach ($comptes as $compte) {
            $identite = trim($compte['prenom'] . ' ' . $compte['nom']);
            $equipe = [] !== array_diff($compte['roles'] ?? [], ['ROLE_USER']);
            $nom = $equipe && '' !== $identite ? $identite : trim((string) $compte['username']);
            if ('' !== $nom) {
                $noms[$nom] = true;
            }
        }

        $noms = array_map(strval(...), array_keys($noms));
        sort($noms, SORT_FLAG_CASE | SORT_STRING);

        return $noms;
    }
}
