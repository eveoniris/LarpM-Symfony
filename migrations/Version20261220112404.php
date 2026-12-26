<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220112404 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout du champ actif aux responsables des localisations du stock.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_localisation_responsable ADD actif TINYINT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_localisation_responsable DROP actif');
    }
}