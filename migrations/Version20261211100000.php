<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Table des anomalies de personnages, recalculée chaque jour par app:anomalies:calculer (page /admin/anomalies).
 */
final class Version20261211100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Anomalies de personnages : table personnage_anomalie';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE personnage_anomalie (
                id INT UNSIGNED AUTO_INCREMENT NOT NULL,
                personnage_id INT NOT NULL,
                code VARCHAR(10) NOT NULL,
                detail VARCHAR(255) NOT NULL,
                attendu INT DEFAULT NULL,
                reel INT DEFAULT NULL,
                calcule_le DATETIME NOT NULL,
                INDEX idx_personnage_anomalie_code (code),
                INDEX IDX_6718E325E315342 (personnage_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            SQL);
        $this->addSql('ALTER TABLE personnage_anomalie ADD CONSTRAINT FK_PERSONNAGE_ANOMALIE_PERSONNAGE FOREIGN KEY (personnage_id) REFERENCES personnage (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE personnage_anomalie');
    }
}
