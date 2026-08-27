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

if (!function_exists('gestionformation_breadcrumb')) {
    /**
     * Affiche un fil d'Ariane cliquable en haut de page. Chaque module
     * ayant une hiérarchie profonde (Formation > Session > Séance >
     * Émargement), naviguer sans repère clair oblige à dépendre du
     * bouton "précédent" du navigateur — signalé comme peu pratique
     * par l'utilisateur le 26/08.
     *
     * @param array $items Liste ordonnée d'éléments ['label' => string, 'url' => string|null].
     *                      url=null pour l'élément courant (non cliquable).
     */
    function gestionformation_breadcrumb(array $items): void
    {
        $parts = [];
        foreach ($items as $item) {
            if (!empty($item['url'])) {
                $parts[] = '<a href="' . $item['url'] . '">' . dol_escape_htmltag($item['label']) . '</a>';
            } else {
                $parts[] = '<strong>' . dol_escape_htmltag($item['label']) . '</strong>';
            }
        }
        print '<div class="opacitymedium" style="margin-bottom: 12px;">' . implode(' &raquo; ', $parts) . '</div>';
    }
}

if (!function_exists('gestionformation_url')) {
    /**
     * Construit une URL relative au dossier du fichier appelant courant,
     * à partir de $_SERVER['PHP_SELF'] plutôt que dol_buildpath() : sur
     * cette installation, dol_buildpath a injecté le chemin disque du
     * serveur (/home/xxxxx/...) dans les URLs générées, même avec le
     * type "relatif" — constaté le 25/08 sur les liens d'émargement.
     * Définir une fonction ici est sûr (contrairement à l'erreur commise
     * plus haut avec l'include) : une fonction n'exécute aucun include,
     * elle ne piège donc aucune variable dans une portée locale.
     *
     * @param string $relativepath Chemin relatif au dossier du fichier
     *                              appelant (ex. 'admin/setup.php', 'card.php')
     * @param bool   $absolute     Inclure schéma+domaine (pour un lien
     *                              destiné à sortir de la session Dolibarr,
     *                              ex. lien self-service d'émargement)
     */
    function gestionformation_url(string $relativepath, bool $absolute = false): string
    {
        $path = rtrim(dirname($_SERVER['PHP_SELF']), '/') . '/' . ltrim($relativepath, '/');
        if (!$absolute) {
            return $path;
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        return $scheme . '://' . $host . $path;
    }
}
