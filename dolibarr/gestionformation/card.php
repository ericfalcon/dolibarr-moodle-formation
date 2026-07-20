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

llxHeader('', $langs->trans('Formation'));

if ($action == 'create') {
    print load_fiche_titre($langs->trans('NewFormation'), '', 'generic');

    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="add">';

    print '<table class="border centpercent">';

    print '<tr><td class="fieldrequired">' . $langs->trans('Ref') . '</td><td><input type="text" name="ref" required></td></tr>';
    print '<tr><td class="fieldrequired">' . $langs->trans('Label') . '</td><td><input type="text" name="label" class="minwidth300" required></td></tr>';

    print '<tr><td class="fieldrequired">' . $langs->trans('Modalite') . '</td><td>';
    print '<select name="modalite" id="modalite">';
    print '<option value="presentiel">' . $langs->trans('ModalitePresentiel') . '</option>';
    print '<option value="distanciel">' . $langs->trans('ModaliteDistanciel') . '</option>';
    print '<option value="mixte">' . $langs->trans('ModaliteMixte') . '</option>';
    print '</select></td></tr>';

    // Champ Moodle affiché mais explicitement facultatif — masqué en JS si presentiel.
    print '<tr id="row_moodle_course"><td>' . $langs->trans('MoodleCourseId') . ' <span class="opacitymedium">(optionnel)</span></td>';
    print '<td><input type="number" name="fk_moodle_course" placeholder="' . $langs->trans('LeaveEmptyIfNotApplicable') . '"></td></tr>';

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
} else {
    header('Location: list.php');
    exit;
}

llxFooter();
$db->close();
