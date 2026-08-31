<?php
/**
 * Wrapper CLI autour de FormationCronJobs::syncCheck() (logique
 * factorisée dans core/class/cronjobs.class.php, partagée avec le mode
 * "method" du planificateur Dolibarr natif — c'est ce mode qui est
 * utilisé par défaut désormais, ce script CLI reste une option de
 * secours si besoin (ex. tâche cPanel externe).
 *
 * Usage CLI : php scripts/sync_check.php
 */

$sapicli = true;
$res = 0;
for ($i = 2; $i <= 4 && !$res; $i++) {
    $trypath = dirname(__FILE__) . str_repeat('/..', $i) . '/main.inc.php';
    if (file_exists($trypath)) {
        $res = include $trypath;
    }
}
if (!$res) {
    die("Impossible de charger main.inc.php\n");
}

dol_include_once('/gestionformation/core/class/cronjobs.class.php');

$cronjobs = new FormationCronJobs();
$cronjobs->syncCheck();

echo "sync_check.php terminé.\n";

$db->close();
