<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Autorisation à usage unique de créer un personnage en inter-jeu (issue 269).
 */
final class Version20261231200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute user.autorisation_interjeu_at et user.autorisation_interjeu_par_id';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` ADD autorisation_interjeu_at DATETIME DEFAULT NULL, ADD autorisation_interjeu_par_id INT UNSIGNED DEFAULT NULL');
        $this->addSql('CREATE INDEX fk_user_autorisation_interjeu_par_idx ON `user` (autorisation_interjeu_par_id)');
        $this->addSql('ALTER TABLE `user` ADD CONSTRAINT FK_8D93D649_AUTO_INTERJEU_PAR FOREIGN KEY (autorisation_interjeu_par_id) REFERENCES `user` (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` DROP FOREIGN KEY FK_8D93D649_AUTO_INTERJEU_PAR');
        $this->addSql('DROP INDEX fk_user_autorisation_interjeu_par_idx ON `user`');
        $this->addSql('ALTER TABLE `user` DROP autorisation_interjeu_at, DROP autorisation_interjeu_par_id');
    }
}
