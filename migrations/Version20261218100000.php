<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Choix de l'identité affichée pour l'expéditeur d'un message (nom, surnom ou les deux).
 *
 * Défaut « surnom » : c'est ce qu'affichait l'en-tête jusqu'ici (Personnage::getPublicName). Les anciens
 * messages gardent leur signature « Envoyé par » déjà présente dans le texte.
 */
final class Version20261218100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "message : affichage_expediteur (nom, surnom, les_deux), « surnom » pour l'existant";
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE message ADD affichage_expediteur VARCHAR(16) DEFAULT 'surnom' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE message DROP affichage_expediteur');
    }
}
