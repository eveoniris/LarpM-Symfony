<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Gestion du stock : nom libre du responsable d'un retour (personne sans compte sur le site).
 */
final class Version20261228230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Gestion du stock : nom libre du responsable de retour';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_retour ADD responsable_nom VARCHAR(150) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_retour DROP responsable_nom');
    }
}
