<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Visibilité de chaque lien de filiation (parent 1 et parent 2) : PUBLIC (comportement actuel), SECRET ou SCENARISTE.
 */
final class Version20261217100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'personnages_lignee : parent1_visibilite et parent2_visibilite (PUBLIC par défaut)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE personnages_lignee ADD parent1_visibilite VARCHAR(20) DEFAULT 'PUBLIC' NOT NULL, ADD parent2_visibilite VARCHAR(20) DEFAULT 'PUBLIC' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE personnages_lignee DROP parent1_visibilite, DROP parent2_visibilite');
    }
}
