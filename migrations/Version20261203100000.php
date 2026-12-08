<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le bon à glisser dans l'enveloppe du joueur était reconnu au libellé de la restauration, ce qui oubliait le repas végétarien.
 */
final class Version20261203100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Restauration : case « bon à mettre dans l\'enveloppe »';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE restauration ADD bon_enveloppe TINYINT(1) DEFAULT 0 NOT NULL');
        // La comparaison ignore les accents et la casse
        $this->addSql(<<<'SQL'
            UPDATE restauration SET bon_enveloppe = 1
            WHERE TRIM(label) LIKE '%REPAS Enfants'
               OR TRIM(label) LIKE '%REPAS Carné'
               OR TRIM(label) LIKE '%REPAS Végétarien'
               OR TRIM(label) LIKE '%Carte de boissons'
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE restauration DROP bon_enveloppe');
    }
}
