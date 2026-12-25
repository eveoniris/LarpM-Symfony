# Carte du monde et Magna Carta

La page `/world` affiche la carte, les tracés des territoires et, pour les organisateurs, la Magna Carta en calques.

## Droits

| Qui | Quoi |
|-----|------|
| Tout le monde | carte, tracés, image de la dernière Magna Carta imprimée |
| Joueur connecté | calcul d'itinéraire et de temps de trajet |
| Orga, scénariste, wargame, cohérence, admin | calques « Ressources et bâtiments » et « Symboles » |
| `ROLE_CARTOGRAPHE` et super admin | modification des tracés, pose des symboles |

`ROLE_ADMIN` n'hérite pas de `ROLE_CARTOGRAPHE` : il faut attribuer le rôle.

## D'où viennent les icônes

- Ressource du fief : champ `importations` du territoire. C'est la ressource « à l'export » des règles, malgré le nom du
  champ. `exportations` contient toute la production.
- Roue des bâtiments : constructions du fief, selon l'icône choisie dans la fiche de la construction, plus les merveilles actives.
- Raids, conquêtes, soutiens, navires, zones « E » et grandes routes : posés à la main (table `carte_symbole`). Les quatre
  premiers dépendent de l'opus, les deux autres sont permanents.

Chaque tracé remplacé et chaque symbole modifié est conservé dans le journal (`carte_trace`, `carte_symbole`).

## Remplacer les images

Les images actuelles sont extraites des PDF LH7. Pour les remplacer, garder les mêmes noms de fichiers dans
`public/img/magna-carta/`. Aucun code à changer.

| Dossier | Contenu | Contrainte |
|---------|---------|------------|
| `fond.jpg` | Magna Carta sans bordure | même cadrage que `map_clean`, rapport 16384 x 11140 |
| `ressources/` | une icône par ressource | nom = libellé sans accent, avec tirets (`metaux-simples.png`) |
| `quartiers/` | comptoir, port, muraille, forteresse, bastion, merveille | carré, dessin placé à sa position dans la roue complète |
| `batiments/` | bâtiments hors de la roue, navire | fond transparent |
| `symboles/` | raid, conquête, soutien | carré, flèche pointée vers la droite |

Augmenter ensuite le `?v=` des fichiers `magna-carta.js` et `magna-carta.css` dans `templates/world.twig` seulement s'ils changent.
Une nouvelle ressource sans image n'est pas dessinée.
