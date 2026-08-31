<?php
/**
 * Liste des rattachements Company IOMAD signalés "à suspendre" (tiers
 * fermé détecté par le cron sync_check.php), avec validation humaine
 * explicite : Suspendre (réversible, appelle réellement l'API Moodle)
 * ou Ignorer (remet le lien à "actif" sans rien faire côté Moodle).
 * Jamais de suppression réelle de company depuis cet écran.
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/formationcompanylink.class.php');
dol_include_once('/gestionformation/class/formationsynclog.class.php');
dol_include_once('/gestionformation/class/moodleapi.class.php');

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'admin_sync')) {
    accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$linkid = GETPOST('linkid', 'int');

if ($action == 'suspend' && $linkid) {
    $link = new FormationCompanyLink($db);
    if ($link->fetch($linkid) > 0) {
        $moodleapi = new MoodleApi($db);
        $result = $moodleapi->updateCompanyStatus($link->fk_iomad_companyid, true);

        $log = new FormationSyncLog($db);
        $log->type_action = 'suspend_company';
        $log->fk_objet_cible = $link->fk_iomad_companyid;

        if ($result !== false && !empty($result['success'])) {
            $link->statut = 'suspendu';
            $link->update($user);
            $log->resultat = 'Company ' . $link->fk_iomad_companyid . ' suspendue par ' . $user->getFullName($langs) . '.';
            setEventMessages($langs->trans('CompanySuspended'), null);
        } else {
            $log->resultat = 'Échec suspension company ' . $link->fk_iomad_companyid . ' : ' . ($result['message'] ?? $moodleapi->error);
            setEventMessages($log->resultat, null, 'errors');
        }
        $log->create($user);
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'reactivate' && $linkid) {
    $link = new FormationCompanyLink($db);
    if ($link->fetch($linkid) > 0) {
        $moodleapi = new MoodleApi($db);
        $result = $moodleapi->updateCompanyStatus($link->fk_iomad_companyid, false);

        if ($result !== false && !empty($result['success'])) {
            $link->statut = 'actif';
            $link->update($user);
            setEventMessages($langs->trans('CompanyReactivated'), null);
        } else {
            setEventMessages($result['message'] ?? $moodleapi->error, null, 'errors');
        }
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'ignore' && $linkid) {
    $link = new FormationCompanyLink($db);
    if ($link->fetch($linkid) > 0) {
        $link->statut = 'actif';
        $link->update($user);
        setEventMessages($langs->trans('DetectionIgnored'), null);
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

llxHeader('', $langs->trans('SyncPending'));

gestionformation_breadcrumb([
    ['label' => $langs->trans('Formations'), 'url' => gestionformation_url('list.php')],
    ['label' => $langs->trans('SyncPending'), 'url' => null],
]);

print load_fiche_titre($langs->trans('SyncPending'), '', 'generic');
print '<p class="opacitymedium">' . $langs->trans('SyncPendingHelp') . '</p>';

$sql = 'SELECT cl.rowid, cl.fk_soc, cl.fk_iomad_companyid, cl.company_shortname, cl.statut, s.nom';
$sql .= ' FROM ' . MAIN_DB_PREFIX . 'formation_company_link cl';
$sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'societe s ON s.rowid = cl.fk_soc';
$sql .= " WHERE cl.statut IN ('a_suspendre', 'suspendu')";
$sql .= ' AND cl.entity IN (' . getEntity('formation_company_link') . ')';
$sql .= ' ORDER BY s.nom ASC';

$resql = $db->query($sql);

print '<div class="div-table-responsive">';
print '<table class="liste centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('ThirdParty') . '</td>';
print '<td>Company IOMAD</td>';
print '<td>' . $langs->trans('Status') . '</td>';
print '<td class="right"></td>';
print '</tr>';

$nb = 0;
if ($resql) {
    while ($obj = $db->fetch_object($resql)) {
        $nb++;
        print '<tr class="oddeven">';
        print '<td>' . dol_escape_htmltag($obj->nom) . '</td>';
        print '<td>' . dol_escape_htmltag($obj->company_shortname) . ' <span class="opacitymedium">(id ' . (int) $obj->fk_iomad_companyid . ')</span></td>';
        print '<td>' . dol_escape_htmltag($obj->statut) . '</td>';
        print '<td class="right">';
        if ($obj->statut == 'a_suspendre') {
            print '<a class="button smallpaddingimp" href="' . $_SERVER['PHP_SELF'] . '?action=suspend&linkid=' . $obj->rowid . '&token=' . newToken() . '" onclick="return confirm(\'' . dol_escape_js($langs->trans('ConfirmSuspend')) . '\');">' . $langs->trans('Suspend') . '</a> ';
            print '<a class="button smallpaddingimp button-cancel" href="' . $_SERVER['PHP_SELF'] . '?action=ignore&linkid=' . $obj->rowid . '&token=' . newToken() . '">' . $langs->trans('Ignore') . '</a>';
        } elseif ($obj->statut == 'suspendu') {
            print '<a class="button smallpaddingimp" href="' . $_SERVER['PHP_SELF'] . '?action=reactivate&linkid=' . $obj->rowid . '&token=' . newToken() . '">' . $langs->trans('Reactivate') . '</a>';
        }
        print '</td>';
        print '</tr>';
    }
}
if ($nb == 0) {
    print '<tr><td colspan="4" class="opacitymedium">' . $langs->trans('NoPendingSync') . '</td></tr>';
}

print '</table>';
print '</div>';

llxFooter();
$db->close();
