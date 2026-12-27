<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Étiquettes du stock : colonne famille, et étiquettes de la nomenclature (document « Nomenclature_stock_revC08 »,
 * partie Tags). Les étiquettes existantes et leurs liens avec les objets sont gardés.
 */
final class Version20261227220000 extends AbstractMigration
{
    /** Famille => étiquette => description. */
    private const array NOMENCLATURE = [
        'Armement' => [
            'Arme de mêlée' => 'épée, dague, hache, masse, fléau, hallebarde',
            'Arme de jet' => 'Lance, javelot, fronde',
            'Arme à tir' => 'arc, arbalète, fronde',
            'Munition' => 'flèche, carreau, boulet, pierre',
            'Accessoire d’arme' => null,
            'Casque' => null,
            'Armure' => null,
            'Bouclier' => null,
        ],
        'Outil' => [
            'Forge' => null,
            'Métallurgie' => null,
            'Menuiserie' => null,
            'Sculpture' => null,
            'Tissage' => null,
            'Cordonnerie' => null,
            'Tannerie' => null,
            'Herboristerie' => 'mortier, alambic, verrerie',
            'Alchimie' => 'mortier, alambic, verrerie',
            'Mesure' => 'balance, poids, règle, compas',
            'Temps' => 'sablier, clepsydre',
            'Écriture & Sceau' => 'Livre, plume, encre, tablette, cachet',
            'Cartographie' => 'carte, plan',
            'Serrurerie' => 'Cryptex, cadenas, serrure',
            'Enigme' => null,
            'Jeu' => 'Dés, Echec',
        ],
        'Costume Grimage' => [
            'Masque' => null,
            'Couvre-chef' => null,
            'Veste' => null,
            'Pantalon' => null,
            'Gants' => null,
            'Grimage' => null,
            'Accessoires' => null,
        ],
        'Bijoux' => [
            'Ornement de tête' => null,
            'Bague' => null,
            'Bracelet' => null,
            'Talisman' => null,
            'Pendentif' => null,
            'Trésors' => null,
            'Gemme' => null,
            'Orbe' => null,
        ],
        'Matières' => [
            'Bois' => null,
            'Pierre' => null,
            'Métal' => null,
            'Verre' => null,
            'Terre cuite' => null,
            'Céramique' => null,
            'Cuir' => null,
            'Peau' => null,
            'Textile' => null,
        ],
        'Décoration' => [
            'Statue' => null,
            'Animal' => null,
            'Végétale' => null,
            'Eclairage' => null,
            'Décoration murale' => null,
            'Ossement' => null,
            'Mannequin' => null,
            'Vaisselle' => null,
        ],
        'Domaine' => [
            'Alchimie' => null,
            'Guerre' => null,
            'Commerce' => null,
            'Artisanat' => null,
        ],
        'Logistique' => [
            'Electricité' => null,
            'Informatique' => null,
            'Audio' => null,
            'Vidéo' => null,
            'Signalétique' => null,
            'Eclairage' => null,
            'FX' => null,
            'Outillage' => null,
            'Bureautique' => null,
            'Cuisine' => null,
            'Ménage' => null,
            'Tente' => null,
        ],
    ];

    public function getDescription(): string
    {
        return 'Gestion du stock : familles d’étiquettes et étiquettes de la nomenclature';
    }

    public function up(Schema $schema): void
    {
        // Le même nom peut exister dans deux familles (Eclairage, Alchimie).
        $this->addSql('ALTER TABLE stock_tag ADD famille VARCHAR(50) DEFAULT NULL, DROP INDEX UNIQ_STOCK_TAG_NOM, ADD UNIQUE INDEX UNIQ_STOCK_TAG_FAMILLE_NOM (famille, nom)');

        foreach (self::NOMENCLATURE as $famille => $etiquettes) {
            // La famille était parfois notée dans la description, faute de colonne.
            $this->addSql('UPDATE stock_tag SET famille = ?, description = NULL WHERE TRIM(description) = ?', [$famille, $famille]);
        }

        foreach (self::NOMENCLATURE as $famille => $etiquettes) {
            foreach ($etiquettes as $nom => $description) {
                $this->addSql('UPDATE stock_tag SET famille = ? WHERE nom = ? AND famille IS NULL', [$famille, $nom]);
                $this->addSql('UPDATE stock_tag SET description = COALESCE(description, ?) WHERE nom = ? AND famille = ?', [$description, $nom, $famille]);
                $this->addSql('INSERT INTO stock_tag (nom, famille, description, actif) SELECT ?, ?, ?, 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM stock_tag t WHERE t.nom = ? AND t.famille = ?)', [
                    $nom,
                    $famille,
                    $description,
                    $nom,
                    $famille,
                ]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        // Les étiquettes restent. Un nom présent dans plusieurs familles est complété pour redevenir unique.
        $this->addSql(
            'UPDATE stock_tag t JOIN (SELECT nom, MIN(id) AS premier FROM stock_tag GROUP BY nom HAVING COUNT(*) > 1) d ON d.nom = t.nom AND d.premier <> t.id SET t.nom = LEFT(CONCAT(t.nom, \' (\', COALESCE(t.famille, t.id), \')\'), 50)',
        );
        $this->addSql('ALTER TABLE stock_tag DROP INDEX UNIQ_STOCK_TAG_FAMILLE_NOM, DROP famille, ADD UNIQUE INDEX UNIQ_STOCK_TAG_NOM (nom)');
    }
}
