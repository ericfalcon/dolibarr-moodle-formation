<?php
/**
 * Relais de l'éditeur LHEO embarqué (lheo/editeur-lheo-edof.html), qui
 * remplace le Worker Cloudflare de la version en ligne : celui-ci
 * n'accepte que les appels venant de ericfalcon.github.io.
 *
 * Routes (dans le chemin, comme le Worker) :
 *   /proxy/koumoul/?...      -> jeu France Compétences competences-rncp
 *   /proxy/koumoul-rs/?...   -> jeu France Compétences competences-rs
 *   /proxy/apprentissage/?identifiant.rncp=...
 *                            -> API apprentissage (clé à renseigner dans
 *                               la configuration du module)
 *
 * Réservé aux utilisateurs connectés ayant accès aux formations. Seuls
 * ces hôtes et ces paramètres sont relayés.
 */

if (!defined('NOREQUIREMENU')) {
    define('NOREQUIREMENU', 1);
}
if (!defined('NOREQUIREHTML')) {
    define('NOREQUIREHTML', 1);
}
if (!defined('NOSCANGETFORINJECTION')) {
    // Les recherches de l'éditeur contiennent des guillemets
    // (qs=NUMERO_FICHE:"RNCP…") ; elles sont seulement réencodées et
    // relayées, jamais utilisées en SQL ni affichées.
    define('NOSCANGETFORINJECTION', 1);
}
if (!defined('NOTOKENRENEWAL')) {
    define('NOTOKENRENEWAL', 1);
}
if (!defined('NOCSRFCHECK')) {
    define('NOCSRFCHECK', 1); // requêtes GET en lecture seule
}

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/lib/geturl.lib.php';
dol_include_once('/gestionformation/class/lheoproxy.class.php');

global $user;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (!$user->hasRight('gestionformation', 'lire')) {
    http_response_code(403);
    echo json_encode(['error' => 'Accès refusé']);
    exit;
}

$route = isset($_SERVER['PATH_INFO']) ? (string) $_SERVER['PATH_INFO'] : '';
$target = LheoProxy::buildUrl($route, (string) ($_SERVER['QUERY_STRING'] ?? ''), getDolGlobalString('GESTIONFORMATION_LHEO_APPRENTISSAGE_KEY'));
if (!is_array($target)) {
    http_response_code($target === LheoProxy::ERR_NO_KEY ? 503 : 404);
    echo json_encode(['error' => $target === LheoProxy::ERR_NO_KEY
        ? "Clé de l'API apprentissage non configurée dans le module Gestion formation"
        : 'Route inconnue']);
    exit;
}

$result = getURLContent($target['url'], 'GET', '', 1, $target['headers'], ['https'], 0);
$code = (int) ($result['http_code'] ?? 0);
if ($code <= 0) {
    dol_syslog('gestionformation lheo_proxy: ' . ($result['curl_error_msg'] ?? 'erreur réseau'), LOG_WARNING);
    http_response_code(502);
    echo json_encode(['error' => 'Service distant injoignable']);
    exit;
}
http_response_code($code);
echo $result['content'];
