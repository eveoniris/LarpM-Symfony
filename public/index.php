<?php

use App\Kernel;

// Mode maintenance : le déploiement crée ce fichier le temps de mettre à jour le code,
// vendor et le cache. On répond 503 sans charger l'application, pour qu'aucune requête
// ne tourne sur un mélange d'ancienne et de nouvelle version. Un fichier de plus de
// 15 minutes est ignoré : un déploiement interrompu ne bloque pas le site indéfiniment.
$maintenanceFlag = dirname(__DIR__).'/var/maintenance.flag';
if (is_file($maintenanceFlag) && time() - (int) filemtime($maintenanceFlag) < 900) {
    http_response_code(503);
    header('Retry-After: 60');
    header('Cache-Control: no-store');
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', \PHP_URL_PATH);
    if ('/api' === $path || str_starts_with($path, '/api/')) {
        header('Content-Type: application/json');
        echo '{"error":"maintenance","message":"Mise à jour en cours, réessayez dans une minute."}';
    } else {
        header('Content-Type: text/html; charset=UTF-8');
        readfile(__DIR__.'/maintenance.html');
    }

    exit;
}

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return function (array $context) {
    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
