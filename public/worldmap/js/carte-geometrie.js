/**
 * Calculs communs à la page /magna-carta et à son export grand format. Aucune dépendance à Leaflet.
 * Un point est un couple [x, y] dans le repère de Territoire.geojson.
 */
window.CarteGeometrie = (function () {
    'use strict';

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

    function contient(geometrie, point) {
        var anneaux = geometrie.type === 'MultiPolygon' ? [].concat.apply([], geometrie.coordinates) : geometrie.coordinates;
        return traversees(anneaux, point[1]).some(function (portion) {
            return point[0] >= portion[0] && point[0] <= portion[1];
        });
    }

    // moyenne des sommets ou, si elle tombe hors du tracé, milieu de son passage le plus large
    function centre(geometrie) {
        var anneaux = geometrie.type === 'MultiPolygon' ? [].concat.apply([], geometrie.coordinates) : geometrie.coordinates;
        var x = 0, y = 0, total = 0, xMin = Infinity, xMax = -Infinity, yMin = Infinity, yMax = -Infinity;
        anneaux.forEach(function (anneau) {
            // le dernier sommet répète le premier
            anneau.slice(0, -1).forEach(function (sommet) {
                x += sommet[0];
                y += sommet[1];
                total++;
                xMin = Math.min(xMin, sommet[0]);
                xMax = Math.max(xMax, sommet[0]);
                yMin = Math.min(yMin, sommet[1]);
                yMax = Math.max(yMax, sommet[1]);
            });
        });
        x /= total;
        y /= total;
        var dedans = traversees(anneaux, y).some(function (portion) {
            return x >= portion[0] && x <= portion[1];
        });
        if (dedans) return [x, y];

        var largeur = 0, point = [(xMin + xMax) / 2, (yMin + yMax) / 2];
        for (var i = 0; i < 40; i++) {
            var hauteur = yMin + (i + 0.5) * (yMax - yMin) / 40;
            traversees(anneaux, hauteur).forEach(function (portion) {
                if (portion[1] - portion[0] <= largeur) return;
                largeur = portion[1] - portion[0];
                point = [(portion[0] + portion[1]) / 2, hauteur];
            });
        }
        return point;
    }

    // milieu de l'endroit le plus dégagé d'un polygone, pour y écrire un nom, et largeur qu'il peut y occuper
    function placeNom(anneaux) {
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
                    position = {point: [x, y], largeur: 6 * place};
                });
            });
        }
        return position;
    }

    // côtés communs à deux zones maritimes : ce sont les limites en mer, le reste suit la côte ou le bord de la carte
    function limitesEnMer(zones) {
        var vus = {}, limites = [];
        zones.forEach(function (zone) {
            JSON.parse(zone.geojson).geometry.coordinates.forEach(function (anneau) {
                for (var i = 1; i < anneau.length; i++) {
                    var cle = [anneau[i - 1].join(), anneau[i].join()].sort().join(' ');
                    if (vus[cle]) limites.push([anneau[i - 1], anneau[i]]);
                    vus[cle] = true;
                }
            });
        });
        return limites;
    }

    // place de chaque construction dans la roue : gauche ou droite, haut ou bas, la merveille au centre
    var QUARTIERS = {
        comptoir: [-1, -1], muraille: [1, -1], forteresse: [1, -1], port: [-1, 1], bastion: [1, 1], merveille: [0, 0]
    };

    // constructions dessinées dans la roue d'un fief, une fois chacune avec leur nombre
    function roue(constructions) {
        // une forteresse suppose des murailles et occupe le même quartier : elle seule est dessinée
        var forteresse = constructions.some(function (construction) {
            return construction.icone === 'forteresse';
        });
        // une merveille nommée est souvent saisie aussi comme construction « Merveille » : elle ne compte qu'une fois
        var nommee = constructions.some(function (construction) {
            return construction.nommee;
        });
        var parIcone = {};
        return constructions.filter(function (construction) {
            return construction.roue && !(forteresse && construction.icone === 'muraille')
                && !(nommee && construction.icone === 'merveille' && !construction.nommee);
        }).reduce(function (quartiers, construction) {
            var quartier = parIcone[construction.icone];
            if (quartier) {
                quartier.nombre++;
                return quartiers;
            }
            quartier = {icone: construction.icone, image: construction.image, place: QUARTIERS[construction.icone], nombre: 1};
            parIcone[construction.icone] = quartier;
            return quartiers.concat(quartier);
        }, []);
    }

    // point d'un fleuve le plus proche d'un autre point, ou son milieu
    function pointFleuve(points, proche) {
        if (!proche) return points[Math.floor(points.length / 2)];
        return points.reduce(function (meilleur, point) {
            return Math.hypot(point[0] - proche[0], point[1] - proche[1]) < Math.hypot(meilleur[0] - proche[0], meilleur[1] - proche[1]) ? point : meilleur;
        });
    }

    return {
        teinterEau: teinterEau,
        centre: centre,
        contient: contient,
        placeNom: placeNom,
        limitesEnMer: limitesEnMer,
        roue: roue,
        pointFleuve: pointFleuve
    };
})();
