<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Anomalies de personnages calculées chaque jour dans la table personnage_anomalie (page /anomalies).
 * La valeur est le code du rulebook ; ANO-04 (prières) est découpée selon la cause.
 */
// @mago-expect lint:too-many-enum-cases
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
    case NIVEAU_SAUTE = 'ANO-09';
    case XP_SANS_COMPETENCE = 'ANO-10';
    case APPRENTISSAGE_INUTILE = 'ANO-11';
    case DECLENCHEUR_ORPHELIN = 'ANO-12';
    case LANGUE_EN_DOUBLE = 'ANO-13';
    case DOUBLE_INSCRIPTION = 'ANO-14';
    case MORT_INSCRIT = 'ANO-15';
    case SANS_GROUPE = 'ANO-16';
    case SANS_COMPTE = 'ANO-17';
    case TRANCHE_AGE = 'ANO-18';
    case BONUS_ORIGINE_MANQUANT = 'ANO-19';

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
            self::NIVEAU_SAUTE => 'Niveau de compétence sans le niveau précédent',
            self::XP_SANS_COMPETENCE => 'XP dépensée pour une compétence perdue, sans remboursement',
            self::APPRENTISSAGE_INUTILE => 'Apprentissage en attente sur une compétence acquise',
            self::DECLENCHEUR_ORPHELIN => 'Choix en attente sans la compétence qui le donne',
            self::LANGUE_EN_DOUBLE => 'Même langue en double',
            self::DOUBLE_INSCRIPTION => 'Inscrit deux fois au même GN',
            self::MORT_INSCRIT => 'Mort inscrit au GN actif',
            self::SANS_GROUPE => 'Inscrit au GN actif sans groupe',
            self::SANS_COMPTE => 'Vivant sans compte joueur',
            self::TRANCHE_AGE => "Tranche d'âge différente de l'âge réel",
            self::BONUS_ORIGINE_MANQUANT => "Bonus d'origine sans décision",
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
            self::XP_SANS_COMPETENCE => "Rembourser l'XP (gain « Suppression de la compétence ... ») ou rendre la compétence.",
            self::APPRENTISSAGE_INUTILE => "Supprimer l'apprentissage, il ne servira plus.",
            self::DECLENCHEUR_ORPHELIN => 'Supprimer le choix en attente, ou rendre la compétence.',
            self::SANS_GROUPE => 'Placer le personnage dans un groupe du GN (sauf PNJ).',
            self::SANS_COMPTE => 'Rattacher le personnage à un compte, ou le passer mort.',
            self::TRANCHE_AGE => "Corriger l'âge réel ou la tranche (le vieillissement les tient à jour).",
            self::BONUS_ORIGINE_MANQUANT => 'app:origine-bonus:reprise (simulation puis --apply).',
            default => 'À vérifier par les orgas.',
        };
    }
}
