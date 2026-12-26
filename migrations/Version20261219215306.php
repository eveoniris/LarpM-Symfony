<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219215306 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Suppression du responsable de retour directement sur le dossier d’emprunt.';
    }

    public function up(Schema $schema): void
    {
        // Suppression de la clé étrangère.
        $this->addSql(
            'ALTER TABLE stock_emprunt DROP FOREIGN KEY `FK_2FE66174D0A29737`'
        );

        // Suppression de l’index associé.
        $this->addSql(
            'DROP INDEX IDX_2FE66174D0A29737 ON stock_emprunt'
        );

        // Suppression de l’ancienne colonne.
        $this->addSql(
            'ALTER TABLE stock_emprunt DROP responsable_pret_retour_id'
        );
    }

    public function down(Schema $schema): void
    {
        // Rétablissement de la colonne.
        $this->addSql(
            'ALTER TABLE stock_emprunt ADD responsable_pret_retour_id INT UNSIGNED DEFAULT NULL'
        );

        // Rétablissement de l’index.
        $this->addSql(
            'CREATE INDEX IDX_2FE66174D0A29737 ON stock_emprunt (responsable_pret_retour_id)'
        );

        // Rétablissement de la clé étrangère.
        $this->addSql(
            'ALTER TABLE stock_emprunt ADD CONSTRAINT `FK_2FE66174D0A29737` FOREIGN KEY (responsable_pret_retour_id) REFERENCES user (id) ON UPDATE NO ACTION ON DELETE NO ACTION'
        );
    }
}
