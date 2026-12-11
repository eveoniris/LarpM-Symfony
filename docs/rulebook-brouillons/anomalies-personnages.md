# Brouillons de règles : anomalies de personnages

Brouillons à relire par l'équipe règle, rédigés depuis le calcul de la page `/anomalies` (2026-12-11). Import :

```bash
php bin/console app:rulebook:importer docs/rulebook-brouillons/anomalies-personnages.md          # simulation
php bin/console app:rulebook:importer docs/rulebook-brouillons/anomalies-personnages.md --apply
```

Le séparateur des titres (domaine, puis règle) est celui qu'attend l'import. Les tests sont tagués avec les codes de
l'enum `AnomalieType` (ANO-04a à ANO-15) ; si l'import attribue d'autres codes, adapter les tags `#[Group]` de
`tests/Integration/Service/AnomalieServiceTest.php`.

Règle commune : une anomalie est un écart entre la fiche d'un personnage vivant et les règles. Elle est recalculée
chaque nuit (`app:anomalies:calculer --apply`) et ne corrige rien.

## Anomalie — Prières : causes de l'écart au quota (ANO-04a à 04e) - À CONFIRMER

### Règle

Amendement de la règle ANO-04 (prières en trop ou manquantes) : le quota ne change pas (attributs « Prière 1 » à
« Prière 4 » des compétences), l'anomalie nomme sa cause, dans cet ordre de priorité :

| Code | Cause | Correction |
|------|-------|------------|
| ANO-04a | Prières d'un niveau au-dessus de la Prêtrise possédée (ou sans Prêtrise) | `app:prieres:corriger --ajouter-pretrise` (achat), sinon `app:prieres:corriger` (retrait) |
| ANO-04b | Prêtre sans religion au niveau Fervent ni Fanatique : aucune prière attribuable | le joueur choisit sa religion |
| ANO-04c | Prière d'une sphère hors religion Fervent/Fanatique, au-delà du quota | `app:prieres:corriger` (retrait) |
| ANO-04d | Prière manquante d'un prêtre Fervent/Fanatique | `app:prieres:corriger` (ajout) |
| ANO-04e | Prières en trop sans prière identifiable à retirer | orgas |

### Statut

À CONFIRMER

### Tests

`AnomalieServiceTest`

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
