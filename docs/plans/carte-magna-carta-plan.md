# Plan : carte /world et Magna Carta dynamique

Rédigé le 2026-11-30. **Statut au 2026-12-25 : première version codée** sur `feat/carte-magna-carta`, voir le suivi en fin de
fichier. Mode d'emploi : `docs/carte-magna-carta.md`.

## 0. Corrections apportées au plan pendant la réalisation

- Décisions du 2026-12-25 : la Magna Carta est une page à part (`/magna-carta`), réservée aux admins et aux cartographes. La carte du
  monde et le calcul d'itinéraire sont ouverts à tous. Le mode édition s'active à la demande.

- Rôles : `ROLE_CARTOGRAPHE` a été sorti de l'héritage d'ADMIN et d'ORGA entre-temps. C'est le rôle dédié (Q2, B9 réglés).
- Vraie cause des enregistrements impossibles : le bouton « Sauver » appelait `cartographie`, variable locale au script.
- Modules leaflet.draw jamais chargés (intersections, tactile) : fermer un tracé en cliquant son point échouait pour tous (corrigé).
- B6 est une fausse alerte : `L.control.window` attend bien l'élément DOM.
- B11 est faux : une échelle en km existait déjà. Le décompte des jours et deux moyens de transport étaient erronés (corrigé).
- Q1 : oui, les tracés de la base se superposent exactement à la Magna Carta LH7.
- La ressource dessinée sur la Magna Carta est dans `importations`, pas dans `exportations` (14 fiefs comparés).

Sources : code de `/world` (`templates/world.twig`, `HomepageController`), entités `Territoire`, `Construction`, `TerritoireGuerre`,
règles LH7 (`LH7-Les-regles-du-jeu-2025-05-31.pdf`, chapitre Domaine, p. 30 à 39), Magna Carta LH7 (`LH7-Magna-Carta.pdf` :
une seule page A0 paysage, 119 x 84 cm, une image raster, aucun texte exploitable). La Magna Carta est aujourd'hui servie comme
document de la règle 102 (`/rule/102/detail`).

## 1. État des lieux

### Ce qui existe
- `/world` : Leaflet 1.0.3 (2017) en CRS.Simple, logique inline dans `templates/world.twig` (environ 1200 lignes, objet `cartographie`).
  Calques Pays / Régions / Fiefs (GeoJSON chargé par `/world/countries.json`, `/world/regions.json`, `/world/fiefs.json`),
  fonds « Base » (`img/map`) et « Vide » (`img/map_clean`), minimap, plein écran, position souris, fenêtre d'info.
- Outils : tracé de territoire/région/fief (ROLE_TERRITOIRE), itinéraire avec distance et temps de trajet (tout connecté),
  boutons « route commerciale » et « fortification » (ORGA ou SCÉNARISTE) sans effet.
- Stockage : `Territoire.geojson` (texte GeoJSON brut), `color`. 374 territoires sur 398 ont une géométrie en local.
- Données de jeu déjà en base et utiles à la Magna Carta : propriétaire (`groupe`), `constructions` (avec `defense` et `revenu`),
  exportations (`Ressource`), religion, sanctuaire, `TerritoireGuerre` (puissance, protection), `Merveille`, frontaliers
  (`app:territoire-pre-generer-frontaliers`, `Service/GeoJson`).
- Tuiles : `assets/img/map_clean` et `public/img/map_clean` complets (zooms 0 à 6). `assets/img/map` complet (zooms 2 à 6),
  mais `public/img/map` n'a que 26 fichiers en local : le fond « Base » renvoie 404 en local (deploy.yml copie les tuiles en prod,
  à vérifier en prod avant de parler de bug). Aucun script de génération de tuiles dans le dépôt (gdal2tiles, externe).

### Ce qui ne marche pas (constaté dans le code)
| # | Problème | Où |
|---|----------|----|
| B1 | Écriture de géométrie : tout ROLE_TERRITOIRE réécrit n'importe quel territoire, `TerritoireVoter` non appelé | `HomepageController.php:160-186` |
| B2 | Pas de jeton CSRF sur le POST d'enregistrement | `world.twig:1156-1222` |
| B3 | Validation minimale du GeoJSON (seulement la clé `type`) | `HomepageController.php:172-175` |
| B4 | Modifier un polygone existant n'est jamais sauvegardé (`drawEdited` vide, seules les formes de la session sont éditables) | `world.twig:1243-1254` |
| B5 | Outils route commerciale / fortification visibles mais commentés, calques jamais alimentés | `world.twig:568-579, 980-995, 1237-1241` |
| B6 | `L.control.window(map, ...)` utilise l'élément DOM `#map` au lieu de `this.map` | `world.twig:312` |
| B7 | Variables globales implicites (`label`, `i`, `geom`, `marker`) | `world.twig:607, 855, 1092, 1096` |
| B8 | Code de test et `console.log` (polygone en dur), appel à `world/groupes.json` inexistant | `world.twig:1082-1109, 1309-1324` |
| B9 | Rôles : ROLE_ADMIN hérite de ROLE_ORGA qui hérite de ROLE_CARTOGRAPHE, donc tout admin édite la carte, contrairement au souhait (super admin et cartographe seulement) | `security.yaml:79, 93-94` |
| B10 | L'outil d'édition (drawControl) est ajouté pour ROLE_USER | `world.twig:1290` |
| B11 | Distance : calcul en unités de carte, sans échelle réelle ni terrain (mer, montagne, route) | `world.twig:850-869, 930-971` |
| B12 | Fief sans géométrie (ex. territoire 438) invisible sans signalement | voir `territoire-acces-carte-plan.md` |

Annexes repérées en passant (hors périmètre, à ne pas oublier) : `AbstractController.php:849` écrit `Content-Control` au lieu de
`Cache-Control` ; `/rule/102/document` répond 404 en local (fichier absent en local, à vérifier en prod) ; signature
`Rule::getDocument(string $projectDir)` obligatoire alors que le trait la déclare optionnelle (à tester).

## 2. Ce que la Magna Carta doit représenter (règles LH7)

Les fiefs de la Magna Carta sont, a priori, les fiefs `Territoire` de `/world` (question Q1). La Magna Carta devient alors un
**calque « Domaine » de /world** plus un **export grand format**, pas un second outil.

| Élément | En base aujourd'hui ? | Proposition |
|---------|----------------------|-------------|
| Fief : nom, propriétaire, suzerain, nation (couleur) | oui (`Territoire`, `groupe`, parent) | affichage |
| Ressource exportée (icône) | oui (`exportations`) | icône par `Ressource` (champ icône à ajouter) |
| Constructions : comptoir, forteresse, murailles, bastion, port, palais, temple, sanctuaire, route, merveille | oui (`Construction` M2M) | icône par `Construction` (champ icône), pas de codage en dur : les règles changent au prochain opus |
| Fief instable | non (calculé : renommée du suzerain, isolement) | badge, calcul en service |
| Zones maritimes et fluviales (« cases ») | **non** | nouvelles géométries (type de territoire « mer » ou entité `ZoneMaritime`) |
| Zones d'exploration « E » (3 explorations max) | **non** | attribut de zone maritime ou de fief + compteur |
| Grandes routes commerciales (pointillés bruns) | **non** | entité `Liaison` (type route commerciale, polyligne) |
| Soutien (flèche blanche double, entre fiefs adjacents) | **non** | entité `Liaison` (type soutien, fief A, fief B, GN) |
| Conquête / débarquement (flèche rouge) | **non** | `Liaison` (type conquête, attaquant, cible, GN) |
| Raid (symbole au nom du groupe) | **non** | marqueur lié à un ordre |
| Navire (pion au nom du groupe) | oui, `navire` et `navire_opus` | jeton bataille navale et phases de jeu : non |

Règle utile pour la validation automatique : un seul lien entre deux fiefs (soutien ou conquête, la conquête prévaut), un soutien
seulement entre fiefs adjacents, adjacence par frontière commune (les fleuves ne la rompent pas). Les frontaliers existent déjà.

Tout ce qui est « par opus » (soutiens, conquêtes, navires) est rattaché à un **GN** : on garde l'historique et on peut afficher
la Magna Carta d'un opus passé.

## 3. Étapes proposées

### Lot A : rendre la carte actuelle fiable (prérequis de tout le reste)
- A1. Sécurité de l'écriture : voter `CARTE_EDIT` (super admin, ou rôle cartographe porté directement, voir Q2), CSRF sur le POST,
  validation stricte du GeoJSON (Feature/Polygon/MultiPolygon, coordonnées dans les bornes). Corrige B1, B2, B3, B9.
- A2. Édition réelle : charger les polygones existants dans `drawnItems` pour les éditeurs, sauvegarder `draw:edited` et
  `draw:deleted` (avec confirmation), undo par historique. Corrige B4, B10.
- A3. Historique des géométries : table `territoire_geojson_historique` (ancien geojson, auteur, date) pour revenir en arrière.
  Utile vu que l'édition à la souris casse facilement un tracé.
- A4. Nettoyage : sortir le JS de `world.twig` vers `assets/` (AssetMapper, compatible CSP), retirer le code mort et debug,
  boutons fantômes masqués tant qu'ils ne font rien. Corrige B5 à B8.
- A5. Signaler les fiefs sans géométrie (liste pour le cartographe, bouton « tracer ce fief »). Lié à B12.
- A6. Fond « Base » : vérifier la copie des tuiles en prod, corriger la copie locale (docker ou README).
- A7. Tests fonctionnels : accès par rôle (anonyme, USER, SCÉNARISTE, ADMIN, CARTOGRAPHE, SUPER_ADMIN), POST refusé sans CSRF.

Montée de Leaflet 1.0.3 vers 1.9 et leaflet.draw vers Leaflet-Geoman : **à décider** (Q4). Geoman gère mieux l'édition de sommets
partagés entre fiefs voisins (snapping), qui est le vrai point douloureux de l'édition de frontières.

### Lot B : distances et temps de trajet pour les joueurs (USER)
- B1. Échelle : définir l'équivalence unité de carte vers lieues ou km (paramètre global éditable par le cartographe).
- B2. Vitesses par mode (pied, cheval, caravane, navire) et par terrain (route, plaine, montagne, mer) en paramètres, pas en dur.
- B3. Itinéraire par fiefs (graphe des frontaliers, plus court chemin) en plus du tracé libre : nombre de fiefs et de nations
  traversés, ce qui sert directement aux règles de caravane (1 pièce d'argent par fief traversé, X = nations traversées).
- B4. Pour USER : outil en lecture seule, aucune donnée secrète (respect SEC-01 : pas de description secrète, pas de propriétaire
  masqué).

### Lot C : génération de la carte depuis map_clean (module PHP attendu)
- C1. **Attente des fichiers PHP de l'utilisateur.** Rien à concevoir avant de les avoir lus.
- C2. Intégration derrière le même voter `CARTE_EDIT`, en commande Symfony (`app:carte:generer`) pour fonctionner aussi en CLI.
  Contrainte d’hébergement mutualisé : génération lourde en CLI ou en local, puis envoi des tuiles, pas dans une requête web.
- C3. Rendu combiné : fond map_clean + polygones colorés par nation + icônes, exporté en tuiles (pour /world) et en image
  haute définition (pour l'impression).

### Lot D : Magna Carta dynamique (calque Domaine)
- D1. Modèle : icône sur `Construction` et `Ressource`, entités `ZoneMaritime` (ou type de territoire), `Liaison`
  (soutien, conquête, raid, route commerciale), `Navire`, toutes rattachées à un GN quand elles sont par opus.
- D2. Calque « Domaine » sur /world : couleurs de nation, icônes d'export et de constructions, flèches, pions de navire,
  badge instable. Lecture pour orga, scénaristes, wargame ; vue joueur limitée à ce qui est public sur la Magna Carta physique.
- D3. Édition (super admin et cartographe) : poser une icône, tracer une liaison entre deux fiefs avec contrôle d'adjacence,
  déplacer un navire, zones E et compteur d'explorations.
- D4. Export grand format : rendu serveur ou navigateur en SVG/PDF vectoriel A0 et plus (toile), avec légende des symboles
  générée depuis les données. Gabarit d'impression avec cartouche (opus, date).
- D5. Remplacer la règle 102 par un lien vers la vue Magna Carta de l'opus, en gardant le PDF historique.

### Lot E : branchement sur les phases d'ordres et le dépouillement (à terme)
Oui, c'est cohérent et c'est même le principal intérêt d'avoir des liaisons et navires en base :
- E1. Les ordres saisis au dépouillement (`DepouillementOrdresService`, plan G3c) créent des `Liaison` et des mouvements de
  `Navire` à l'état « proposé ». On réutilise le modèle d'ordres existant, pas de second modèle.
- E2. Validation par le wargame et les scénaristes (comme prévu dans G3c), puis passage à « appliqué » : la Magna Carta de
  l'opus suivant se construit depuis les ordres validés, dans l'ordre de résolution des règles (recrutements, intrigues,
  constructions, soutiens, caravanes, production, raids, conquêtes, par initiative).
- E3. Phases de navigation en jeu (3 phases, 4 mouvements par navire) : saisie à la tente d'ordres sur la carte, résolution
  des batailles navales.
- E4. Phases 2 et 3 d'inter-jeu (modifications jusqu'au 1er juillet / 31 décembre, malus d'initiative) : rattachées à la
  timeline GN (`gn-timeline-plan`), qui ouvre et ferme les fenêtres de modification.
- E5. Résultats (conquête gagnée, construction détruite) répercutés sur `Territoire` à la clôture de l'opus.

## 4. Autres propositions
- Carte en lecture pour les joueurs sur mobile (375 px), avec le fief de leur groupe mis en avant.
- Acte de propriété de fief généré en PDF depuis la base (les règles le décrivent : propriétaire, suzerain, religions,
  production, export, défense, revenus, bâtiments). Supprime une saisie manuelle par opus.
- Vérification automatique des ordres illégaux (soutien manquant, fief cible mal nommé, adjacence) avant la tente d'ordres.
- Vue « différences entre deux opus » de la Magna Carta (qui a gagné ou perdu quoi), utile aux scénaristes pour les backgrounds.
- Rulebook : ajouter les règles de Domaine dans `docs/rulebook/` avec ancres de tests, puisque l'opus suivant change les règles.

## 5. Ordre conseillé
A (fiabilité et droits) puis B (utile tout de suite aux joueurs) puis D1-D2 (lecture de la Magna Carta) puis C (dès réception
des fichiers PHP) puis D3-D5 puis E. A et B sont indépendants de toute décision de règles.

## 6. Questions de cadrage
- Q1. Les fiefs de la Magna Carta sont-ils exactement les fiefs `Territoire` tracés sur /world (même découpage, mêmes noms) ?
- Q2. Exclure l'admin de l'édition : faut-il retirer ROLE_CARTOGRAPHE de l'héritage de ROLE_ORGA (impacte aussi l'édition des
  fiches territoire), ou créer un rôle dédié `ROLE_CARTE_EDITION` donné au super admin et attribué à la main aux cartographes ?
- Q3. Les zones maritimes sont-elles déjà dessinées quelque part (fichier SVG, calque d'origine de la Magna Carta) ?
- Q4. Accord pour moderniser Leaflet (1.9) et remplacer leaflet.draw par Geoman (snapping des frontières) ?
- Q5. Quels changements de règles sont déjà connus pour l'opus suivant (constructions, ordres, navires) ?
- Q6. Envoi des fichiers PHP de génération depuis map_clean : quand, et sous quelle forme ?
- Q7. Que voient les joueurs (USER) de la Magna Carta : tout ce qui est sur la toile physique, ou moins ?

## 7. Suivi

| Étape | Statut |
|-------|--------|
| A1 droits, CSRF, validation | FAIT |
| A2 modification des tracés existants | FAIT (sans suppression ni accrochage aux frontières voisines) |
| A3 historique | FAIT dans le journal, sans bouton de retour arrière |
| A4 nettoyage | PARTIEL : outils fantômes retirés, le reste du JS est encore dans `world.twig` |
| A5 fiefs sans tracé | FAIT (liste dans le panneau) |
| A6 fond « Base » en local | TODO |
| A7 tests | FAIT |
| B1 à B4 | TODO, sauf corrections du calcul de temps |
| C1 | en attente des fichiers sources |
| C2, C3 | TODO |
| D1 modèle | FAIT (`construction.icone`, `carte_symbole`, `zone_maritime`, `fleuve`, `navire`, `navire_opus`), sans contrôle d'adjacence |
| Zones maritimes | FAIT : 24 zones LH7 déduites de l'image et des tracés, nom et tracé modifiables |
| Navires | FAIT : numéro permanent, alias du navigateur, position par opus fixée par le scénariste, `<numéro du groupe>-<n>` sur la carte, reprise par `app:navires:reprise` |
| Fleuves | FAIT : 15 tracés nommés, pas des zones |
| Territoire sans groupe | TODO : marqué prenable par conquête et/ou explorable (« E »), informations complétées par un scénariste |
| Modification de la carte de base | EN ATTENTE : conséquences de jeu ou de scénario, règles à préciser |
| D2 calques | FAIT, sans badge instable ni propriétaire |
| D3 pose des symboles | FAIT, sans compteur d'explorations |
| D4 export grand format | FAIT : `/magna-carta/export`, SVG imprimé en PDF par le navigateur, A0 à A3 |
| D5 lien depuis la règle 102 | TODO |
| E1 à E5 | TODO, dépend de G3c et de la timeline GN |
