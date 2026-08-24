<?php
/**
 * Fiche formation — création, consultation, édition.
 * Le champ fk_moodle_course reste toujours optionnel : une formation
 * presentiel pur ne l'affiche même pas en saisie obligatoire.
 */

// Chargement de main.inc.php avec repli multi-niveaux (cf. list.php).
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

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$id = GETPOST('id', 'int');
$action = GETPOST('action', 'aZ09');

$object = new Formation($db);

if ($id > 0) {
    $result = $object->fetch($id);
    if ($result <= 0) {
        setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
    }
}

// Création
if ($action == 'add' && $user->hasRight('gestionformation', 'creer')) {
    $object->ref = GETPOST('ref', 'alpha');
    $object->label = GETPOST('label', 'alpha');
    $object->modalite = GETPOST('modalite', 'alpha');
    $object->fk_product = GETPOST('fk_product', 'int') ?: null;
    // Volontairement optionnel : seulement pris en compte si non vide.
    $object->fk_moodle_course = GETPOSTISSET('fk_moodle_course') && GETPOST('fk_moodle_course', 'int')
        ? GETPOST('fk_moodle_course', 'int') : null;
    $object->description = GETPOST('description', 'restricthtml');
    $object->duree = GETPOST('duree', 'alpha');
    $object->statut = 1;

    $result = $object->create($user);
    if ($result > 0) {
        header('Location: card.php?id=' . $object->id);
        exit;
    } else {
        setEventMessages($object->error, $object->errors, 'errors');
        $action = 'create';
    }
}

// Mise à jour
if ($action == 'update' && $user->hasRight('gestionformation', 'creer')) {
    $object->label = GETPOST('label', 'alpha');
    $object->modalite = GETPOST('modalite', 'alpha');
    $object->fk_product = GETPOST('fk_product', 'int') ?: null;
    $object->fk_moodle_course = GETPOSTISSET('fk_moodle_course') && GETPOST('fk_moodle_course', 'int')
        ? GETPOST('fk_moodle_course', 'int') : null;
    $object->description = GETPOST('description', 'restricthtml');
    $object->duree = GETPOST('duree', 'alpha');

    $result = $object->update($user);
    if ($result > 0) {
        header('Location: card.php?id=' . $object->id);
        exit;
    } else {
        setEventMessages($object->error, $object->errors, 'errors');
    }
}

// Test d'inscription réelle via local_dolibarrsync_enrol_user.
// Écran minimal en attendant l'infrastructure complète Sessions/Séances/
// Inscriptions (cahier des charges section 4) : sert à valider que
// l'appel enrol_user fonctionne réellement (création groupe + dates).
$enrolresult = null;
if ($action == 'enrol' && $user->hasRight('gestionformation', 'creer')) {
    dol_include_once('/gestionformation/class/moodleapi.class.php');

    $enrolcourseid = GETPOST('enrol_courseid', 'int');
    $enrolemail = GETPOST('enrol_email', 'alpha');
    $enrolfirstname = GETPOST('enrol_firstname', 'alpha');
    $enrollastname = GETPOST('enrol_lastname', 'alpha');
    $enrolgroupname = GETPOST('enrol_groupname', 'alpha');
    $enroltimestart = GETPOST('enrol_timestart', 'alpha') ? dol_stringtotime(GETPOST('enrol_timestart', 'alpha')) : 0;
    $enroltimeend = GETPOST('enrol_timeend', 'alpha') ? dol_stringtotime(GETPOST('enrol_timeend', 'alpha')) : 0;

    $moodleapi = new MoodleApi($db);
    $enrolresult = $moodleapi->enrolUser($enrolcourseid, $enrolemail, $enrolfirstname, $enrollastname, $enrolgroupname, $enroltimestart, $enroltimeend);
    if ($enrolresult === false) {
        $enrolresult = ['success' => false, 'message' => $moodleapi->error];
    }
}

llxHeader('', $langs->trans('Formation'));

if ($action == 'create') {
    print load_fiche_titre($langs->trans('NewFormation'), '', 'generic');

    // Pré-remplissage si on arrive depuis l'écran d'import du catalogue Moodle
    // (moodle_import.php) : évite toute saisie manuelle d'ID de cours.
    $prefill_label = GETPOST('moodle_label', 'alpha');
    $prefill_moodle_courseid = GETPOST('moodle_courseid', 'int');

    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="add">';

    print '<table class="border centpercent">';

    print '<tr><td class="fieldrequired">' . $langs->trans('Ref') . '</td><td><input type="text" name="ref" required></td></tr>';
    print '<tr><td class="fieldrequired">' . $langs->trans('Label') . '</td><td><input type="text" name="label" class="minwidth300" value="' . dol_escape_htmltag($prefill_label) . '" required></td></tr>';

    print '<tr><td class="fieldrequired">' . $langs->trans('Modalite') . '</td><td>';
    print '<select name="modalite" id="modalite">';
    print '<option value="presentiel"' . (empty($prefill_moodle_courseid) ? '' : '') . '>' . $langs->trans('ModalitePresentiel') . '</option>';
    print '<option value="distanciel"' . (!empty($prefill_moodle_courseid) ? ' selected' : '') . '>' . $langs->trans('ModaliteDistanciel') . '</option>';
    print '<option value="mixte">' . $langs->trans('ModaliteMixte') . '</option>';
    print '</select></td></tr>';

    // Champ Moodle : si on vient de l'import, la valeur est pré-remplie et
    // en lecture seule (le cours a été choisi par nom sur l'écran précédent,
    // pas de ressaisie d'ID à la main). Sinon, champ libre classique.
    $displaystyle = empty($prefill_moodle_courseid) ? '' : '';
    print '<tr id="row_moodle_course"><td>' . $langs->trans('MoodleCourseId') . ' <span class="opacitymedium">(optionnel)</span></td>';
    if (!empty($prefill_moodle_courseid)) {
        print '<td><input type="number" name="fk_moodle_course" value="' . (int) $prefill_moodle_courseid . '" readonly class="minwidth100">';
        print ' <span class="opacitymedium">(' . $langs->trans('SelectedFromMoodleCatalog') . ')</span></td>';
    } else {
        print '<td><input type="number" name="fk_moodle_course" placeholder="' . $langs->trans('LeaveEmptyIfNotApplicable') . '">';
        print ' <span class="opacitymedium"><a href="' . dol_buildpath('/gestionformation/moodle_import.php', 1) . '">' . $langs->trans('BrowseMoodleCatalogInstead') . '</a></span></td>';
    }
    print '</tr>';

    print '<tr><td>' . $langs->trans('Duree') . '</td><td><input type="text" name="duree"></td></tr>';
    print '<tr><td>' . $langs->trans('Description') . '</td><td><textarea name="description" class="centpercent" rows="4"></textarea></td></tr>';

    print '</table>';

    print '<div class="center"><br><input type="submit" class="button button-save" value="' . $langs->trans('Create') . '"></div>';
    print '</form>';

    // Petite aide visuelle : masque le champ Moodle si modalité = présentiel.
    print '<script>
    document.getElementById("modalite").addEventListener("change", function() {
        document.getElementById("row_moodle_course").style.display =
            (this.value === "presentiel") ? "none" : "";
    });
    </script>';
} elseif ($object->id > 0) {
    print load_fiche_titre($object->ref . ' — ' . $object->label, '', 'generic');

    print '<table class="border centpercent">';
    print '<tr><td class="titlefield">' . $langs->trans('Ref') . '</td><td>' . dol_escape_htmltag($object->ref) . '</td></tr>';
    print '<tr><td>' . $langs->trans('Label') . '</td><td>' . dol_escape_htmltag($object->label) . '</td></tr>';
    print '<tr><td>' . $langs->trans('Modalite') . '</td><td>' . $langs->trans('Modalite' . ucfirst($object->modalite)) . '</td></tr>';
    print '<tr><td>' . $langs->trans('MoodleCourseId') . '</td><td>' . ($object->fk_moodle_course ?: '<span class="opacitymedium">' . $langs->trans('None') . '</span>') . '</td></tr>';
    print '<tr><td>' . $langs->trans('Duree') . '</td><td>' . dol_escape_htmltag($object->duree) . '</td></tr>';
    print '<tr><td>' . $langs->trans('Description') . '</td><td>' . dol_htmlentitiesbr($object->description) . '</td></tr>';
    print '</table>';

    // Formulaire de test d'inscription réelle, uniquement si un cours
    // Moodle est rattaché à cette formation.
    if (!empty($object->fk_moodle_course)) {
        require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
        $form = new Form($db);

        print '<br><div class="fichecenter">';
        print '<h3>' . $langs->trans('TestEnrolUser') . '</h3>';
        print '<p class="opacitymedium">' . $langs->trans('TestEnrolUserHelp') . '</p>';

        print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '">';
        print '<input type="hidden" name="token" value="' . newToken() . '">';
        print '<input type="hidden" name="action" value="enrol">';
        print '<input type="hidden" name="enrol_courseid" value="' . (int) $object->fk_moodle_course . '">';

        print '<table class="border centpercent">';
        print '<tr><td class="titlefield fieldrequired">Email</td><td><input type="email" name="enrol_email" class="minwidth300" required></td></tr>';
        print '<tr><td class="fieldrequired">' . $langs->trans('Firstname') . '</td><td><input type="text" name="enrol_firstname" required></td></tr>';
        print '<tr><td class="fieldrequired">' . $langs->trans('Lastname') . '</td><td><input type="text" name="enrol_lastname" required></td></tr>';
        print '<tr><td class="fieldrequired">' . $langs->trans('GroupName') . '</td><td><input type="text" name="enrol_groupname" value="Session_' . dol_print_date(dol_now(), '%Y-%m') . '" required></td></tr>';
        print '<tr><td>' . $langs->trans('DateStart') . '</td><td>' . $form->selectDate('', 'enrol_timestart', 0, 0, 1, '', 1, 0) . '</td></tr>';
        print '<tr><td>' . $langs->trans('DateEnd') . '</td><td>' . $form->selectDate('', 'enrol_timeend', 0, 0, 1, '', 1, 0) . '</td></tr>';
        print '</table>';

        print '<div class="center"><br><input type="submit" class="button" value="' . $langs->trans('TestEnrolUser') . '"></div>';
        print '</form>';

        if ($enrolresult !== null) {
            print '<div style="margin-top: 15px;">';
            if (!empty($enrolresult['success'])) {
                print '<div class="ok">' . dol_escape_htmltag($enrolresult['message'])
                    . ' — userid=' . (int) $enrolresult['userid']
                    . ($enrolresult['usercreated'] ? ' (' . $langs->trans('UserCreated') . ')' : '')
                    . ', groupid=' . (int) $enrolresult['groupid']
                    . ($enrolresult['groupcreated'] ? ' (' . $langs->trans('GroupCreated') . ')' : '')
                    . '</div>';
            } else {
                print '<div class="error">' . dol_escape_htmltag($enrolresult['message']) . '</div>';
            }
            print '</div>';
        }

        print '</div>';
    }
} else {
    header('Location: list.php');
    exit;
}

llxFooter();
$db->close();
