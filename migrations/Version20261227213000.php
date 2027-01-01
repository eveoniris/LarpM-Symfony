<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Historique des fiches objets du stock : qui a créé ou modifié la fiche, et quand.
 */
final class Version20261227213000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Gestion du stock : auteur et date des créations et modifications d’objets';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE stock_historique (id INT AUTO_INCREMENT NOT NULL, date DATETIME NOT NULL, action VARCHAR(20) NOT NULL, objet_id INT NOT NULL, utilisateur_id INT UNSIGNED DEFAULT NULL, INDEX IDX_43F62240F520CF5A (objet_id), INDEX IDX_43F62240FB88E14F (utilisateur_id), PRIMARY KEY (id), CONSTRAINT FK_43F62240F520CF5A FOREIGN KEY (objet_id) REFERENCES stock_objet (id) ON DELETE CASCADE, CONSTRAINT FK_43F62240FB88E14F FOREIGN KEY (utilisateur_id) REFERENCES user (id) ON DELETE SET NULL) DEFAULT CHARACTER SET utf8mb4',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE stock_historique');
    }
}
