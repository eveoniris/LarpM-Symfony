<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'RGPD : exports de données téléchargeables par lien temporaire (table export_donnees)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE export_donnees (id INT UNSIGNED AUTO_INCREMENT NOT NULL, demande_id INT UNSIGNED NOT NULL, token_hash VARCHAR(64) NOT NULL, fichier VARCHAR(255) NOT NULL, cree_le DATETIME NOT NULL, expire_le DATETIME NOT NULL, revoque_le DATETIME DEFAULT NULL, telechargements INT UNSIGNED DEFAULT 0 NOT NULL, dernier_telechargement_le DATETIME DEFAULT NULL, INDEX IDX_E99BD8BC80E95E18 (demande_id), INDEX idx_export_donnees_expire (expire_le), UNIQUE INDEX uniq_export_donnees_token (token_hash), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB',
        );
        $this->addSql('ALTER TABLE export_donnees ADD CONSTRAINT FK_EXPORT_DONNEES_DEMANDE FOREIGN KEY (demande_id) REFERENCES demande_donnees (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE export_donnees');
    }
}
