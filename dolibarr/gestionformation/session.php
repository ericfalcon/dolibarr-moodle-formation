<?php
/**
 * Sessions d'une formation (llx_formation_session).
 * Le champ fk_moodle_group n'apparaît en saisie que si la formation
 * rattachée a une composante distancielle ou mixte — une session
 * 100% présentielle n'a jamais besoin de nom de groupe Moodle.
 *
 * Deux identifiants distincts dans l'URL :
 *  - id  = ID de la formation (liste/création de sessions)
 *  - sid = ID de la session à modifier (édition)
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/formationsession.class.php');
dol_include_once('/gestionformation/class/bpfcalculator.class.php');
require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$fk_formation = GETPOST('id', 'int');
$editsessionid = GETPOST('sid', 'int');
$action = GETPOST('action', 'aZ09');

$formation = new Formation($db);
if ($formation->fetch($fk_formation) <= 0) {
    header('Location: list.php');
    exit;
}

/**
 * Sous-traitance (BPF) depuis le formulaire de session. Le tiers et le
 * montant ne sont gardés que pour le type d'activité qui les utilise.
 *
 * @param FormationSession $session Session à compléter
 * @return void
 */
function gestionformation_read_session_bpf(FormationSession $session)
{
    $activite = GETPOST('bpf_activite', 'aZ09');
    $session->bpf_activite = in_array($activite, BpfCalculator::ACTIVITES, true) ? $activite : BpfCalculator::ACTIVITE_PROPRE;
    $session->fk_soc_donneur_ordre = $session->bpf_activite === BpfCalculator::ACTIVITE_RECUE ? (GETPOST('fk_soc_donneur_ordre', 'int') > 0 ? GETPOST('fk_soc_donneur_ordre', 'int') : null) : null;
    $isdonnee = $session->bpf_activite === BpfCalculator::ACTIVITE_DONNEE;
    $session->fk_soc_soustraitant = $isdonnee && GETPOST('fk_soc_soustraitant', 'int') > 0 ? GETPOST('fk_soc_soustraitant', 'int') : null;
    $montant = price2num(GETPOST('montant_soustraitance_ht', 'alphanohtml'));
    $session->montant_soustraitance_ht = $isdonnee && $montant !== '' ? (float) $montant : null;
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
    gestionformation_read_session_bpf($session);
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

// Mise à jour d'une session existante.
if ($action == 'update' && $user->hasRight('gestionformation', 'creer')) {
    $session = new FormationSession($db);
    if ($session->fetch($editsessionid) > 0) {
        $session->ref = GETPOST('ref', 'alpha');
        $session->date_debut_globale = GETPOST('date_debut_globale', 'alpha') ? dol_stringtotime(GETPOST('date_debut_globale', 'alpha')) : null;
        $session->date_fin_globale = GETPOST('date_fin_globale', 'alpha') ? dol_stringtotime(GETPOST('date_fin_globale', 'alpha')) : null;
        $session->moodle_group_name = $formation->hasElearningComponent() ? GETPOST('moodle_group_name', 'alpha') : null;
        $session->effectif_max = GETPOST('effectif_max', 'int') ?: null;
        gestionformation_read_session_bpf($session);

        $result = $session->update($user);
        if ($result > 0) {
            setEventMessages($langs->trans('SessionUpdated'), null);
            header('Location: session.php?id=' . $fk_formation);
            exit;
        } else {
            setEventMessages($session->error, $session->errors, 'errors');
        }
    } else {
        setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
    }
}

// Suppression d'une session : bloquée si des inscriptions ou des
// séances existent (jamais de cascade automatique).
if ($action == 'delete' && $user->hasRight('gestionformation', 'creer') && GETPOST('sid', 'int')) {
    $sessiontodelete = new FormationSession($db);
    if ($sessiontodelete->fetch(GETPOST('sid', 'int')) > 0) {
        $sqlcheck1 = 'SELECT COUNT(*) as nb FROM ' . MAIN_DB_PREFIX . 'formation_inscription WHERE fk_session = ' . (int) $sessiontodelete->id;
        $resqlcheck1 = $db->query($sqlcheck1);
        $nbinsc = $resqlcheck1 ? (int) $db->fetch_object($resqlcheck1)->nb : 0;

        $sqlcheck2 = 'SELECT COUNT(*) as nb FROM ' . MAIN_DB_PREFIX . 'formation_seance WHERE fk_session = ' . (int) $sessiontodelete->id;
        $resqlcheck2 = $db->query($sqlcheck2);
        $nbseances = $resqlcheck2 ? (int) $db->fetch_object($resqlcheck2)->nb : 0;

        if ($nbinsc > 0 || $nbseances > 0) {
            setEventMessages($langs->trans('CannotDeleteSessionHasChildren', $nbinsc, $nbseances), null, 'errors');
        } else {
            $result = $sessiontodelete->delete($user);
            if ($result > 0) {
                setEventMessages($langs->trans('SessionDeleted'), null);
            } else {
                setEventMessages($sessiontodelete->error, $sessiontodelete->errors, 'errors');
            }
        }
    }
    header('Location: session.php?id=' . $fk_formation);
    exit;
}

llxHeader('', $langs->trans('Sessions'));

gestionformation_breadcrumb([
    ['label' => $langs->trans('Formations'), 'url' => gestionformation_url('list.php')],
    ['label' => $formation->ref, 'url' => gestionformation_url('card.php') . '?id=' . $formation->id],
    ['label' => $langs->trans('Sessions'), 'url' => null],
]);

print load_fiche_titre($langs->trans('SessionsFor') . ' ' . $formation->ref . ' — ' . $formation->label, '', 'generic');

if ($action != 'create' && $action != 'edit') {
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
    print '<td>' . $langs->trans('BpfActivite') . '</td>';
    print '<td class="right"></td>';
    print '</tr>';

    if (empty($sessions)) {
        print '<tr><td colspan="7" class="opacitymedium">' . $langs->trans('NoRecordFound') . '</td></tr>';
    }

    foreach ($sessions as $s) {
        print '<tr class="oddeven">';
        print '<td>' . dol_escape_htmltag($s->ref) . '</td>';
        print '<td>' . ($s->date_debut_globale ? dol_print_date($s->date_debut_globale, 'day') : '') . '</td>';
        print '<td>' . ($s->date_fin_globale ? dol_print_date($s->date_fin_globale, 'day') : '') . '</td>';
        print '<td>' . dol_escape_htmltag($s->moodle_group_name) . '</td>';
        print '<td class="right">' . ($s->effectif_max ?: '') . '</td>';
        print '<td>' . $langs->trans('BpfActivite_' . ($s->bpf_activite ?: 'propre')) . '</td>';
        print '<td class="right">';
        print '<a class="button smallpaddingimp" href="session_card.php?id=' . $s->id . '">' . $langs->trans('ViewButton') . '</a> ';
        print '<a class="button smallpaddingimp" href="' . $_SERVER['PHP_SELF'] . '?id=' . $fk_formation . '&action=edit&sid=' . $s->id . '">' . $langs->trans('Modify') . '</a> ';
        print '<a class="button smallpaddingimp button-cancel" href="' . $_SERVER['PHP_SELF'] . '?id=' . $fk_formation . '&action=delete&sid=' . $s->id . '&token=' . newToken() . '" onclick="return confirm(\'' . dol_escape_js($langs->trans('ConfirmDeleteSession')) . '\');">' . $langs->trans('Delete') . '</a>';
        print '</td>';
        print '</tr>';
    }

    print '</table>';
    print '</div>';
} else {
    // Formulaire de création ou d'édition.
    $isedit = ($action == 'edit');
    $editobj = null;
    if ($isedit) {
        $editobj = new FormationSession($db);
        if ($editobj->fetch($editsessionid) <= 0) {
            header('Location: session.php?id=' . $fk_formation);
            exit;
        }
    }

    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $fk_formation . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="' . ($isedit ? 'update' : 'add') . '">';
    if ($isedit) {
        print '<input type="hidden" name="sid" value="' . $editobj->id . '">';
    }

    print '<table class="border centpercent">';
    print '<tr><td class="fieldrequired titlefield">' . $langs->trans('Ref') . '</td><td><input type="text" name="ref" value="' . ($isedit ? dol_escape_htmltag($editobj->ref) : '') . '" required></td></tr>';
    print '<tr><td>' . $langs->trans('DateStart') . '</td><td><input type="date" name="date_debut_globale" value="' . ($isedit && $editobj->date_debut_globale ? date('Y-m-d', $editobj->date_debut_globale) : '') . '"></td></tr>';
    print '<tr><td>' . $langs->trans('DateEnd') . '</td><td><input type="date" name="date_fin_globale" value="' . ($isedit && $editobj->date_fin_globale ? date('Y-m-d', $editobj->date_fin_globale) : '') . '"></td></tr>';

    if ($formation->hasElearningComponent()) {
        print '<tr><td>' . $langs->trans('GroupName') . ' <span class="opacitymedium">(' . $langs->trans('MoodleGroupHelp') . ')</span></td>';
        print '<td><input type="text" name="moodle_group_name" value="' . ($isedit ? dol_escape_htmltag($editobj->moodle_group_name) : '') . '" placeholder="Session_' . dol_print_date(dol_now(), '%Y-%m') . '"></td></tr>';
    }

    print '<tr><td>' . $langs->trans('MaxAttendees') . '</td><td><input type="number" name="effectif_max" value="' . ($isedit ? (int) $editobj->effectif_max : '') . '"></td></tr>';

    // Sous-traitance (BPF).
    $form = new Form($db);
    $curactivite = $isedit && $editobj->bpf_activite ? $editobj->bpf_activite : BpfCalculator::ACTIVITE_PROPRE;
    print '<tr><td>' . $langs->trans('BpfActivite') . '</td><td><select name="bpf_activite" id="bpf_activite">';
    foreach (BpfCalculator::ACTIVITES as $code) {
        print '<option value="' . $code . '"' . ($curactivite === $code ? ' selected' : '') . '>' . $langs->trans('BpfActivite_' . $code) . '</option>';
    }
    print '</select><br><span class="opacitymedium small">' . $langs->trans('BpfActiviteHelp') . '</span></td></tr>';
    print '<tr class="gf-bpf-recue"><td>' . $langs->trans('BpfDonneurOrdre') . '</td><td>'
        . $form->select_company($isedit ? $editobj->fk_soc_donneur_ordre : '', 'fk_soc_donneur_ordre', '', 1) . '</td></tr>';
    print '<tr class="gf-bpf-donnee"><td>' . $langs->trans('BpfSousTraitant') . '</td><td>'
        . $form->select_company($isedit ? $editobj->fk_soc_soustraitant : '', 'fk_soc_soustraitant', '', 1) . '</td></tr>';
    print '<tr class="gf-bpf-donnee"><td>' . $langs->trans('BpfMontantSousTraitance') . '</td><td><input type="text" name="montant_soustraitance_ht" class="width100" value="'
        . ($isedit && $editobj->montant_soustraitance_ht !== null && $editobj->montant_soustraitance_ht !== '' ? price2num($editobj->montant_soustraitance_ht) : '') . '"> ' . $langs->trans('HT') . '</td></tr>';
    print '</table>';
    print '<script>
    (function () {
        var sel = document.getElementById("bpf_activite");
        function sync() {
            document.querySelectorAll(".gf-bpf-recue").forEach(function (r) { r.style.display = sel.value === "soustraitance_recue" ? "" : "none"; });
            document.querySelectorAll(".gf-bpf-donnee").forEach(function (r) { r.style.display = sel.value === "soustraitance_donnee" ? "" : "none"; });
        }
        sel.addEventListener("change", sync);
        sync();
    })();
    </script>';

    print '<div class="center"><br><input type="submit" class="button button-save" value="' . $langs->trans($isedit ? 'Save' : 'Create') . '"></div>';
    print '</form>';
}

llxFooter();
$db->close();
