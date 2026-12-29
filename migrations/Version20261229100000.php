<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Groupe secondaire : backgrounds et documents (#254)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE secondary_group_has_document (secondary_group_id INT NOT NULL, document_id INT NOT NULL, INDEX IDX_CFF63A6565F50501 (secondary_group_id), INDEX IDX_CFF63A65C33F7837 (document_id), PRIMARY KEY (secondary_group_id, document_id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE secondary_group_background (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(45) NOT NULL, text LONGTEXT DEFAULT NULL, visibility VARCHAR(45) DEFAULT NULL, creation_date DATETIME DEFAULT NULL, update_date DATETIME DEFAULT NULL, secondary_group_id INT NOT NULL, user_id INT UNSIGNED NOT NULL, gn_id INT DEFAULT NULL, INDEX IDX_9CA2A3F365F50501 (secondary_group_id), INDEX IDX_9CA2A3F3A76ED395 (user_id), INDEX IDX_9CA2A3F3AFC9C052 (gn_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql('ALTER TABLE secondary_group_has_document ADD CONSTRAINT FK_CFF63A6565F50501 FOREIGN KEY (secondary_group_id) REFERENCES secondary_group (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE secondary_group_has_document ADD CONSTRAINT FK_CFF63A65C33F7837 FOREIGN KEY (document_id) REFERENCES document (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE secondary_group_background ADD CONSTRAINT FK_9CA2A3F365F50501 FOREIGN KEY (secondary_group_id) REFERENCES secondary_group (id)');
        $this->addSql('ALTER TABLE secondary_group_background ADD CONSTRAINT FK_9CA2A3F3A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE secondary_group_background ADD CONSTRAINT FK_9CA2A3F3AFC9C052 FOREIGN KEY (gn_id) REFERENCES gn (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE secondary_group_has_document');
        $this->addSql('DROP TABLE secondary_group_background');
    }
}
