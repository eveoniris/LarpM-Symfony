<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Liste fermée des restrictions alimentaires : code (AUCUNE, AUTRE), catégorie, ordre d'affichage, valeur active,
 * et date de confirmation par l'utilisateur. Les valeurs existantes restent actives jusqu'à la reprise des données.
 */
final class Version20261209100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Restrictions alimentaires : code, catégorie, ordre, actif ; user.restrictions_saisies_le';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE restriction
                ADD code VARCHAR(32) DEFAULT NULL,
                ADD categorie VARCHAR(40) DEFAULT NULL,
                ADD ordre INT DEFAULT 0 NOT NULL,
                ADD actif TINYINT(1) DEFAULT 1 NOT NULL
            SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_7A999BCE77153098 ON restriction (code)');
        $this->addSql('ALTER TABLE user ADD restrictions_saisies_le DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_7A999BCE77153098 ON restriction');
        $this->addSql('ALTER TABLE restriction DROP code, DROP categorie, DROP ordre, DROP actif');
        $this->addSql('ALTER TABLE user DROP restrictions_saisies_le');
    }
}
