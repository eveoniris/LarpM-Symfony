<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'RGPD : registre des demandes de données personnelles (table demande_donnees)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE demande_donnees (id INT UNSIGNED AUTO_INCREMENT NOT NULL, user_id INT UNSIGNED DEFAULT NULL, traitee_par_id INT UNSIGNED DEFAULT NULL, identifiant_pseudonyme VARCHAR(64) NOT NULL, type VARCHAR(30) NOT NULL, statut VARCHAR(30) NOT NULL, perimetre JSON NOT NULL, demandee_le DATETIME NOT NULL, confirmee_le DATETIME DEFAULT NULL, echeance_le DATETIME NOT NULL, executee_le DATETIME DEFAULT NULL, relance_le DATETIME DEFAULT NULL, motif_refus LONGTEXT DEFAULT NULL, rapport JSON DEFAULT NULL, INDEX IDX_DEMANDE_DONNEES_USER (user_id), INDEX IDX_DEMANDE_DONNEES_TRAITEE_PAR (traitee_par_id), INDEX idx_demande_donnees_statut (statut), INDEX idx_demande_donnees_echeance (echeance_le), INDEX idx_demande_donnees_relance (relance_le), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB',
        );
        $this->addSql('ALTER TABLE demande_donnees ADD CONSTRAINT FK_DEMANDE_DONNEES_USER FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE demande_donnees ADD CONSTRAINT FK_DEMANDE_DONNEES_TRAITEE_PAR FOREIGN KEY (traitee_par_id) REFERENCES user (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE demande_donnees');
    }
}
