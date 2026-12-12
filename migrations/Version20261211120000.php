<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Report d'XP déclaré à la main : l'indicateur est_declare marque un report sans gain créé par l'application.
 */
final class Version20261211120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'xp_report : colonne est_declare (report déclaré fait à la main)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE xp_report ADD est_declare TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE xp_report DROP est_declare');
    }
}
