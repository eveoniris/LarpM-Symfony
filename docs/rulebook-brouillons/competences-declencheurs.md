# Brouillons de règles : déclencheurs des compétences

Brouillons à relire par l'équipe règle, rédigés depuis le comportement actuel du code (2026-11-29). Import :

```bash
php bin/console app:rulebook:importer docs/rulebook-brouillons/competences-declencheurs.md          # simulation
php bin/console app:rulebook:importer docs/rulebook-brouillons/competences-declencheurs.md --apply
```

La simulation affiche les codes attribués. Les tests sont tagués COMP-03 à COMP-07 : si les codes attribués diffèrent,
adapter les tags `#[Group]` de `tests/Integration/Service/CompetenceDeclencheursTest.php`.

Règle commune : un déclencheur est un choix à faire par le joueur (potion, sort, technologie, langue...). Il est créé
« en attente » à l'achat du niveau. Au retrait de la compétence, les déclencheurs encore en attente de ce niveau sont
consommés (mention « Compétence retirée »), au plus autant que le niveau en avait donné, les plus récents d'abord ;
les choix déjà faits restent acquis.

## Compétence — Alchimie (`AlchimieService`) - À CONFIRMER

### Règle

| Niveau | Déclencheurs donnés |
|--------|---------------------|
| Apprenti | 2 potions d'apprenti (ALCHIMIE APPRENTI) |
| Initié | 1 potion d'initié (ALCHIMIE INITIE) |
| Expert | 1 potion d'expert (ALCHIMIE EXPERT) |
| Maître | 1 potion de maître (ALCHIMIE MAITRE) |

Retrait : les déclencheurs en attente du niveau retiré sont consommés.

### Statut

À CONFIRMER

### Tests

`CompetenceDeclencheursTest`

## Compétence — Artisanat (`ArtisantService`) - À CONFIRMER

### Règle

| Niveau | Déclencheurs donnés |
|--------|---------------------|
| Apprenti, Initié | aucun |
| Expert | 1 technologie (TECHNOLOGIE) |
| Maître | 1 technologie (TECHNOLOGIE) |

Retrait : les déclencheurs en attente du niveau retiré sont consommés.

### Statut

À CONFIRMER

### Tests

`CompetenceDeclencheursTest`

## Compétence — Magie (`MagieService`) - À CONFIRMER

### Règle

| Niveau | Déclencheurs donnés |
|--------|---------------------|
| Apprenti | 1 domaine de magie (DOMAINE MAGIE) et 1 sort d'apprenti (SORT APPRENTI) |
| Initié | 1 sort d'initié (SORT INITIE) |
| Expert | 1 domaine supplémentaire (MAGIE EXPERT) et 1 sort d'expert (SORT EXPERT) |
| Maître | 1 sort de maître (SORT MAITRE) |

Aucun déclencheur n'est donné si le personnage connaît déjà autant de sorts qu'il en existe.
Retrait : les déclencheurs en attente du niveau retiré sont consommés.

### Statut

À CONFIRMER

### Tests

`CompetenceDeclencheursTest`

## Compétence — Prêtrise (`PretriseService`) - À CONFIRMER

### Règle

Achat réservé à un personnage fervent ou fanatique (sauf à la création).

| Niveau | Déclencheurs donnés |
|--------|---------------------|
| Apprenti | aucun |
| Initié | 1 description de religion à choisir (PRETRISE INITIE) |
| Expert | 2 descriptions de religion à choisir |
| Maître | 3 descriptions de religion à choisir |

Le personnage reçoit aussi les prières des sphères de sa religion principale jusqu'au niveau de la compétence
(point ouvert : voir le plan « prières en trop des prêtres »). Sans religion principale, rien n'est donné, pas même
les déclencheurs. Retrait : les déclencheurs en attente sont consommés, les prières ne sont pas retirées.

### Statut

À CONFIRMER

### Tests

`CompetenceDeclencheursTest`

## Compétence — Littérature (`LitteratureService`) - À CONFIRMER

### Règle

| Niveau | Déclencheurs donnés à l'achat | Achat d'un sort et d'une potion |
|--------|-------------------------------|---------------------------------|
| Apprenti | 2 langues courantes | non |
| Initié | 3 langues courantes | 1 sort d'apprenti et 1 potion d'apprenti |
| Expert | 3 langues courantes et 1 langue ancienne | 1 sort d'initié et 1 potion d'initié |
| Maître | 3 langues courantes et 1 langue ancienne | 1 sort d'expert et 1 potion d'expert |

Le sort et la potion d'achat sont rattachés au premier GN verrouillé (voir `LitteratureTriggersTest`).
Retrait : les langues en attente du niveau sont consommées, ainsi que le sort et la potion d'achat non rattachés.

### Statut

À CONFIRMER

### Tests

`CompetenceDeclencheursTest`, `LitteratureTriggersTest`
