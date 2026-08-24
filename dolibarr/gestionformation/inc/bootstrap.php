<?php
/**
 * Charge main.inc.php avec repli multi-niveaux, pour que chaque point
 * d'entrée du module fonctionne aussi bien installé directement sous
 * htdocs/gestionformation que sous htdocs/custom/gestionformation
 * (cas le plus fréquent — cf. incident du 24/08 où le chemin fixe
 * '../main.inc.php' cassait sous custom/).
 *
 * Ce fichier ne dépend d'aucune constante Dolibarr : il est inclus
 * AVANT main.inc.php, donc il ne peut utiliser que des chemins relatifs
 * calculés depuis son propre répertoire (__DIR__).
 *
 * @param string $callingfiledir __DIR__ du fichier appelant
 * @param int    $levels         Profondeur du fichier appelant par rapport
 *                                à la racine du module : 1 pour les fichiers
 *                                à la racine (list.php, card.php, session.php...),
 *                                2 pour les fichiers dans un sous-dossier (admin/setup.php).
 */
function gestionformation_load_main(string $callingfiledir, int $levels): void
{
    $res = 0;
    // Essaie 3 profondeurs consécutives à partir de $levels : couvre
    // l'installation directe (htdocs/gestionformation/...) et sous
    // custom/ (htdocs/custom/gestionformation/...), avec une marge.
    for ($i = $levels; $i <= $levels + 2 && !$res; $i++) {
        $path = $callingfiledir . str_repeat('/..', $i) . '/main.inc.php';
        if (file_exists($path)) {
            $res = @include $path;
        }
    }
    if (!$res) {
        die('Impossible de charger main.inc.php');
    }
}
