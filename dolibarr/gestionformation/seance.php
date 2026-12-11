<?php
/**
 * Séances d'une session (llx_formation_seance).
 * Occurrences physiques : une session présentielle a une ou plusieurs
 * séances ; une session mixte ponctue son parcours e-learning de
 * regroupements présentiels via ces mêmes séances.
 *
 * Deux identifiants distincts dans l'URL :
 *  - id  = ID de la session (liste/création de séances)
 *  - seid = ID de la séance à modifier (édition)
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/formationsession.class.php');
dol_include_once('/gestionformation/class/formationseance.class.php');

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$fk_session = GETPOST('id', 'int');
$editseanceid = GETPOST('seid', 'int');
$action = GETPOST('action', 'aZ09');

$session = new FormationSession($db);
if ($session->fetch($fk_session) <= 0) {
    header('Location: list.php');
    exit;
}

$formation = new Formation($db);
$formation->fetch($session->fk_formation);

// Création d'une séance.
if ($action == 'add' && $user->hasRight('gestionformation', 'creer')) {
    $seance = new FormationSeance($db);
    $seance->fk_session = $fk_session;
    $seance->numero_seance = GETPOST('numero_seance', 'int') ?: 1;
    $seance->date_seance = GETPOST('date_seance', 'alpha') ? dol_stringtotime(GETPOST('date_seance', 'alpha')) : null;
    $seance->heure_debut = GETPOST('heure_debut', 'alpha') ?: null;
    $seance->heure_fin = GETPOST('heure_fin', 'alpha') ?: null;
    $seance->lieu = GETPOST('lieu', 'alpha') ?: null;
    $seance->type_seance = GETPOST('type_seance', 'alpha') ?: 'presentiel';
    $seance->fk_formateur = GETPOST('fk_formateur', 'int') > 0 ? GETPOST('fk_formateur', 'int') : null;

    $result = $seance->create($user);
    if ($result > 0) {
        setEventMessages($langs->trans('SeanceCreated'), null);
        header('Location: seance.php?id=' . $fk_session);
        exit;
    } else {
        setEventMessages($seance->error, $seance->errors, 'errors');
    }
}

// Mise à jour d'une séance existante.
if ($action == 'update' && $user->hasRight('gestionformation', 'creer')) {
    $seance = new FormationSeance($db);
    if ($seance->fetch($editseanceid) > 0) {
        $seance->numero_seance = GETPOST('numero_seance', 'int') ?: 1;
        $seance->date_seance = GETPOST('date_seance', 'alpha') ? dol_stringtotime(GETPOST('date_seance', 'alpha')) : null;
        $seance->heure_debut = GETPOST('heure_debut', 'alpha') ?: null;
        $seance->heure_fin = GETPOST('heure_fin', 'alpha') ?: null;
        $seance->lieu = GETPOST('lieu', 'alpha') ?: null;
        $seance->type_seance = GETPOST('type_seance', 'alpha') ?: 'presentiel';
    $seance->fk_formateur = GETPOST('fk_formateur', 'int') > 0 ? GETPOST('fk_formateur', 'int') : null;

        $result = $seance->update($user);
        if ($result > 0) {
            setEventMessages($langs->trans('SeanceUpdated'), null);
            header('Location: seance.php?id=' . $fk_session);
            exit;
        } else {
            setEventMessages($seance->error, $seance->errors, 'errors');
        }
    } else {
        setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
    }
}

// Suppression d'une séance : bloquée si des émargements existent
// (jamais de perte d'une preuve d'émargement).
if ($action == 'delete' && $user->hasRight('gestionformation', 'creer') && GETPOST('seid', 'int')) {
    $seancetodelete = new FormationSeance($db);
    if ($seancetodelete->fetch(GETPOST('seid', 'int')) > 0) {
        $sqlcheck = 'SELECT COUNT(*) as nb FROM ' . MAIN_DB_PREFIX . 'formation_emargement WHERE fk_seance = ' . (int) $seancetodelete->id;
        $resqlcheck = $db->query($sqlcheck);
        $nbemargements = $resqlcheck ? (int) $db->fetch_object($resqlcheck)->nb : 0;

        if ($nbemargements > 0) {
            setEventMessages($langs->trans('CannotDeleteSeanceHasEmargements', $nbemargements), null, 'errors');
        } else {
            $result = $seancetodelete->delete($user);
            if ($result > 0) {
                setEventMessages($langs->trans('SeanceDeleted'), null);
            } else {
                setEventMessages($seancetodelete->error, $seancetodelete->errors, 'errors');
            }
        }
    }
    header('Location: seance.php?id=' . $fk_session);
    exit;
}

llxHeader('', $langs->trans('Seances'));

gestionformation_breadcrumb([
    ['label' => $langs->trans('Formations'), 'url' => gestionformation_url('list.php')],
    ['label' => $formation->ref, 'url' => gestionformation_url('card.php') . '?id=' . $formation->id],
    ['label' => $session->ref, 'url' => gestionformation_url('session_card.php') . '?id=' . $session->id],
    ['label' => $langs->trans('Seances'), 'url' => null],
]);

print load_fiche_titre($langs->trans('SeancesFor') . ' ' . $session->ref . ' — ' . $formation->label, '', 'generic');

if ($action != 'create' && $action != 'edit') {
    $seanceobj = new FormationSeance($db);
    $seances = $seanceobj->fetchAllForSession($fk_session);

    print '<div class="right"><a class="button" href="' . $_SERVER['PHP_SELF'] . '?id=' . $fk_session . '&action=create">' . $langs->trans('NewSeance') . '</a></div>';

    print '<div class="div-table-responsive">';
    print '<table class="liste centpercent">';
    require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
    $formateurs = [];
    print '<tr class="liste_titre">';
    print '<td>#</td>';
    print '<td>' . $langs->trans('DateSeance') . '</td>';
    print '<td>' . $langs->trans('HeureDebut') . ' - ' . $langs->trans('HeureFin') . '</td>';
    print '<td>' . $langs->trans('Lieu') . '</td>';
    print '<td>' . $langs->trans('Formateur') . '</td>';
    print '<td>' . $langs->trans('TypeSeance') . '</td>';
    print '<td class="right"></td>';
    print '</tr>';

    if (empty($seances)) {
        print '<tr><td colspan="7" class="opacitymedium">' . $langs->trans('NoRecordFound') . '</td></tr>';
    }

    foreach ($seances as $s) {
        print '<tr class="oddeven">';
        print '<td>' . $s->numero_seance . '</td>';
        print '<td>' . dol_print_date($s->date_seance, 'day') . '</td>';
        print '<td>' . dol_escape_htmltag($s->heure_debut) . ' - ' . dol_escape_htmltag($s->heure_fin) . '</td>';
        print '<td>' . dol_escape_htmltag($s->lieu) . '</td>';
        print '<td>';
        if (!empty($s->fk_formateur)) {
            if (!isset($formateurs[$s->fk_formateur])) {
                $formateurs[$s->fk_formateur] = new User($db);
                $formateurs[$s->fk_formateur]->fetch($s->fk_formateur);
            }
            print $formateurs[$s->fk_formateur]->getNomUrl(-1);
        }
        print '</td>';
        print '<td>' . $langs->trans('TypeSeance' . ($s->type_seance == 'presentiel' ? 'Presentiel' : 'DistancielSynchrone')) . '</td>';
        print '<td class="right">';
        print '<a class="button smallpaddingimp" href="' . $_SERVER['PHP_SELF'] . '?id=' . $fk_session . '&action=edit&seid=' . $s->id . '">' . $langs->trans('Modify') . '</a> ';
        print '<a class="button smallpaddingimp" href="emargement.php?id=' . $s->id . '">' . $langs->trans('Emargement') . '</a> ';
        print '<a class="button smallpaddingimp button-cancel" href="' . $_SERVER['PHP_SELF'] . '?id=' . $fk_session . '&action=delete&seid=' . $s->id . '&token=' . newToken() . '" onclick="return confirm(\'' . dol_escape_js($langs->trans('ConfirmDeleteSeance')) . '\');">' . $langs->trans('Delete') . '</a>';
        print '</td>';
        print '</tr>';
    }

    print '</table>';
    print '</div>';
} else {
    $isedit = ($action == 'edit');
    $editobj = null;
    if ($isedit) {
        $editobj = new FormationSeance($db);
        if ($editobj->fetch($editseanceid) <= 0) {
            header('Location: seance.php?id=' . $fk_session);
            exit;
        }
    }

    // Numéro de séance suivant proposé par défaut à la création, calculé
    // à partir des séances existantes (évite les doublons de numérotation
    // constatés le 26/08 : le champ restait figé à "1" quoi qu'il arrive).
    $nextnumero = 1;
    if (!$isedit) {
        $seanceobjtmp = new FormationSeance($db);
        $existingseances = $seanceobjtmp->fetchAllForSession($fk_session);
        foreach ($existingseances as $es) {
            if ($es->numero_seance >= $nextnumero) {
                $nextnumero = $es->numero_seance + 1;
            }
        }
    }

    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $fk_session . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="' . ($isedit ? 'update' : 'add') . '">';
    if ($isedit) {
        print '<input type="hidden" name="seid" value="' . $editobj->id . '">';
    }

    print '<table class="border centpercent">';
    print '<tr><td class="titlefield">#</td><td><input type="number" name="numero_seance" value="' . ($isedit ? (int) $editobj->numero_seance : $nextnumero) . '" min="1"></td></tr>';
    print '<tr><td class="fieldrequired">' . $langs->trans('DateSeance') . '</td><td><input type="date" name="date_seance" value="' . ($isedit && $editobj->date_seance ? date('Y-m-d', $editobj->date_seance) : '') . '" required></td></tr>';
    print '<tr><td>' . $langs->trans('HeureDebut') . '</td><td><input type="time" name="heure_debut" value="' . ($isedit ? dol_escape_htmltag($editobj->heure_debut) : '') . '"></td></tr>';
    print '<tr><td>' . $langs->trans('HeureFin') . '</td><td><input type="time" name="heure_fin" value="' . ($isedit ? dol_escape_htmltag($editobj->heure_fin) : '') . '"></td></tr>';
    print '<tr><td>' . $langs->trans('Lieu') . '</td><td><input type="text" name="lieu" class="minwidth300" value="' . ($isedit ? dol_escape_htmltag($editobj->lieu) : '') . '"></td></tr>';
    // Formateur (utilisateur Dolibarr) : signature de la feuille
    // d'émargement et cadre E du BPF.
    require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
    $formuser = new Form($db);
    print '<tr><td>' . $langs->trans('Formateur') . '</td><td>'
        . $formuser->select_dolusers($isedit ? $editobj->fk_formateur : $user->id, 'fk_formateur', 1, null, 0, '', '', '0', 0, 0, '', 0, '', 'minwidth200') . '</td></tr>';
    print '<tr><td>' . $langs->trans('TypeSeance') . '</td><td>';
    print '<select name="type_seance">';
    print '<option value="presentiel"' . ($isedit && $editobj->type_seance == 'presentiel' ? ' selected' : '') . '>' . $langs->trans('TypeSeancePresentiel') . '</option>';
    print '<option value="distanciel_synchrone"' . ($isedit && $editobj->type_seance == 'distanciel_synchrone' ? ' selected' : '') . '>' . $langs->trans('TypeSeanceDistancielSynchrone') . '</option>';
    print '</select></td></tr>';
    print '</table>';

    print '<div class="center"><br><input type="submit" class="button button-save" value="' . $langs->trans($isedit ? 'Save' : 'Create') . '"></div>';
    print '</form>';
}

llxFooter();
$db->close();
