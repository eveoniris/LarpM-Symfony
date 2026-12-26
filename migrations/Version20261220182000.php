<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220182000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout quantite regularisee aux lignes empruntees du stock';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_emprunt_objet ADD quantite_regularisee INT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_emprunt_objet DROP quantite_regularisee');
    }
}