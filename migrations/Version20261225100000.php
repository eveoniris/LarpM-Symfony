<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Magna Carta : icône des constructions et symboles posés par les cartographes.
 *
 * L'icône des constructions existantes est déduite de leur nom. Celles qui ne correspondent à aucun motif restent
 * sans icône et se règlent dans le formulaire de la construction.
 */
final class Version20261225100000 extends AbstractMigration
{
    private const array MOTIFS = [
        'comptoir' => 'comptoir%',
        'muraille' => 'muraille%',
        'forteresse' => 'forteresse%',
        'bastion' => 'bastion%',
        'merveille' => 'merveille%',
        'palais' => 'palais%',
        'route' => 'route%',
        'sanctuaire' => 'sanctuaire%',
        'temple' => 'temple%',
    ];

    public function getDescription(): string
    {
        return 'Magna Carta : construction.icone et table carte_symbole';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE construction ADD icone VARCHAR(32) DEFAULT NULL');
        foreach (self::MOTIFS as $icone => $motif) {
            $this->addSql('UPDATE construction SET icone = ? WHERE label LIKE ?', [$icone, $motif]);
        }
        $this->addSql("UPDATE construction SET icone = 'port' WHERE label = 'port' OR label LIKE 'port %'");

        // Base de développement anonymisée (« Label_1 »...) : identifiants retrouvés en comparant avec la Magna Carta LH7
        foreach ([1 => 'muraille', 2 => 'bastion', 3 => 'forteresse', 6 => 'comptoir', 7 => 'merveille', 10 => 'port'] as $id => $icone) {
            $this->addSql('UPDATE construction SET icone = ? WHERE id = ? AND label = ?', [$icone, $id, 'Label_' . $id]);
        }

        $this->addSql(
            'CREATE TABLE carte_symbole (id INT AUTO_INCREMENT NOT NULL, gn_id INT DEFAULT NULL, type VARCHAR(32) NOT NULL, geojson LONGTEXT NOT NULL, libelle VARCHAR(100) DEFAULT NULL, INDEX idx_carte_symbole_gn (gn_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB',
        );
        $this->addSql('ALTER TABLE carte_symbole ADD CONSTRAINT FK_CARTE_SYMBOLE_GN FOREIGN KEY (gn_id) REFERENCES gn (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE carte_symbole');
        $this->addSql('ALTER TABLE construction DROP icone');
    }
}
