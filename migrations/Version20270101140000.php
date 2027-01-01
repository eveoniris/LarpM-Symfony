<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Gestion du stock (RGPD) : compte de l'emprunteur et date de clôture, pour savoir quand effacer ses coordonnées.
 */
final class Version20270101140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Gestion du stock : compte de l\'emprunteur et date de clôture des dossiers (RGPD)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_emprunt ADD date_cloture DATE DEFAULT NULL, ADD emprunteur_id INT UNSIGNED DEFAULT NULL');
        $this->addSql('ALTER TABLE stock_emprunt ADD CONSTRAINT FK_2FE66174F0840037 FOREIGN KEY (emprunteur_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_2FE66174F0840037 ON stock_emprunt (emprunteur_id)');
        $this->addSql('ALTER TABLE stock_panier ADD emprunteur_id INT UNSIGNED DEFAULT NULL');
        $this->addSql('ALTER TABLE stock_panier ADD CONSTRAINT FK_EEEADF64F0840037 FOREIGN KEY (emprunteur_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_EEEADF64F0840037 ON stock_panier (emprunteur_id)');

        $this->addSql("UPDATE stock_emprunt SET date_cloture = COALESCE(date_retour_effective, CURRENT_DATE()) WHERE statut_dossier = 'Clôturé'");
        $this->addSql('UPDATE stock_panier SET emprunteur_id = utilisateur_id WHERE nom_emprunteur IS NOT NULL');
        $this->addSql('UPDATE stock_emprunt e JOIN stock_panier p ON p.emprunt_id = e.id SET e.emprunteur_id = p.emprunteur_id');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_emprunt DROP FOREIGN KEY FK_2FE66174F0840037');
        $this->addSql('ALTER TABLE stock_emprunt DROP INDEX IDX_2FE66174F0840037, DROP date_cloture, DROP emprunteur_id');
        $this->addSql('ALTER TABLE stock_panier DROP FOREIGN KEY FK_EEEADF64F0840037');
        $this->addSql('ALTER TABLE stock_panier DROP INDEX IDX_EEEADF64F0840037, DROP emprunteur_id');
    }
}
