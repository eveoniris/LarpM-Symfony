<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Messages importants : signalés par un bandeau tant qu'ils ne sont pas lus.
 */
final class Version20261214100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'message : colonne important';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE message ADD important TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE message DROP important');
    }
}
