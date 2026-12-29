/**
 * Page /magna-carta (calques et symboles) et mode édition des deux cartes (templates/world.twig).
 *
 * Icônes et fond : public/img/magna-carta (voir docs/carte-magna-carta.md).
 * Repère : Leaflet CRS.Simple, le même que Territoire.geojson. L'image de fond couvre 256 x 174 unités.
 */
window.MagnaCarta = (function () {
    'use strict';

    // 16384 x 11140 pixels au zoom 6, soit 64 pixels par unité (public/img/map_clean/tilemapresource.xml)
    var LIMITES_FOND = [[-11140 / 64, 0], [0, 256]];
    var TAILLES = {2: 12, 3: 20, 4: 34, 5: 56};

    var carto, map, images, jeton, opus;
    var donnees = {};
    var calqueFiefs, calqueSymboles, calqueZones;
    var zones = [];
    var panneau = null;
    var pose = null;
    var edition = null;
    var territoireAffiche = null;
    var actif = false; // vrai sur la page Magna Carta
    var modeEdition = false; // choisi par le cartographe

    /**
     * Teinte une tuile de map_clean : la mer, les lacs et les fleuves passent du brun au bleu de la Magna Carta LH7.
     * Coefficients mesurés en comparant map_clean et fond.jpg, qui ont le même dessin. Terres et montagnes restent telles quelles.
     */
    function teinterEau(pixels) {
        for (var i = 0; i < pixels.length; i += 4) {
            var r = pixels[i], v = pixels[i + 1], b = pixels[i + 2];
            if (r - b < 42 || r < 110) continue; // papier clair et contours noirs
            // proche de 1 sur l'eau, de 0 sur les montagnes, plus sombres et moins rouges
            var eau = 1 / (1 + Math.exp(-(0.57 * (r - v - 38) + 0.1 * (r - 195) + 0.8)));
            if (r > 195) eau = Math.max(eau, Math.min(1, (r - 195) / 12)); // plis clairs du papier, en mer
            eau *= Math.min(1, (r - b - 42) / 10);
            pixels[i] = r + (0.704 * r - 1.5 - r) * eau;
            pixels[i + 1] = v + (0.668 * v + 43 - v) * eau;
            pixels[i + 2] = b + (0.67 * b + 80.3 - b) * eau;
        }
    }

    function echapper(texte) {
        var div = document.createElement('div');
        div.textContent = texte == null ? '' : String(texte);
        return div.innerHTML.replace(/"/g, '&quot;');
    }

    function requete(url, champs) {
        var options = {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}};
        if (champs) {
            champs._token = jeton;
            options.method = 'POST';
            options.body = new URLSearchParams(champs);
        }
        return fetch(url, options).then(function (reponse) {
            // session perdue : l'application redirige vers une page HTML en statut 200
            if (reponse.redirected) throw new Error('vous n’êtes plus connecté, reconnectez-vous puis rechargez la page');
            return reponse.json().catch(function () {
                return {};
            }).then(function (corps) {
                if (!reponse.ok) throw new Error(corps.error || 'erreur ' + reponse.status);
                return corps;
            });
        });
    }

    function signaler(erreur) {
        window.alert('Désolé, une erreur est survenue : ' + erreur.message);
    }

    function aide(texte) {
        var zone = panneau && panneau.querySelector('.mc-aide');
        if (zone) zone.textContent = texte;
    }

    // --- Fiefs : ressource exportée et roue des constructions ---

    // portions [début, fin] de l'horizontale y situées dans le tracé, trous exclus
    function traversees(anneaux, y) {
        var xs = [];
        anneaux.forEach(function (anneau) {
            for (var i = 1; i < anneau.length; i++) {
                var a = anneau[i - 1], b = anneau[i];
                if ((a[1] > y) !== (b[1] > y)) xs.push(a[0] + (b[0] - a[0]) * (y - a[1]) / (b[1] - a[1]));
            }
        });
        xs.sort(function (a, b) {
            return a - b;
        });
        var portions = [];
        for (var i = 1; i < xs.length; i += 2) portions.push([xs[i - 1], xs[i]]);
        return portions;
    }

    // moyenne des sommets ou, si elle tombe hors du fief, milieu de son passage le plus large
    function centre(layer) {
        var geometrie = layer.toGeoJSON().geometry;
        var anneaux = geometrie.type === 'MultiPolygon' ? [].concat.apply([], geometrie.coordinates) : geometrie.coordinates;
        var x = 0, y = 0, total = 0, yMin = Infinity, yMax = -Infinity;
        anneaux.forEach(function (anneau) {
            // le dernier sommet répète le premier
            anneau.slice(0, -1).forEach(function (sommet) {
                x += sommet[0];
                y += sommet[1];
                total++;
                yMin = Math.min(yMin, sommet[1]);
                yMax = Math.max(yMax, sommet[1]);
            });
        });
        x /= total;
        y /= total;
        var dedans = traversees(anneaux, y).some(function (portion) {
            return x >= portion[0] && x <= portion[1];
        });
        if (dedans) return L.latLng(y, x);

        var largeur = 0, point = layer.getBounds().getCenter();
        for (var i = 0; i < 40; i++) {
            var hauteur = yMin + (i + 0.5) * (yMax - yMin) / 40;
            traversees(anneaux, hauteur).forEach(function (portion) {
                if (portion[1] - portion[0] <= largeur) return;
                largeur = portion[1] - portion[0];
                point = L.latLng(hauteur, (portion[0] + portion[1]) / 2);
            });
        }
        return point;
    }

    function dessinerFiefs() {
        calqueFiefs.clearLayers();
        carto.fiefsGeom.eachLayer(function (layer) {
            var fief = donnees[layer.feature.properties.id];
            if (!fief) return;

            var html = (fief.ressources || []).map(function (ressource) {
                return ressource.image ? '<img class="mc-ressource" src="' + images + ressource.image + '" alt="">' : '';
            }).join('');
            var constructions = fief.constructions || [];
            // une forteresse suppose des murailles et occupe le même quartier : elle seule est dessinée
            var forteresse = constructions.some(function (construction) {
                return construction.icone === 'forteresse';
            });
            var roue = constructions.filter(function (construction) {
                return construction.roue && !(forteresse && construction.icone === 'muraille');
            });
            if (roue.length) {
                html += '<div class="mc-roue">' + roue.map(function (construction) {
                    return '<img src="' + images + construction.image + '" alt="">';
                }).join('') + '</div>';
            }
            if (!html) return;

            L.marker(centre(layer), {
                interactive: false,
                keyboard: false,
                icon: L.divIcon({className: 'mc-fief', iconSize: [0, 0], html: '<div class="mc-boite">' + html + '</div>'})
            }).addTo(calqueFiefs);
        });
    }

    function listerSansTrace() {
        var zone = panneau && panneau.querySelector('.mc-sans-trace');
        if (!zone) return;
        var noms = Object.keys(carto.fiefsList).map(function (id) {
            return carto.fiefsList[id];
        }).filter(function (fief) {
            return !fief.geom;
        }).map(function (fief) {
            return fief.name;
        }).sort();
        zone.querySelector('summary').textContent = 'Fiefs sans tracé (' + noms.length + ')';
        zone.querySelector('ul').innerHTML = noms.map(function (nom) {
            return '<li>' + echapper(nom) + '</li>';
        }).join('');
    }

    // --- Zones maritimes ---

    // milieu de l'endroit le plus dégagé de la zone, pour y écrire son nom
    function positionNom(anneaux) {
        var transposes = anneaux.map(function (anneau) {
            return anneau.map(function (sommet) {
                return [sommet[1], sommet[0]];
            });
        });
        var ys = transposes[0].map(function (sommet) {
            return sommet[0];
        });
        var yMin = Math.min.apply(null, ys), yMax = Math.max.apply(null, ys);
        var meilleur = 0, position = null;
        for (var i = 0; i < 60; i++) {
            var y = yMin + (i + 0.5) * (yMax - yMin) / 60;
            traversees(anneaux, y).forEach(function (largeur) {
                var x = (largeur[0] + largeur[1]) / 2;
                traversees(transposes, x).forEach(function (hauteur) {
                    if (y < hauteur[0] || y > hauteur[1]) return;
                    // le texte est plus large que haut
                    var place = Math.min((largeur[1] - largeur[0]) / 6, y - hauteur[0], hauteur[1] - y);
                    if (place <= meilleur) return;
                    meilleur = place;
                    position = L.latLng(y, x);
                });
            });
        }
        return position;
    }

    // côtés communs à deux zones : ce sont les limites en mer, le reste suit la côte ou le bord de la carte
    function limitesEnMer() {
        var vus = {}, limites = [];
        zones.forEach(function (zone) {
            JSON.parse(zone.geojson).geometry.coordinates.forEach(function (anneau) {
                for (var i = 1; i < anneau.length; i++) {
                    var cle = [anneau[i - 1].join(), anneau[i].join()].sort().join(' ');
                    if (vus[cle]) limites.push(L.GeoJSON.coordsToLatLngs([anneau[i - 1], anneau[i]]));
                    vus[cle] = true;
                }
            });
        });
        return limites;
    }

    function dessinerZones() {
        calqueZones.clearLayers();
        zones.forEach(function (zone) {
            var geometrie = JSON.parse(zone.geojson).geometry;
            var layer = L.polygon(L.GeoJSON.coordsToLatLngs(geometrie.coordinates, 1), {
                pane: 'magna-zones', color: '#fff', weight: 1, opacity: 0.35, fillOpacity: 0
            });
            layer.feature = {type: 'Feature', properties: {name: zone.nom}};
            layer.on('click', function (evenement) {
                if (!modeEdition || pose || edition) return;
                L.popup().setLatLng(evenement.latlng).setContent(fenetreZone(zone, layer)).openOn(map);
            });
            layer.addTo(calqueZones);

            var position = positionNom(geometrie.coordinates);
            if (position) L.marker(position, {
                interactive: false,
                keyboard: false,
                zIndexOffset: -1000,
                icon: L.divIcon({className: 'mc-zone', iconSize: [0, 0], html: '<div class="mc-boite"><span>' + echapper(zone.nom) + '</span></div>'})
            }).addTo(calqueZones);
        });
        L.polyline(limitesEnMer(), {
            pane: 'magna-zones', color: '#fff', weight: 2, opacity: 0.95, dashArray: '6,5', lineCap: 'butt', interactive: false
        }).addTo(calqueZones);
    }

    function enregistrerZone(zone, champs) {
        return requete('world/magna-carta/zones/' + zone.id, champs).then(function (nouvelle) {
            zone.nom = nouvelle.nom;
            zone.geojson = nouvelle.geojson;
        });
    }

    function fenetreZone(zone, layer) {
        var div = document.createElement('div');
        div.innerHTML = '<label>Nom de la zone <input type="text" maxlength="100"></label> '
            + '<button type="button" data-action="renommer">Enregistrer</button> '
            + '<button type="button" data-action="tracer">Modifier le tracé</button>';
        var champ = div.querySelector('input');
        champ.value = zone.nom;
        div.querySelector('[data-action=renommer]').onclick = function () {
            enregistrerZone(zone, {nom: champ.value}).then(function () {
                map.closePopup();
                dessinerZones();
            }).catch(signaler);
        };
        div.querySelector('[data-action=tracer]').onclick = function () {
            map.closePopup();
            commencerEdition(layer, function (geojson) {
                enregistrerZone(zone, {geojson: geojson}).then(function () {
                    fermerEdition();
                    dessinerZones();
                }).catch(signaler);
            });
        };
        return div;
    }

    // --- Symboles ---

    function dessinerSymbole(symbole) {
        var geometrie = JSON.parse(symbole.geojson).geometry;
        var layer;

        if (symbole.type === 'route_commerciale') {
            layer = L.polyline(L.GeoJSON.coordsToLatLngs(geometrie.coordinates), {
                color: '#660099', weight: 6, opacity: 0.9, dashArray: '10,8', lineCap: 'butt'
            });
        } else {
            var position, angle = 0;
            if (geometrie.type === 'LineString') {
                var points = L.GeoJSON.coordsToLatLngs(geometrie.coordinates);
                position = L.latLng((points[0].lat + points[1].lat) / 2, (points[0].lng + points[1].lng) / 2);
                // l'image pointe vers la droite, et les latitudes montent alors que les angles CSS descendent
                angle = -Math.atan2(points[1].lat - points[0].lat, points[1].lng - points[0].lng) * 180 / Math.PI;
            } else {
                position = L.GeoJSON.coordsToLatLng(geometrie.coordinates);
            }
            var image = symbole.type === 'exploration'
                ? '<b>E</b>'
                : '<img src="' + images + (symbole.type === 'navire' ? 'batiments/' : 'symboles/') + symbole.type + '.png" alt="" style="transform: rotate(' + angle.toFixed(1) + 'deg)">';
            var nom = symbole.libelle ? '<span>' + echapper(symbole.libelle) + '</span>' : '';
            layer = L.marker(position, {
                draggable: modeEdition && geometrie.type === 'Point',
                icon: L.divIcon({
                    className: 'mc-symbole mc-symbole-' + symbole.type,
                    iconSize: [0, 0],
                    html: '<div class="mc-boite">' + image + nom + '</div>'
                })
            });
            layer.on('dragend', function () {
                requete('world/magna-carta/symboles/' + symbole.id, {geojson: JSON.stringify(layer.toGeoJSON())})
                    .then(function (nouveau) {
                        symbole.geojson = nouveau.geojson;
                    })
                    .catch(function (erreur) {
                        layer.setLatLng(position);
                        signaler(erreur);
                    });
            });
        }

        if (modeEdition) layer.bindPopup(function () {
            return fenetreSymbole(symbole, layer);
        });
        layer.addTo(calqueSymboles);
    }

    function fenetreSymbole(symbole, layer) {
        var div = document.createElement('div');
        div.innerHTML = '<label>Nom sur le symbole <input type="text" maxlength="100"></label> '
            + '<button type="button" data-action="renommer">Enregistrer</button> '
            + '<button type="button" data-action="supprimer">Supprimer</button>';
        var champ = div.querySelector('input');
        champ.value = symbole.libelle || '';
        div.querySelector('[data-action=renommer]').onclick = function () {
            requete('world/magna-carta/symboles/' + symbole.id, {libelle: champ.value}).then(function (nouveau) {
                calqueSymboles.removeLayer(layer);
                dessinerSymbole(nouveau);
            }).catch(signaler);
        };
        div.querySelector('[data-action=supprimer]').onclick = function () {
            if (!window.confirm('Supprimer ce symbole ?')) return;
            requete('world/magna-carta/symboles/' + symbole.id + '/delete', {}).then(function () {
                calqueSymboles.removeLayer(layer);
            }).catch(signaler);
        };
        return div;
    }

    function chargerSymboles() {
        var demande = opus;
        return requete('world/magna-carta/symboles?gn=' + encodeURIComponent(opus || 0)).then(function (symboles) {
            if (demande !== opus) return;
            calqueSymboles.clearLayers();
            symboles.forEach(dessinerSymbole);
        }).catch(signaler);
    }

    // --- Pose d'un symbole ---

    function commencerPose(bouton) {
        arreterPose();
        annulerEdition();
        pose = {
            type: bouton.dataset.type,
            geometrie: bouton.dataset.geometrie,
            nombre: bouton.dataset.geometrie === 'Point' ? 1 : Number(bouton.dataset.points) || null,
            points: [],
            apercu: L.polyline([], {color: '#0b5ed7', weight: 3, dashArray: '4,6', interactive: false}).addTo(map),
            bouton: bouton
        };
        bouton.classList.add('actif');
        map.addLayer(calqueSymboles);
        map.doubleClickZoom.disable();
        map.getContainer().style.cursor = 'crosshair';
        panneau.querySelector('.mc-actions').hidden = false;
        panneau.querySelector('[data-action=terminer]').hidden = pose.nombre !== null;
        aide(pose.nombre === 1 ? 'Cliquez sur la carte.' : pose.nombre === 2 ? 'Cliquez sur le départ, puis sur la cible.' : 'Cliquez chaque étape, puis Terminer.');
    }

    function arreterPose() {
        if (!pose) return;
        map.removeLayer(pose.apercu);
        pose.bouton.classList.remove('actif');
        pose = null;
        map.doubleClickZoom.enable();
        map.getContainer().style.cursor = '';
        panneau.querySelector('.mc-actions').hidden = true;
        aide('');
    }

    function terminerPose() {
        if (pose.geometrie === 'LineString' && pose.points.length < 2) {
            aide('Il faut au moins deux points.');
            return;
        }
        var coordonnees = pose.points.map(function (point) {
            return [point.lng, point.lat];
        });
        var champs = {
            type: pose.type,
            geojson: JSON.stringify({
                type: 'Feature',
                properties: {},
                geometry: {type: pose.geometrie, coordinates: pose.geometrie === 'Point' ? coordonnees[0] : coordonnees}
            }),
            libelle: panneau.querySelector('#mc-libelle').value,
            gn: opus || 0
        };
        arreterPose();
        requete('world/magna-carta/symboles', champs).then(dessinerSymbole).catch(signaler);
    }

    function clicCarte(evenement) {
        if (!pose) return;
        pose.points.push(evenement.latlng);
        pose.apercu.setLatLngs(pose.points);
        if (pose.points.length === pose.nombre) terminerPose();
    }

    // --- Modification d'un tracé existant ---

    function groupeDe(layer) {
        // copie d'une région affichée parmi les pays : le tracé appartient à la couche « Régions »
        if (layer.feature.properties.horsPays) return carto.regionsGeom;

        return [carto.countriesGeom, carto.regionsGeom, carto.fiefsGeom].filter(function (groupe) {
            return groupe.hasLayer(layer);
        })[0];
    }

    // enregistrer(geojson) : pour un tracé qui n'est pas celui d'un territoire
    function commencerEdition(layer, enregistrer) {
        annulerEdition();
        arreterPose();
        edition = {layer: layer, groupe: groupeDe(layer), enregistrer: enregistrer, origine: layer.toGeoJSON().geometry};
        layer.editing.enable();
        afficherActionsEdition();
    }

    function afficherActionsEdition() {
        edition.barre = L.control({position: 'topright'});
        edition.barre.onAdd = function () {
            var div = L.DomUtil.create('div', 'mc-panneau');
            div.innerHTML = '<strong></strong><p class="mc-aide">Glissez un point pour le déplacer, un point clair pour en ajouter un, cliquez un point pour le retirer.</p>'
                + '<button type="button" data-action="enregistrer">Enregistrer le tracé</button> '
                + '<button type="button" data-action="annuler">Annuler</button>';
            div.querySelector('strong').textContent = edition.layer.feature.properties.name;
            div.querySelector('[data-action=enregistrer]').onclick = enregistrerEdition;
            div.querySelector('[data-action=annuler]').onclick = annulerEdition;
            L.DomEvent.disableClickPropagation(div);
            return div;
        };
        edition.barre.addTo(map);
    }

    function fermerEdition() {
        edition.layer.editing.disable();
        map.removeControl(edition.barre);
        edition = null;
    }

    function annulerEdition() {
        if (!edition) return;
        var layer = edition.layer, origine = edition.origine;
        fermerEdition();
        layer.setLatLngs(L.GeoJSON.coordsToLatLngs(origine.coordinates, origine.type === 'Polygon' ? 1 : 2));
        // leaflet.draw garde une référence au tableau de points d'origine : la rafraîchir pour une prochaine modification
        layer.editing.latlngs = [layer._latlngs];
    }

    function enregistrerEdition() {
        var geom = {type: 'Feature', properties: {}, geometry: edition.layer.toGeoJSON().geometry};
        if (edition.enregistrer) {
            edition.enregistrer(JSON.stringify(geom));
            return;
        }
        carto.enregistrerGeom(edition.layer.feature.properties.id, JSON.stringify(geom), null, edition.groupe, fermerEdition);
    }

    // --- Initialisation ---

    function creerPanneau() {
        var modele = document.getElementById('carte-panneau');
        if (!modele) return;

        var controle = L.control({position: 'topright'});
        controle.onAdd = function () {
            panneau = L.DomUtil.create('div', actif ? 'mc-panneau' : 'mc-panneau mc-edition');
            panneau.appendChild(modele.content.cloneNode(true));
            L.DomEvent.disableClickPropagation(panneau);
            L.DomEvent.disableScrollPropagation(panneau);
            return panneau;
        };
        controle.addTo(map);
        if (!actif) return;

        panneau.querySelector('.mc-titre').onclick = function () {
            ouvrirPanneau(panneau.querySelector('.mc-corps').hidden);
        };
        panneau.querySelector('#mc-opus').onchange = function () {
            arreterPose();
            opus = this.value;
            chargerSymboles();
        };
        panneau.querySelectorAll('.mc-outils button').forEach(function (bouton) {
            bouton.onclick = function () {
                commencerPose(bouton);
                // sur un petit écran, le panneau cacherait la carte à cliquer
                if (window.matchMedia('(max-width: 640px)').matches) ouvrirPanneau(false);
            };
        });
        if (jeton) {
            panneau.querySelector('[data-action=terminer]').onclick = terminerPose;
            panneau.querySelector('[data-action=annuler]').onclick = arreterPose;
        }
    }

    function ouvrirPanneau(ouvert) {
        panneau.querySelector('.mc-corps').hidden = !ouvert;
        panneau.querySelector('.mc-titre').setAttribute('aria-expanded', String(ouvert));
    }

    // --- Mode édition ---

    function preparerModeEdition() {
        var bouton = document.getElementById('mode-edition');
        if (!bouton) return;
        bouton.onclick = function () {
            if (modeEdition && (edition || pose || carto.currentGeom) && !window.confirm('Quitter l’édition sans enregistrer ?')) return;
            annulerEdition();
            arreterPose();
            modeEdition = !modeEdition;
            bouton.setAttribute('aria-pressed', String(modeEdition));
            bouton.classList.toggle('is-active', modeEdition);
            bouton.textContent = modeEdition ? 'Quitter' : 'Éditer';
            document.body.classList.toggle('carte-edition', modeEdition);
            carto.descriptionWin.hide();
            carto.changerMode(modeEdition);
            if (actif) {
                ouvrirPanneau(modeEdition);
                chargerSymboles();
            }
        };
    }

    function ajusterTaille() {
        map.getContainer().style.setProperty('--mc-taille', (TAILLES[map.getZoom()] || 20) + 'px');
    }

    return {
        init: function (cartographie, config) {
            carto = cartographie;
            map = carto.map;
            images = config.images;
            jeton = config.jeton || null;
            opus = config.opus;

            // phase de capture : la fenêtre d'info de Leaflet arrête la propagation des clics
            document.addEventListener('click', function (evenement) {
                if (evenement.target.closest && evenement.target.closest('[data-mc-modifier]') && territoireAffiche) {
                    evenement.preventDefault();
                    carto.descriptionWin.hide();
                    commencerEdition(territoireAffiche);
                }
            }, true);

            actif = config.magna === '1';
            preparerModeEdition();
            creerPanneau();
            if (!actif) return;

            // Image provisoire de l'opus précédent, sous les tracés
            map.createPane('magna-fond').style.zIndex = 250;
            carto.layersControl.addOverlay(L.imageOverlay(images + 'fond.jpg', LIMITES_FOND, {pane: 'magna-fond'}), 'Image imprimée (LH7)');

            // sous les tracés des territoires
            map.createPane('magna-zones').style.zIndex = 350;
            calqueZones = L.layerGroup().addTo(map);
            calqueFiefs = L.layerGroup().addTo(map);
            calqueSymboles = L.layerGroup().addTo(map);
            carto.layersControl.addOverlay(calqueZones, 'Zones maritimes');
            carto.layersControl.addOverlay(calqueFiefs, 'Ressources et bâtiments');
            carto.layersControl.addOverlay(calqueSymboles, 'Symboles');

            map.on('click', clicCarte);
            map.on('zoomend', ajusterTaille);
            ajusterTaille();

            requete('world/magna-carta/territoires').then(function (territoires) {
                donnees = territoires;
                dessinerFiefs();
            }).catch(signaler);
            requete('world/magna-carta/zones').then(function (liste) {
                zones = liste;
                dessinerZones();
            }).catch(signaler);
            chargerSymboles();
        },

        // appelé quand les fiefs arrivent ou changent
        fiefsCharges: function () {
            listerSansTrace();
            if (actif) dessinerFiefs();
        },

        // remplace L.tileLayer sur la page Magna Carta : mêmes tuiles, avec l'eau en bleu
        fondBleu: function (url, options) {
            var fond = L.tileLayer(url, options);
            fond.createTile = function (coords, done) {
                var tuile = document.createElement('canvas');
                var image = new Image();
                tuile.width = tuile.height = 256;
                tuile.complete = true; // sans cela, Leaflet retire la tuile dès le début d'un zoom
                image.onload = function () {
                    var contexte = tuile.getContext('2d');
                    contexte.drawImage(image, 0, 0);
                    var donneesImage = contexte.getImageData(0, 0, 256, 256);
                    teinterEau(donneesImage.data);
                    contexte.putImageData(donneesImage, 0, 0);
                    done(null, tuile);
                };
                image.onerror = function (erreur) {
                    done(erreur, tuile);
                };
                image.src = this.getTileUrl(coords);
                return tuile;
            };
            return fond;
        },

        // vrai pendant une pose ou une édition : le clic sur un territoire n'ouvre pas sa fiche
        estOccupe: function () {
            return pose !== null || edition !== null;
        },

        // complément de la fiche d'un territoire
        detailTerritoire: function (id, layer) {
            territoireAffiche = layer;
            var html = '';
            var constructions = (donnees[id] && donnees[id].constructions) || [];
            if (constructions.length) {
                html += '<div class="mc-constructions"><strong>Constructions</strong>' + constructions.map(function (construction) {
                    var image = construction.image
                        ? '<span class="mc-vignette' + (construction.roue ? ' mc-roue' : '') + '"><img src="' + images + construction.image + '" alt=""></span>'
                        : '';
                    return '<div>' + image + echapper(construction.label) + '</div>';
                }).join('') + '</div>';
            }
            if (modeEdition && !actif && layer) html += '<br><a href="#" data-mc-modifier>Modifier le tracé</a>';
            return html;
        }
    };
})();
