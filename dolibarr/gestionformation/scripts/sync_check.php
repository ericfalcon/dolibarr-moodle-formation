<?php
/**
 * Cron quotidien (nocturne) de détection :
 *  - tiers Dolibarr fermés/archivés ayant un rattachement Company IOMAD
 *    actif -> passe le lien en statut 'a_suspendre' (jamais suspendu
 *    automatiquement, juste signalé pour validation humaine)
 *  - sessions dont la date de fin est dépassée depuis plusieurs jours
 *    et encore actives -> archivées (statut=9), housekeeping purement
 *    interne, sans impact Moodle
 *
 * À déclarer comme tâche planifiée dans le module Cron natif de
 * Dolibarr (cahier des charges section 7), fréquence quotidienne
 * nocturne suggérée.
 *
 * Usage CLI : php scripts/sync_check.php
 */

$sapicli = true;
$res = 0;
// scripts/ est un sous-dossier du module (comme admin/) : on tente
// plusieurs profondeurs pour couvrir l'install directe et sous custom/.
for ($i = 2; $i <= 4 && !$res; $i++) {
    $trypath = dirname(__FILE__) . str_repeat('/..', $i) . '/main.inc.php';
    if (file_exists($trypath)) {
        $res = include $trypath;
    }
}
if (!$res) {
    die("Impossible de charger main.inc.php\n");
}

dol_include_once('/gestionformation/class/formationcompanylink.class.php');
dol_include_once('/gestionformation/class/formationsession.class.php');
dol_include_once('/gestionformation/class/formationinscription.class.php');
dol_include_once('/gestionformation/class/formationsynclog.class.php');
dol_include_once('/gestionformation/class/moodleapi.class.php');

global $db, $user, $conf;

// Utilisateur système pour l'exécution CLI (id=0, convention Dolibarr
// pour les actions non déclenchées par une session utilisateur réelle).
if (empty($user->id)) {
    $user->id = 0;
}

$nbtiersflagged = 0;
$nbsessionsarchived = 0;

// 1. Détection des tiers fermés avec un rattachement Company actif.
// Convention Dolibarr : llx_societe.status = 0 signifie "cessée
// d'activité" (fermée), 1 = en activité.
$sql = 'SELECT cl.rowid as linkid, cl.fk_soc, cl.company_shortname, s.nom';
$sql .= ' FROM ' . MAIN_DB_PREFIX . 'formation_company_link cl';
$sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'societe s ON s.rowid = cl.fk_soc';
$sql .= " WHERE cl.statut = 'actif' AND s.status = 0";
$sql .= ' AND cl.entity IN (' . getEntity('formation_company_link') . ')';

$resql = $db->query($sql);
if ($resql) {
    while ($obj = $db->fetch_object($resql)) {
        $link = new FormationCompanyLink($db);
        if ($link->fetch($obj->linkid) > 0) {
            $link->statut = 'a_suspendre';
            if ($link->update($user) > 0) {
                $nbtiersflagged++;

                $log = new FormationSyncLog($db);
                $log->type_action = 'detection_a_suspendre';
                $log->fk_objet_source = $obj->fk_soc;
                $log->fk_objet_cible = $link->fk_iomad_companyid;
                $log->resultat = 'Tiers "' . $obj->nom . '" détecté fermé, company "' . $obj->company_shortname . '" (id ' . $link->fk_iomad_companyid . ') signalée à suspendre.';
                $log->create($user);
            }
        }
    }
}

// 2. Détection des sessions expirées (fin de session dépassée depuis
// plus de 7 jours, encore au statut Actif) -> archivage local, aucun
// impact Moodle.
$archivethresholddays = 7;
$cutoff = dol_now() - ($archivethresholddays * 86400);

$sql = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'formation_session';
$sql .= ' WHERE statut = 1 AND date_fin_globale IS NOT NULL AND date_fin_globale < ' . (int) $cutoff;
$sql .= ' AND entity IN (' . getEntity('formation_session') . ')';

$resql = $db->query($sql);
if ($resql) {
    while ($obj = $db->fetch_object($resql)) {
        $session = new FormationSession($db);
        if ($session->fetch($obj->rowid) > 0) {
            $session->statut = 9; // Archived
            if ($session->update($user) > 0) {
                $nbsessionsarchived++;

                $log = new FormationSyncLog($db);
                $log->type_action = 'session_archivee';
                $log->fk_objet_source = $session->id;
                $log->resultat = 'Session "' . $session->ref . '" archivée automatiquement (fin dépassée depuis plus de ' . $archivethresholddays . ' jours).';
                $log->create($user);
            }
        }
    }
}

// 3. Inscriptions expirées : passage local en 'termine' (à partir de
// nos propres dates de session, source de vérité), puis demande à
// Moodle de suspendre en conséquence (jamais de suppression — cf.
// discussion du 27/08). Les deux étapes sont indépendantes : même si
// l'appel Moodle échoue, nos statuts locaux restent corrects.
$nbinscriptionsterminees = 0;

$sql = 'SELECT i.rowid FROM ' . MAIN_DB_PREFIX . 'formation_inscription i';
$sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'formation_session s ON s.rowid = i.fk_session';
$sql .= " WHERE i.statut IN ('inscrit', 'present')";
$sql .= ' AND s.date_fin_globale IS NOT NULL AND s.date_fin_globale < ' . (int) dol_now();
$sql .= ' AND i.fk_moodle_userid IS NOT NULL';
$sql .= ' AND i.entity IN (' . getEntity('formation_inscription') . ')';

$resql = $db->query($sql);
if ($resql) {
    while ($obj = $db->fetch_object($resql)) {
        $inscription = new FormationInscription($db);
        if ($inscription->fetch($obj->rowid) > 0) {
            $inscription->statut = 'termine';
            if ($inscription->update($user) > 0) {
                $nbinscriptionsterminees++;
            }
        }
    }
}

$moodleapi = new MoodleApi($db);
$suspendresult = $moodleapi->suspendExpiredEnrolments();

$log = new FormationSyncLog($db);
$log->type_action = 'suspend_expired_enrolments';
if ($suspendresult !== false) {
    $log->resultat = (int) $suspendresult['suspendedcount'] . ' inscription(s) Moodle suspendue(s) (date de fin dépassée) ; ' . $nbinscriptionsterminees . ' statut(s) local(aux) passé(s) à "terminé".';
} else {
    $log->resultat = 'Échec de l\'appel Moodle suspend_expired_enrolments : ' . $moodleapi->error . ' ; ' . $nbinscriptionsterminees . ' statut(s) local(aux) passé(s) à "terminé" malgré tout.';
}
$log->create($user);

echo "sync_check.php terminé : $nbtiersflagged tiers signalé(s) à suspendre, $nbsessionsarchived session(s) archivée(s), $nbinscriptionsterminees inscription(s) passée(s) à terminé.\n";

$db->close();
