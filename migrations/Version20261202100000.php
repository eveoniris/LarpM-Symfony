<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Règles portées jusqu'ici par des identifiants en dur : religion insensible aux sanctuaires (id 36), tranche d'âge
 * immortelle (id > 6). Jetons : effet signé sur l'âge et l'espérance de vie, motif par personnage.
 */
final class Version20261202100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Religion insensible aux sanctuaires, tranche d\'âge immortelle, effet des jetons sur l\'âge et l\'espérance de vie';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE religion ADD insensible_sanctuaire TINYINT(1) DEFAULT 0 NOT NULL');
        // La comparaison ignore les accents et la casse : « Deiste » ou « Déiste »
        $this->addSql("UPDATE religion SET insensible_sanctuaire = 1 WHERE id = 36 AND label = 'Deiste'");

        $this->addSql('ALTER TABLE age ADD immortel TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('UPDATE age SET immortel = 1 WHERE id > 6 AND minimumValue >= 500');

        $this->addSql('ALTER TABLE token ADD annees_age INT DEFAULT 0 NOT NULL, ADD annees_esperance INT DEFAULT 0 NOT NULL');
        $this->addSql("UPDATE token SET annees_age = 5 WHERE tag = 'VIEILLESSE'");

        $this->addSql('ALTER TABLE personnage_has_token ADD annees_age INT DEFAULT 0 NOT NULL, ADD annees_esperance INT DEFAULT 0 NOT NULL, ADD motif VARCHAR(255) DEFAULT NULL');
        $this->addSql('UPDATE personnage_has_token pht INNER JOIN token t ON t.id = pht.token_id SET pht.annees_age = t.annees_age');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE religion DROP insensible_sanctuaire');
        $this->addSql('ALTER TABLE age DROP immortel');
        $this->addSql('ALTER TABLE token DROP annees_age, DROP annees_esperance');
        $this->addSql('ALTER TABLE personnage_has_token DROP annees_age, DROP annees_esperance, DROP motif');
    }
}
