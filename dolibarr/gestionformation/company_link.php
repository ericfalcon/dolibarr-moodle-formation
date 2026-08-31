<?php
/**
 * Rattachement Tiers Dolibarr ↔ Company IOMAD (mapping strict 1-1,
 * cf. cahier des charges section 5.5). Trois actions possibles :
 *  - associer un tiers à une Company IOMAD existante (liste réelle,
 *    via get_iomad_companies)
 *  - créer une nouvelle Company minimale (create_company) — territoire
 *    peu testé, signalé clairement à l'écran
 *  - modifier ou délier un rattachement déjà existant (ex. un client
 *    qui souhaite finalement son propre espace IOMAD dédié)
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/formationcompanylink.class.php');
dol_include_once('/gestionformation/class/moodleapi.class.php');

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation', 'companies']);

if (!$user->hasRight('gestionformation', 'admin_sync')) {
    accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$fk_soc = GETPOST('fk_soc', 'int');
$search = GETPOST('search', 'alpha');

$moodleapi = new MoodleApi($db);

// Association (ou ré-association) à une Company existante.
if ($action == 'link' && $fk_soc && GETPOST('companyid', 'int')) {
    $companyid = GETPOST('companyid', 'int');

    $companyinfo = $moodleapi->getCompanyInfo($companyid);

    $link = new FormationCompanyLink($db);
    $existing = $link->fetchBySoc($fk_soc);
    if ($existing) {
        $link = $existing;
        $link->fk_iomad_companyid = $companyid;
        $link->company_shortname = $companyinfo['shortname'] ?? null;
        $result = $link->update($user);
    } else {
        $link->fk_soc = $fk_soc;
        $link->fk_iomad_companyid = $companyid;
        $link->company_shortname = $companyinfo['shortname'] ?? null;
        $link->statut = 'actif';
        $result = $link->create($user);
    }

    if ($result > 0) {
        setEventMessages($langs->trans('CompanyLinked'), null);
    } else {
        setEventMessages($link->error, $link->errors, 'errors');
    }
    header('Location: ' . $_SERVER['PHP_SELF'] . ($search ? '?search=' . urlencode($search) : ''));
    exit;
}

// Déliaison : retire le rattachement Dolibarr, ne touche jamais à la
// Company IOMAD elle-même (aucune suppression côté Moodle depuis cet
// écran — cf. principe du cahier des charges section 5.5).
if ($action == 'unlink' && $fk_soc) {
    $link = new FormationCompanyLink($db);
    $existing = $link->fetchBySoc($fk_soc);
    if ($existing) {
        $result = $existing->delete($user);
        if ($result > 0) {
            setEventMessages($langs->trans('CompanyUnlinked'), null);
        } else {
            setEventMessages($existing->error, $existing->errors, 'errors');
        }
    }
    header('Location: ' . $_SERVER['PHP_SELF'] . ($search ? '?search=' . urlencode($search) : ''));
    exit;
}

// Création d'une nouvelle Company minimale.
if ($action == 'createcompany' && $fk_soc) {
    $name = GETPOST('company_name', 'alpha');
    $shortname = GETPOST('company_shortname', 'alpha');
    $city = GETPOST('company_city', 'alpha');

    $createresult = $moodleapi->createCompany($name, $shortname, $city);
    if ($createresult === false) {
        setEventMessages($moodleapi->error, null, 'errors');
    } elseif (empty($createresult['success'])) {
        setEventMessages($createresult['message'], null, 'errors');
    } else {
        $link = new FormationCompanyLink($db);
        $existing = $link->fetchBySoc($fk_soc);
        if ($existing) {
            $link = $existing;
        } else {
            $link->fk_soc = $fk_soc;
        }
        $link->fk_iomad_companyid = $createresult['companyid'];
        $link->company_shortname = $shortname;
        $link->statut = 'actif';
        $result = $existing ? $link->update($user) : $link->create($user);

        if ($result > 0) {
            setEventMessages($createresult['message'], null);
        } else {
            setEventMessages($link->error, $link->errors, 'errors');
        }
    }
    header('Location: ' . $_SERVER['PHP_SELF'] . ($search ? '?search=' . urlencode($search) : ''));
    exit;
}

llxHeader('', $langs->trans('CompanyLinks'));

gestionformation_breadcrumb([
    ['label' => $langs->trans('Formations'), 'url' => gestionformation_url('list.php')],
    ['label' => $langs->trans('CompanyLinks'), 'url' => null],
]);

print load_fiche_titre($langs->trans('CompanyLinks'), '', 'generic');
print '<p class="opacitymedium">' . $langs->trans('CompanyLinksHelp') . '</p>';

// Filtre de recherche par nom de tiers.
print '<form method="GET" action="' . $_SERVER['PHP_SELF'] . '" style="margin-bottom: 10px;">';
print '<input type="text" name="search" value="' . dol_escape_htmltag($search) . '" placeholder="' . $langs->trans('SearchThirdParty') . '" class="minwidth300">';
print ' <input type="submit" class="button smallpaddingimp" value="' . $langs->trans('Search') . '">';
if (!empty($search)) {
    print ' <a href="' . $_SERVER['PHP_SELF'] . '" class="button smallpaddingimp button-cancel">' . $langs->trans('Reset') . '</a>';
}
print '</form>';

$sql = 'SELECT s.rowid, s.nom, cl.rowid as linkid, cl.fk_iomad_companyid, cl.company_shortname';
$sql .= ' FROM ' . MAIN_DB_PREFIX . 'societe s';
$sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'formation_company_link cl ON cl.fk_soc = s.rowid AND cl.entity IN (' . getEntity('formation_company_link') . ')';
$sql .= ' WHERE s.entity IN (' . getEntity('societe') . ')';
if (!empty($search)) {
    $sql .= " AND s.nom LIKE '%" . $db->escape($search) . "%'";
}
$sql .= ' ORDER BY s.nom ASC';

$resql = $db->query($sql);

$companieslist = null; // chargé à la demande (un seul appel API, pas un par ligne)

/**
 * Affiche le sélecteur "associer à une company" + bouton créer, commun
 * aux tiers non rattachés et à la ré-association d'un tiers déjà lié.
 */
function gf_print_link_selector($obj, $moodleapi, &$companieslist, $langs)
{
    if ($companieslist === null) {
        $companiesresult = $moodleapi->getIomadCompanies();
        $companieslist = ($companiesresult !== false) ? $companiesresult : [];
    }

    if (!empty($companieslist)) {
        print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '" style="display:inline-block;">';
        print '<input type="hidden" name="token" value="' . newToken() . '">';
        print '<input type="hidden" name="action" value="link">';
        print '<input type="hidden" name="fk_soc" value="' . (int) $obj->rowid . '">';
        print '<select name="companyid" class="minwidth200imp">';
        print '<option value="">-- ' . $langs->trans('SelectCompany') . ' --</option>';
        foreach ($companieslist as $c) {
            print '<option value="' . $c['companyid'] . '">' . dol_escape_htmltag($c['name']) . ' (' . dol_escape_htmltag($c['shortname']) . ')</option>';
        }
        print '</select> ';
        print '<input type="submit" class="button smallpaddingimp" value="' . $langs->trans('Link') . '">';
        print '</form> ';
    }

    print '<a class="button smallpaddingimp" href="#" onclick="document.getElementById(\'createform_' . $obj->rowid . '\').style.display=\'block\'; return false;">' . $langs->trans('CreateNewCompany') . '</a>';

    print '<div id="createform_' . $obj->rowid . '" style="display:none; margin-top:5px; padding:8px; background:#f8f8f8; border-radius:4px;">';
    print '<p class="opacitymedium" style="font-size:0.85em;">' . $langs->trans('CreateCompanyWarning') . '</p>';
    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="createcompany">';
    print '<input type="hidden" name="fk_soc" value="' . (int) $obj->rowid . '">';
    print '<input type="text" name="company_name" placeholder="' . $langs->trans('CompanyName') . '" required> ';
    print '<input type="text" name="company_shortname" placeholder="' . $langs->trans('CompanyShortname') . '" required> ';
    print '<input type="text" name="company_city" placeholder="' . $langs->trans('City') . '"> ';
    print '<input type="submit" class="button smallpaddingimp" value="' . $langs->trans('Create') . '">';
    print '</form>';
    print '</div>';
}

print '<div class="div-table-responsive">';
print '<table class="liste centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('ThirdParty') . '</td>';
print '<td>' . $langs->trans('IomadCompany') . '</td>';
print '<td class="right"></td>';
print '</tr>';

if ($resql) {
    $nb = 0;
    while ($obj = $db->fetch_object($resql)) {
        $nb++;
        print '<tr class="oddeven">';
        print '<td>' . dol_escape_htmltag($obj->nom) . '</td>';

        if ($obj->linkid) {
            print '<td>' . dol_escape_htmltag($obj->company_shortname) . ' <span class="opacitymedium">(id ' . (int) $obj->fk_iomad_companyid . ')</span></td>';
            print '<td class="right">';
            print '<a class="button smallpaddingimp" href="#" onclick="document.getElementById(\'modform_' . $obj->rowid . '\').style.display=\'block\'; this.style.display=\'none\'; return false;">' . $langs->trans('Modify') . '</a> ';
            print '<a class="button smallpaddingimp button-cancel" href="' . $_SERVER['PHP_SELF'] . '?action=unlink&fk_soc=' . (int) $obj->rowid . '&token=' . newToken() . ($search ? '&search=' . urlencode($search) : '') . '" onclick="return confirm(\'' . dol_escape_js($langs->trans('ConfirmUnlink')) . '\');">' . $langs->trans('Unlink') . '</a>';
            print '<div id="modform_' . $obj->rowid . '" style="display:none; margin-top:5px;">';
            gf_print_link_selector($obj, $moodleapi, $companieslist, $langs);
            print '</div>';
            print '</td>';
        } else {
            print '<td><span class="opacitymedium">' . $langs->trans('NotLinked') . '</span></td>';
            print '<td class="right">';
            gf_print_link_selector($obj, $moodleapi, $companieslist, $langs);
            print '</td>';
        }

        print '</tr>';
    }
    if ($nb == 0) {
        print '<tr><td colspan="3" class="opacitymedium">' . $langs->trans('NoRecordFound') . '</td></tr>';
    }
} else {
    print '<tr><td colspan="3" class="opacitymedium">' . $langs->trans('NoRecordFound') . '</td></tr>';
}

print '</table>';
print '</div>';

llxFooter();
$db->close();
