<?php
/**
 * Cron quotidien d'envoi de rappels : pour chaque séance ayant lieu
 * demain (fenêtre 24-48h, ajustable via $reminderdaysbefore) et pas
 * encore rappelée, envoie un email à chaque inscrit non abandonné de
 * la session, avec les infos de la séance (date/heure/lieu, ou mention
 * distancielle si applicable).
 *
 * Marque la séance comme "rappel envoyé" après la tentative d'envoi
 * (même en cas d'échecs partiels), pour ne jamais renvoyer deux fois
 * le même rappel — les échecs individuels sont tracés dans le journal
 * de synchronisation, pas retentés automatiquement.
 *
 * À déclarer comme tâche planifiée dans le module Cron natif de
 * Dolibarr, fréquence quotidienne.
 *
 * Usage CLI : php scripts/send_reminders.php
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

dol_include_once('/gestionformation/class/formationseance.class.php');
dol_include_once('/gestionformation/class/formationsession.class.php');
dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/formationinscription.class.php');
dol_include_once('/gestionformation/class/formationsynclog.class.php');
require_once DOL_DOCUMENT_ROOT . '/core/class/CMailFile.class.php';

global $db, $user, $conf, $langs;

if (empty($user->id)) {
    $user->id = 0;
}
$langs->loadLangs(['gestionformation@gestionformation']);

// Fenêtre de rappel : séances dont la date tombe dans les 24 à 48h.
$reminderdaysbefore = 1;
$windowstart = dol_now() + ($reminderdaysbefore * 86400);
$windowend = $windowstart + 86400;

$sql = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'formation_seance';
$sql .= ' WHERE (rappel_envoye IS NULL OR rappel_envoye = 0)';
$sql .= ' AND date_seance >= ' . (int) $windowstart . ' AND date_seance < ' . (int) $windowend;
$sql .= ' AND entity IN (' . getEntity('formation_seance') . ')';

$resql = $db->query($sql);
$nbseancesrappelees = 0;
$nbemailsenvoyes = 0;
$nbemailsechoues = 0;

if ($resql) {
    while ($obj = $db->fetch_object($resql)) {
        $seance = new FormationSeance($db);
        if ($seance->fetch($obj->rowid) <= 0) {
            continue;
        }

        $session = new FormationSession($db);
        $session->fetch($seance->fk_session);

        $formation = new Formation($db);
        $formation->fetch($session->fk_formation);

        $inscriptionobj = new FormationInscription($db);
        $inscriptions = $inscriptionobj->fetchAllForSession($session->id);

        $horaire = trim(($seance->heure_debut ?: '') . ($seance->heure_fin ? ' - ' . $seance->heure_fin : ''));
        $lieuoudistanciel = $seance->type_seance == 'distanciel_synchrone'
            ? $langs->trans('TypeSeanceDistancielSynchrone')
            : ($seance->lieu ?: '');

        foreach ($inscriptions as $insc) {
            if ($insc->statut == 'abandon' || empty($insc->email)) {
                continue;
            }

            $subject = $langs->trans('ReminderEmailSubject', $formation->label);
            $body = $langs->trans('ReminderEmailBody',
                dol_escape_htmltag($insc->firstname),
                dol_escape_htmltag($formation->label),
                dol_print_date($seance->date_seance, 'day'),
                dol_escape_htmltag($horaire),
                dol_escape_htmltag($lieuoudistanciel)
            );

            $mail = new CMailFile($subject, $insc->email, getDolGlobalString('MAIN_MAIL_EMAIL_FROM'), $body, [], [], [], '', '', 0, 1);
            if ($mail->sendfile()) {
                $nbemailsenvoyes++;
            } else {
                $nbemailsechoues++;
                dol_syslog('gestionformation send_reminders.php: échec envoi à ' . $insc->email . ' — ' . $mail->error, LOG_WARNING);
            }
        }

        $seance->rappel_envoye = 1;
        $seance->update($user);
        $nbseancesrappelees++;
    }
}

$log = new FormationSyncLog($db);
$log->type_action = 'send_reminders';
$log->resultat = $nbseancesrappelees . ' séance(s) traitée(s), ' . $nbemailsenvoyes . ' email(s) envoyé(s), ' . $nbemailsechoues . ' échec(s).';
$log->create($user);

echo "send_reminders.php terminé : $nbseancesrappelees séance(s) traitée(s), $nbemailsenvoyes email(s) envoyé(s), $nbemailsechoues échec(s).\n";

$db->close();
