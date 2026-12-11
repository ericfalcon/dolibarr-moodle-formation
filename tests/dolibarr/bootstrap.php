<?php
/**
 * Amorçage des tests du module Dolibarr gestionformation.
 *
 * Pas d'instance Dolibarr : les quelques fonctions du cœur utilisées par
 * les classes testées sont remplacées par des doublures minimales, et la
 * base par SQLite en mémoire (FakeDoliDB). Seules les classes sans
 * dépendance forte à Dolibarr sont testées ici.
 */

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

date_default_timezone_set('Europe/Paris');

define('GF_MODULE_DIR', dirname(__DIR__, 2) . '/dolibarr/gestionformation');

if (!defined('MAIN_DB_PREFIX')) {
    define('MAIN_DB_PREFIX', 'llx_');
}

/** Constantes de configuration simulées (getDolGlobal*). */
$GLOBALS['gf_test_conf'] = [];

function getDolGlobalString($key, $default = '')
{
    return isset($GLOBALS['gf_test_conf'][$key]) ? (string) $GLOBALS['gf_test_conf'][$key] : $default;
}

function getDolGlobalInt($key, $default = 0)
{
    return isset($GLOBALS['gf_test_conf'][$key]) ? (int) $GLOBALS['gf_test_conf'][$key] : $default;
}

/** Journal capturé pour vérification dans les tests. */
$GLOBALS['gf_test_syslog'] = [];

function dol_syslog($message, $level = 0)
{
    $GLOBALS['gf_test_syslog'][] = $message;
}

function dol_trunc($string, $size = 40, $trunc = 'right', $stringencoding = 'UTF-8', $nodot = 0)
{
    return mb_substr((string) $string, 0, $size, $stringencoding);
}

function getEntity($element, $shared = 1)
{
    return '1';
}

require_once __DIR__ . '/FakeDoliDB.php';
