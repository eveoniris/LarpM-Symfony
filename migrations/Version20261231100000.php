<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Issue #271 : rattache les effets d'un achat de compétence à sa ligne d'historique d'XP. */
final class Version20261231100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Historique des achats de compétence : suppression logique et liens vers experience_usage (#271)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE experience_usage ADD deleted_at DATETIME DEFAULT NULL');

        $this->addSql('ALTER TABLE personnage_trigger ADD choix_id INT DEFAULT NULL, ADD experience_usage_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE personnage_trigger ADD CONSTRAINT FK_3674375C3F143F19 FOREIGN KEY (experience_usage_id) REFERENCES experience_usage (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_3674375C3F143F19 ON personnage_trigger (experience_usage_id)');

        $this->addSql('ALTER TABLE renomme_history ADD experience_usage_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE renomme_history ADD CONSTRAINT FK_40D972423F143F19 FOREIGN KEY (experience_usage_id) REFERENCES experience_usage (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_40D972423F143F19 ON renomme_history (experience_usage_id)');

        $this->addSql('ALTER TABLE personnage_apprentissage ADD experience_usage_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE personnage_apprentissage ADD CONSTRAINT FK_EA259B513F143F19 FOREIGN KEY (experience_usage_id) REFERENCES experience_usage (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_EA259B513F143F19 ON personnage_apprentissage (experience_usage_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE personnage_apprentissage DROP FOREIGN KEY FK_EA259B513F143F19');
        $this->addSql('DROP INDEX IDX_EA259B513F143F19 ON personnage_apprentissage');
        $this->addSql('ALTER TABLE personnage_apprentissage DROP experience_usage_id');

        $this->addSql('ALTER TABLE renomme_history DROP FOREIGN KEY FK_40D972423F143F19');
        $this->addSql('DROP INDEX IDX_40D972423F143F19 ON renomme_history');
        $this->addSql('ALTER TABLE renomme_history DROP experience_usage_id');

        $this->addSql('ALTER TABLE personnage_trigger DROP FOREIGN KEY FK_3674375C3F143F19');
        $this->addSql('DROP INDEX IDX_3674375C3F143F19 ON personnage_trigger');
        $this->addSql('ALTER TABLE personnage_trigger DROP choix_id, DROP experience_usage_id');

        $this->addSql('ALTER TABLE experience_usage DROP deleted_at');
    }
}
