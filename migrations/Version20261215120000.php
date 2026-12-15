<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'RGPD : suivi du nettoyage fait par les scénaristes notifiés (table demande_donnees_scenariste)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE demande_donnees_scenariste (id INT UNSIGNED AUTO_INCREMENT NOT NULL, demande_id INT UNSIGNED NOT NULL, scenariste_id INT UNSIGNED DEFAULT NULL, resume LONGTEXT NOT NULL, notifie_le DATETIME NOT NULL, nettoyage_fait_le DATETIME DEFAULT NULL, rappel_le DATETIME DEFAULT NULL, INDEX IDX_55D2919380E95E18 (demande_id), INDEX IDX_55D291931674CEC6 (scenariste_id), UNIQUE INDEX uniq_demande_donnees_scenariste (demande_id, scenariste_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB',
        );
        $this->addSql('ALTER TABLE demande_donnees_scenariste ADD CONSTRAINT FK_DDS_DEMANDE FOREIGN KEY (demande_id) REFERENCES demande_donnees (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE demande_donnees_scenariste ADD CONSTRAINT FK_DDS_SCENARISTE FOREIGN KEY (scenariste_id) REFERENCES user (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE demande_donnees_scenariste');
    }
}
