<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index sur le type et la date de log_action';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_log_action_type ON log_action (type)');
        $this->addSql('CREATE INDEX idx_log_action_date ON log_action (date)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_log_action_type ON log_action');
        $this->addSql('DROP INDEX idx_log_action_date ON log_action');
    }
}
