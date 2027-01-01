# Brouillons de règles : anomalies de personnages

Brouillons à relire par l'équipe règle, rédigés depuis le calcul de la page `/anomalies` (2026-12-11). Import :

```bash
php bin/console app:rulebook:importer docs/rulebook-brouillons/anomalies-personnages.md          # simulation
php bin/console app:rulebook:importer docs/rulebook-brouillons/anomalies-personnages.md --apply
```

Le séparateur des titres (domaine, puis règle) est celui qu'attend l'import. Le code entre parenthèses en fin de titre
est repris tel quel à l'import (une règle dont le code existe déjà est ignorée) : ce sont ceux de l'enum `AnomalieType`
et des tags `#[Group]` des tests. Seuls les titres de niveau `##` créent une règle.

Règle commune : une anomalie est un écart entre la fiche d'un personnage vivant et les règles. Elle est recalculée
chaque nuit (`app:anomalies:calculer --apply`) et ne corrige rien.

**Amendements et règle sans objet** (à reporter à la main, non importés) :

### Anomalie — Prières : causes de l'écart au quota (ANO-04a à 04e)

#### Règle

Amendement de la règle ANO-04 (prières en trop ou manquantes) : le quota ne change pas (attributs « Prière 1 » à
« Prière 4 » des compétences), l'anomalie nomme sa cause, dans cet ordre de priorité :

| Code | Cause | Correction |
|------|-------|------------|
| ANO-04a | Prières d'un niveau au-dessus de la Prêtrise possédée (ou sans Prêtrise) | `app:prieres:corriger --ajouter-pretrise` (achat), sinon `app:prieres:corriger` (retrait) |
| ANO-04b | Prêtre sans religion au niveau Fervent ni Fanatique : aucune prière attribuable | le joueur choisit sa religion |
| ANO-04c | Prière d'une sphère hors religion Fervent/Fanatique, au-delà du quota | `app:prieres:corriger` (retrait) |
| ANO-04d | Prière manquante d'un prêtre Fervent/Fanatique | `app:prieres:corriger` (ajout) |
| ANO-04e | Prières en trop sans prière identifiable à retirer | orgas |

#### Statut

À CONFIRMER

#### Tests

`AnomalieServiceTest`

### Anomalie — Langues en trop ou manquantes (ANO-01)

#### Règle

Le personnage connaît autant de langues que lui en donnent son origine (langue principale et langues secondaires du
territoire d'origine), son groupe, ses parents et ses compétences (attributs Langue et Langue ancienne). Une langue
de l'origine, même ancienne, n'est jamais « en trop ». Une langue donnée par un bonus actif du personnage (origine,
groupe, merveille, bonus personnel) n'est jamais « en trop » non plus, même enregistrée à la main sur le personnage ;
elle ne crée pas de manque. Il en va de même d'une langue offerte par un admin (source « Admin »).

#### Statut

À CONFIRMER

#### Tests

`PersonnageAnomalieTest`, `AnomalieServiceLot3Test`

### Anomalie — Héroïsme et pugilat (ANO-08, sans objet)

#### Règle

Le pugilat et l'héroïsme ne sont pas stockés : ils sont toujours recalculés depuis les compétences et leur
historique (le pugilat n'a pas de colonne, la colonne `heroisme` est ignorée). Aucun écart n'est donc possible :
pas d'anomalie calculée.

#### Statut

À CONFIRMER

#### Tests

`aucun`

## Anomalie — XP de la fiche différente de son historique (ANO-05) - À CONFIRMER

### Règle

L'XP de la fiche est égale à la somme des gains d'XP non supprimés moins la somme des dépenses d'XP. Les gains
« Suppression de la compétence X » (retrait d'une compétence) comptent : ils compensent la dépense conservée.

### Statut

À CONFIRMER

### Tests

`AnomalieServiceTest`

## Anomalie — XP négative (ANO-06) - À CONFIRMER

### Règle

L'XP d'un personnage vivant n'est jamais négative.

### Statut

À CONFIRMER

### Tests

`AnomalieServiceTest`

## Anomalie — Renommée différente de son historique (ANO-07) - À CONFIRMER

### Règle

La renommée de la fiche est égale à la somme de son historique de renommée.

### Statut

À CONFIRMER

### Tests

`AnomalieServiceTest`

## Anomalie — Même langue en double (ANO-13) - À CONFIRMER

### Règle

Un personnage connaît une langue une seule fois, quelle que soit la source (origine, groupe, compétence...).

### Statut

À CONFIRMER

### Tests

`AnomalieServiceTest`

## Anomalie — Inscrit deux fois au même GN (ANO-14) - À CONFIRMER

### Règle

Un personnage a au plus une participation par GN.

### Statut

À CONFIRMER

### Tests

`AnomalieServiceTest`

## Anomalie — Mort inscrit au GN actif (ANO-15) - À CONFIRMER

### Règle

Un personnage mort n'est pas inscrit au GN actif.

### Statut

À CONFIRMER

### Tests

`AnomalieServiceTest`

## Anomalie — Niveau de compétence sans le niveau précédent (ANO-09) - À CONFIRMER

### Règle

Un personnage qui a une compétence au niveau N (N > 1) a aussi la même famille au niveau N - 1. Les compétences
données par un personnage secondaire sont exclues : les soldats créés au verrouillage du GN reçoivent directement
Survie Initié.

### Statut

À CONFIRMER

### Tests

`AnomalieServiceLot3Test`

## Anomalie — XP dépensée pour une compétence perdue (ANO-10) - À CONFIRMER

### Règle

Une dépense d'XP pour une compétence que le personnage n'a plus est remboursée : gain « Suppression de la compétence
Famille - Niveau », comme au retrait d'une compétence. Sinon l'XP est perdue pour le joueur.

### Statut

À CONFIRMER

### Tests

`AnomalieServiceLot3Test`

## Anomalie — Apprentissage en attente sur une compétence acquise (ANO-11) - À CONFIRMER

### Règle

Un apprentissage non utilisé (ni consommé ni supprimé) porte sur une compétence que le personnage n'a pas encore.

### Statut

À CONFIRMER

### Tests

`AnomalieServiceLot3Test`

## Anomalie — Choix en attente sans la compétence qui le donne (ANO-12) - À CONFIRMER

### Règle

Un choix en attente (potion, sort, domaine de magie, prière, technologie) suppose la famille de compétence au moins au
plus petit niveau qui le donne (règles de chaque famille). Les choix de langue ne sont pas vérifiés : l'origine, le
groupe et les bonus en donnent aussi.

### Statut

À CONFIRMER

### Tests

`AnomalieServiceLot3Test`

## Anomalie — Inscrit au GN actif sans groupe (ANO-16) - À CONFIRMER

### Règle

Un personnage inscrit au GN actif est placé dans un groupe de ce GN, sauf les PNJ (billet dont le libellé contient
« PNJ »).

### Statut

À CONFIRMER

### Tests

`AnomalieServiceLot3Test`

## Anomalie — Vivant sans compte joueur (ANO-17) - À CONFIRMER

### Règle

Un personnage vivant est rattaché à un compte joueur.

### Statut

À CONFIRMER

### Tests

`AnomalieServiceLot3Test`

## Anomalie — Tranche d'âge différente de l'âge réel (ANO-18) - À CONFIRMER

### Règle

La tranche d'âge d'un mortel est la plus haute tranche mortelle dont l'âge minimum est atteint par son âge réel.
Les tranches immortelles ne sont pas vérifiées ; un âge réel vide non plus.

### Statut

À CONFIRMER

### Tests

`AnomalieServiceLot3Test`

## Anomalie — Bonus d'origine sans décision (ANO-19) - À CONFIRMER

### Règle

Un personnage qui a joué dans un groupe a une décision sur le bonus d'origine (acquis ou non, figée à sa première
participation) dès que son origine donne des bonus natifs.

### Statut

À CONFIRMER

### Tests

`AnomalieServiceLot3Test`
