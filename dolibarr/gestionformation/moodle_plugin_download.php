<?php
/**
 * Sert le zip embarqué du plugin Moodle en téléchargement contrôlé,
 * plutôt qu'un lien direct vers le fichier (évite d'exposer
 * l'arborescence du module, garde le nom de fichier cohérent avec
 * version.json même si le fichier physique change de nom un jour).
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

global $user;

if (!$user->hasRight('gestionformation', 'admin_sync')) {
    accessforbidden();
}

$manifestpath = __DIR__ . '/moodle_plugin/version.json';
if (!file_exists($manifestpath)) {
    http_response_code(404);
    die('Manifest introuvable.');
}

$manifest = json_decode(file_get_contents($manifestpath), true);
$zipfilename = $manifest['zip_filename'] ?? '';
$zippath = __DIR__ . '/moodle_plugin/current/' . basename($zipfilename);

if (empty($zipfilename) || !file_exists($zippath)) {
    http_response_code(404);
    die('Zip du plugin Moodle introuvable.');
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . basename($zippath) . '"');
header('Content-Length: ' . filesize($zippath));
header('Cache-Control: no-cache, must-revalidate');
readfile($zippath);
exit;
