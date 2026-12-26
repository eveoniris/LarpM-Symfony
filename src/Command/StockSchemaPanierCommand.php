<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Indique si la base contient deja les tables et colonnes du panier d'emprunt (code retour 0 = oui, 1 = non).
 * Ne modifie rien.
 */
#[AsCommand(name: 'app:stock:schema-panier', description: 'Verifie la presence des tables du panier d\'emprunt (lecture seule).')]
final class StockSchemaPanierCommand extends Command
{
    public function __construct(
        private readonly Connection $connexion,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $manque = [];
        foreach (['stock_panier', 'stock_panier_objet'] as $t) {
            if ((int) $this->connexion->fetchOne('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]) < 1) {
                $manque[] = "table $t";
            }
        }
        $colonnes = [
            ['stock_emprunt',       'memes_raison_et_lieu'],
            ['stock_emprunt',       'responsable_sortie_nom'],
            ['stock_emprunt_objet', 'raison_emprunt'],
            ['stock_emprunt_objet', 'lieu_utilisation'],
        ];
        foreach ($colonnes as [$t, $c]) {
            if ((int) $this->connexion->fetchOne('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$t, $c]) < 1) {
                $manque[] = "colonne $t.$c";
            }
        }

        if ([] === $manque) {
            $output->writeln('Schema du panier d\'emprunt : complet.');

            return 0;
        }

        $output->writeln('Schema du panier d\'emprunt : incomplet (' . implode(', ', $manque) . ').');

        return 1;
    }
}
