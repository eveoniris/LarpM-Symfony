<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Module « Gestion du stock » (/gestion-stock) : toutes ses tables, préfixées stock_.
 *
 * Remplace les migrations de développement du module (Version20261214214518 à Version20261226210000), jamais jouées
 * en production. Supprimer un compte ne bloque pas : son nom disparaît des dossiers, retours, mouvements et demandes
 * (SET NULL), et ses associations de responsable sont supprimées (CASCADE).
 */
final class Version20261227150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Gestion du stock : création des tables du module';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            (bool) $this->connection->fetchOne("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_objet'"),
            'Les tables du stock existent déjà (anciennes migrations de développement) : recréez la base de développement ou convertissez-la.',
        );

        $this->addSql(
            'CREATE TABLE stock_localisation (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, code VARCHAR(20) NOT NULL, description LONGTEXT DEFAULT NULL, actif TINYINT NOT NULL, UNIQUE INDEX UNIQ_STOCK_LOCALISATION_CODE (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE stock_rangement (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, code VARCHAR(20) NOT NULL, description LONGTEXT DEFAULT NULL, actif TINYINT NOT NULL, localisation_id INT NOT NULL, INDEX IDX_86C9C4EC68BE09C (localisation_id), UNIQUE INDEX UNIQ_STOCK_RANGEMENT_LOCALISATION_CODE (localisation_id, code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE stock_tag (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(50) NOT NULL, description LONGTEXT DEFAULT NULL, actif TINYINT NOT NULL, UNIQUE INDEX UNIQ_STOCK_TAG_NOM (nom), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE stock_objet (id INT AUTO_INCREMENT NOT NULL, numero VARCHAR(45) NOT NULL, nom VARCHAR(100) NOT NULL, nature VARCHAR(10) NOT NULL, description LONGTEXT DEFAULT NULL, photo VARCHAR(255) DEFAULT NULL, sous_rangement VARCHAR(100) DEFAULT NULL, statut VARCHAR(20) NOT NULL, etat VARCHAR(30) NOT NULL, commentaire LONGTEXT DEFAULT NULL, proprietaire VARCHAR(100) NOT NULL, nombre INT NOT NULL, unite VARCHAR(20) NOT NULL, empruntable TINYINT NOT NULL, last_stock DATE DEFAULT NULL, creation_date DATE NOT NULL, localisation_id INT NOT NULL, rangement_id INT DEFAULT NULL, INDEX IDX_DADD50C9C68BE09C (localisation_id), INDEX IDX_DADD50C9A4DEB784 (rangement_id), UNIQUE INDEX UNIQ_STOCK_OBJET_NUMERO (numero), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE stock_objet_stock_tag (stock_objet_id INT NOT NULL, stock_tag_id INT NOT NULL, INDEX IDX_5C28F8D3BAE69B18 (stock_objet_id), INDEX IDX_5C28F8D370F4B187 (stock_tag_id), PRIMARY KEY (stock_objet_id, stock_tag_id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE stock_localisation_responsable (id INT AUTO_INCREMENT NOT NULL, actif TINYINT DEFAULT 1 NOT NULL, localisation_id INT NOT NULL, responsable_id INT UNSIGNED NOT NULL, INDEX IDX_C35636EBC68BE09C (localisation_id), INDEX IDX_C35636EB53C59D72 (responsable_id), UNIQUE INDEX UNIQ_STOCK_LOC_RESP (localisation_id, responsable_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE stock_mouvement (id INT AUTO_INCREMENT NOT NULL, quantite INT NOT NULL, date_mouvement DATETIME NOT NULL, commentaire LONGTEXT DEFAULT NULL, objet_origine_id INT NOT NULL, objet_destination_id INT NOT NULL, localisation_origine_id INT NOT NULL, localisation_destination_id INT NOT NULL, rangement_origine_id INT DEFAULT NULL, rangement_destination_id INT DEFAULT NULL, responsable_id INT UNSIGNED DEFAULT NULL, INDEX IDX_C3CC1AD6D3990BF4 (objet_origine_id), INDEX IDX_C3CC1AD6B0E2F197 (objet_destination_id), INDEX IDX_C3CC1AD6C3FF2F4A (localisation_origine_id), INDEX IDX_C3CC1AD65C1BFA47 (localisation_destination_id), INDEX IDX_C3CC1AD635626F84 (rangement_origine_id), INDEX IDX_C3CC1AD62A224DCC (rangement_destination_id), INDEX IDX_C3CC1AD653C59D72 (responsable_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE stock_emprunt (id INT AUTO_INCREMENT NOT NULL, numero_dossier VARCHAR(30) NOT NULL, nom_emprunteur VARCHAR(150) NOT NULL, adresse LONGTEXT DEFAULT NULL, telephone VARCHAR(30) NOT NULL, email VARCHAR(255) DEFAULT NULL, piece_identite VARCHAR(100) DEFAULT NULL, raison_emprunt LONGTEXT NOT NULL, lieu_utilisation LONGTEXT NOT NULL, date_emprunt DATE NOT NULL, date_retour_prevue DATE DEFAULT NULL, date_retour_effective DATE DEFAULT NULL, montant_caution NUMERIC(10, 2) NOT NULL, mode_paiement_caution VARCHAR(40) DEFAULT NULL, caution_rendue VARCHAR(20) DEFAULT NULL, montant_retenu NUMERIC(10, 2) DEFAULT NULL, statut_dossier VARCHAR(30) NOT NULL, commentaire LONGTEXT DEFAULT NULL, memes_raison_et_lieu TINYINT DEFAULT 1 NOT NULL, responsable_sortie_nom VARCHAR(150) DEFAULT NULL, responsable_pret_sortie_id INT UNSIGNED DEFAULT NULL, INDEX IDX_2FE6617434064D7B (responsable_pret_sortie_id), UNIQUE INDEX UNIQ_STOCK_EMPRUNT_NUMERO_DOSSIER (numero_dossier), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE stock_emprunt_objet (id INT AUTO_INCREMENT NOT NULL, quantite_empruntee INT NOT NULL, quantite_retournee INT NOT NULL, quantite_regularisee INT DEFAULT 0 NOT NULL, commentaire LONGTEXT DEFAULT NULL, raison_emprunt LONGTEXT DEFAULT NULL, lieu_utilisation LONGTEXT DEFAULT NULL, emprunt_id INT NOT NULL, objet_id INT NOT NULL, INDEX IDX_3811AEB7AE7FEF94 (emprunt_id), INDEX IDX_3811AEB7F520CF5A (objet_id), UNIQUE INDEX UNIQ_STOCK_EMPRUNT_OBJET_EMPRUNT_OBJET (emprunt_id, objet_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE stock_retour (id INT AUTO_INCREMENT NOT NULL, date_retour DATE NOT NULL, commentaire LONGTEXT DEFAULT NULL, responsable_id INT UNSIGNED DEFAULT NULL, emprunt_id INT NOT NULL, INDEX IDX_274901B753C59D72 (responsable_id), INDEX IDX_274901B7AE7FEF94 (emprunt_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE stock_retour_objet (id INT AUTO_INCREMENT NOT NULL, quantite INT NOT NULL, etat_reception VARCHAR(30) NOT NULL, commentaire LONGTEXT DEFAULT NULL, emprunt_objet_id INT NOT NULL, retour_id INT NOT NULL, INDEX IDX_2D44ED0B5D54A60D (emprunt_objet_id), INDEX IDX_2D44ED0B28D6031F (retour_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE stock_panier (id INT AUTO_INCREMENT NOT NULL, statut VARCHAR(20) NOT NULL, numero_demande VARCHAR(30) DEFAULT NULL, date_creation DATETIME NOT NULL, date_demande DATETIME DEFAULT NULL, nom_emprunteur VARCHAR(150) DEFAULT NULL, adresse LONGTEXT DEFAULT NULL, telephone VARCHAR(30) DEFAULT NULL, email VARCHAR(255) DEFAULT NULL, piece_identite VARCHAR(100) DEFAULT NULL, date_retour_prevue DATE DEFAULT NULL, memes_raison_et_lieu TINYINT DEFAULT 1 NOT NULL, raison_emprunt LONGTEXT DEFAULT NULL, lieu_utilisation LONGTEXT DEFAULT NULL, commentaire LONGTEXT DEFAULT NULL, motif_refus LONGTEXT DEFAULT NULL, date_traitement DATETIME DEFAULT NULL, utilisateur_id INT UNSIGNED DEFAULT NULL, traite_par_id INT UNSIGNED DEFAULT NULL, emprunt_id INT DEFAULT NULL, INDEX IDX_EEEADF64FB88E14F (utilisateur_id), INDEX IDX_EEEADF64167FABE8 (traite_par_id), INDEX IDX_EEEADF64AE7FEF94 (emprunt_id), UNIQUE INDEX UNIQ_STOCK_PANIER_NUMERO_DEMANDE (numero_demande), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE stock_panier_objet (id INT AUTO_INCREMENT NOT NULL, quantite INT NOT NULL, raison_emprunt LONGTEXT DEFAULT NULL, lieu_utilisation LONGTEXT DEFAULT NULL, panier_id INT NOT NULL, objet_id INT NOT NULL, INDEX IDX_4E8B5996F77D927C (panier_id), INDEX IDX_4E8B5996F520CF5A (objet_id), UNIQUE INDEX UNIQ_STOCK_PANIER_OBJET_PANIER_OBJET (panier_id, objet_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );

        $this->addSql('ALTER TABLE stock_rangement ADD CONSTRAINT FK_86C9C4EC68BE09C FOREIGN KEY (localisation_id) REFERENCES stock_localisation (id)');
        $this->addSql('ALTER TABLE stock_objet ADD CONSTRAINT FK_DADD50C9C68BE09C FOREIGN KEY (localisation_id) REFERENCES stock_localisation (id)');
        $this->addSql('ALTER TABLE stock_objet ADD CONSTRAINT FK_DADD50C9A4DEB784 FOREIGN KEY (rangement_id) REFERENCES stock_rangement (id)');
        $this->addSql('ALTER TABLE stock_objet_stock_tag ADD CONSTRAINT FK_5C28F8D3BAE69B18 FOREIGN KEY (stock_objet_id) REFERENCES stock_objet (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE stock_objet_stock_tag ADD CONSTRAINT FK_5C28F8D370F4B187 FOREIGN KEY (stock_tag_id) REFERENCES stock_tag (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE stock_localisation_responsable ADD CONSTRAINT FK_C35636EBC68BE09C FOREIGN KEY (localisation_id) REFERENCES stock_localisation (id)');
        $this->addSql('ALTER TABLE stock_localisation_responsable ADD CONSTRAINT FK_C35636EB53C59D72 FOREIGN KEY (responsable_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD6D3990BF4 FOREIGN KEY (objet_origine_id) REFERENCES stock_objet (id)');
        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD6B0E2F197 FOREIGN KEY (objet_destination_id) REFERENCES stock_objet (id)');
        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD6C3FF2F4A FOREIGN KEY (localisation_origine_id) REFERENCES stock_localisation (id)');
        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD65C1BFA47 FOREIGN KEY (localisation_destination_id) REFERENCES stock_localisation (id)');
        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD635626F84 FOREIGN KEY (rangement_origine_id) REFERENCES stock_rangement (id)');
        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD62A224DCC FOREIGN KEY (rangement_destination_id) REFERENCES stock_rangement (id)');
        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD653C59D72 FOREIGN KEY (responsable_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE stock_emprunt ADD CONSTRAINT FK_2FE6617434064D7B FOREIGN KEY (responsable_pret_sortie_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE stock_emprunt_objet ADD CONSTRAINT FK_3811AEB7AE7FEF94 FOREIGN KEY (emprunt_id) REFERENCES stock_emprunt (id)');
        $this->addSql('ALTER TABLE stock_emprunt_objet ADD CONSTRAINT FK_3811AEB7F520CF5A FOREIGN KEY (objet_id) REFERENCES stock_objet (id)');
        $this->addSql('ALTER TABLE stock_retour ADD CONSTRAINT FK_274901B753C59D72 FOREIGN KEY (responsable_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE stock_retour ADD CONSTRAINT FK_274901B7AE7FEF94 FOREIGN KEY (emprunt_id) REFERENCES stock_emprunt (id)');
        $this->addSql('ALTER TABLE stock_retour_objet ADD CONSTRAINT FK_2D44ED0B5D54A60D FOREIGN KEY (emprunt_objet_id) REFERENCES stock_emprunt_objet (id)');
        $this->addSql('ALTER TABLE stock_retour_objet ADD CONSTRAINT FK_2D44ED0B28D6031F FOREIGN KEY (retour_id) REFERENCES stock_retour (id)');
        $this->addSql('ALTER TABLE stock_panier ADD CONSTRAINT FK_EEEADF64FB88E14F FOREIGN KEY (utilisateur_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE stock_panier ADD CONSTRAINT FK_EEEADF64167FABE8 FOREIGN KEY (traite_par_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE stock_panier ADD CONSTRAINT FK_EEEADF64AE7FEF94 FOREIGN KEY (emprunt_id) REFERENCES stock_emprunt (id)');
        $this->addSql('ALTER TABLE stock_panier_objet ADD CONSTRAINT FK_4E8B5996F77D927C FOREIGN KEY (panier_id) REFERENCES stock_panier (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE stock_panier_objet ADD CONSTRAINT FK_4E8B5996F520CF5A FOREIGN KEY (objet_id) REFERENCES stock_objet (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE stock_panier_objet');
        $this->addSql('DROP TABLE stock_panier');
        $this->addSql('DROP TABLE stock_retour_objet');
        $this->addSql('DROP TABLE stock_retour');
        $this->addSql('DROP TABLE stock_emprunt_objet');
        $this->addSql('DROP TABLE stock_emprunt');
        $this->addSql('DROP TABLE stock_mouvement');
        $this->addSql('DROP TABLE stock_localisation_responsable');
        $this->addSql('DROP TABLE stock_objet_stock_tag');
        $this->addSql('DROP TABLE stock_objet');
        $this->addSql('DROP TABLE stock_tag');
        $this->addSql('DROP TABLE stock_rangement');
        $this->addSql('DROP TABLE stock_localisation');
    }
}
