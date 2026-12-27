<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Fiche objet du stock : caractéristiques (dimensions en cm, masse en kg, couleur) et achat (date, neuf ou occasion,
 * garantie, prix, responsable, facture). Tout est facultatif : les objets existants ne changent pas.
 */
final class Version20261227200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Gestion du stock : caractéristiques et achat des objets';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE stock_objet ADD largeur NUMERIC(8, 1) DEFAULT NULL, ADD longueur NUMERIC(8, 1) DEFAULT NULL, ADD hauteur NUMERIC(8, 1) DEFAULT NULL, ADD masse NUMERIC(9, 3) DEFAULT NULL, ADD couleur VARCHAR(30) DEFAULT NULL, ADD date_achat DATE DEFAULT NULL, ADD type_achat VARCHAR(10) DEFAULT NULL, ADD duree_garantie SMALLINT DEFAULT NULL, ADD prix_achat NUMERIC(10, 2) DEFAULT NULL, ADD responsable_achat_nom VARCHAR(150) DEFAULT NULL, ADD facture VARCHAR(255) DEFAULT NULL, ADD responsable_achat_id INT UNSIGNED DEFAULT NULL, ADD INDEX IDX_DADD50C9DA3DBD0D (responsable_achat_id), ADD CONSTRAINT FK_DADD50C9DA3DBD0D FOREIGN KEY (responsable_achat_id) REFERENCES user (id) ON DELETE SET NULL',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_objet DROP FOREIGN KEY FK_DADD50C9DA3DBD0D');
        $this->addSql(
            'ALTER TABLE stock_objet DROP INDEX IDX_DADD50C9DA3DBD0D, DROP largeur, DROP longueur, DROP hauteur, DROP masse, DROP couleur, DROP date_achat, DROP type_achat, DROP duree_garantie, DROP prix_achat, DROP responsable_achat_nom, DROP facture, DROP responsable_achat_id',
        );
    }
}
