# Brouillon de règle : création de personnage et voie inter-jeu

Brouillon à relire par l'équipe règle (issue #269). Import :

```bash
php bin/console app:rulebook:importer docs/rulebook-brouillons/creation-personnage.md          # simulation
php bin/console app:rulebook:importer docs/rulebook-brouillons/creation-personnage.md --apply
```

La simulation affiche le code attribué. Les tests sont tagués PERS-03 : si le code attribué diffère, adapter les tags
`#[Group]` de `tests/Functional/InterJeu/CreationInterJeuTest.php`.

## Personnage — Création d'un personnage hors GN et par un inter-jeu (`CreationPersonnageService`, `CreationInterJeuService`) - À CONFIRMER

### Règle

- Un joueur a au plus 3 personnages vivants. La mort d'un personnage libère une place. L'équipe n'est pas limitée.
- Hors participation à un GN, un joueur ne crée un personnage que s'il a un état civil et au moins une participation dans
  un groupe (passée ou à venir).
- Un joueur sans participation dans un groupe peut recevoir une autorisation à usage unique, accordée par la cellule
  inter-jeu, un admin ou un scénariste, si son état civil est complet. Elle permet de créer un seul personnage, rattaché à
  un inter-jeu dont la date est à venir, en attente de validation. Elle est retirable tant qu'elle n'est pas utilisée.
- L'autorisation n'ouvre pas la création hors GN ordinaire. Une création refusée ne la consomme pas.

Tests : `tests/Functional/InterJeu/CreationInterJeuTest.php`
