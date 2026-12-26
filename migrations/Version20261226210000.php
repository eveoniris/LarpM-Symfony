<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Panier d'emprunt du module stock (migration ciblee, sans synchronisation globale de la base) :
 * - tables stock_panier et stock_panier_objet ;
 * - stock_emprunt.memes_raison_et_lieu et stock_emprunt.responsable_sortie_nom et stock_emprunt_objet.raison_emprunt / lieu_utilisation.
 * Chaque etape verifie d'abord si elle est deja faite : la migration peut etre relancee sans risque.
 */
final class Version20261226210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Stock : panier d\'emprunt (demandes), raison et lieu par objet, responsable de sortie saisi librement';
    }

    private function table(string $nom): bool
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$nom]) > 0;
    }

    private function colonne(string $table, string $colonne): bool
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $colonne]) > 0;
    }

    public function up(Schema $schema): void
    {
        if (!$this->colonne('stock_emprunt', 'memes_raison_et_lieu')) {
            $this->addSql('ALTER TABLE stock_emprunt ADD memes_raison_et_lieu TINYINT DEFAULT 1 NOT NULL');
        }
        if (!$this->colonne('stock_emprunt', 'responsable_sortie_nom')) {
            $this->addSql('ALTER TABLE stock_emprunt ADD responsable_sortie_nom VARCHAR(150) DEFAULT NULL');
        }
        if (!$this->colonne('stock_emprunt_objet', 'raison_emprunt')) {
            $this->addSql('ALTER TABLE stock_emprunt_objet ADD raison_emprunt LONGTEXT DEFAULT NULL, ADD lieu_utilisation LONGTEXT DEFAULT NULL');
        }
        if (!$this->table('stock_panier')) {
            $this->addSql('CREATE TABLE stock_panier (id INT AUTO_INCREMENT NOT NULL, statut VARCHAR(20) NOT NULL, numero_demande VARCHAR(30) DEFAULT NULL, date_creation DATETIME NOT NULL, date_demande DATETIME DEFAULT NULL, nom_emprunteur VARCHAR(150) DEFAULT NULL, adresse LONGTEXT DEFAULT NULL, telephone VARCHAR(30) DEFAULT NULL, email VARCHAR(255) DEFAULT NULL, piece_identite VARCHAR(100) DEFAULT NULL, date_retour_prevue DATE DEFAULT NULL, memes_raison_et_lieu TINYINT DEFAULT 1 NOT NULL, raison_emprunt LONGTEXT DEFAULT NULL, lieu_utilisation LONGTEXT DEFAULT NULL, commentaire LONGTEXT DEFAULT NULL, motif_refus LONGTEXT DEFAULT NULL, date_traitement DATETIME DEFAULT NULL, utilisateur_id INT UNSIGNED NOT NULL, traite_par_id INT UNSIGNED DEFAULT NULL, emprunt_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_STOCK_PANIER_NUMERO_DEMANDE (numero_demande), INDEX IDX_EEEADF64FB88E14F (utilisateur_id), INDEX IDX_EEEADF64167FABE8 (traite_par_id), INDEX IDX_EEEADF64AE7FEF94 (emprunt_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
            $this->addSql('ALTER TABLE stock_panier ADD CONSTRAINT FK_EEEADF64FB88E14F FOREIGN KEY (utilisateur_id) REFERENCES user (id)');
            $this->addSql('ALTER TABLE stock_panier ADD CONSTRAINT FK_EEEADF64167FABE8 FOREIGN KEY (traite_par_id) REFERENCES user (id)');
            $this->addSql('ALTER TABLE stock_panier ADD CONSTRAINT FK_EEEADF64AE7FEF94 FOREIGN KEY (emprunt_id) REFERENCES stock_emprunt (id)');
        }
        if (!$this->table('stock_panier_objet')) {
            $this->addSql('CREATE TABLE stock_panier_objet (id INT AUTO_INCREMENT NOT NULL, quantite INT NOT NULL, raison_emprunt LONGTEXT DEFAULT NULL, lieu_utilisation LONGTEXT DEFAULT NULL, panier_id INT NOT NULL, objet_id INT NOT NULL, INDEX IDX_4E8B5996F77D927C (panier_id), INDEX IDX_4E8B5996F520CF5A (objet_id), UNIQUE INDEX UNIQ_STOCK_PANIER_OBJET_PANIER_OBJET (panier_id, objet_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
            $this->addSql('ALTER TABLE stock_panier_objet ADD CONSTRAINT FK_4E8B5996F77D927C FOREIGN KEY (panier_id) REFERENCES stock_panier (id) ON DELETE CASCADE');
            $this->addSql('ALTER TABLE stock_panier_objet ADD CONSTRAINT FK_4E8B5996F520CF5A FOREIGN KEY (objet_id) REFERENCES stock_objet (id)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS stock_panier_objet');
        $this->addSql('DROP TABLE IF EXISTS stock_panier');
        if ($this->colonne('stock_emprunt_objet', 'raison_emprunt')) {
            $this->addSql('ALTER TABLE stock_emprunt_objet DROP raison_emprunt, DROP lieu_utilisation');
        }
        if ($this->colonne('stock_emprunt', 'memes_raison_et_lieu')) {
            $this->addSql('ALTER TABLE stock_emprunt DROP memes_raison_et_lieu');
        }
    }
}
