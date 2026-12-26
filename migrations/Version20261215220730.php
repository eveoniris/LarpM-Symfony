<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215220730 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création des tables de gestion des retours du stock et modification du responsable de retour des emprunts.';
    }

    public function up(Schema $schema): void
    {
        // Création des retours
        $this->addSql('CREATE TABLE stock_retour (id INT AUTO_INCREMENT NOT NULL, date_retour DATE NOT NULL, commentaire LONGTEXT DEFAULT NULL, responsable_id INT UNSIGNED NOT NULL, emprunt_id INT NOT NULL, INDEX IDX_274901B753C59D72 (responsable_id), INDEX IDX_274901B7AE7FEF94 (emprunt_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

        // Création des lignes de retour
        $this->addSql('CREATE TABLE stock_retour_objet (id INT AUTO_INCREMENT NOT NULL, quantite INT NOT NULL, etat_reception VARCHAR(30) NOT NULL, commentaire LONGTEXT DEFAULT NULL, emprunt_objet_id INT NOT NULL, retour_id INT NOT NULL, INDEX IDX_2D44ED0B5D54A60D (emprunt_objet_id), INDEX IDX_2D44ED0B28D6031F (retour_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

        // Relations de stock_retour
        $this->addSql('ALTER TABLE stock_retour ADD CONSTRAINT FK_274901B753C59D72 FOREIGN KEY (responsable_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE stock_retour ADD CONSTRAINT FK_274901B7AE7FEF94 FOREIGN KEY (emprunt_id) REFERENCES stock_emprunt (id)');

        // Relations de stock_retour_objet
        $this->addSql('ALTER TABLE stock_retour_objet ADD CONSTRAINT FK_2D44ED0B5D54A60D FOREIGN KEY (emprunt_objet_id) REFERENCES stock_emprunt_objet (id)');
        $this->addSql('ALTER TABLE stock_retour_objet ADD CONSTRAINT FK_2D44ED0B28D6031F FOREIGN KEY (retour_id) REFERENCES stock_retour (id)');

        // Le responsable du retour est facultatif tant que le matériel n'est pas restitué
        $this->addSql('ALTER TABLE stock_emprunt CHANGE responsable_pret_retour_id responsable_pret_retour_id INT UNSIGNED DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // Rétablissement de la colonne d'origine
        $this->addSql('ALTER TABLE stock_emprunt CHANGE responsable_pret_retour_id responsable_pret_retour_id INT UNSIGNED NOT NULL');

        // Suppression des relations
        $this->addSql('ALTER TABLE stock_retour_objet DROP FOREIGN KEY FK_2D44ED0B5D54A60D');
        $this->addSql('ALTER TABLE stock_retour_objet DROP FOREIGN KEY FK_2D44ED0B28D6031F');
        $this->addSql('ALTER TABLE stock_retour DROP FOREIGN KEY FK_274901B753C59D72');
        $this->addSql('ALTER TABLE stock_retour DROP FOREIGN KEY FK_274901B7AE7FEF94');

        // Suppression des tables
        $this->addSql('DROP TABLE stock_retour_objet');
        $this->addSql('DROP TABLE stock_retour');
    }
}
