/*
 * Une région (territoire avec parent et enfants) n'est pas dans la couche « Pays », seule affichée par défaut sur la
 * carte du monde. Si aucun pays tracé ne la recouvre, on ne peut ni la voir ni cliquer dessus : ce module les repère.
 */
(function (global) {
    'use strict';

    var PAS = 40;

    // anneaux extérieurs d'un Polygon ou d'un MultiPolygon GeoJSON
    function contours(geom) {
        var geometrie = geom && (geom.geometry || geom);
        if (!geometrie || !geometrie.coordinates) return [];
        var polygones = geometrie.type === 'MultiPolygon' ? geometrie.coordinates
            : geometrie.type === 'Polygon' ? [geometrie.coordinates] : [];
        return polygones.map(function (polygone) {
            return polygone[0];
        });
    }

    function dansContour(point, contour) {
        var dedans = false;
        for (var i = 0, j = contour.length - 1; i < contour.length; j = i++) {
            var a = contour[i], b = contour[j];
            if ((a[1] > point[1]) !== (b[1] > point[1])
                && point[0] < (b[0] - a[0]) * (point[1] - a[1]) / (b[1] - a[1]) + a[0]) {
                dedans = !dedans;
            }
        }
        return dedans;
    }

    // part de la surface de la région recouverte par les pays, estimée sur une grille de points
    function couverture(region, contoursPays) {
        var anneaux = contours(region);
        var points = anneaux.reduce(function (liste, contour) {
            return liste.concat(contour);
        }, []);
        if (!points.length) return 1;
        var xs = points.map(function (p) { return p[0]; }), ys = points.map(function (p) { return p[1]; });
        var x0 = Math.min.apply(null, xs), y0 = Math.min.apply(null, ys);
        var pasX = (Math.max.apply(null, xs) - x0) / PAS, pasY = (Math.max.apply(null, ys) - y0) / PAS;
        var total = 0, couverts = 0;
        var contient = function (point) {
            return function (contour) { return dansContour(point, contour); };
        };
        for (var i = 0; i < PAS; i++) {
            for (var j = 0; j < PAS; j++) {
                var point = [x0 + (i + 0.5) * pasX, y0 + (j + 0.5) * pasY];
                if (!anneaux.some(contient(point))) continue;
                total++;
                if (contoursPays.some(contient(point))) couverts++;
            }
        }
        // région trop fine pour la grille : on la laisse dans la couche « Régions »
        return total ? couverts / total : 1;
    }

    // régions recouvertes à moins de moitié par les pays tracés
    function regionsHorsPays(regions, pays) {
        var contoursPays = pays.reduce(function (liste, geom) {
            return liste.concat(contours(geom));
        }, []);
        return regions.filter(function (region) {
            return couverture(region, contoursPays) < 0.5;
        });
    }

    var api = {couverture: couverture, contours: contours, regionsHorsPays: regionsHorsPays};
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    else global.RegionsHorsPays = api;
})(this);
