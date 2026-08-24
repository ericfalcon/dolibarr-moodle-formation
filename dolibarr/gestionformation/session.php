<?php
/**
 * Sessions d'une formation (llx_formation_session).
 * Le champ fk_moodle_group n'apparaît en saisie que si la formation
 * rattachée a une composante distancielle ou mixte — une session
 * 100% présentielle n'a jamais besoin de nom de groupe Moodle.
 */

$res = 0;
if (!$res && file_exists('../main.inc.php')) {
    $res = @include '../main.inc.php';
}
if (!$res && file_exists('../../main.inc.php')) {
    $res = @include '../../main.inc.php';
}
if (!$res && file_exists('../../../main.inc.php')) {
    $res = @include '../../../main.inc.php';
}
if (!$res) {
    die('Impossible de charger main.inc.php');
}

dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/formationsession.class.php');

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$fk_formation = GETPOST('id', 'int');
$action = GETPOST('action', 'aZ09');

$formation = new Formation($db);
if ($formation->fetch($fk_formation) <= 0) {
    header('Location: list.php');
    exit;
}

// Création d'une session.
if ($action == 'add' && $user->hasRight('gestionformation', 'creer')) {
    $session = new FormationSession($db);
    $session->fk_formation = $fk_formation;
    $session->ref = GETPOST('ref', 'alpha');
    $session->date_debut_globale = GETPOST('date_debut_globale', 'alpha') ? dol_stringtotime(GETPOST('date_debut_globale', 'alpha')) : null;
    $session->date_fin_globale = GETPOST('date_fin_globale', 'alpha') ? dol_stringtotime(GETPOST('date_fin_globale', 'alpha')) : null;
    $session->moodle_group_name = $formation->hasElearningComponent() ? GETPOST('moodle_group_name', 'alpha') : null;
    $session->effectif_max = GETPOST('effectif_max', 'int') ?: null;
    $session->statut = 1;

    $result = $session->create($user);
    if ($result > 0) {
        setEventMessages($langs->trans('SessionCreated'), null);
        header('Location: session.php?id=' . $fk_formation);
        exit;
    } else {
        setEventMessages($session->error, $session->errors, 'errors');
    }
}

llxHeader('', $langs->trans('Sessions'));

print load_fiche_titre($langs->trans('SessionsFor') . ' ' . $formation->ref . ' — ' . $formation->label, '', 'generic');

if ($action != 'create') {
    // Liste des sessions existantes.
    $sessionobj = new FormationSession($db);
    $sessions = $sessionobj->fetchAllForFormation($fk_formation);

    print '<div class="right"><a class="button" href="' . $_SERVER['PHP_SELF'] . '?id=' . $fk_formation . '&action=create">' . $langs->trans('NewSession') . '</a></div>';

    print '<div class="div-table-responsive">';
    print '<table class="liste centpercent">';
    print '<tr class="liste_titre">';
    print '<td>' . $langs->trans('Ref') . '</td>';
    print '<td>' . $langs->trans('DateStart') . '</td>';
    print '<td>' . $langs->trans('DateEnd') . '</td>';
    print '<td>' . $langs->trans('GroupName') . '</td>';
    print '<td class="right">' . $langs->trans('MaxAttendees') . '</td>';
    print '</tr>';

    if (empty($sessions)) {
        print '<tr><td colspan="5" class="opacitymedium">' . $langs->trans('NoRecordFound') . '</td></tr>';
    }

    foreach ($sessions as $s) {
        print '<tr class="oddeven">';
        print '<td><a href="session_card.php?id=' . $s->id . '">' . dol_escape_htmltag($s->ref) . '</a></td>';
        print '<td>' . ($s->date_debut_globale ? dol_print_date($s->date_debut_globale, 'day') : '') . '</td>';
        print '<td>' . ($s->date_fin_globale ? dol_print_date($s->date_fin_globale, 'day') : '') . '</td>';
        print '<td>' . dol_escape_htmltag($s->moodle_group_name) . '</td>';
        print '<td class="right">' . ($s->effectif_max ?: '') . '</td>';
        print '</tr>';
    }

    print '</table>';
    print '</div>';
} else {
    // Formulaire de création.
    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $fk_formation . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="add">';

    print '<table class="border centpercent">';
    print '<tr><td class="fieldrequired titlefield">' . $langs->trans('Ref') . '</td><td><input type="text" name="ref" required></td></tr>';
    print '<tr><td>' . $langs->trans('DateStart') . '</td><td><input type="date" name="date_debut_globale"></td></tr>';
    print '<tr><td>' . $langs->trans('DateEnd') . '</td><td><input type="date" name="date_fin_globale"></td></tr>';

    if ($formation->hasElearningComponent()) {
        print '<tr><td>' . $langs->trans('GroupName') . ' <span class="opacitymedium">(' . $langs->trans('MoodleGroupHelp') . ')</span></td>';
        print '<td><input type="text" name="moodle_group_name" placeholder="Session_' . dol_print_date(dol_now(), '%Y-%m') . '"></td></tr>';
    }

    print '<tr><td>' . $langs->trans('MaxAttendees') . '</td><td><input type="number" name="effectif_max"></td></tr>';
    print '</table>';

    print '<div class="center"><br><input type="submit" class="button button-save" value="' . $langs->trans('Create') . '"></div>';
    print '</form>';
}

llxFooter();
$db->close();
