<?php
/**
 * Écran d'import du catalogue Moodle (cahier des charges section 5.2).
 *
 * Remplace la saisie manuelle d'un ID de cours Moodle (source d'erreurs,
 * cf. incident du 24/08 où un ID incorrect a été saisi à la main) par
 * une sélection réelle parmi les cours existants sur l'instance connectée.
 *
 * Pour chaque cours détecté, deux actions possibles :
 *  - Créer une nouvelle formation Dolibarr pré-remplie
 *  - Associer à une formation existante (distanciel/mixte, pas encore liée)
 * Rien n'est jamais créé côté Moodle depuis cet écran : on ne fait que
 * lire le catalogue existant.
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

dol_include_once('/gestionformation/class/moodleapi.class.php');
dol_include_once('/gestionformation/class/formation.class.php');

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'creer')) {
    accessforbidden();
}

$action = GETPOST('action', 'aZ09');

// Association d'un cours Moodle à une formation Dolibarr existante.
if ($action == 'associate' && GETPOST('fk_formation', 'int') && GETPOST('moodle_courseid', 'int')) {
    $formation = new Formation($db);
    $result = $formation->fetch(GETPOST('fk_formation', 'int'));
    if ($result > 0) {
        $formation->fk_moodle_course = GETPOST('moodle_courseid', 'int');
        $result = $formation->update($user);
        if ($result > 0) {
            setEventMessages($langs->trans('MoodleCourseAssociated'), null);
        } else {
            setEventMessages($formation->error, $formation->errors, 'errors');
        }
    }
    header('Location: moodle_import.php');
    exit;
}

llxHeader('', $langs->trans('ImportMoodleCatalog'));

print load_fiche_titre($langs->trans('ImportMoodleCatalog'), '', 'generic');

$moodleapi = new MoodleApi($db);

if (!$moodleapi->isConfigured()) {
    print '<div class="warning">' . $langs->trans('MoodleNotConfigured') . ' — <a href="' . dol_buildpath('/gestionformation/admin/setup.php', 1) . '">' . $langs->trans('Setup') . '</a></div>';
    llxFooter();
    $db->close();
    exit;
}

$catalog = $moodleapi->getCourseCatalog();

if ($catalog === false) {
    print '<div class="error">' . dol_escape_htmltag($moodleapi->error) . '</div>';
    llxFooter();
    $db->close();
    exit;
}

// Formations Dolibarr déjà rattachées à un cours Moodle (pour marquer "déjà importé").
$linkedcourseids = [];
$sql = 'SELECT fk_moodle_course FROM ' . MAIN_DB_PREFIX . 'formation WHERE fk_moodle_course IS NOT NULL';
$resql = $db->query($sql);
if ($resql) {
    while ($obj = $db->fetch_object($resql)) {
        $linkedcourseids[(int) $obj->fk_moodle_course] = true;
    }
}

// Formations existantes sans cours Moodle rattaché, pour le sélecteur "Associer à l'existant".
$availableformations = [];
$sql = 'SELECT rowid, ref, label FROM ' . MAIN_DB_PREFIX . 'formation';
$sql .= ' WHERE fk_moodle_course IS NULL AND modalite IN (\'distanciel\', \'mixte\')';
$sql .= ' AND entity IN (' . getEntity('formation') . ')';
$resql = $db->query($sql);
if ($resql) {
    while ($obj = $db->fetch_object($resql)) {
        $availableformations[$obj->rowid] = $obj->ref . ' — ' . $obj->label;
    }
}

if (empty($catalog)) {
    print '<p class="opacitymedium">' . $langs->trans('NoMoodleCourseFound') . '</p>';
} else {
    print '<div class="div-table-responsive">';
    print '<table class="liste centpercent">';
    print '<tr class="liste_titre">';
    print '<td>' . $langs->trans('MoodleCourse') . '</td>';
    print '<td>' . $langs->trans('Category') . '</td>';
    print '<td>' . $langs->trans('Summary') . '</td>';
    print '<td class="center">' . $langs->trans('Status') . '</td>';
    print '<td class="right">' . $langs->trans('Actions') . '</td>';
    print '</tr>';

    foreach ($catalog as $course) {
        $alreadyimported = isset($linkedcourseids[$course['courseid']]);

        print '<tr class="oddeven">';
        print '<td><strong>' . dol_escape_htmltag($course['fullname']) . '</strong><br><span class="opacitymedium">id ' . (int) $course['courseid'] . '</span></td>';
        print '<td>' . dol_escape_htmltag($course['categoryname']) . '</td>';
        print '<td>' . dol_escape_htmltag(dol_trunc($course['summary'], 100)) . '</td>';
        print '<td class="center">';
        if ($alreadyimported) {
            print img_picto($langs->trans('AlreadyImported'), 'statut4') . ' ' . $langs->trans('AlreadyImported');
        } else {
            print img_picto($langs->trans('NotImported'), 'statut0') . ' ' . $langs->trans('NotImported');
        }
        print '</td>';
        print '<td class="right">';

        if (!$alreadyimported) {
            // Créer une nouvelle formation, pré-remplie.
            $createurl = dol_buildpath('/gestionformation/card.php', 1)
                . '?action=create'
                . '&moodle_courseid=' . (int) $course['courseid']
                . '&moodle_label=' . urlencode($course['fullname']);
            print '<a class="button smallpaddingimp" href="' . $createurl . '">' . $langs->trans('CreateFormation') . '</a> ';

            // Associer à une formation existante (si des candidates existent).
            if (!empty($availableformations)) {
                print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '" style="display:inline-block; margin-left:5px;">';
                print '<input type="hidden" name="token" value="' . newToken() . '">';
                print '<input type="hidden" name="action" value="associate">';
                print '<input type="hidden" name="moodle_courseid" value="' . (int) $course['courseid'] . '">';
                print '<select name="fk_formation" class="minwidth200imp">';
                print '<option value="">-- ' . $langs->trans('AssociateExisting') . ' --</option>';
                foreach ($availableformations as $fid => $flabel) {
                    print '<option value="' . $fid . '">' . dol_escape_htmltag($flabel) . '</option>';
                }
                print '</select> ';
                print '<input type="submit" class="button smallpaddingimp" value="' . $langs->trans('Associate') . '">';
                print '</form>';
            }
        } else {
            print '<span class="opacitymedium">' . $langs->trans('IgnoreAlreadyDone') . '</span>';
        }

        print '</td>';
        print '</tr>';
    }

    print '</table>';
    print '</div>';
}

llxFooter();
$db->close();
