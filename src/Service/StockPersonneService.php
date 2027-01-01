<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Twig\StockExtension;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Noms de personnes saisis librement dans le module stock (emprunteur, responsables) :
 * si le nom est celui d'un compte du site, c'est le compte qui est retenu, sinon le texte est gardé tel quel.
 */
final readonly class StockPersonneService
{
    public const int RECHERCHE_MIN = 2;

    /** Attributs d'un champ de formulaire qui propose les utilisateurs pendant la saisie (voir _personnes.twig). */
    public const array CHAMP = ['data-personnes' => '', 'autocomplete' => 'off', 'maxlength' => self::LONGUEUR_MAX];
    public const string AIDE = 'Commencez à taper un prénom ou un nom : les utilisateurs du site sont proposés. Une personne sans compte peut aussi être saisie.';
    private const int LONGUEUR_MAX = 150;
    private const int PROPOSITIONS = 20;
    private const string NOM_ET_PSEUDO = '/^(.+) \((.+)\)$/u';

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
     * En cas d'homonymes, aucun compte n'est retenu : on ne devine pas, sauf si le pseudo est précisé comme dans les
     * propositions : « Prénom Nom (pseudo) ».
     */
    public function reconnaitre(string $nom): ?User
    {
        if (1 === preg_match(self::NOM_ET_PSEUDO, $nom, $parties)) {
            $compte = $this->chercher('LOWER(u.username) = :nom', mb_strtolower($parties[2]))[0] ?? null;
            if (null !== $compte && mb_strtolower(self::nom($compte)) === mb_strtolower($parties[1])) {
                return $compte;
            }
        }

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
            ->createQuery('SELECT u FROM ' . User::class . ' u LEFT JOIN u.etatCivil e WHERE u.isEnabled = true AND (' . $condition . ')')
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
     * Emprunteur saisi : son nom à enregistrer et son compte, s'il en a un. L'utilisateur connecté qui laisse son propre
     * nom est toujours reconnu, même s'il a un homonyme.
     *
     * @return array{nom: string, compte: User|null}|null null si rien n'est saisi
     */
    public function emprunteur(?string $saisie, ?User $connecte): ?array
    {
        $nom = $this->normaliser($saisie);
        if (null === $nom) {
            return null;
        }

        $soiMeme = null !== $connecte && mb_strtolower($nom) === mb_strtolower(self::nom($connecte));
        $compte = $soiMeme ? $connecte : $this->reconnaitre($nom);

        return ['nom' => null === $compte ? $nom : self::nom($compte), 'compte' => $compte];
    }

    /**
     * Informations du compte proposées par défaut à un emprunteur.
     *
     * @return array{nom: string, telephone: string|null, email: string|null}
     */
    public function coordonnees(User $utilisateur): array
    {
        return [
            'nom' => self::nom($utilisateur),
            'telephone' => $this->normaliser($utilisateur->getEtatCivil()?->getTelephone()),
            'email' => $utilisateur->getAdresseDeContact(),
        ];
    }

    /**
     * Comptes actifs dont le prénom, le nom ou le pseudo commence par ce texte (« Prénom Nom » et « Nom Prénom » aussi).
     * Seuls des noms sortent d'ici, jamais de coordonnées. Le pseudo est ajouté entre parenthèses aux homonymes.
     *
     * @return list<string>
     */
    public function rechercher(string $saisie): array
    {
        $texte = mb_strtolower(str_replace('-', ' ', trim((string) preg_replace('/\s+/u', ' ', $saisie))));
        if (mb_strlen($texte) < self::RECHERCHE_MIN) {
            return [];
        }

        $motif = addcslashes($texte, '%_\\');
        $comptes = $this->entityManager
            ->getConnection()
            ->fetchAllAssociative("SELECT u.username AS pseudo, TRIM(CONCAT(COALESCE(e.prenom, ''), ' ', COALESCE(e.nom, ''))) AS identite
                FROM user u LEFT JOIN etat_civil e ON e.id = u.etat_civil_id
                WHERE u.isEnabled = 1
                    AND (LOWER(REPLACE(CONCAT(' ', CONCAT_WS(' ', e.prenom, e.nom, e.prenom)), '-', ' ')) LIKE :mot OR LOWER(REPLACE(u.username, '-', ' ')) LIKE :debut)
                ORDER BY e.nom, e.prenom, u.username
                LIMIT " . self::PROPOSITIONS, ['mot' => '% ' . $motif . '%', 'debut' => $motif . '%']);

        $effectifs = array_count_values(array_map(static fn (array $c): string => mb_strtolower((string) $c['identite']), $comptes));

        return array_map(static function (array $compte) use ($effectifs): string {
            $identite = (string) $compte['identite'];
            if ('' === $identite) {
                return (string) $compte['pseudo'];
            }

            return 1 === $effectifs[mb_strtolower($identite)] ? $identite : $identite . ' (' . $compte['pseudo'] . ')';
        }, $comptes);
    }
}
