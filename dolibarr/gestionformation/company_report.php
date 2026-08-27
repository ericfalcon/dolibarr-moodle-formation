<?php
/**
 * Reporting de complétion consolidé par entreprise cliente (cahier des
 * charges section 5.5). Nécessite un tiers rattaché à une Company IOMAD
 * (cf. company_link.php) et une formation avec cours Moodle rattaché.
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/formationcompanylink.class.php');
dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/moodleapi.class.php');

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$fk_soc = GETPOST('fk_soc', 'int');
$fk_formation = GETPOST('fk_formation', 'int');

llxHeader('', $langs->trans('CompanyReport'));

gestionformation_breadcrumb([
    ['label' => $langs->trans('Formations'), 'url' => gestionformation_url('list.php')],
    ['label' => $langs->trans('CompanyReport'), 'url' => null],
]);

print load_fiche_titre($langs->trans('CompanyReport'), '', 'generic');

// Sélection du tiers (parmi ceux liés à une Company) et de la formation.
$linkedsoc = [];
$sql = 'SELECT s.rowid, s.nom FROM ' . MAIN_DB_PREFIX . 'formation_company_link cl';
$sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'societe s ON s.rowid = cl.fk_soc';
$sql .= ' WHERE cl.entity IN (' . getEntity('formation_company_link') . ') ORDER BY s.nom ASC';
$resql = $db->query($sql);
if ($resql) {
    while ($obj = $db->fetch_object($resql)) {
        $linkedsoc[$obj->rowid] = $obj->nom;
    }
}

$formationswithcourse = [];
$sql = 'SELECT rowid, ref, label FROM ' . MAIN_DB_PREFIX . 'formation';
$sql .= ' WHERE fk_moodle_course IS NOT NULL AND entity IN (' . getEntity('formation') . ') ORDER BY label ASC';
$resql = $db->query($sql);
if ($resql) {
    while ($obj = $db->fetch_object($resql)) {
        $formationswithcourse[$obj->rowid] = $obj->ref . ' — ' . $obj->label;
    }
}

print '<form method="GET" action="' . $_SERVER['PHP_SELF'] . '">';
print '<table class="border centpercent">';
print '<tr><td class="titlefield">' . $langs->trans('ThirdParty') . '</td><td>';
print '<select name="fk_soc">';
print '<option value="">-- ' . $langs->trans('SelectThirdParty') . ' --</option>';
foreach ($linkedsoc as $sid => $sname) {
    print '<option value="' . $sid . '"' . ($fk_soc == $sid ? ' selected' : '') . '>' . dol_escape_htmltag($sname) . '</option>';
}
print '</select></td></tr>';
print '<tr><td>' . $langs->trans('Formation') . '</td><td>';
print '<select name="fk_formation">';
print '<option value="">-- ' . $langs->trans('SelectFormation') . ' --</option>';
foreach ($formationswithcourse as $fid => $flabel) {
    print '<option value="' . $fid . '"' . ($fk_formation == $fid ? ' selected' : '') . '>' . dol_escape_htmltag($flabel) . '</option>';
}
print '</select></td></tr>';
print '</table>';
print '<div class="center"><br><input type="submit" class="button" value="' . $langs->trans('ShowReport') . '"></div>';
print '</form>';

if ($fk_soc && $fk_formation) {
    $companylink = new FormationCompanyLink($db);
    $link = $companylink->fetchBySoc($fk_soc);

    $formation = new Formation($db);
    $formation->fetch($fk_formation);

    if (!$link) {
        print '<div class="warning" style="margin-top:15px;">' . $langs->trans('ThirdPartyNotLinked') . '</div>';
    } elseif (empty($formation->fk_moodle_course)) {
        print '<div class="warning" style="margin-top:15px;">' . $langs->trans('NoMoodleCourseLinked') . '</div>';
    } else {
        $moodleapi = new MoodleApi($db);
        $report = $moodleapi->getCompanyCompletionReport($link->fk_iomad_companyid, $formation->fk_moodle_course);

        print '<br><h3>' . dol_escape_htmltag($link->company_shortname) . ' — ' . dol_escape_htmltag($formation->label) . '</h3>';

        if ($report === false) {
            print '<div class="error">' . dol_escape_htmltag($moodleapi->error) . '</div>';
        } elseif (empty($report)) {
            print '<p class="opacitymedium">' . $langs->trans('NoUsersInCompany') . '</p>';
        } else {
            $totalusers = count($report);
            $completedusers = 0;
            foreach ($report as $r) {
                if (!empty($r['completed'])) {
                    $completedusers++;
                }
            }

            print '<p><strong>' . $completedusers . ' / ' . $totalusers . '</strong> ' . $langs->trans('CompletedOutOf') . '</p>';

            print '<div class="div-table-responsive">';
            print '<table class="liste centpercent">';
            print '<tr class="liste_titre">';
            print '<td>' . $langs->trans('Lastname') . '</td>';
            print '<td>' . $langs->trans('Firstname') . '</td>';
            print '<td>Email</td>';
            print '<td class="center">' . $langs->trans('Enrolled') . '</td>';
            print '<td class="center">' . $langs->trans('Progress') . '</td>';
            print '<td class="center">' . $langs->trans('Completed') . '</td>';
            print '<td>' . $langs->trans('LastAccess') . '</td>';
            print '</tr>';

            foreach ($report as $r) {
                print '<tr class="oddeven">';
                print '<td>' . dol_escape_htmltag($r['lastname']) . '</td>';
                print '<td>' . dol_escape_htmltag($r['firstname']) . '</td>';
                print '<td>' . dol_escape_htmltag($r['email']) . '</td>';
                print '<td class="center">' . ($r['enrolled'] ? img_picto('', 'statut4') : img_picto('', 'statut0')) . '</td>';
                print '<td class="center">' . (int) $r['progress'] . '%</td>';
                print '<td class="center">' . ($r['completed'] ? img_picto('', 'statut4') : img_picto('', 'statut0')) . '</td>';
                print '<td>' . ($r['lastaccess'] ? dol_print_date($r['lastaccess'], 'dayhour') : '<span class="opacitymedium">' . $langs->trans('Never') . '</span>') . '</td>';
                print '</tr>';
            }

            print '</table>';
            print '</div>';
        }
    }
}

llxFooter();
$db->close();
