<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Contraintes d'unicité du nouveau module stock (migration ciblée, sans synchronisation globale).
 */
final class Version20261220230500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Stock : unicité du numéro de dossier, du couple dossier/objet et du nom de tag';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_emprunt ADD UNIQUE INDEX UNIQ_STOCK_EMPRUNT_NUMERO_DOSSIER (numero_dossier)');
        $this->addSql('ALTER TABLE stock_emprunt_objet ADD UNIQUE INDEX UNIQ_STOCK_EMPRUNT_OBJET_EMPRUNT_OBJET (emprunt_id, objet_id)');
        $this->addSql('ALTER TABLE stock_tag ADD UNIQUE INDEX UNIQ_STOCK_TAG_NOM (nom)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_emprunt DROP INDEX UNIQ_STOCK_EMPRUNT_NUMERO_DOSSIER');
        $this->addSql('ALTER TABLE stock_emprunt_objet DROP INDEX UNIQ_STOCK_EMPRUNT_OBJET_EMPRUNT_OBJET');
        $this->addSql('ALTER TABLE stock_tag DROP INDEX UNIQ_STOCK_TAG_NOM');
    }
}
