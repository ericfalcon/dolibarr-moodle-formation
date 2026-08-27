<?php
/**
 * Suivi de progression d'une session e-learning : avancement, statut
 * de complétion, et temps de connexion cumulé sur la période (utile
 * pour justifier un volume d'heures auprès d'un financeur, même si
 * cette notion a ses limites pour un parcours asynchrone — l'amplitude
 * entre deux clics n'est pas une mesure de travail effectif garantie,
 * seulement une estimation usuelle en l'absence de suivi de session dédié).
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/formationsession.class.php');
dol_include_once('/gestionformation/class/formationinscription.class.php');
dol_include_once('/gestionformation/class/moodleapi.class.php');

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$id = GETPOST('id', 'int');
$action = GETPOST('action', 'aZ09');

$session = new FormationSession($db);
if ($session->fetch($id) <= 0) {
    header('Location: list.php');
    exit;
}

$formation = new Formation($db);
$formation->fetch($session->fk_formation);

if (empty($formation->fk_moodle_course)) {
    setEventMessages($langs->trans('NoMoodleCourseLinked'), null, 'errors');
}

$inscriptionobj = new FormationInscription($db);
$inscriptions = $inscriptionobj->fetchAllForSession($session->id);

$progressdata = []; // [inscription_id => résultat combiné statut + temps cumulé]

if ($action == 'refreshprogress' && !empty($formation->fk_moodle_course)) {
    $moodleapi = new MoodleApi($db);

    // Période : dates de la session si renseignées, sinon depuis la
    // création de la session jusqu'à maintenant.
    $periodstart = $session->date_debut_globale ?: $session->date_creation;
    $periodend = $session->date_fin_globale ? ($session->date_fin_globale + 86400) : 0; // +1 jour pour inclure la journée de fin

    foreach ($inscriptions as $insc) {
        $status = $moodleapi->getEnrolmentStatus($formation->fk_moodle_course, $insc->email);
        $total = $moodleapi->getTotalConnectionTime($formation->fk_moodle_course, $insc->email, $periodstart, $periodend);

        $progressdata[$insc->id] = [
            'status' => $status,
            'statuserror' => $status === false ? $moodleapi->error : null,
            'total' => $total,
            'totalerror' => $total === false ? $moodleapi->error : null,
        ];
    }
}

llxHeader('', $langs->trans('ProgressTracking'));

gestionformation_breadcrumb([
    ['label' => $langs->trans('Formations'), 'url' => gestionformation_url('list.php')],
    ['label' => $formation->ref, 'url' => gestionformation_url('card.php') . '?id=' . $formation->id],
    ['label' => $session->ref, 'url' => gestionformation_url('session_card.php') . '?id=' . $session->id],
    ['label' => $langs->trans('ProgressTracking'), 'url' => null],
]);

print load_fiche_titre($langs->trans('ProgressTrackingFor') . ' ' . $session->ref . ' — ' . $formation->label, '', 'generic');

if (empty($formation->fk_moodle_course)) {
    llxFooter();
    $db->close();
    exit;
}

print '<div class="right"><a class="button" href="' . $_SERVER['PHP_SELF'] . '?id=' . $session->id . '&action=refreshprogress&token=' . newToken() . '">' . $langs->trans('RefreshProgress') . '</a></div>';
print '<br><p class="opacitymedium">' . $langs->trans('ProgressTrackingHelp') . '</p>';

print '<div class="div-table-responsive">';
print '<table class="liste centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Lastname') . '</td>';
print '<td>' . $langs->trans('Firstname') . '</td>';
print '<td class="center">' . $langs->trans('Progress') . '</td>';
print '<td class="center">' . $langs->trans('Completed') . '</td>';
print '<td>' . $langs->trans('LastAccess') . '</td>';
print '<td class="right">' . $langs->trans('TotalConnectionTime') . '</td>';
print '</tr>';

if (empty($inscriptions)) {
    print '<tr><td colspan="6" class="opacitymedium">' . $langs->trans('NoRecordFound') . '</td></tr>';
}

foreach ($inscriptions as $insc) {
    print '<tr class="oddeven">';
    print '<td>' . dol_escape_htmltag($insc->lastname) . '</td>';
    print '<td>' . dol_escape_htmltag($insc->firstname) . '</td>';

    $data = $progressdata[$insc->id] ?? null;

    if ($data === null) {
        print '<td class="center"><span class="opacitymedium">—</span></td>';
        print '<td class="center"><span class="opacitymedium">—</span></td>';
        print '<td><span class="opacitymedium">—</span></td>';
        print '<td class="right"><span class="opacitymedium">—</span></td>';
    } else {
        // Progression / complétion.
        if (!empty($data['statuserror'])) {
            print '<td class="center" colspan="3"><span class="error">' . dol_escape_htmltag($data['statuserror']) . '</span></td>';
        } elseif (empty($data['status']['found'])) {
            print '<td class="center" colspan="3"><span class="opacitymedium">' . $langs->trans('NotFoundOnMoodle') . '</span></td>';
        } else {
            // "Dernière connexion" prend la valeur la plus tardive entre
            // les deux sources (mdl_user_lastaccess et logs bruts), pour
            // ne jamais afficher "Jamais" alors qu'une activité a été
            // détectée par ailleurs (incohérence constatée le 25/08 :
            // "Test Test" avait 1 session détectée dans les logs bruts
            // mais "Jamais" via mdl_user_lastaccess, qui ne se met à
            // jour que sur une navigation complète, pas sur tout
            // événement journalisé).
            $lastaccessunified = max(
                (int) ($data['status']['lastaccess'] ?? 0),
                (int) ($data['total']['lastaccess'] ?? 0)
            );

            print '<td class="center">' . (int) $data['status']['progress'] . '%</td>';
            print '<td class="center">' . ($data['status']['completed'] ? img_picto($langs->trans('Yes'), 'statut4') : img_picto($langs->trans('No'), 'statut0')) . '</td>';
            print '<td>' . ($lastaccessunified ? dol_print_date($lastaccessunified, 'dayhour') : '<span class="opacitymedium">' . $langs->trans('Never') . '</span>') . '</td>';
        }

        // Temps cumulé.
        print '<td class="right">';
        if (!empty($data['totalerror'])) {
            print '<span class="error">' . dol_escape_htmltag($data['totalerror']) . '</span>';
        } elseif (empty($data['total']['found']) || empty($data['total']['eventcount'])) {
            print '<span class="opacitymedium">' . $langs->trans('NoActivityOnPeriod') . '</span>';
        } else {
            $h = floor($data['total']['totalseconds'] / 3600);
            $m = floor(($data['total']['totalseconds'] % 3600) / 60);
            print ($h > 0 ? $h . 'h' : '') . sprintf('%02d', $m) . 'min';
            print ' <span class="opacitymedium">(' . $data['total']['sessioncount'] . ' ' . $langs->trans('SessionsDetected') . ', ' . $data['total']['activedays'] . ' ' . $langs->trans('DaysActive') . ')</span>';
        }
        print '</td>';
    }

    print '</tr>';
}

print '</table>';
print '</div>';

print '<p class="opacitymedium" style="margin-top: 15px; font-size: 0.85em;">' . $langs->trans('ConnectionTimeDisclaimer') . '</p>';

llxFooter();
$db->close();
