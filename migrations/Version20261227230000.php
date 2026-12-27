<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Rangements du stock : « hors rangement » (NA) dans chaque localisation, et tous les codes à deux lettres attribués à
 * chacune. Les rangements existants sont gardés. Une localisation créée ensuite reçoit les siens automatiquement.
 */
final class Version20261227230000 extends AbstractMigration
{
    /** Code de localisation => [premier code, dernier code]. */
    private const array PLAGES = [
        'CONT3' => ['AA', 'FZ'],
        'LON' => ['LA', 'LZ'],
        'ORAN1' => ['MA', 'MZ'],
        'CONT2' => ['NB', 'NZ'],
        'ORAN2' => ['OA', 'PZ'],
        'ORAN3' => ['QA', 'QZ'],
        'ORAN4' => ['SA', 'SZ'],
        'CONT1' => ['RA', 'RZ'],
        'PCJ' => ['TA', 'UZ'],
    ];

    private const string AJOUT = 'INSERT INTO stock_rangement (nom, code, description, actif, localisation_id) SELECT ?, ?, NULL, 1, l.id FROM stock_localisation l WHERE NOT EXISTS (SELECT 1 FROM stock_rangement r WHERE r.localisation_id = l.id AND r.code = ?)';

    public function getDescription(): string
    {
        return 'Gestion du stock : rangements de chaque localisation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(self::AJOUT, ['Hors rangement', 'NA', 'NA']);

        foreach (self::PLAGES as $localisation => [$code, $dernier]) {
            for ($fini = false; !$fini; $code = str_increment($code)) {
                $this->addSql(self::AJOUT . ' AND l.code = ?', ['Rangement ' . $code, $code, $code, $localisation]);
                $fini = $code === $dernier;
            }
        }
    }

    public function down(Schema $schema): void
    {
        // Seulement les rangements créés automatiquement, jamais renommés et jamais utilisés.
        $this->addSql(
            "DELETE FROM stock_rangement WHERE (nom = CONCAT('Rangement ', code) OR (code = 'NA' AND nom = 'Hors rangement')) AND id NOT IN (SELECT rangement_id FROM stock_objet WHERE rangement_id IS NOT NULL) AND id NOT IN (SELECT rangement_origine_id FROM stock_mouvement WHERE rangement_origine_id IS NOT NULL) AND id NOT IN (SELECT rangement_destination_id FROM stock_mouvement WHERE rangement_destination_id IS NOT NULL)",
        );
    }
}
