# Plan : page des anomalies de personnages

Demande initiale du 2026-11-30, reprise le 2026-12-11 après la PR #194 (prières et religion des prêtres).

## Objectif

Une page `/anomalies` (ROLE_ADMIN, ROLE_REGLE, ROLE_SCENARISTE) qui liste les personnages vivants en anomalie, par
type, avec un compteur par type et un filtre « inscrits au GN actif ». Les anomalies sont calculées à l'avance dans une
table, pour que la page reste rapide. La page ne corrige rien : chaque type indique la correction à appliquer.

## Décisions (2026-11-30, confirmées 2026-12-11)

1. Accès : ROLE_ADMIN, ROLE_REGLE, ROLE_SCENARISTE.
2. Table `personnage_anomalie` recalculée chaque jour (cron) et, dans un second lot, à la modification d'une fiche.
3. Périmètre : tous les personnages vivants, filtre sur les inscrits au GN actif.
4. Constat seul : les corrections restent dans leurs commandes (`app:prieres:corriger`...).

## Types d'anomalies

| Code | Anomalie | Calcul | Correction |
|---|---|---|---|
| ANO-01 | Langues en trop ou manquantes | PHP, `Personnage::getLanguesAnomaliesMessage()` | orgas |
| ANO-02 | Potions en trop ou manquantes | PHP, `getPotionAnomalieMessage()` | orgas |
| ANO-03 | Sorts en trop ou manquants | PHP, `getSortAnomalieMessage()` | orgas |
| ANO-04a | Prières sans la Prêtrise du niveau | PHP, `PretriseManquanteService::analyser()` et motif « orpheline » | `app:prieres:corriger --ajouter-pretrise` |
| ANO-04b | Prêtre ni Fervent ni Fanatique | PHP, `Personnage::isPretreSansReligionFervente()` | le joueur choisit sa religion (choix imposé depuis la PR #194) |
| ANO-04c | Prière hors religion Fervent/Fanatique | PHP, `PrieresCorrectionService`, motif « hors religion » | `app:prieres:corriger` (retrait) |
| ANO-04d | Prière manquante d'un prêtre Fervent/Fanatique | PHP, `PrieresCorrectionService`, motif « manquante » | `app:prieres:corriger` (ajout) |
| ANO-04e | Prières en trop sans prière identifiable à retirer | PHP, action « ambigu » | orgas |
| ANO-05 | XP de la fiche différente de gains - dépenses | SQL : `xp <> SUM(gains non supprimés) - SUM(usages)` | orgas |
| ANO-06 | XP négative | SQL : `xp < 0` | orgas |
| ANO-07 | Renommée différente de son historique | SQL : `renomme <> SUM(renomme_history)` | orgas |
| ANO-13 | Même langue en double | SQL : même personnage et même langue, quelle que soit la source | reprise du dédoublonnage des langues |
| ANO-14 | Inscrit deux fois au même GN | SQL : même personnage et même GN dans `participant` | orgas |
| ANO-15 | Mort inscrit au GN actif | SQL | orgas |

ANO-04 (« prières en trop ou manquantes », règle Valide) est découpée en 04a à 04e : la règle de calcul ne change pas
(source unique : les services de la commande de correction), seule la cause est nommée. Avant la PR #194, un prêtre sans
religion Fervent apparaissait en « prières manquantes » alors que la cause était le choix de religion en attente (04b).
Priorité par personnage, comme la commande : 04a, puis 04b, puis 04c/04d/04e.

Pour plus tard (lot 3, à relire avec l'équipe règle, bruit legacy) : ANO-08 héroïsme/pugilat vs historique, 09 niveau
sauté, 10 usage sans compétence ni remboursement, 11 apprentissage actif sur compétence acquise, 12 déclencheur en
attente orphelin, 16 inscrit au GN actif sans groupe, 17 vivant sans compte, 18 âge réel vs tranche, 19 bonus d'origine
manquant après reprise.

## Comptage A1 (base locale anonymisée, 2026-12-11)

5 468 vivants. ANO-05 : 86 (écart cumulé 549 XP, de -7 à +25). ANO-06 : 8. ANO-07 : 88 (dont 1 sans historique).
ANO-13 : 977 (base locale sans la reprise de dédoublonnage, à recompter en prod). ANO-14 : 5. ANO-15 : 0.

## Lots

### Lot 1 (cette branche)

- Enum `AnomalieType` (code, libellé, correction).
- Entité `PersonnageAnomalie` et migration (`personnage_anomalie` : personnage, code, détail, attendu, réel, date).
- `AnomalieService::calculer(?ids)` : anomalies SQL, puis ANO-01 à 04 en PHP par lots de 200 avec `clear()`. Écriture
  dans une transaction (suppression puis insertion), pour que la page ne soit jamais vide pendant le calcul.
- Commande `app:anomalies:calculer [--personnage=] [--apply]` (simulation par défaut : compteurs seuls), branchée dans
  `bin/cron-purge-logs.php`.
- Page `/anomalies` : compteurs par type, filtre par type et « inscrits au GN actif », liste paginée, lien vers la
  fiche, styles lm-*. Entrée dans le menu Admin.
- Brouillon rulebook `docs/rulebook-brouillons/anomalies-personnages.md` (statut À confirmer), tests `#[Group('ANO-xx')]`.

### Lot 2

Recalcul du seul personnage modifié : ids collectés en `onFlush`, recalcul en `kernel.terminate` pour les requêtes HTTP,
les commandes restant couvertes par le cron.

### Lot 3

Anomalies 08 à 12 et 16 à 19, après relecture avec l'équipe règle.

## Suivi

| Étape | Statut |
|---|---|
| A1 comptage | FAIT en local ; requête prod fournie |
| A2 service SQL | FAIT (PR #197) |
| A3 ANO-01..04 par lots | FAIT (PR #197) |
| A4 page | FAIT (PR #197, route /anomalies) |
| A5 correction | hors périmètre (commandes existantes) |
| A6 rulebook/tests | FAIT (PR #197), brouillon à relire |
| Lot 2 recalcul à la modification | CODÉ : AnomalieRecalculListener (onFlush/postFlush, kernel.terminate en dernier, 200 personnages max, rien en test ni en commande) |
| Lot 3 ANO-08..12, 16..19 | CODÉ (règles confirmées 2026-12-11) ; ANO-08 sans objet (pugilat et héroïsme recalculés) ; local : 09 0, 10 703, 11 0, 12 402, 16 21, 17 22, 18 1364, 19 4211 (reprise des bonus non faite en local) |
