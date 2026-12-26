<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220123815 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout des contraintes d’unicité sur les codes des localisations et rangements du stock.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX UNIQ_STOCK_LOCALISATION_CODE ON stock_localisation (code)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_STOCK_RANGEMENT_LOCALISATION_CODE ON stock_rangement (localisation_id, code)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_STOCK_LOCALISATION_CODE ON stock_localisation');
        $this->addSql('DROP INDEX UNIQ_STOCK_RANGEMENT_LOCALISATION_CODE ON stock_rangement');
    }
}