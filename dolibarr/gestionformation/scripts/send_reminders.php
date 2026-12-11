<?php
/**
 * Wrapper CLI autour de FormationCronJobs::sendReminders() (logique
 * factorisée dans core/class/cronjobs.class.php, partagée avec le mode
 * "method" du planificateur Dolibarr natif — c'est ce mode qui est
 * utilisé par défaut désormais, ce script CLI reste une option de
 * secours si besoin (ex. tâche cPanel externe).
 *
 * Usage CLI : php scripts/send_reminders.php
 */

// Ligne de commande uniquement : jamais exécutable depuis le navigateur.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$res = 0;
for ($i = 2; $i <= 4 && !$res; $i++) {
    $trypath = dirname(__FILE__) . str_repeat('/..', $i) . '/master.inc.php';
    if (file_exists($trypath)) {
        $res = include $trypath;
    }
}
if (!$res) {
    fwrite(STDERR, "Impossible de charger master.inc.php\n");
    exit(1);
}

dol_include_once('/gestionformation/core/class/cronjobs.class.php');

$cronjobs = new FormationCronJobs();
$cronjobs->sendReminders();

echo "send_reminders.php terminé.\n";

$db->close();
