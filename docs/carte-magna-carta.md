# Carte du monde et Magna Carta

Deux cartes distinctes, sur les mêmes tracés :

- `/world`, la carte du monde : territoires et calcul d'itinéraire, ouverte à tous ;
- `/magna-carta` : ressources, bâtiments et symboles de l'opus, réservée aux admins et aux cartographes.

## Droits

| Qui | Quoi |
|-----|------|
| Tout le monde, même sans compte | carte du monde, distance et temps de trajet |
| `ROLE_ADMIN` | lecture de la Magna Carta |
| `ROLE_CARTOGRAPHE` et super admin | lecture de la Magna Carta et mode édition des deux cartes |

`ROLE_ADMIN` n'hérite pas de `ROLE_CARTOGRAPHE` : il faut attribuer le rôle.

Le bouton « Éditer » active le mode édition : tracés sur la carte du monde, symboles sur la Magna Carta. Il est
toujours inactif à l'ouverture de la page.

## Fonds de carte

- `/world` garde le fond beige et brun : `map` (« Base ») et `map_clean` (« Vide »).
- `/magna-carta` reprend les tuiles de `map_clean` avec la mer, les lacs et les fleuves en bleu, comme sur la Magna Carta
  imprimée. La teinte est calculée dans le navigateur (`teinterEau` dans `magna-carta.js`) : aucune tuile à générer, et
  un nouveau `map_clean` est repris tel quel s'il garde les mêmes couleurs.

## Zones maritimes

Les 24 zones de la LH7 et leur nom sont dans la table `zone_maritime`, visibles sur `/magna-carta` seulement. Leurs limites
sont relevées sur les pointillés de l'image imprimée, le bord de mer sur les tracés des territoires. En mode édition, cliquer
une zone permet de la renommer ou de modifier son tracé. Une limite commune se modifie dans les deux zones voisines.

Les fleuves nommés de la LH7 ne sont pas encore des zones.

## D'où viennent les icônes

- Ressource du fief : champ `importations` du territoire. C'est la ressource « à l'export » des règles, malgré le nom du
  champ. `exportations` contient toute la production.
- Roue des bâtiments : constructions du fief, selon l'icône choisie dans la fiche de la construction, plus les merveilles actives.
- Raids, conquêtes, soutiens, navires, zones « E » et grandes routes : posés à la main (table `carte_symbole`). Les quatre
  premiers dépendent de l'opus, les deux autres sont permanents.

Chaque tracé remplacé et chaque symbole modifié est conservé dans le journal (`carte_trace`, `carte_symbole`). Les
zones maritimes aussi (`zone_maritime`).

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
