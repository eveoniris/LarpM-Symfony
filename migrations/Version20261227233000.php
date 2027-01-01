<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Rangements du stock : type et couleur. Pour les rangements déjà nommés (« Caisse OB Rouge »), ils sont repris du nom,
 * et le reste du nom devient le commentaire.
 */
final class Version20261227233000 extends AbstractMigration
{
    private const array TYPES = ['Armoire', 'Bac', 'Boîte', 'Buffet', 'Caisse', 'Cantine', 'Carton', 'Coffre', 'Étagère', 'Malle', 'Palette', 'Panier', 'Portant', 'Sac', 'Valise'];

    /** Mot du nom => couleur de la liste. */
    private const array COULEURS = [
        'noir' => 'Noir',
        'noire' => 'Noir',
        'blanc' => 'Blanc',
        'blanche' => 'Blanc',
        'gris' => 'Gris',
        'grise' => 'Gris',
        'beige' => 'Beige',
        'marron' => 'Marron',
        'rouge' => 'Rouge',
        'bordeaux' => 'Bordeaux',
        'orange' => 'Orange',
        'jaune' => 'Jaune',
        'vert' => 'Vert',
        'verte' => 'Vert',
        'kaki' => 'Kaki',
        'turquoise' => 'Turquoise',
        'bleu' => 'Bleu',
        'bleue' => 'Bleu',
        'violet' => 'Violet',
        'violette' => 'Violet',
        'rose' => 'Rose',
        'transparent' => 'Transparent',
        'transparente' => 'Transparent',
        'multicolore' => 'Multicolore',
    ];

    public function getDescription(): string
    {
        return 'Gestion du stock : type et couleur des rangements';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_rangement ADD type VARCHAR(30) DEFAULT NULL, ADD couleur VARCHAR(30) DEFAULT NULL');

        $rangements = $schema->hasTable('stock_rangement')
            ? $this->connection->fetchAllAssociative("SELECT id, nom, code, description FROM stock_rangement WHERE code <> 'NA' AND nom <> CONCAT('Rangement ', code)")
            : [];
        foreach ($rangements as $rangement) {
            $type = null;
            $couleur = null;
            $reste = [];
            foreach (preg_split('/\s+/u', trim((string) $rangement['nom'])) ?: [] as $mot) {
                $typeDuMot = array_find(self::TYPES, static fn (string $t): bool => mb_strtolower($t) === mb_strtolower($mot));
                $couleurDuMot = self::COULEURS[mb_strtolower($mot)] ?? null;
                if (null === $type && null !== $typeDuMot) {
                    $type = $typeDuMot;
                } elseif (null === $couleur && null !== $couleurDuMot) {
                    $couleur = $couleurDuMot;
                } elseif (0 !== strcasecmp($mot, (string) $rangement['code'])) {
                    $reste[] = $mot;
                }
            }

            $this->addSql("UPDATE stock_rangement SET type = ?, couleur = ?, description = COALESCE(NULLIF(TRIM(description), ''), NULLIF(?, '')) WHERE id = ?", [
                $type,
                $couleur,
                implode(' ', $reste),
                $rangement['id'],
            ]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_rangement DROP type, DROP couleur');
    }
}
