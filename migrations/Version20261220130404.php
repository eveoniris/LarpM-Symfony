<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220130404 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout unicite numero objets stock';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX UNIQ_STOCK_OBJET_NUMERO ON stock_objet (numero)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_STOCK_OBJET_NUMERO ON stock_objet');
    }
}