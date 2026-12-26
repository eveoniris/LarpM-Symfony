<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215224649 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création de la table des mouvements du nouveau module de stock.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE stock_mouvement (id INT AUTO_INCREMENT NOT NULL, quantite INT NOT NULL, date_mouvement DATETIME NOT NULL, commentaire LONGTEXT DEFAULT NULL, objet_origine_id INT NOT NULL, objet_destination_id INT NOT NULL, localisation_origine_id INT NOT NULL, localisation_destination_id INT NOT NULL, rangement_origine_id INT DEFAULT NULL, rangement_destination_id INT DEFAULT NULL, responsable_id INT UNSIGNED NOT NULL, INDEX IDX_C3CC1AD6D3990BF4 (objet_origine_id), INDEX IDX_C3CC1AD6B0E2F197 (objet_destination_id), INDEX IDX_C3CC1AD6C3FF2F4A (localisation_origine_id), INDEX IDX_C3CC1AD65C1BFA47 (localisation_destination_id), INDEX IDX_C3CC1AD635626F84 (rangement_origine_id), INDEX IDX_C3CC1AD62A224DCC (rangement_destination_id), INDEX IDX_C3CC1AD653C59D72 (responsable_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD6D3990BF4 FOREIGN KEY (objet_origine_id) REFERENCES stock_objet (id)');
        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD6B0E2F197 FOREIGN KEY (objet_destination_id) REFERENCES stock_objet (id)');
        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD6C3FF2F4A FOREIGN KEY (localisation_origine_id) REFERENCES stock_localisation (id)');
        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD65C1BFA47 FOREIGN KEY (localisation_destination_id) REFERENCES stock_localisation (id)');
        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD635626F84 FOREIGN KEY (rangement_origine_id) REFERENCES stock_rangement (id)');
        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD62A224DCC FOREIGN KEY (rangement_destination_id) REFERENCES stock_rangement (id)');
        $this->addSql('ALTER TABLE stock_mouvement ADD CONSTRAINT FK_C3CC1AD653C59D72 FOREIGN KEY (responsable_id) REFERENCES user (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_mouvement DROP FOREIGN KEY FK_C3CC1AD6D3990BF4');
        $this->addSql('ALTER TABLE stock_mouvement DROP FOREIGN KEY FK_C3CC1AD6B0E2F197');
        $this->addSql('ALTER TABLE stock_mouvement DROP FOREIGN KEY FK_C3CC1AD6C3FF2F4A');
        $this->addSql('ALTER TABLE stock_mouvement DROP FOREIGN KEY FK_C3CC1AD65C1BFA47');
        $this->addSql('ALTER TABLE stock_mouvement DROP FOREIGN KEY FK_C3CC1AD635626F84');
        $this->addSql('ALTER TABLE stock_mouvement DROP FOREIGN KEY FK_C3CC1AD62A224DCC');
        $this->addSql('ALTER TABLE stock_mouvement DROP FOREIGN KEY FK_C3CC1AD653C59D72');

        $this->addSql('DROP TABLE stock_mouvement');
    }
}
