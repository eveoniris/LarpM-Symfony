<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Anomalies de personnages calculées chaque jour dans la table personnage_anomalie (page /anomalies).
 * La valeur est le code du rulebook ; ANO-04 (prières) est découpée selon la cause.
 */
enum AnomalieType: string
{
    case LANGUES = 'ANO-01';
    case POTIONS = 'ANO-02';
    case SORTS = 'ANO-03';
    case PRIERES_SANS_PRETRISE = 'ANO-04a';
    case PRETRE_SANS_RELIGION = 'ANO-04b';
    case PRIERE_HORS_RELIGION = 'ANO-04c';
    case PRIERE_MANQUANTE = 'ANO-04d';
    case PRIERES_EN_TROP = 'ANO-04e';
    case XP_ECART = 'ANO-05';
    case XP_NEGATIVE = 'ANO-06';
    case RENOMMEE_ECART = 'ANO-07';
    case LANGUE_EN_DOUBLE = 'ANO-13';
    case DOUBLE_INSCRIPTION = 'ANO-14';
    case MORT_INSCRIT = 'ANO-15';

    public function label(): string
    {
        return match ($this) {
            self::LANGUES => 'Langues en trop ou manquantes',
            self::POTIONS => 'Potions en trop ou manquantes',
            self::SORTS => 'Sorts en trop ou manquants',
            self::PRIERES_SANS_PRETRISE => 'Prières sans la Prêtrise du niveau',
            self::PRETRE_SANS_RELIGION => 'Prêtre ni Fervent ni Fanatique',
            self::PRIERE_HORS_RELIGION => 'Prières hors religion Fervent/Fanatique',
            self::PRIERE_MANQUANTE => 'Prières manquantes',
            self::PRIERES_EN_TROP => 'Prières en trop non attribuables',
            self::XP_ECART => 'XP différente de gains - dépenses',
            self::XP_NEGATIVE => 'XP négative',
            self::RENOMMEE_ECART => 'Renommée différente de son historique',
            self::LANGUE_EN_DOUBLE => 'Même langue en double',
            self::DOUBLE_INSCRIPTION => 'Inscrit deux fois au même GN',
            self::MORT_INSCRIT => 'Mort inscrit au GN actif',
        };
    }

    /** Correction à appliquer, affichée sur la page. */
    public function correction(): string
    {
        return match ($this) {
            self::PRIERES_SANS_PRETRISE => 'app:prieres:corriger --ajouter-pretrise (achat de la Prêtrise), sinon app:prieres:corriger (retrait)',
            self::PRETRE_SANS_RELIGION => 'Le joueur choisit sa religion (Fervent ou Fanatique imposé).',
            self::PRIERE_HORS_RELIGION => 'app:prieres:corriger (retrait)',
            self::PRIERE_MANQUANTE => 'app:prieres:corriger (ajout)',
            self::LANGUE_EN_DOUBLE => 'Reprise du dédoublonnage des langues.',
            default => 'À vérifier par les orgas.',
        };
    }
}
