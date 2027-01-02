# Carte du monde et Magna Carta

Deux cartes distinctes, sur les mêmes tracés :

- `/world`, la carte du monde : territoires et calcul d'itinéraire, ouverte à tous ;
- `/magna-carta` : ressources, bâtiments et symboles de l'opus, réservée aux admins, aux scénaristes et aux cartographes.

## Droits

| Qui | Quoi |
|-----|------|
| Tout le monde, même sans compte | carte du monde, distance et temps de trajet |
| `ROLE_SCENARISTE` (donc `ROLE_ADMIN`) | lecture de la Magna Carta, ajout et placement des navires |
| `ROLE_CARTOGRAPHE` et super admin | lecture de la Magna Carta et mode édition des deux cartes (tracés, zones, fleuves, symboles) |
| Navigateur du groupe | voir ses navires et leur donner un alias, dans l'onglet Domaine de sa session de jeu |

`ROLE_ADMIN` n'hérite pas de `ROLE_CARTOGRAPHE` : il faut attribuer le rôle. Un cartographe qui n'est pas scénariste voit
les navires sans pouvoir les déplacer.

Le bouton « Éditer » active le mode édition : tracés sur la carte du monde, symboles et navires sur la Magna Carta. Il est
toujours inactif à l'ouverture de la page.

## Fonds de carte

- `/world` garde le fond beige et brun : `map` (« Base ») et `map_clean` (« Vide »).
- `/magna-carta` reprend les tuiles de `map_clean` avec la mer, les lacs et les fleuves en bleu, comme sur la Magna Carta
  imprimée. La teinte est calculée dans le navigateur (`teinterEau` dans `carte-geometrie.js`) : aucune tuile à générer, et
  un nouveau `map_clean` est repris tel quel s'il garde les mêmes couleurs.

## Impression grand format

Le bouton « Imprimer » de `/magna-carta` ouvre `/magna-carta/export` pour l'opus affiché, avec les mêmes droits de lecture.
La page dessine toute la carte en une fois, puis le navigateur l'imprime ou l'enregistre en PDF (A0 paysage comme la LH7, A1,
A2 ou A3). Dans la fenêtre d'impression : « Enregistrer au format PDF », sans marges, échelle 100 %. À faire sur un ordinateur.

- Tracés et textes sont vectoriels, le fond est à 8192 pixels de large (environ 175 points par pouce en A0).
- Pays en couleur (`territoire.color`), fiefs avec nom, ressource et roue, zones, fleuves, symboles et navires de l'opus.
- Les villes et capitales s'ajoutent d'une case, décochée par défaut.
- Les navires se masquent d'une case. Seuls ceux à flot sont dessinés, sans regroupement ; ceux sans position sont signalés.
- Sous la carte : opus, date d'édition et légende de ce qui figure sur la carte.

Le dessin est dans `magna-carta-export.js`, les calculs communs avec la carte à l'écran dans `carte-geometrie.js`.

## Zones maritimes

Les 24 zones de la LH7 et leur nom sont dans la table `zone_maritime`, visibles sur `/magna-carta` seulement. Leurs limites
sont relevées sur les pointillés de l'image imprimée, le bord de mer sur les tracés des territoires. En mode édition, cliquer
une zone permet de la renommer ou de modifier son tracé. Une limite commune se modifie dans les deux zones voisines.

## Fleuves

Les 15 fleuves de la LH7 sont dans la table `fleuve`. Ce sont de simples tracés avec un nom, pas des zones : ils ne changent ni
les territoires ni les itinéraires. En mode édition, un cartographe peut renommer un fleuve ou modifier son tracé.

## Villes et capitales

Calque « Villes et capitales », décoché à l'ouverture. Les capitales apparaissent à partir du zoom 3, les villes à partir du
zoom 4 (`ZOOM_LIEUX` dans `magna-carta.js`). Ce sont des symboles permanents (table `carte_symbole`) : en mode édition, un
cartographe les pose, les renomme, les déplace ou les supprime comme les autres.

Les 180 villes et 29 capitales de l'ancien outil de carte sont dans `config/carte_villes.json`. Six villes n'y ont pas de nom.
Pour les reprendre : `php bin/console app:carte:villes` (simulation), puis `--apply`. Un lieu déjà présent par son nom ou sa
position n'est pas repris. Une ville supprimée ou à la fois renommée et déplacée reviendrait si la commande était relancée.

## Navires

- Chaque navire a un numéro permanent dans son groupe, jamais réutilisé même après une suppression, et un alias facultatif.
- La carte affiche `GROUPE-INDEX` : le numéro du groupe, puis le rang du navire de 1 à N. Ce rang est recalculé à chaque
  opus. Le vrai numéro, l'alias et l'historique sont dans la fiche du navire.
- À partir de 3 navires à flot qui se chevauchent dans un même lieu, une seule icône les remplace, avec leur nombre. Le
  regroupement est recalculé à chaque zoom. Au zoom maximal, tous les navires sont séparés. Cliquer l'icône liste les navires.
  Pour déplacer un navire regroupé, ouvrir sa fiche depuis cette liste ou zoomer.
- L'alias est donné par le navigateur de la session, à défaut par le suzerain, à défaut par le responsable du groupe.
- Un nouveau navire part du port d'un fief du groupe. Sans port, il est « à placer ».
- Le scénariste le déplace en mode édition. Le lieu est déduit du point : fleuve et fief le plus proche, ou zone maritime.
- Le bouton de reprise copie dans l'opus actif les navires à flot de l'opus précédent, à la même position. Un navire repris
  est figé dans l'opus précédent. Les navires coulés ou détruits restent dans l'historique et ne sont pas repris.

La commande suivante crée les navires d'un opus à partir de `groupe_gn.bateaux` et `bateaux_localisation`, qui restent en
place. Elle simule par défaut, `--apply` écrit. La relancer ne crée pas de doublon.

```
php bin/console app:navires:reprise --gn=ID [--apply]
```

Les positions reconnues dans le texte sont « à valider » par un scénariste, les autres navires sont « à placer ».

## Position des icônes d'un fief

Sans réglage, les icônes se placent seules d'après le tracé du fief (`centre` dans `carte-geometrie.js`). Un cartographe peut
corriger ce placement en mode édition :

- glisser les icônes : la position est gardée dans `territoire.carte_position` ;
- cliquer les icônes, puis « Revenir au placement automatique » : la position est vidée ;
- « Fiefs sans tracé », dans le panneau : placer d'un clic un fief que le calcul ne peut pas situer.

La même position se saisit dans la fiche du territoire, sous le GeoJSON : « Centre géographique à privilégier pour l'icône »,
au format `x, y`, comme dans un GeoJSON. Vider le champ rend le fief au placement automatique. La fenêtre d'un fief, sur la
carte en mode édition, affiche ses coordonnées.

En mode édition, un contour bleu signale un fief placé à la main, un contour rouge une position hors du tracé. L'export et
les navires au port suivent la même position. Chaque changement est conservé dans le journal (`carte_position`).

`php bin/console app:carte:positions` reprend les positions de l'ancien outil de carte (`config/carte_positions.json`) pour
les fiefs que le calcul place nettement ailleurs. Simulation par défaut, `--apply` pour écrire. Une position déjà choisie
n'est jamais remplacée.

## D'où viennent les icônes

- Ressource du fief : champ `importations` du territoire. C'est la ressource « à l'export » des règles, malgré le nom du
  champ. `exportations` contient toute la production.
- Roue des bâtiments : constructions du fief, selon l'icône choisie dans la fiche de la construction, plus les merveilles actives.
  Plusieurs constructions du même type portent un « ×2 ». Une merveille nommée, saisie aussi comme construction
  « Merveille », ne compte qu'une fois.
- Au zoom le plus éloigné, la roue est remplacée par le nombre de constructions, ou par l'icône s'il n'y en a qu'une
  (`ZOOM_RESUME` dans `magna-carta.js`).
- Raids, pillages, conquêtes, soutiens, zones « E » et grandes routes : posés à la main (table `carte_symbole`). Les
  quatre premiers dépendent de l'opus, les deux autres sont permanents, comme les villes et capitales.

L'ancien symbole « Navire », simple libellé posé à la main, n'est plus proposé. Ceux déjà posés restent affichés et un
cartographe peut les retirer.

Chaque tracé remplacé et chaque symbole modifié est conservé dans le journal (`carte_trace`, `carte_symbole`). Les
zones maritimes, les fleuves et les navires aussi (`zone_maritime`, `fleuve`, `navire`).

## Remplacer les images

Les images actuelles sont extraites des PDF LH7, sauf `pillage.png`, `ville.png` et
`capitale.png` dans `symboles/`, dessinées pour LarpManager. Pour les remplacer, garder les mêmes noms de fichiers dans
`public/img/magna-carta/`. Aucun code à changer.

| Dossier | Contenu | Contrainte |
|---------|---------|------------|
| `fond.jpg` | Magna Carta sans bordure | même cadrage que `map_clean`, rapport 16384 x 11140 |
| `ressources/` | une icône par ressource | nom = libellé sans accent, avec tirets (`metaux-simples.png`) |
| `quartiers/` | comptoir, port, muraille, forteresse, bastion, merveille | carré, dessin placé à sa position dans la roue complète |
| `batiments/` | bâtiments hors de la roue, navire | fond transparent |
| `symboles/` | raid, pillage, conquête, soutien, ville, capitale | carré, flèche pointée vers la droite |

Augmenter ensuite le `?v=` des fichiers `magna-carta.js` et `magna-carta.css` dans `templates/world.twig` seulement s'ils changent.
Une nouvelle ressource sans image n'est pas dessinée.
