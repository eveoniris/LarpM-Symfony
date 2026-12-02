# Brouillons de règles : vieillissement et verrouillage d'un GN

Brouillons à relire par l'équipe règle, rédigés depuis le comportement actuel du code (2026-11-29). Import :

```bash
php bin/console app:rulebook:importer docs/rulebook-brouillons/vieillissement-verrouillage.md          # simulation
php bin/console app:rulebook:importer docs/rulebook-brouillons/vieillissement-verrouillage.md --apply
```

La simulation affiche les codes attribués. Les tests sont tagués PERS-02 et GN-02 : si les codes attribués diffèrent,
adapter les tags `#[Group]` de `tests/Integration/Service/VieillissementTest.php` et `GnVerrouillageTest.php`.

## Personnage — Vieillissement et mort de vieillesse (`PersonnageService::vieillirTous`) - À CONFIRMER

### Règle

Après un GN, tous les personnages vivants vieillissent du nombre d'années de l'étape (5 par défaut) et changent de
tranche d'âge si besoin. Cela n'est fait qu'une fois par GN (année de jeu du dernier GN terminé), sauf relance forcée.
La mort de vieillesse est ensuite vérifiée à chaque passage.

Espérance de vie (âge de mort de l'étape, 60 ans par défaut) :

| Cas | Seuil |
|-----|-------|
| Sans bonus | 60 ans |
| Survie maître | 70 ans |
| Survie grand maître | 90 ans (+20, cumulé avec le +10 du niveau maître que le personnage possède aussi) |
| Fruits et légumes | +5 par consommation, 2 au plus (+10) |
| Jetons | effet signé de chaque jeton (malédiction, bénédiction...) |

Un personnage qui atteint son seuil meurt. S'il dépasse l'âge de base, son âge à la mort est reculé de 1 à 4 ans au
hasard, et l'année de la mort (chronologie « Mort de vieillesse ») est celle du dernier GN joué plus ce recul.
Les tranches d'âge marquées « immortel » ne meurent pas de vieillesse.

La tranche d'âge se déduit de l'âge réel. Exception : un personnage rangé dans une tranche immortelle (être millénaire,
personnage béni) y reste, quel que soit son âge réel. Un jeton ne fait jamais entrer un mortel dans une tranche immortelle.

Un jeton posé par un scénariste ou un orga ajoute ou retire des années à l'âge réel, à l'espérance de vie, ou aux deux.
La mort de vieillesse est vérifiée aussitôt, avec les seuils ci-dessus. Retirer le jeton annule son effet, mais ne
ramène pas un mort à la vie.

Points ouverts :
- le recul aléatoire peut ramener l'âge à la mort sous le seuil (mort à 62 ans enregistrée à 58).

### Statut

À CONFIRMER

### Tests

`VieillissementTest`, `VieillissementHeritierTest`, `JetonAgeTest`

## GN — Verrouillage d'un GN (`GnLockService::verrouiller`) - À CONFIRMER

### Règle

Le verrouillage d'un GN (bouton de la page du GN ou étape de timeline) :
1. verrouille tous les groupes du GN ;
2. pose le personnage, la langue et le personnage secondaire par défaut des participants ;
3. donne les gains de compétence du GN : renommée des nobles experts (COMP-01), sort et potion de Littérature (COMP-07),
   effets des sanctuaires (REL-02).

Chaque gain n'est donné qu'une fois par GN : verrouiller de nouveau ne donne rien de plus. Le joueur reçoit un message
système pour chaque gain réellement donné.

### Statut

À CONFIRMER

### Tests

`GnVerrouillageTest`, `GnLockNiveauxTest`, `LitteratureTriggersTest`
