<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Report d'XP à la mort : l'XP du mort est vidé par une ligne experience_usage sans compétence, qui nomme le
 * personnage bénéficiaire ; le report garde le lien vers cette ligne et le montant vidé pour l'annulation.
 */
final class Version20261215130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'experience_usage : compétence facultative, explication et donataire ; xp_report : ligne de débit et XP vidé';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE experience_usage ADD explanation VARCHAR(100) DEFAULT NULL, ADD personnage_donataire_id INT DEFAULT NULL, CHANGE competence_id competence_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE experience_usage ADD CONSTRAINT FK_B3B92266DE50ACA FOREIGN KEY (personnage_donataire_id) REFERENCES personnage (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX fk_experience_usage_donataire_idx ON experience_usage (personnage_donataire_id)');
        $this->addSql('ALTER TABLE xp_report ADD xp_vide INT DEFAULT NULL, ADD experience_usage_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE xp_report ADD CONSTRAINT FK_A152AB8A3F143F19 FOREIGN KEY (experience_usage_id) REFERENCES experience_usage (id) ON DELETE SET NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_A152AB8A3F143F19 ON xp_report (experience_usage_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE xp_report DROP FOREIGN KEY FK_A152AB8A3F143F19');
        $this->addSql('DROP INDEX UNIQ_A152AB8A3F143F19 ON xp_report');
        $this->addSql('ALTER TABLE xp_report DROP xp_vide, DROP experience_usage_id');
        $this->addSql('ALTER TABLE experience_usage DROP FOREIGN KEY FK_B3B92266DE50ACA');
        $this->addSql('DROP INDEX fk_experience_usage_donataire_idx ON experience_usage');
        // Les lignes sans compétence (XP vidé par un report) ne tiennent plus dans le schéma d'avant.
        $this->addSql('DELETE FROM experience_usage WHERE competence_id IS NULL');
        $this->addSql('ALTER TABLE experience_usage DROP explanation, DROP personnage_donataire_id, CHANGE competence_id competence_id INT NOT NULL');
    }
}
