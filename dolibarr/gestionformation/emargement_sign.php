<?php
/**
 * Signature manuscrite dans Dolibarr, sur l'appareil du formateur
 * (smartphone, tablette ou ordinateur) :
 *  - role=participant : le formateur tend son appareil au participant,
 *    qui signe ; l'émargement est créé (ou complété s'il avait été
 *    coché sans signature) ;
 *  - role=formateur : le formateur signe la feuille d'émargement de la
 *    séance.
 *
 * Horodatage serveur, adresse IP, navigateur et empreinte SHA-256 de
 * l'image sont conservés. Une signature enregistrée n'est jamais
 * remplacée depuis cet écran.
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/formationsession.class.php');
dol_include_once('/gestionformation/class/formationseance.class.php');
dol_include_once('/gestionformation/class/formationinscription.class.php');
dol_include_once('/gestionformation/class/formationemargement.class.php');
dol_include_once('/gestionformation/class/formationsignature.class.php');

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'creer')) {
    accessforbidden();
}

$seanceid = GETPOST('seance', 'int');
$role = GETPOST('role', 'aZ09') === 'formateur' ? 'formateur' : 'participant';
$iid = GETPOST('iid', 'int');
$action = GETPOST('action', 'aZ09');
$backurl = gestionformation_url('emargement.php') . '?id=' . (int) $seanceid;

$seance = new FormationSeance($db);
if ($seance->fetch($seanceid) <= 0 || $seance->type_seance == 'distanciel_synchrone') {
    header('Location: list.php');
    exit;
}
$session = new FormationSession($db);
$session->fetch($seance->fk_session);
$formation = new Formation($db);
$formation->fetch($session->fk_formation);

$inscription = null;
$existing = null;
if ($role == 'participant') {
    $inscription = new FormationInscription($db);
    if ($inscription->fetch($iid) <= 0 || (int) $inscription->fk_session !== (int) $session->id) {
        header('Location: ' . $backurl);
        exit;
    }
    $emargementobj = new FormationEmargement($db);
    $existing = $emargementobj->fetchAllForSeance($seance->id)[$inscription->id] ?? null;
    if ($existing && isset($emargementobj->fetchSignaturesForSeance($seance->id)[$inscription->id])) {
        setEventMessages($langs->trans('AlreadySigned'), null, 'warnings');
        header('Location: ' . $backurl);
        exit;
    }
} elseif ($seance->fetchFormateurSignature() !== null) {
    setEventMessages($langs->trans('AlreadySigned'), null, 'warnings');
    header('Location: ' . $backurl);
    exit;
}

$signatureerror = null;
if ($action == 'save') {
    $signature = new FormationSignature();
    if (!$signature->validate(GETPOST('signature', 'none'))) {
        $signatureerror = $signature->error;
    } else {
        $useragent = $_SERVER['HTTP_USER_AGENT'] ?? null;
        $db->begin();
        $ok = true;

        if ($role == 'formateur') {
            $ok = $seance->setFormateurSignature($user, $signature);
            $errormsg = $seance->error;
        } else {
            if (!$existing) {
                $existing = new FormationEmargement($db);
                $existing->fk_seance = $seance->id;
                $existing->fk_inscription = $inscription->id;
                $existing->methode = 'manuel_formateur';
                $existing->ip_signature = $_SERVER['REMOTE_ADDR'] ?? null;
                $ok = $existing->create($user) > 0;
            }
            $ok = $ok && $existing->setSignature($signature, $useragent);
            $errormsg = $existing->error;
            if ($ok && $inscription->statut == 'inscrit') {
                $inscription->statut = 'present';
                $ok = $inscription->update($user) > 0;
            }
        }

        if ($ok) {
            $db->commit();
            setEventMessages($langs->trans($role == 'formateur' ? 'FormateurSignatureSaved' : 'ParticipantSignatureSaved'), null);
            header('Location: ' . $backurl);
            exit;
        }
        $db->rollback();
        dol_syslog('gestionformation emargement_sign: ' . $errormsg, LOG_ERR);
        $signatureerror = 'SignatureSaveError';
    }
}

llxHeader('', $langs->trans('Signature'));

gestionformation_breadcrumb([
    ['label' => $langs->trans('Formations'), 'url' => gestionformation_url('list.php')],
    ['label' => $formation->ref, 'url' => gestionformation_url('card.php') . '?id=' . $formation->id],
    ['label' => $session->ref, 'url' => gestionformation_url('session_card.php') . '?id=' . $session->id],
    ['label' => dol_print_date($seance->date_seance, 'day'), 'url' => $backurl],
    ['label' => $langs->trans('Signature'), 'url' => null],
]);

$who = $role == 'formateur'
    ? $langs->trans('SignatureFormateurTitle')
    : $langs->trans('SignatureParticipantTitle', dol_escape_htmltag(trim($inscription->firstname . ' ' . $inscription->lastname)));

print load_fiche_titre($who, '', 'generic');

print '<p>' . dol_escape_htmltag($formation->label) . ' — ' . dol_print_date($seance->date_seance, 'day');
if ($seance->heure_debut || $seance->heure_fin) {
    print ' (' . dol_escape_htmltag(trim($seance->heure_debut . ' - ' . $seance->heure_fin, ' -')) . ')';
}
print '</p>';

if ($signatureerror) {
    print '<div class="error">' . $langs->trans($signatureerror) . '</div>';
}

print '<style>
.gf-pad { max-width: 640px; }
.gf-pad canvas { display: block; width: 100%; height: 220px; background: #fff; border: 2px dashed #8a8fb0; border-radius: 6px; touch-action: none; }
.gf-pad.gf-signed canvas { border-style: solid; }
.gf-pad.gf-signature-missing canvas { border-color: #b02a2a; }
.gf-pad .gf-missing { display: none; color: #b02a2a; }
.gf-pad.gf-signature-missing .gf-missing { display: block; }
</style>';

print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="save">';
print '<input type="hidden" name="seance" value="' . (int) $seance->id . '">';
print '<input type="hidden" name="role" value="' . $role . '">';
print '<input type="hidden" name="iid" value="' . (int) $iid . '">';

print '<div class="gf-pad" data-gf-signature>';
print '<canvas aria-label="' . dol_escape_htmltag($langs->transnoentitiesnoconv('SignHere')) . '"></canvas>';
print '<input type="hidden" name="signature" value="">';
print '<p class="opacitymedium">' . $langs->trans($role == 'formateur' ? 'SignHereFormateurHelp' : 'SignHereHelp') . '</p>';
print '<p class="gf-missing">' . $langs->trans('SignatureRequired') . '</p>';
print '<button type="button" class="button button-cancel" data-gf-clear>' . $langs->trans('SignatureClear') . '</button> ';
print '<input type="submit" class="button button-save" value="' . $langs->trans('SignatureValidate') . '"> ';
print '<a class="button button-cancel" href="' . $backurl . '">' . $langs->trans('Cancel') . '</a>';
print '</div>';
print '</form>';

print '<script src="' . gestionformation_url('js/signaturepad.js') . '?v=1"></script>';

llxFooter();
$db->close();
