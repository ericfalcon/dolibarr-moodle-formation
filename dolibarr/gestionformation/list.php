<?php
/**
 * Liste des formations — le catalogue unifié présentiel / distanciel / mixte.
 * Voir cahier des charges section 5.1.
 */

// Chargement de main.inc.php avec repli multi-niveaux, pour supporter
// une installation directement sous htdocs/gestionformation ou sous
// htdocs/custom/gestionformation (cas le plus fréquent).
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
require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';
dol_include_once('/gestionformation/class/formation.class.php');

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$search_label = GETPOST('search_label', 'alpha');
$search_modalite = GETPOST('search_modalite', 'alpha');

$sortfield = GETPOST('sortfield', 'aZ09comma') ?: 'f.label';
$sortorder = GETPOST('sortorder', 'aZ09comma') ?: 'ASC';
$page = GETPOSTISSET('page') ? (int) GETPOST('page', 'int') : 0;
if ($page < 0) {
    $page = 0;
}
$limit = $conf->liste_limit ?: 25;
$offset = $page * $limit;

llxHeader('', $langs->trans('Formations'));

print load_fiche_titre($langs->trans('Formations'), $user->admin ? '<a href="' . dol_buildpath('/gestionformation/admin/setup.php', 1) . '" class="button">' . $langs->trans('Setup') . '</a>' : '', 'generic');

// Filtres
print '<form method="GET" action="' . $_SERVER['PHP_SELF'] . '">';
print '<div class="div-table-responsive">';
print '<table class="liste centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Ref') . '</td>';
print '<td>' . $langs->trans('Label') . '</td>';
print '<td>' . $langs->trans('Modalite') . '</td>';
print '<td>Moodle</td>';
print '<td class="right">' . $langs->trans('Status') . '</td>';
print '</tr>';

$sql = 'SELECT f.rowid, f.ref, f.label, f.modalite, f.fk_moodle_course, f.statut';
$sql .= ' FROM ' . MAIN_DB_PREFIX . 'formation as f';
$sql .= ' WHERE f.entity IN (' . getEntity('formation') . ')';
if (!empty($search_label)) {
    $sql .= ' AND f.label LIKE \'%' . $db->escape($search_label) . '%\'';
}
if (!empty($search_modalite)) {
    $sql .= ' AND f.modalite = \'' . $db->escape($search_modalite) . '\'';
}
$sql .= $db->order($sortfield, $sortorder);

$resql = $db->query($sql);
if ($resql) {
    $num = $db->num_rows($resql);
    $i = 0;
    while ($i < min($num, $limit)) {
        $obj = $db->fetch_object($resql);
        print '<tr class="oddeven">';
        print '<td><a href="card.php?id=' . $obj->rowid . '">' . dol_escape_htmltag($obj->ref) . '</a></td>';
        print '<td>' . dol_escape_htmltag($obj->label) . '</td>';
        print '<td>' . dol_escape_htmltag($langs->trans('Modalite' . ucfirst($obj->modalite))) . '</td>';
        print '<td>' . ($obj->fk_moodle_course ? '<span class="badge badge-status4">e-learning</span>' : '') . '</td>';
        print '<td class="right">' . ($obj->statut == 1 ? img_picto($langs->trans('Active'), 'statut4') : img_picto($langs->trans('Draft'), 'statut0')) . '</td>';
        print '</tr>';
        $i++;
    }
    if ($num == 0) {
        print '<tr><td colspan="5" class="opacitymedium">' . $langs->trans('NoRecordFound') . '</td></tr>';
    }
} else {
    dol_print_error($db);
}

print '</table>';
print '</div>';
print '</form>';

llxFooter();
$db->close();
