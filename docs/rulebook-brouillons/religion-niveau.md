# Brouillons de règles : modification du niveau de religion

Brouillon à relire par l'équipe règle (issue #30). Import :

```bash
php bin/console app:rulebook:importer docs/rulebook-brouillons/religion-niveau.md          # simulation
php bin/console app:rulebook:importer docs/rulebook-brouillons/religion-niveau.md --apply
```

La simulation affiche le code attribué. Les tests sont tagués REL-03 : si le code attribué diffère, adapter les tags
`#[Group]` de `tests/Functional/Religion/ReligionNiveauTest.php` et `tests/Unit/PersonnageReligionNiveauServiceTest.php`.

## Religion — Modifier d'un palier le niveau d'une religion (`PersonnageReligionNiveauService`) - À CONFIRMER

### Règle

Entre deux GN, le joueur d'un personnage vivant peut modifier une seule fois le niveau d'une seule de ses religions,
d'un seul palier : monter (Pratiquant, Fervent, Fanatique) ou descendre. L'action est journalisée (personnage, religion,
ancien et nouveau niveau).

« Entre deux GN » : la modification se rouvre au début de chaque GN que le personnage joue (participation avec billet,
GN commencé). Une modification faite depuis le début du dernier GN joué bloque toute autre modification. Un personnage
qui n'a jamais joué ne dispose que d'une seule modification, tant qu'il n'a pas joué.

Refus : personnage mort, religion verrouillée, religion « Sans », groupe verrouillé, sortie des niveaux existants. Les
règles du choix de religion restent appliquées : une seule religion Fervent ; devenir Fanatique fait perdre les autres
religions, donc n'est pas possible par cette voie quand le personnage en a plusieurs ; un prêtre garde au moins une
religion Fervent ou Fanatique pour recevoir ses prières. Monter à Fervent ou Fanatique donne à un prêtre les prières
manquantes ; descendre ne retire aucune prière.

Points ouverts :
- faut-il retirer les prières en trop quand un prêtre descend de niveau ?
- un joueur sans GN joué doit-il pouvoir modifier une fois, ou jamais ?

### Statut

À CONFIRMER

### Tests

`ReligionNiveauTest`, `PersonnageReligionNiveauServiceTest`
