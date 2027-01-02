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
    // Jusqu'à ce zoom, la roue est trop petite pour être lue : les constructions sont résumées
    var ZOOM_RESUME = 2;

    // Villes et capitales ont leur propre calque, et n'apparaissent qu'à partir de ce zoom
    var ZOOM_LIEUX = {capitale: 3, ville: 4};

    var carto, map, images, jeton, jetonNavires, opus;
    var donnees = {};
    // Navires, en tailles d'icône : écart entre deux voisins, distance de la première rangée à son ancrage
    var LARGEUR_NAVIRE = 1.7, PREMIERE_RANGEE = 1.6;
    // Nombre de navires proches à partir duquel une seule icône les remplace
    var PAQUET_MINIMUM = 3;
    var calqueFiefs, calqueSymboles, calqueLieux, calqueZones, calqueFleuves, calqueNavires, fiche;
    var zones = [];
    var fleuves = [];
    var navires = [];
    var panneau = null;
    var pose = null;
    var edition = null;
    var territoireAffiche = null;
    var actif = false; // vrai sur la page Magna Carta
    var modeEdition = false; // choisi par le cartographe

    function echapper(texte) {
        var div = document.createElement('div');
        div.textContent = texte == null ? '' : String(texte);
        return div.innerHTML.replace(/"/g, '&quot;');
    }

    // jetonEcriture : celui du cartographe, sauf pour les navires
    function requete(url, champs, jetonEcriture) {
        var options = {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}};
        if (champs) {
            champs._token = jetonEcriture || jeton;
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

    function latLng(point) {
        return L.latLng(point[1], point[0]);
    }

    // où dessiner les icônes d'un fief : position choisie à la main, sinon calculée d'après son tracé
    function positionFief(id, layer) {
        var choisie = donnees[id] && donnees[id].position;
        if (choisie) return latLng(choisie);
        return layer ? latLng(CarteGeometrie.centre(layer.toGeoJSON().geometry)) : null;
    }

    function dessinerRoue(roue) {
        return '<div class="mc-roue">' + roue.map(function (quartier) {
            return '<img src="' + images + quartier.image + '" alt="">';
        }).join('') + roue.map(function (quartier) {
            if (quartier.nombre < 2) return '';
            // sous la roue pour la merveille, qui est au centre
            var x = 50 + quartier.place[0] * 45, y = 50 + (quartier.place[1] || 1) * 45;
            return '<em style="left: ' + x + '%; top: ' + y + '%">×' + quartier.nombre + '</em>';
        }).join('') + '</div>';
    }

    // Carte dézoomée : le nombre de constructions, ou le quartier agrandi s'il n'y en a qu'une
    function resumerRoue(roue) {
        var total = roue.reduce(function (somme, quartier) {
            return somme + quartier.nombre;
        }, 0);
        if (total > 1) return '<div class="mc-resume"><b>' + total + '</b></div>';
        var place = roue[0].place, echelle = place[0] ? 2 : 3;
        return '<div class="mc-resume"><img src="' + images + roue[0].image + '" alt="" style="width: ' + echelle * 100 + '%; left: '
            + (place[0] < 0 ? 0 : -100) + '%; top: ' + (place[1] < 0 ? 0 : -100) + '%"></div>';
    }

    function dessinerFiefs() {
        calqueFiefs.clearLayers();
        carto.fiefsGeom.eachLayer(function (layer) {
            dessinerFief(layer.feature.properties.id, layer);
        });
        Object.keys(carto.fiefsList).forEach(function (id) {
            // sans tracé, un fief ne figure sur la carte que s'il a été placé à la main
            if (!carto.fiefsList[id].geom && positionFief(id)) dessinerFief(Number(id), null);
        });
    }

    function dessinerFief(id, layer) {
        var fief = donnees[id];
        if (!fief) return;

        var html = (fief.ressources || []).map(function (ressource) {
            return ressource.image ? '<img class="mc-ressource" src="' + images + ressource.image + '" alt="">' : '';
        }).join('');
        var roue = CarteGeometrie.roue(fief.constructions || []);
        if (roue.length) html += dessinerRoue(roue) + resumerRoue(roue);
        if (!layer) html += '<span class="mc-nom-fief">' + echapper(carto.fiefsList[id].name) + '</span>';
        if (!html) return;

        var editable = modeEdition && !!jeton, position = positionFief(id, layer), classe = 'mc-fief';
        if (editable) {
            classe += ' mc-deplacable';
            if (fief.position) {
                classe += layer && !CarteGeometrie.contient(layer.toGeoJSON().geometry, fief.position) ? ' mc-hors-trace' : ' mc-manuel';
            }
        }
        var marqueur = L.marker(position, {
            interactive: editable,
            draggable: editable,
            keyboard: false,
            icon: L.divIcon({className: classe, iconSize: [0, 0], html: '<div class="mc-boite">' + html + '</div>'})
        });
        if (editable) {
            marqueur.on('dragend', function () {
                placerFief(id, marqueur.getLatLng()).catch(function (erreur) {
                    marqueur.setLatLng(position);
                    signaler(erreur);
                });
            });
            marqueur.bindPopup(function () {
                return fenetreFief(id, layer);
            });
        }
        marqueur.addTo(calqueFiefs);
    }

    function enregistrerPositionFief(id, action, champs) {
        return requete('world/magna-carta/territoires/' + id + '/position' + action, champs).then(function (reponse) {
            donnees[id] = donnees[id] || {};
            donnees[id].position = reponse.position;
            dessinerFiefs();
            // ceux qui sont au port suivent leur fief
            dessinerNavires();
            listerSansTrace();
        });
    }

    function placerFief(id, point) {
        return enregistrerPositionFief(id, '', {
            geojson: JSON.stringify({type: 'Feature', properties: {}, geometry: {type: 'Point', coordinates: [point.lng, point.lat]}})
        });
    }

    function fenetreFief(id, layer) {
        var div = document.createElement('div'), choisie = !!donnees[id].position, point = positionFief(id, layer);
        div.innerHTML = '<strong></strong><p>' + (choisie ? 'Icônes placées à la main.' : 'Placement automatique. Glissez les icônes pour les déplacer.')
            + '<br>Position : ' + point.lng.toFixed(4) + ', ' + point.lat.toFixed(4) + '</p>'
            + (choisie ? '<button type="button">' + (layer ? 'Revenir au placement automatique' : 'Retirer de la carte') + '</button>' : '');
        div.querySelector('strong').textContent = carto.fiefsList[id] ? carto.fiefsList[id].name : '';
        if (choisie) div.querySelector('button').onclick = function () {
            enregistrerPositionFief(id, '/delete', {}).catch(signaler);
        };
        return div;
    }

    function listerSansTrace() {
        var zone = panneau && panneau.querySelector('.mc-sans-trace');
        if (!zone) return;
        var fiefs = Object.keys(carto.fiefsList).map(function (id) {
            return carto.fiefsList[id];
        }).filter(function (fief) {
            return !fief.geom;
        }).sort(function (a, b) {
            return a.name.localeCompare(b.name, 'fr');
        });
        zone.querySelector('summary').textContent = 'Fiefs sans tracé (' + fiefs.length + ')';
        var liste = zone.querySelector('ul');
        liste.innerHTML = '';
        fiefs.forEach(function (fief) {
            var ligne = document.createElement('li');
            ligne.textContent = fief.name + ' ';
            if (actif && jeton) {
                var bouton = document.createElement('button');
                bouton.type = 'button';
                bouton.textContent = positionFief(fief.id) ? 'Replacer' : 'Placer';
                bouton.onclick = function () {
                    commencerPose(null, {
                        geometrie: 'Point', calque: calqueFiefs, terminer: function (point) {
                            placerFief(fief.id, point).catch(signaler);
                        }
                    });
                };
                ligne.appendChild(bouton);
            }
            liste.appendChild(ligne);
        });
    }

    // --- Zones maritimes ---

    // où écrire le nom d'une zone
    function positionNom(anneaux) {
        var place = CarteGeometrie.placeNom(anneaux);
        return place && latLng(place.point);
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
                if (!modeEdition || !jeton || pose || edition) return;
                L.popup().setLatLng(evenement.latlng).setContent(fenetreTrace('zones', zone, layer, dessinerZones)).openOn(map);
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
        L.polyline(CarteGeometrie.limitesEnMer(zones).map(function (limite) {
            return limite.map(latLng);
        }), {
            pane: 'magna-zones', color: '#fff', weight: 2, opacity: 0.95, dashArray: '6,5', lineCap: 'butt', interactive: false
        }).addTo(calqueZones);
    }

    // genre : « zones » ou « fleuves »
    function enregistrerTrace(genre, zone, champs) {
        return requete('world/magna-carta/' + genre + '/' + zone.id, champs).then(function (nouvelle) {
            zone.nom = nouvelle.nom;
            zone.geojson = nouvelle.geojson;
        });
    }

    function fenetreTrace(genre, zone, layer, redessiner) {
        var div = document.createElement('div');
        div.innerHTML = '<label>' + (genre === 'zones' ? 'Nom de la zone' : 'Nom du fleuve') + ' <input type="text" maxlength="100"></label> '
            + '<button type="button" data-action="renommer">Enregistrer</button> '
            + '<button type="button" data-action="tracer">Modifier le tracé</button>';
        var champ = div.querySelector('input');
        champ.value = zone.nom;
        div.querySelector('[data-action=renommer]').onclick = function () {
            enregistrerTrace(genre, zone, {nom: champ.value}).then(function () {
                map.closePopup();
                redessiner();
            }).catch(signaler);
        };
        div.querySelector('[data-action=tracer]').onclick = function () {
            map.closePopup();
            commencerEdition(layer, function (geojson) {
                enregistrerTrace(genre, zone, {geojson: geojson}).then(function () {
                    fermerEdition();
                    redessiner();
                }).catch(signaler);
            });
        };
        return div;
    }

    // --- Symboles ---

    function calqueDe(type) {
        return ZOOM_LIEUX[type] ? calqueLieux : calqueSymboles;
    }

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
                draggable: modeEdition && !!jeton && geometrie.type === 'Point',
                // hors édition, une ville passe sous les icônes et laisse le clic au territoire
                interactive: !ZOOM_LIEUX[symbole.type] || (modeEdition && !!jeton),
                zIndexOffset: ZOOM_LIEUX[symbole.type] && !modeEdition ? -1000 : 0,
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

        if (modeEdition && jeton) layer.bindPopup(function () {
            return fenetreSymbole(symbole, layer);
        });
        layer.addTo(calqueDe(symbole.type));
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
                calqueDe(symbole.type).removeLayer(layer);
                dessinerSymbole(nouveau);
            }).catch(signaler);
        };
        div.querySelector('[data-action=supprimer]').onclick = function () {
            if (!window.confirm('Supprimer ce symbole ?')) return;
            requete('world/magna-carta/symboles/' + symbole.id + '/delete', {}).then(function () {
                calqueDe(symbole.type).removeLayer(layer);
            }).catch(signaler);
        };
        return div;
    }

    function chargerSymboles() {
        var demande = opus;
        return requete('world/magna-carta/symboles?gn=' + encodeURIComponent(opus || 0)).then(function (symboles) {
            if (demande !== opus) return;
            calqueSymboles.clearLayers();
            calqueLieux.clearLayers();
            symboles.forEach(dessinerSymbole);
        }).catch(signaler);
    }

    // --- Fleuves : de simples tracés, avec leur nom ---

    function dessinerFleuves() {
        calqueFleuves.clearLayers();
        fleuves.forEach(function (fleuve) {
            var points = L.GeoJSON.coordsToLatLngs(JSON.parse(fleuve.geojson).geometry.coordinates);
            var layer = L.polyline(points, {
                // hors édition, le clic va au territoire
                pane: 'magna-fleuves', color: '#0a6fd6', weight: 4, opacity: 0.8, interactive: modeEdition && !!jeton
            });
            layer.feature = {type: 'Feature', properties: {name: fleuve.nom}};
            layer.on('click', function (evenement) {
                if (pose || edition) return;
                L.popup().setLatLng(evenement.latlng).setContent(fenetreTrace('fleuves', fleuve, layer, dessinerFleuves)).openOn(map);
            });
            layer.addTo(calqueFleuves);

            var i = Math.max(1, Math.floor(points.length / 2));
            var a = points[i - 1], b = points[i];
            var pente = -Math.atan((b.lat - a.lat) / ((b.lng - a.lng) || 1e-6)) * 180 / Math.PI;
            L.marker([(a.lat + b.lat) / 2, (a.lng + b.lng) / 2], {
                interactive: false,
                keyboard: false,
                zIndexOffset: -1000,
                icon: L.divIcon({
                    className: 'mc-zone mc-fleuve',
                    iconSize: [0, 0],
                    html: '<div class="mc-boite"><span style="transform: rotate(' + pente.toFixed(1) + 'deg)">' + echapper(fleuve.nom) + '</span></div>'
                })
            }).addTo(calqueFleuves);
        });
    }

    // --- Navires ---

    var ETATS = {a_flot: 'À flot', coule: 'Coulé', detruit: 'Détruit'};

    function parId(liste, id) {
        return liste.filter(function (element) {
            return element.id === id;
        })[0];
    }

    function centreFief(id) {
        var trouve = null;
        carto.fiefsGeom.eachLayer(function (layer) {
            if (!trouve && layer.feature.properties.id === id) trouve = positionFief(id, layer);
        });
        return trouve || positionFief(id);
    }

    // point du fleuve le plus proche du fief, ou son milieu
    function pointFleuve(fleuve, proche) {
        return latLng(CarteGeometrie.pointFleuve(JSON.parse(fleuve.geojson).geometry.coordinates, proche && [proche.lng, proche.lat]));
    }

    // lieu connu sans point précis : zone, fleuve ou port
    function ancrage(navire) {
        var zone = parId(zones, navire.zone), fleuve = parId(fleuves, navire.fleuve);
        if (zone) return positionNom(JSON.parse(zone.geojson).geometry.coordinates);
        var fief = navire.territoire ? centreFief(navire.territoire) : null;
        return fleuve ? pointFleuve(fleuve, fief) : fief;
    }

    function estPlace(navire) {
        return !!(navire.geojson || navire.zone || navire.fleuve || navire.territoire);
    }

    // Un paquet ne mélange jamais deux lieux
    function cleLieu(navire) {
        if (navire.zone) return 'zone ' + navire.zone;
        return navire.fleuve ? 'fleuve ' + navire.fleuve : navire.lieu;
    }

    /**
     * Rassemble les navires à flot d'un même lieu qui se chevauchent à ce zoom, en commençant par celui qui a le plus de
     * voisins. Au zoom maximal, tous sont séparés.
     */
    function regrouperNavires(reperes) {
        if (map.getZoom() >= map.getMaxZoom()) return [];
        var paquets = [], seuil = LARGEUR_NAVIRE * (TAILLES[map.getZoom()] || 20);
        var restants = reperes.filter(function (repere) {
            return repere.navire.etat === 'a_flot';
        });
        function prochainPaquet() {
            return restants.reduce(function (meilleur, centre) {
                var proches = restants.filter(function (repere) {
                    return cleLieu(repere.navire) === cleLieu(centre.navire) && repere.pixel.distanceTo(centre.pixel) < seuil;
                });
                return proches.length > meilleur.length ? proches : meilleur;
            }, []);
        }
        for (var paquet = prochainPaquet(); paquet.length >= PAQUET_MINIMUM; paquet = prochainPaquet()) {
            paquets.push(paquet);
            restants = restants.filter(function (repere) {
                return paquet.indexOf(repere) < 0;
            });
        }
        return paquets;
    }

    function dessinerNavires() {
        calqueNavires.clearLayers();
        var taille = TAILLES[map.getZoom()] || 20, voisins = {}, reperes = [];
        navires.forEach(function (navire) {
            var place = !!navire.geojson;
            var position = place ? L.GeoJSON.coordsToLatLng(JSON.parse(navire.geojson).geometry.coordinates) : ancrage(navire);
            navire.position = position;
            if (!position) return;
            // sans point précis, le navire se range sous le nom de la zone ou les icônes du fief
            reperes.push({
                navire: navire,
                position: position,
                cle: place ? null : position.lat + ' ' + position.lng,
                pixel: map.project(position).add([0, place ? 0 : PREMIERE_RANGEE * taille])
            });
        });

        regrouperNavires(reperes).forEach(function (paquet) {
            paquet.forEach(function (repere) {
                repere.groupe = true;
                // le paquet occupe la première rangée
                if (repere.cle) voisins[repere.cle] = 4;
            });
            dessinerPaquet(paquet);
        });
        reperes.forEach(function (repere) {
            if (repere.groupe) return;
            var dx = 0, dy = 0;
            if (repere.cle) {
                var rang = voisins[repere.cle] = (voisins[repere.cle] || 0) + 1;
                dx = ((rang - 1) % 4 - 1.5) * LARGEUR_NAVIRE;
                dy = PREMIERE_RANGEE + Math.floor((rang - 1) / 4) * 1.9;
            }
            dessinerNavire(repere.navire, repere.position, dx, dy);
        });
        listerNavires();
    }

    function dessinerNavire(navire, position, dx, dy) {
        var layer = L.marker(position, {
            draggable: modeEdition && !!jetonNavires && !navire.fige,
            icon: L.divIcon({
                className: 'mc-symbole mc-symbole-navire' + (navire.etat === 'a_flot' ? '' : ' mc-perdu') + (navire.confirme ? '' : ' mc-propose'),
                iconSize: [0, 0],
                html: '<div class="mc-boite" style="left: calc(var(--t) * ' + dx.toFixed(2) + '); top: calc(var(--t) * ' + dy.toFixed(2) + ')">'
                    + '<img src="' + images + 'batiments/navire.png" alt=""><span>' + echapper(navire.numero) + '</span></div>'
            })
        });
        function pointAffiche() {
            var taille = TAILLES[map.getZoom()] || 20;
            return map.containerPointToLatLng(map.latLngToContainerPoint(layer.getLatLng()).add([dx * taille, dy * taille]));
        }
        layer.on('click', function () {
            ouvrirFiche(fenetreNavire(navire), pointAffiche());
        });
        layer.on('dragend', function () {
            placerNavire(navire, pointAffiche());
        });
        layer.addTo(calqueNavires);
    }

    function dessinerPaquet(reperes) {
        var total = reperes.reduce(function (somme, repere) {
            return somme.add(repere.pixel);
        }, L.point(0, 0));
        var membres = reperes.map(function (repere) {
            return repere.navire;
        });
        var numeroGroupe = membres[0].numero.split('-')[0];
        var memeGroupe = membres.every(function (navire) {
            return navire.numero.split('-')[0] === numeroGroupe;
        });
        var aValider = membres.some(function (navire) {
            return !navire.confirme;
        });
        var layer = L.marker(map.unproject(total.divideBy(reperes.length)), {
            zIndexOffset: 1000, // devant les icônes des fiefs
            title: membres.length + ' navires' + (aValider ? ', dont à valider' : ''),
            icon: L.divIcon({
                className: 'mc-symbole mc-symbole-navire mc-paquet' + (aValider ? ' mc-propose' : ''),
                iconSize: [0, 0],
                html: '<div class="mc-boite"><img src="' + images + 'batiments/navire.png" alt=""><em>' + membres.length + '</em>'
                    + (memeGroupe ? '<span>' + echapper(numeroGroupe + ' (' + membres.length + ')') + '</span>' : '') + '</div>'
            })
        });
        layer.on('click', function () {
            ouvrirFiche(fenetrePaquet(membres, layer.getLatLng()), layer.getLatLng());
        });
        layer.addTo(calqueNavires);
    }

    function fenetrePaquet(membres, point) {
        var div = document.createElement('div'), liste = document.createElement('ul');
        div.className = 'mc-fiche-navire';
        div.innerHTML = '<strong>' + membres.length + ' navires</strong>';
        liste.className = 'mc-paquet-liste';
        membres.forEach(function (navire) {
            var ligne = document.createElement('li'), bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.textContent = navire.numero + ' : ' + navire.groupe + ', ' + ETATS[navire.etat].toLowerCase() + (navire.confirme ? '' : ', à valider');
            bouton.onclick = function () {
                ouvrirFiche(fenetreNavire(navire), point);
            };
            ligne.appendChild(bouton);
            liste.appendChild(ligne);
        });
        div.appendChild(liste);
        return div;
    }

    // Fiche indépendante des marqueurs : elle reste ouverte quand un changement de zoom les redessine
    function ouvrirFiche(contenu, point) {
        // Laisse la place du panneau : au-dessus de la fiche sur mobile, à droite sinon
        fiche = L.popup(window.matchMedia('(max-width: 640px)').matches
            ? {autoPanPaddingTopLeft: [5, 170], autoPanPaddingBottomRight: [5, 5]}
            : {autoPanPaddingTopLeft: [50, 5], autoPanPaddingBottomRight: [310, 5]})
            .setLatLng(point).setContent(contenu).openOn(map);
    }

    function fermerFiche() {
        if (fiche) map.closePopup(fiche);
        fiche = null;
    }

    function listerNavires() {
        var total = panneau && panneau.querySelector('.mc-navires-total');
        if (!total) return;
        var aPlacer = navires.filter(function (navire) {
            return !estPlace(navire);
        });
        var aValider = navires.filter(function (navire) {
            return estPlace(navire) && !navire.confirme;
        });
        total.textContent = navires.length + (navires.length > 1 ? ' navires' : ' navire')
            + (aPlacer.length ? ', ' + aPlacer.length + ' à placer' : '')
            + (aValider.length ? ', ' + aValider.length + ' à valider' : '');

        var liste = panneau.querySelector('.mc-navires-liste');
        if (!liste) return;
        liste.innerHTML = '';
        aPlacer.concat(aValider).forEach(function (navire) {
            var ligne = document.createElement('li'), bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.textContent = navire.numero + (estPlace(navire) ? ', à valider : ' + navire.lieu : ', à placer' + (navire.texte ? ' : ' + navire.texte : ''));
            bouton.onclick = function () {
                if (estPlace(navire) && navire.position) {
                    map.panTo(navire.position);
                    ouvrirFiche(fenetreNavire(navire), navire.position);
                } else {
                    poserNavire(navire, bouton);
                }
                if (window.matchMedia('(max-width: 640px)').matches) ouvrirPanneau(false);
            };
            ligne.appendChild(bouton);
            liste.appendChild(ligne);
        });
    }

    function enregistrerNavire(navire, champs) {
        aide('Enregistrement…');
        return requete('world/magna-carta/navires/' + navire.id, champs, jetonNavires).then(function (nouveau) {
            navires[navires.indexOf(navire)] = nouveau;
            map.closePopup();
            dessinerNavires();
            aide('Navire ' + nouveau.numero + ' : ' + nouveau.lieu + '.');
        }).catch(function (erreur) {
            aide('');
            dessinerNavires();
            signaler(erreur);
        });
    }

    function placerNavire(navire, point) {
        return enregistrerNavire(navire, {geojson: JSON.stringify({
            type: 'Feature',
            properties: {},
            geometry: {type: 'Point', coordinates: [point.lng, point.lat]}
        })});
    }

    function fenetreNavire(navire) {
        var div = document.createElement('div');
        div.className = 'mc-fiche-navire';
        var lignes = [
            ['Groupe', navire.groupe],
            ['Vrai numéro', navire.numeroPermanent + ' (id ' + navire.navire + ')'],
            ['Alias', navire.alias || 'aucun'],
            ['Lieu', navire.lieu + (navire.confirme ? '' : ' (proposé, à valider)')],
            ['État', ETATS[navire.etat]]
        ];
        if (navire.texte) lignes.push(['Indiqué à l’origine', navire.texte]);
        div.innerHTML = '<strong>Navire ' + echapper(navire.numero) + '</strong><dl>' + lignes.map(function (ligne) {
            return '<dt>' + ligne[0] + '</dt><dd>' + echapper(ligne[1]) + '</dd>';
        }).join('') + '</dl><div class="mc-histoire"></div>';

        requete('world/magna-carta/navires/' + navire.navire + '/historique').then(function (histoire) {
            div.querySelector('.mc-histoire').innerHTML = '<strong>Historique</strong><ul>' + histoire.map(function (etape) {
                return '<li>' + echapper(etape.opus + ' : ' + etape.numero + ', ' + etape.lieu + ', ' + etape.etat.toLowerCase()) + '</li>';
            }).join('') + '</ul>';
            // La fiche a grandi : la garder entière à l'écran
            if (fiche && fiche.getContent() === div && map.hasLayer(fiche)) fiche._adjustPan();
        }).catch(function () {
            div.querySelector('.mc-histoire').textContent = 'Historique indisponible.';
        });

        if (!modeEdition || !jetonNavires) return div;
        var outils = document.createElement('div');
        div.appendChild(outils);
        if (navire.fige) {
            outils.textContent = 'Position figée : ce navire est repris dans l’opus suivant.';
            return div;
        }
        outils.innerHTML = '<label>État <select>' + Object.keys(ETATS).map(function (etat) {
            return '<option value="' + etat + '"' + (etat === navire.etat ? ' selected' : '') + '>' + ETATS[etat] + '</option>';
        }).join('') + '</select></label>'
            + (navire.confirme ? '' : '<button type="button" data-action="valider">Valider la position</button> ')
            + '<button type="button" data-action="deplacer">Déplacer</button> '
            + '<button type="button" data-action="port">Ramener au port</button> '
            + '<button type="button" data-action="supprimer">Supprimer</button>';
        outils.querySelector('select').onchange = function () {
            enregistrerNavire(navire, {etat: this.value});
        };
        if (!navire.confirme) outils.querySelector('[data-action=valider]').onclick = function () {
            enregistrerNavire(navire, {confirme: 1});
        };
        outils.querySelector('[data-action=deplacer]').onclick = function () {
            map.closePopup();
            poserNavire(navire, null);
        };
        outils.querySelector('[data-action=port]').onclick = function () {
            enregistrerNavire(navire, {port: 1});
        };
        outils.querySelector('[data-action=supprimer]').onclick = function () {
            if (!window.confirm('Supprimer ce navire enregistré par erreur ? S’il a coulé, changez plutôt son état.')) return;
            requete('world/magna-carta/navires/' + navire.id + '/delete', {}, jetonNavires).then(function () {
                map.closePopup();
                navires.splice(navires.indexOf(navire), 1);
                dessinerNavires();
            }).catch(signaler);
        };
        return div;
    }

    function poserNavire(navire, bouton) {
        commencerPose(bouton, {type: 'navire', geometrie: 'Point', terminer: function (point) {
            placerNavire(navire, point);
        }});
        aide('Cliquez l’emplacement du navire ' + navire.numero + '.');
    }

    function chargerNavires() {
        var demande = opus;
        return requete('world/magna-carta/navires?gn=' + encodeURIComponent(opus || 0)).then(function (liste) {
            if (demande !== opus) return;
            navires = liste;
            fermerFiche();
            dessinerNavires();
        }).catch(signaler);
    }

    function ajouterNavire() {
        var champ = panneau.querySelector('#mc-navire-groupe');
        requete('world/magna-carta/navires', {gn: opus || 0, groupe: champ.value}, jetonNavires).then(function (navire) {
            navires.push(navire);
            dessinerNavires();
            aide('Navire ' + navire.numero + ' ajouté : ' + (estPlace(navire) ? navire.lieu : 'à placer') + '.');
        }).catch(signaler);
    }

    function preparerNavires() {
        if (!window.confirm('Reprendre les navires à flot de l’opus précédent ? Leur position dans cet opus sera alors figée.')) return;
        requete('world/magna-carta/navires/preparer', {gn: opus || 0}, jetonNavires).then(function (resultat) {
            aide(resultat.repris ? 'Navires repris : ' + resultat.repris + '.' : 'Aucun navire à reprendre.');
            return chargerNavires();
        }).catch(signaler);
    }

    // --- Pose d'un symbole ---

    // options : pour un navire ou un fief, déjà enregistré, qu'on place d'un clic
    function commencerPose(bouton, options) {
        var modele = options || bouton.dataset;
        arreterPose();
        annulerEdition();
        pose = {
            type: modele.type,
            geometrie: modele.geometrie,
            terminer: modele.terminer || null,
            nombre: modele.geometrie === 'Point' ? 1 : Number(modele.points) || null,
            points: [],
            apercu: L.polyline([], {color: '#0b5ed7', weight: 3, dashArray: '4,6', interactive: false}).addTo(map),
            bouton: bouton
        };
        if (bouton) bouton.classList.add('actif');
        map.addLayer(options ? options.calque || calqueNavires : calqueDe(modele.type));
        // sinon la ville posée resterait invisible
        if (map.getZoom() < ZOOM_LIEUX[modele.type]) map.setZoom(ZOOM_LIEUX[modele.type]);
        signalerOccupation();
        map.doubleClickZoom.disable();
        map.getContainer().style.cursor = 'crosshair';
        panneau.querySelector('.mc-actions').hidden = false;
        panneau.querySelector('[data-action=terminer]').hidden = pose.nombre !== null;
        aide(pose.nombre === 1 ? 'Cliquez sur la carte.' : pose.nombre === 2 ? 'Cliquez sur le départ, puis sur la cible.' : 'Cliquez chaque étape, puis Terminer.');
    }

    // pendant une pose ou une édition de tracé, les icônes des fiefs laissent passer les clics
    function signalerOccupation() {
        map.getContainer().classList.toggle('mc-occupe', !!(pose || edition));
    }

    function arreterPose() {
        if (!pose) return;
        map.removeLayer(pose.apercu);
        if (pose.bouton) pose.bouton.classList.remove('actif');
        pose = null;
        signalerOccupation();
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
        if (pose.terminer) {
            var terminer = pose.terminer, point = pose.points[0];
            arreterPose();
            terminer(point);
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
        signalerOccupation();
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
        signalerOccupation();
    }

    function annulerEdition() {
        if (!edition) return;
        var layer = edition.layer, origine = edition.origine;
        fermerEdition();
        layer.setLatLngs(L.GeoJSON.coordsToLatLngs(origine.coordinates, origine.type === 'LineString' ? 0 : origine.type === 'Polygon' ? 1 : 2));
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
            preparerExport();
            map.closePopup();
            chargerSymboles();
            chargerNavires();
        };
        if (jetonNavires) {
            panneau.querySelector('[data-action=navire-ajouter]').onclick = ajouterNavire;
            panneau.querySelector('[data-action=navire-preparer]').onclick = preparerNavires;
        }
        panneau.querySelectorAll('.mc-outils button').forEach(function (bouton) {
            bouton.onclick = function () {
                commencerPose(bouton);
                // sur un petit écran, le panneau cacherait la carte à cliquer
                if (window.matchMedia('(max-width: 640px)').matches) ouvrirPanneau(false);
            };
        });
        if (jeton || jetonNavires) {
            panneau.querySelector('[data-action=terminer]').onclick = terminerPose;
            panneau.querySelector('[data-action=annuler]').onclick = arreterPose;
        }
    }

    // l'export porte sur l'opus affiché
    function preparerExport() {
        var lien = document.getElementById('export-magna');
        lien.search = opus ? 'gn=' + encodeURIComponent(opus) : '';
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
                map.closePopup();
                dessinerFiefs();
                chargerSymboles();
                dessinerFleuves();
                dessinerNavires();
            }
        };
    }

    function ajusterTaille() {
        map.getContainer().style.setProperty('--mc-taille', (TAILLES[map.getZoom()] || 20) + 'px');
        map.getContainer().classList.toggle('mc-loin', map.getZoom() <= ZOOM_RESUME);
        Object.keys(ZOOM_LIEUX).forEach(function (type) {
            map.getContainer().classList.toggle('mc-sans-' + type, map.getZoom() < ZOOM_LIEUX[type]);
        });
    }

    return {
        init: function (cartographie, config) {
            carto = cartographie;
            map = carto.map;
            images = config.images;
            jeton = config.jeton || null;
            jetonNavires = config.jetonNavires || null;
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
            // au-dessus des territoires, que les fleuves traversent
            map.createPane('magna-fleuves').style.zIndex = 410;
            calqueZones = L.layerGroup().addTo(map);
            calqueFleuves = L.layerGroup().addTo(map);
            calqueFiefs = L.layerGroup().addTo(map);
            calqueSymboles = L.layerGroup().addTo(map);
            calqueNavires = L.layerGroup().addTo(map);
            calqueLieux = L.layerGroup(); // décoché à l'ouverture : la carte est déjà dense
            carto.layersControl.addOverlay(calqueZones, 'Zones maritimes');
            carto.layersControl.addOverlay(calqueFleuves, 'Fleuves');
            carto.layersControl.addOverlay(calqueFiefs, 'Ressources et bâtiments');
            carto.layersControl.addOverlay(calqueSymboles, 'Symboles');
            carto.layersControl.addOverlay(calqueNavires, 'Navires');
            carto.layersControl.addOverlay(calqueLieux, 'Villes et capitales');

            map.on('click', clicCarte);
            map.on('zoomend', ajusterTaille);
            map.on('zoomend', dessinerNavires);
            calqueNavires.on('remove', fermerFiche);
            ajusterTaille();

            requete('world/magna-carta/territoires').then(function (territoires) {
                donnees = territoires;
                dessinerFiefs();
                dessinerNavires();
                listerSansTrace();
            }).catch(signaler);
            requete('world/magna-carta/zones').then(function (liste) {
                zones = liste;
                dessinerZones();
                dessinerNavires();
            }).catch(signaler);
            requete('world/magna-carta/fleuves').then(function (liste) {
                fleuves = liste;
                dessinerFleuves();
                dessinerNavires();
            }).catch(signaler);
            chargerSymboles();
            chargerNavires();
        },

        // appelé quand les fiefs arrivent ou changent
        fiefsCharges: function () {
            listerSansTrace();
            if (!actif) return;
            dessinerFiefs();
            dessinerNavires();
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
                    CarteGeometrie.teinterEau(donneesImage.data);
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
