<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Statistiques : archives des chiffres d'un GN.
 */
final class Version20261228100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Statistiques : table statistique_archive';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE statistique_archive (id INT AUTO_INCREMENT NOT NULL, gn_id INT NOT NULL, fige_le DATETIME NOT NULL, donnees JSON NOT NULL, UNIQUE INDEX uniq_statistique_archive_gn (gn_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB',
        );
        $this->addSql('ALTER TABLE statistique_archive ADD CONSTRAINT FK_STATISTIQUE_ARCHIVE_GN FOREIGN KEY (gn_id) REFERENCES gn (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE statistique_archive');
    }
}
