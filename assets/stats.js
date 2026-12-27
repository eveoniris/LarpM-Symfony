// Chart.js pour les pages /statistique (servi par l'importmap, sans CDN).
import {Chart, registerables} from 'chart.js';

Chart.register(...registerables);
window.Chart = Chart;

// Palette fixe : couleurs stables d'un affichage à l'autre, une par GN comparé.
const palette = ['#2e86ab', '#e4572e', '#76b041', '#f3a712'];

// Barres horizontales : chaque élément [data-barres] porte ses données, déjà triées par le serveur.
document.querySelectorAll('[data-barres]').forEach((conteneur) => {
    const {labels, datasets} = JSON.parse(conteneur.dataset.barres);
    const canvas = conteneur.querySelector('canvas');

    if (!labels.length) {
        canvas.replaceWith(Object.assign(document.createElement('p'), {
            className: 'text-muted mb-0',
            textContent: 'Aucune donnée pour ce GN.'
        }));
        return;
    }

    conteneur.style.position = 'relative';
    conteneur.style.height = `${80 + labels.length * Math.max(28, datasets.length * 16)}px`;

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: datasets.map((dataset, index) => ({...dataset, backgroundColor: palette[index % palette.length]}))
        },
        options: {
            indexAxis: 'y',
            maintainAspectRatio: false,
            plugins: {legend: {display: datasets.length > 1, position: 'bottom'}},
            scales: {x: {beginAtZero: true, ticks: {precision: 0}}}
        }
    });
});
