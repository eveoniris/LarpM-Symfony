/**
 * Page /magna-carta/export : dessine la Magna Carta d'un opus en un seul SVG, que le navigateur imprime ou enregistre en PDF.
 * Les tracés et les textes restent vectoriels. Le fond a la définition de la LH7 imprimée (8192 pixels de large).
 */
(function () {
    'use strict';

    // Pixels du zoom 5 de la carte : x = longitude x 32, y = -latitude x 32
    var ECHELLE = 32, LARGEUR = 8192, HAUTEUR = 5570, ZOOM = 5, TUILE = 256;
    // Rapport d'une page A0 à A3 en paysage. Le bas, sous la carte, reçoit le titre et la légende.
    var PAGE = Math.floor(LARGEUR * 841 / 1189);
    // Taille d'une icône : celle de l'écran au zoom maximal
    var T = 56;
    var ENCRE = '#111', TITRES = "'Cinzel Variable', Cinzel, Georgia, serif", TEXTES = "Georgia, 'Times New Roman', serif";

    var zone, base, images, svg;
    var dessines = {}; // ce qui figure sur la carte, donc dans la légende

    // --- Chargement ---

    function lire(chemin) {
        return fetch(base + chemin, {credentials: 'same-origin'}).then(function (reponse) {
            if (reponse.redirected) throw new Error('vous n’êtes plus connecté');
            if (!reponse.ok) throw new Error(chemin + ' ne répond pas (' + reponse.status + ')');
            return reponse.json();
        });
    }

    function chargerImage(adresse) {
        return new Promise(function (resolve, reject) {
            var image = new Image();
            image.onload = function () {
                resolve(image);
            };
            image.onerror = function () {
                reject(new Error('image introuvable : ' + adresse));
            };
            image.src = adresse;
        });
    }

    // Assemble les tuiles, avec l'eau en bleu, en une seule image : pas de raccord visible à l'impression
    function chargerFond() {
        var toile = document.createElement('canvas');
        toile.width = LARGEUR;
        toile.height = HAUTEUR;
        var contexte = toile.getContext('2d', {willReadFrequently: true});
        if (!contexte) return Promise.reject(new Error('image trop grande pour ce navigateur'));
        var tuiles = [];
        for (var x = 0; x * TUILE < LARGEUR; x++) {
            for (var y = 0; y * TUILE < HAUTEUR; y++) tuiles.push([x, y]);
        }
        return Promise.all(tuiles.map(function (tuile) {
            return chargerImage(base + 'img/map_clean/' + ZOOM + '/' + tuile[0] + '/' + tuile[1] + '.png').then(function (image) {
                contexte.drawImage(image, tuile[0] * TUILE, tuile[1] * TUILE);
                var pixels = contexte.getImageData(tuile[0] * TUILE, tuile[1] * TUILE, TUILE, TUILE);
                CarteGeometrie.teinterEau(pixels.data);
                contexte.putImageData(pixels, tuile[0] * TUILE, tuile[1] * TUILE);
            });
        })).then(function () {
            return new Promise(function (resolve, reject) {
                toile.toBlob(function (blob) {
                    if (blob) resolve(URL.createObjectURL(blob));
                    else reject(new Error('image trop grande pour ce navigateur, essayez sur un ordinateur'));
                }, 'image/jpeg', 0.92);
            });
        });
    }

    // --- Briques SVG ---

    function creer(nom, attributs, parent) {
        var element = document.createElementNS('http://www.w3.org/2000/svg', nom);
        Object.keys(attributs).forEach(function (cle) {
            element.setAttribute(cle, attributs[cle]);
        });
        if (parent) parent.appendChild(element);
        return element;
    }

    function calque(nom) {
        return creer('g', nom ? {'class': 'export-' + nom} : {}, svg);
    }

    function pixel(point) {
        return [point[0] * ECHELLE, -point[1] * ECHELLE];
    }

    function chemin(points, ferme) {
        return 'M' + points.map(function (point) {
            return pixel(point).map(function (valeur) {
                return valeur.toFixed(1);
            }).join(' ');
        }).join('L') + (ferme ? 'Z' : '');
    }

    function polygones(geometrie) {
        return geometrie.type === 'MultiPolygon' ? geometrie.coordinates : [geometrie.coordinates];
    }

    function contour(geometrie) {
        return polygones(geometrie).map(function (anneaux) {
            return anneaux.map(function (anneau) {
                return chemin(anneau, true);
            }).join('');
        }).join('');
    }

    // Lignes centrées sur y. Le halo est un contour, pas un flou, pour rester net et vectoriel.
    function ecrire(parent, lignes, x, y, style) {
        var texte = creer('text', {
            'text-anchor': style.ancre || 'middle',
            'font-family': style.police || TEXTES,
            'font-size': style.taille,
            'font-weight': style.graisse || 400,
            fill: style.couleur || ENCRE
        }, parent);
        if (style.halo) {
            texte.setAttribute('stroke', style.halo);
            texte.setAttribute('stroke-width', style.taille * (style.contour || 0.16));
            texte.setAttribute('stroke-linejoin', 'round');
            texte.setAttribute('paint-order', 'stroke');
        }
        lignes.forEach(function (ligne, rang) {
            creer('tspan', {x: x.toFixed(1), y: (y + style.taille * (0.35 + (rang - (lignes.length - 1) / 2) * 1.1)).toFixed(1)}, texte).textContent = ligne;
        });
        return texte;
    }

    // Coupe un nom long en deux lignes de longueur proche
    function couper(nom, longueur) {
        var mots = String(nom || '').trim().split(/\s+/), meilleur = [mots.join(' ')];
        if (meilleur[0].length <= longueur) return meilleur;
        var maximum = Infinity;
        for (var i = 1; i < mots.length; i++) {
            var lignes = [mots.slice(0, i).join(' '), mots.slice(i).join(' ')];
            var long = Math.max(lignes[0].length, lignes[1].length);
            if (long < maximum) {
                maximum = long;
                meilleur = lignes;
            }
        }
        return meilleur;
    }

    // Plus grande taille, dans les bornes, qui fait tenir les lignes dans la largeur
    function tailleTexte(lignes, largeur, minimum, maximum, chasse) {
        var long = Math.max.apply(null, lignes.map(function (ligne) {
            return ligne.length;
        }));
        return Math.max(minimum, Math.min(maximum, largeur / (long * chasse)));
    }

    function poserImage(parent, image, x, y, taille, angle) {
        var attributs = {href: images + image, x: (x - taille / 2).toFixed(1), y: (y - taille / 2).toFixed(1), width: taille, height: taille};
        if (angle) attributs.transform = 'rotate(' + angle.toFixed(1) + ' ' + x.toFixed(1) + ' ' + y.toFixed(1) + ')';
        return creer('image', attributs, parent);
    }

    // Disque gris à quatre quartiers, comme .mc-roue à l'écran
    function poserRoue(parent, quartiers, x, y, taille) {
        creer('circle', {cx: x, cy: y, r: taille * 0.415, fill: 'none', stroke: '#777', 'stroke-width': taille * 0.17}, parent);
        creer('circle', {cx: x, cy: y, r: taille * 0.17, fill: '#777'}, parent);
        creer('circle', {cx: x, cy: y, r: taille * 0.27, fill: 'none', stroke: '#777', 'stroke-width': taille * 0.14}, parent);
        quartiers.forEach(function (quartier) {
            poserImage(parent, quartier.image, x, y, taille);
        });
        quartiers.forEach(function (quartier) {
            if (quartier.nombre < 2) return;
            // sous la roue pour la merveille, qui est au centre
            ecrire(parent, ['×' + quartier.nombre], x + quartier.place[0] * taille * 0.45, y + (quartier.place[1] || 1) * taille * 0.45, {
                taille: taille * 0.3, graisse: 700, halo: '#efe7d8'
            });
        });
    }

    // --- Calques ---

    // Couleur de chaque pays, et des régions qu'aucun pays tracé ne recouvre
    function dessinerPays(pays) {
        var fonds = calque();
        pays.forEach(function (territoire) {
            // un pays sans couleur garde celle du papier
            if (territoire.color) creer('path', {d: contour(territoire.geometrie), fill: territoire.color, 'fill-opacity': 0.35, 'fill-rule': 'evenodd'}, fonds);
        });
    }

    function nommerPays(pays) {
        var noms = calque();
        pays.forEach(function (territoire) {
            var place = polygones(territoire.geometrie).map(CarteGeometrie.placeNom).reduce(function (meilleure, autre) {
                return !meilleure || (autre && autre.largeur > meilleure.largeur) ? autre : meilleure;
            }, null);
            if (!place) return;
            var lignes = couper(territoire.name.toLocaleUpperCase('fr'), 12), point = pixel(place.point);
            ecrire(noms, lignes, point[0], point[1], {
                police: TITRES, couleur: '#fff', halo: '#3a3227', contour: 0.05, taille: tailleTexte(lignes, place.largeur * ECHELLE, 30, 96, 0.8)
            });
        });
    }

    function dessinerContoursFiefs(fiefs) {
        var contours = calque();
        fiefs.forEach(function (fief) {
            creer('path', {d: contour(fief.geometrie), fill: 'none', stroke: '#2b2b2b', 'stroke-width': 3, 'stroke-dasharray': '16 7 4 7'}, contours);
        });
    }

    function dessinerZones(zones) {
        var groupe = calque(), limites = CarteGeometrie.limitesEnMer(zones);
        if (!limites.length) return;
        dessines.limites = true;
        creer('path', {
            d: limites.map(function (limite) {
                return chemin(limite);
            }).join(''), fill: 'none', stroke: '#fff', 'stroke-width': 4, 'stroke-dasharray': '16 12'
        }, groupe);
        zones.forEach(function (zoneMaritime) {
            var place = CarteGeometrie.placeNom(JSON.parse(zoneMaritime.geojson).geometry.coordinates);
            if (!place) return;
            var lignes = couper(zoneMaritime.nom, 12), point = pixel(place.point);
            ecrire(groupe, lignes, point[0], point[1], {couleur: '#fff', taille: tailleTexte(lignes, place.largeur * ECHELLE, 28, 52, 0.55)});
        });
    }

    function dessinerFleuves(fleuves) {
        var groupe = calque();
        fleuves.forEach(function (fleuve) {
            var points = JSON.parse(fleuve.geojson).geometry.coordinates.slice();
            // le nom suit le tracé, de gauche à droite
            if (points[0][0] > points[points.length - 1][0]) points.reverse();
            var id = 'fleuve-' + fleuve.id;
            dessines.fleuve = true;
            creer('path', {id: id, d: chemin(points), fill: 'none', stroke: '#0a6fd6', 'stroke-width': 18, 'stroke-linejoin': 'round'}, groupe);
            var texte = creer('text', {'font-family': TEXTES, 'font-size': 22, 'font-style': 'italic', fill: '#fff', 'text-anchor': 'middle', dy: 7}, groupe);
            creer('textPath', {href: '#' + id, startOffset: '50%'}, texte).textContent = fleuve.nom;
        });
    }

    // choisie à la main, sinon calculée d'après le tracé
    function positionFief(fief, donnees) {
        return (donnees[fief.id] && donnees[fief.id].position) || CarteGeometrie.centre(fief.geometrie);
    }

    function dessinerFiefs(fiefs, donnees) {
        var groupe = calque();
        fiefs.forEach(function (fief) {
            var detail = donnees[fief.id] || {}, point = pixel(positionFief(fief, donnees));
            var ressources = (detail.ressources || []).filter(function (ressource) {
                return ressource.image;
            });
            var quartiers = CarteGeometrie.roue(detail.constructions || []);
            var largeur = ressources.length * T * 1.2 + (quartiers.length ? T : 0), x = point[0] - largeur / 2;
            ressources.forEach(function (ressource) {
                poserImage(groupe, ressource.image, x + T * 0.6, point[1], T * 1.2);
                x += T * 1.2;
            });
            if (quartiers.length) {
                quartiers.forEach(function (quartier) {
                    dessines[quartier.icone] = true;
                });
                poserRoue(groupe, quartiers, x + T / 2, point[1], T);
            }
            var lignes = couper(fief.name, 18);
            // au-dessus des icônes, ou à leur place s'il n'y en a pas
            ecrire(groupe, lignes, point[0], point[1] - (largeur ? T * 0.62 + lignes.length * 10 : 0), {taille: 18, graisse: 700, halo: '#efe7d8'});
        });
    }

    // Villes et capitales : taille de l'image et du nom
    var LIEUX = {ville: {image: 0.35, nom: 16}, capitale: {image: 0.6, nom: 22}};

    function dessinerSymboles(symboles, nom) {
        var groupe = calque(nom);
        symboles.forEach(function (symbole) {
            var geometrie = JSON.parse(symbole.geojson).geometry;
            dessines[symbole.type] = true;
            if (symbole.type === 'route_commerciale') {
                creer('path', {d: chemin(geometrie.coordinates), fill: 'none', stroke: '#660099', 'stroke-width': 14, 'stroke-dasharray': '20 8 6 8'}, groupe);
                return;
            }
            var point, angle = 0, lieu = LIEUX[symbole.type];
            if (geometrie.type === 'LineString') {
                var depart = pixel(geometrie.coordinates[0]), arrivee = pixel(geometrie.coordinates[1]);
                point = [(depart[0] + arrivee[0]) / 2, (depart[1] + arrivee[1]) / 2];
                // l'image pointe vers la droite
                angle = Math.atan2(arrivee[1] - depart[1], arrivee[0] - depart[0]) * 180 / Math.PI;
            } else {
                point = pixel(geometrie.coordinates);
            }
            if (symbole.type === 'exploration') {
                ecrire(groupe, ['E'], point[0], point[1], {taille: T * 1.4, graisse: 700}).setAttribute('font-style', 'italic');
            } else {
                poserImage(groupe, (symbole.type === 'navire' ? 'batiments/' : 'symboles/') + symbole.type + '.png', point[0], point[1], T * (lieu ? lieu.image : 1.4), angle);
            }
            if (symbole.libelle) ecrire(groupe, [symbole.libelle], point[0], point[1] + (lieu ? T * lieu.image / 2 + lieu.nom * 0.6 : T * 0.75), {taille: lieu ? lieu.nom : 18, graisse: 700, halo: '#efe7d8'});
        });
    }

    // Navires à flot, à la même place qu'à l'écran au zoom maximal. Renvoie ceux qui n'ont pas de position.
    function dessinerNavires(navires, zones, fleuves, fiefs, donnees) {
        var groupe = calque('navires'), voisins = {};

        function parId(liste, id) {
            return liste.filter(function (element) {
                return element.id === id;
            })[0];
        }

        function ancrage(navire) {
            var zoneMaritime = parId(zones, navire.zone), fleuve = parId(fleuves, navire.fleuve), fief = parId(fiefs, navire.territoire);
            if (zoneMaritime) {
                var place = CarteGeometrie.placeNom(JSON.parse(zoneMaritime.geojson).geometry.coordinates);
                return place && place.point;
            }
            var centre = fief ? positionFief(fief, donnees) : null;
            return fleuve ? CarteGeometrie.pointFleuve(JSON.parse(fleuve.geojson).geometry.coordinates, centre) : centre;
        }

        return navires.filter(function (navire) {
            if (navire.etat !== 'a_flot') return false;
            var position = navire.geojson ? JSON.parse(navire.geojson).geometry.coordinates : ancrage(navire);
            if (!position) return true;
            var point = pixel(position);
            if (!navire.geojson) {
                // par rangées de quatre, sous le nom de la zone ou les icônes du fief
                var cle = position.join(), rang = voisins[cle] = (voisins[cle] || 0) + 1;
                point = [point[0] + ((rang - 1) % 4 - 1.5) * 1.7 * T, point[1] + (1.6 + Math.floor((rang - 1) / 4) * 1.9) * T];
            }
            dessines.flotte = true;
            poserImage(groupe, 'batiments/navire.png', point[0], point[1], T * 1.4);
            ecrire(groupe, [navire.numero], point[0], point[1] + T * 0.85, {taille: 26, graisse: 700, halo: '#efe7d8'});
            return false;
        });
    }

    // --- Titre et légende, sous la carte ---

    function dessinerBandeau() {
        var bandeau = calque(), hauteur = PAGE - HAUTEUR, milieu = HAUTEUR + hauteur / 2;
        creer('rect', {x: 0, y: HAUTEUR, width: LARGEUR, height: hauteur, fill: '#efe7d8'}, bandeau);
        creer('path', {d: 'M0 ' + HAUTEUR + 'H' + LARGEUR, stroke: '#3a3227', 'stroke-width': 8}, bandeau);
        ecrire(bandeau, ['Magna Carta'], 80, milieu - 38, {ancre: 'start', police: TITRES, graisse: 700, taille: 100});
        var date = new Intl.DateTimeFormat('fr-FR', {dateStyle: 'long'}).format(new Date());
        ecrire(bandeau, [(zone.dataset.opus ? zone.dataset.opus + ', édition du ' : 'Édition du ') + date], 84, milieu + 58, {ancre: 'start', taille: 46});

        var entrees = [];
        JSON.parse(zone.dataset.symboles).forEach(function (symbole) {
            if (!dessines[symbole.type]) return;
            entrees.push({label: symbole.label, classe: LIEUX[symbole.type] && 'export-lieux', dessiner: function (groupe, x, y) {
                if (symbole.image) poserImage(groupe, symbole.image, x, y, 80);
                else if (symbole.type === 'exploration') ecrire(groupe, ['E'], x, y, {taille: 80, graisse: 700}).setAttribute('font-style', 'italic');
                else ligne(groupe, x, y, '#660099', 14, '20 8 6 8');
            }});
        });
        if (dessines.flotte) entrees.push({label: 'Navire (groupe et rang)', classe: 'export-navires', dessiner: function (groupe, x, y) {
            poserImage(groupe, 'batiments/navire.png', x, y, 80);
        }});
        if (dessines.fleuve) entrees.push({label: 'Fleuve', dessiner: function (groupe, x, y) {
            ligne(groupe, x, y, '#0a6fd6', 18);
        }});
        if (dessines.limites) entrees.push({label: 'Limite de zone maritime', dessiner: function (groupe, x, y) {
            creer('rect', {x: x - 50, y: y - 30, width: 100, height: 60, fill: '#8088a8'}, groupe);
            ligne(groupe, x, y, '#fff', 4, '16 12');
        }});
        JSON.parse(zone.dataset.quartiers).forEach(function (quartier) {
            if (!dessines[quartier.icone]) return;
            entrees.push({label: quartier.label, dessiner: function (groupe, x, y) {
                poserRoue(groupe, [{image: quartier.image, nombre: 1}], x, y, 80);
            }});
        });

        var debut = 1750, colonnes = Math.max(4, Math.ceil(entrees.length / 2)), pas = Math.min(900, (LARGEUR - debut) / colonnes);
        entrees.forEach(function (entree, rang) {
            var groupe = creer('g', entree.classe ? {'class': entree.classe} : {}, bandeau);
            var x = debut + (rang % colonnes) * pas, y = milieu + (rang < colonnes ? -48 : 48);
            entree.dessiner(groupe, x + 50, y);
            ecrire(groupe, [entree.label], x + 120, y, {ancre: 'start', taille: Math.min(44, (pas - 140) / (entree.label.length * 0.5))});
        });
    }

    function ligne(parent, x, y, couleur, epaisseur, pointilles) {
        var attributs = {d: 'M' + (x - 50) + ' ' + y + 'h100', stroke: couleur, 'stroke-width': epaisseur};
        if (pointilles) attributs['stroke-dasharray'] = pointilles;
        creer('path', attributs, parent);
    }

    // --- Assemblage ---

    function traces(liste) {
        return liste.filter(function (territoire) {
            return territoire.geom;
        }).map(function (territoire) {
            var geom = JSON.parse(territoire.geom);
            return {id: territoire.id, name: territoire.name, color: territoire.color, geometrie: geom.geometry || geom};
        });
    }

    function paysAColorier(pays, regions) {
        return pays.concat(RegionsHorsPays.regionsHorsPays(regions.map(function (region) {
            return Object.assign({geometry: region.geometrie}, region);
        }), pays.map(function (territoire) {
            return territoire.geometrie;
        })));
    }

    function choisirFormat() {
        var mesures = document.getElementById('export-format').value.split('x');
        var style = document.getElementById('export-page') || document.head.appendChild(document.createElement('style'));
        style.id = 'export-page';
        style.textContent = '@page { size: ' + mesures[0] + 'mm ' + mesures[1] + 'mm; margin: 0; }';
    }

    function preparer() {
        zone = document.getElementById('export-carte');
        base = zone.dataset.base;
        images = base + 'img/magna-carta/';
        var etat = document.getElementById('export-etat'), bouton = document.getElementById('export-imprimer');
        var opus = '?gn=' + encodeURIComponent(zone.dataset.gn);

        choisirFormat();
        document.getElementById('export-format').onchange = choisirFormat;
        document.getElementById('export-gn').onchange = function () {
            this.form.submit();
        };
        ['navires', 'lieux'].forEach(function (nom) {
            var choix = document.getElementById('export-' + nom);
            choix.onchange = function () {
                zone.classList.toggle('sans-' + nom, !choix.checked);
            };
            // un rechargement peut garder l'ancien état de la case
            choix.onchange();
        });
        bouton.onclick = function () {
            window.print();
        };

        Promise.all([
            lire('world/countries.json'), lire('world/regions.json'), lire('world/fiefs.json'),
            lire('world/magna-carta/territoires'), lire('world/magna-carta/zones'), lire('world/magna-carta/fleuves'),
            lire('world/magna-carta/symboles' + opus), lire('world/magna-carta/navires' + opus), chargerFond()
        ]).then(function (r) {
            var fiefs = traces(r[2]), pays = paysAColorier(traces(r[0]), traces(r[1]));
            // sans tracé, un fief ne figure que s'il a été placé à la main
            var places = fiefs.concat(r[2].filter(function (fief) {
                return !fief.geom && r[3][fief.id] && r[3][fief.id].position;
            }));
            svg = creer('svg', {viewBox: '0 0 ' + LARGEUR + ' ' + PAGE, preserveAspectRatio: 'none', role: 'img', 'aria-label': 'Magna Carta'});
            creer('image', {href: r[8], x: 0, y: 0, width: LARGEUR, height: HAUTEUR}, svg);
            dessinerPays(pays);
            dessinerContoursFiefs(fiefs);
            dessinerZones(r[4]);
            dessinerFleuves(r[5]);
            // les routes et les flèches passent sous les noms et les icônes
            dessinerSymboles(r[6].filter(function (symbole) {
                return symbole.type === 'route_commerciale';
            }));
            nommerPays(pays);
            dessinerSymboles(r[6].filter(function (symbole) {
                return LIEUX[symbole.type];
            }), 'lieux');
            dessinerFiefs(places, r[3]);
            dessinerSymboles(r[6].filter(function (symbole) {
                return symbole.type !== 'route_commerciale' && !LIEUX[symbole.type];
            }));
            var sansPosition = dessinerNavires(r[7], r[4], r[5], places, r[3]);
            dessinerBandeau();

            var icones = {};
            svg.querySelectorAll('image').forEach(function (image) {
                icones[image.getAttribute('href')] = true;
            });
            return Promise.all(Object.keys(icones).map(chargerImage).concat(document.fonts.load('700 96px "Cinzel Variable"'))).then(function () {
                zone.appendChild(svg);
                bouton.disabled = false;
                etat.textContent = 'Carte prête.' + (sansPosition.length
                    ? ' Navires absents, car sans position : ' + sansPosition.map(function (navire) {
                        return navire.numero;
                    }).join(', ') + '.'
                    : '');
            });
        }).catch(function (erreur) {
            etat.textContent = 'La carte n’a pas pu être préparée : ' + erreur.message + '. Rechargez la page.';
        });
    }

    preparer();
})();
