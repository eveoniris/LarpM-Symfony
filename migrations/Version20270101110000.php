<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Position des icônes d'un fief sur la Magna Carta, quand le placement automatique ne convient pas.
 */
final class Version20270101110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute territoire.carte_position';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE territoire ADD carte_position JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE territoire DROP carte_position');
    }
}
