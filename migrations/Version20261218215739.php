<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218215739 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création de la relation entre les localisations de stock et leurs responsables.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE stock_localisation_responsable (id INT AUTO_INCREMENT NOT NULL, localisation_id INT NOT NULL, responsable_id INT UNSIGNED NOT NULL, INDEX IDX_C35636EBC68BE09C (localisation_id), INDEX IDX_C35636EB53C59D72 (responsable_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('ALTER TABLE stock_localisation_responsable ADD CONSTRAINT FK_C35636EBC68BE09C FOREIGN KEY (localisation_id) REFERENCES stock_localisation (id)');

        $this->addSql('ALTER TABLE stock_localisation_responsable ADD CONSTRAINT FK_C35636EB53C59D72 FOREIGN KEY (responsable_id) REFERENCES user (id)');

        $this->addSql('CREATE UNIQUE INDEX UNIQ_STOCK_LOC_RESP ON stock_localisation_responsable (localisation_id, responsable_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE stock_localisation_responsable');
    }
}
