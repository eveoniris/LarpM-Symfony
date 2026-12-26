<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261214214518 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE stock_emprunt (id INT AUTO_INCREMENT NOT NULL, numero_dossier VARCHAR(30) NOT NULL, nom_emprunteur VARCHAR(150) NOT NULL, adresse LONGTEXT DEFAULT NULL, telephone VARCHAR(30) NOT NULL, email VARCHAR(255) DEFAULT NULL, piece_identite VARCHAR(100) DEFAULT NULL, raison_emprunt LONGTEXT NOT NULL, lieu_utilisation LONGTEXT NOT NULL, date_emprunt DATE NOT NULL, date_retour_prevue DATE DEFAULT NULL, date_retour_effective DATE DEFAULT NULL, montant_caution NUMERIC(10, 2) NOT NULL, mode_paiement_caution VARCHAR(40) DEFAULT NULL, caution_rendue VARCHAR(20) DEFAULT NULL, montant_retenu NUMERIC(10, 2) DEFAULT NULL, statut_dossier VARCHAR(30) NOT NULL, commentaire LONGTEXT DEFAULT NULL, responsable_pret_sortie_id INT UNSIGNED NOT NULL, responsable_pret_retour_id INT UNSIGNED NOT NULL, INDEX IDX_2FE6617434064D7B (responsable_pret_sortie_id), INDEX IDX_2FE66174D0A29737 (responsable_pret_retour_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE stock_emprunt_objet (id INT AUTO_INCREMENT NOT NULL, quantite_empruntee INT NOT NULL, quantite_retournee INT NOT NULL, commentaire LONGTEXT DEFAULT NULL, emprunt_id INT NOT NULL, objet_id INT NOT NULL, INDEX IDX_3811AEB7AE7FEF94 (emprunt_id), INDEX IDX_3811AEB7F520CF5A (objet_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE stock_localisation (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, code VARCHAR(20) NOT NULL, description LONGTEXT DEFAULT NULL, actif TINYINT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE stock_objet (id INT AUTO_INCREMENT NOT NULL, numero VARCHAR(45) NOT NULL, nom VARCHAR(100) NOT NULL, nature VARCHAR(10) NOT NULL, description LONGTEXT DEFAULT NULL, photo VARCHAR(255) DEFAULT NULL, sous_rangement VARCHAR(100) DEFAULT NULL, statut VARCHAR(20) NOT NULL, etat VARCHAR(30) NOT NULL, commentaire LONGTEXT DEFAULT NULL, proprietaire VARCHAR(100) NOT NULL, nombre INT NOT NULL, unite VARCHAR(20) NOT NULL, empruntable TINYINT NOT NULL, last_stock DATE DEFAULT NULL, creation_date DATE NOT NULL, localisation_id INT NOT NULL, rangement_id INT DEFAULT NULL, INDEX IDX_DADD50C9C68BE09C (localisation_id), INDEX IDX_DADD50C9A4DEB784 (rangement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE stock_objet_stock_tag (stock_objet_id INT NOT NULL, stock_tag_id INT NOT NULL, INDEX IDX_5C28F8D3BAE69B18 (stock_objet_id), INDEX IDX_5C28F8D370F4B187 (stock_tag_id), PRIMARY KEY (stock_objet_id, stock_tag_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE stock_rangement (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, code VARCHAR(20) NOT NULL, description LONGTEXT DEFAULT NULL, actif TINYINT NOT NULL, localisation_id INT NOT NULL, INDEX IDX_86C9C4EC68BE09C (localisation_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE stock_tag (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(50) NOT NULL, description LONGTEXT DEFAULT NULL, actif TINYINT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE stock_emprunt ADD CONSTRAINT FK_2FE6617434064D7B FOREIGN KEY (responsable_pret_sortie_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE stock_emprunt ADD CONSTRAINT FK_2FE66174D0A29737 FOREIGN KEY (responsable_pret_retour_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE stock_emprunt_objet ADD CONSTRAINT FK_3811AEB7AE7FEF94 FOREIGN KEY (emprunt_id) REFERENCES stock_emprunt (id)');
        $this->addSql('ALTER TABLE stock_emprunt_objet ADD CONSTRAINT FK_3811AEB7F520CF5A FOREIGN KEY (objet_id) REFERENCES stock_objet (id)');
        $this->addSql('ALTER TABLE stock_objet ADD CONSTRAINT FK_DADD50C9C68BE09C FOREIGN KEY (localisation_id) REFERENCES stock_localisation (id)');
        $this->addSql('ALTER TABLE stock_objet ADD CONSTRAINT FK_DADD50C9A4DEB784 FOREIGN KEY (rangement_id) REFERENCES stock_rangement (id)');
        $this->addSql('ALTER TABLE stock_objet_stock_tag ADD CONSTRAINT FK_5C28F8D3BAE69B18 FOREIGN KEY (stock_objet_id) REFERENCES stock_objet (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE stock_objet_stock_tag ADD CONSTRAINT FK_5C28F8D370F4B187 FOREIGN KEY (stock_tag_id) REFERENCES stock_tag (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE stock_rangement ADD CONSTRAINT FK_86C9C4EC68BE09C FOREIGN KEY (localisation_id) REFERENCES stock_localisation (id)');
        
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE stock_emprunt DROP FOREIGN KEY FK_2FE6617434064D7B');
        $this->addSql('ALTER TABLE stock_emprunt DROP FOREIGN KEY FK_2FE66174D0A29737');
        $this->addSql('ALTER TABLE stock_emprunt_objet DROP FOREIGN KEY FK_3811AEB7AE7FEF94');
        $this->addSql('ALTER TABLE stock_emprunt_objet DROP FOREIGN KEY FK_3811AEB7F520CF5A');
        $this->addSql('ALTER TABLE stock_objet DROP FOREIGN KEY FK_DADD50C9C68BE09C');
        $this->addSql('ALTER TABLE stock_objet DROP FOREIGN KEY FK_DADD50C9A4DEB784');
        $this->addSql('ALTER TABLE stock_objet_stock_tag DROP FOREIGN KEY FK_5C28F8D3BAE69B18');
        $this->addSql('ALTER TABLE stock_objet_stock_tag DROP FOREIGN KEY FK_5C28F8D370F4B187');
        $this->addSql('ALTER TABLE stock_rangement DROP FOREIGN KEY FK_86C9C4EC68BE09C');
        $this->addSql('DROP TABLE stock_emprunt');
        $this->addSql('DROP TABLE stock_emprunt_objet');
        $this->addSql('DROP TABLE stock_localisation');
        $this->addSql('DROP TABLE stock_objet');
        $this->addSql('DROP TABLE stock_objet_stock_tag');
        $this->addSql('DROP TABLE stock_rangement');
        $this->addSql('DROP TABLE stock_tag');
        
    }
}
