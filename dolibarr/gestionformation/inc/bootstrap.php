<?php
/**
 * Charge main.inc.php avec repli multi-niveaux, pour que chaque point
 * d'entrée du module fonctionne aussi bien installé directement sous
 * htdocs/gestionformation que sous htdocs/custom/gestionformation.
 *
 * IMPORTANT : ce fichier est un simple script procédural, PAS une
 * fonction. Un `include` exécuté à l'intérieur d'une fonction PHP crée
 * ses variables dans la portée locale de cette fonction, pas dans la
 * portée globale — main.inc.php ne serait alors jamais "vraiment"
 * chargé pour le reste du script (bug constaté le 24/08 : $hookmanager
 * restait null malgré un include qui semblait réussir). En incluant ce
 * fichier directement depuis le fichier appelant (sans fonction), la
 * chaîne d'include reste au niveau global et les variables de
 * main.inc.php deviennent correctement globales.
 *
 * Le fichier appelant doit définir avant l'include :
 *   $gf_dir    = __DIR__ (son propre répertoire)
 *   $gf_levels = profondeur par rapport à la racine du module
 *                (1 pour les fichiers à la racine, 2 pour admin/setup.php)
 */

$res = 0;
for ($gf_i = $gf_levels; $gf_i <= $gf_levels + 2 && !$res; $gf_i++) {
    $gf_path = $gf_dir . str_repeat('/..', $gf_i) . '/main.inc.php';
    if (file_exists($gf_path)) {
        $res = include $gf_path;
    }
}
unset($gf_i, $gf_path, $gf_dir, $gf_levels);

if (!$res) {
    die('Impossible de charger main.inc.php');
}
