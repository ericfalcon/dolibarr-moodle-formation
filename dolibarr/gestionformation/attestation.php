<?php
/**
 * Génère une attestation (entrée ou fin de formation) au format PDF.
 *
 * Pour l'attestation de fin, une étape de confirmation demande le
 * résultat de l'évaluation des acquis AVANT toute génération — jamais
 * déduit automatiquement (cf. AttestationBuilder pour le raisonnement
 * complet). L'attestation d'entrée se génère directement, sans cette
 * étape (rien à évaluer à ce stade).
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/formationsession.class.php');
dol_include_once('/gestionformation/class/formationinscription.class.php');
dol_include_once('/gestionformation/class/attestationbuilder.class.php');

global $db, $langs, $user, $conf, $mysoc;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$type = GETPOST('type', 'aZ09'); // 'entree' ou 'fin'
$iid = GETPOST('iid', 'int');
$resultat = GETPOST('resultat', 'aZ09');

if (!in_array($type, ['entree', 'fin'], true) || empty($iid)) {
    accessforbidden();
}

$inscription = new FormationInscription($db);
if ($inscription->fetch($iid) <= 0) {
    accessforbidden();
}

$session = new FormationSession($db);
$session->fetch($inscription->fk_session);

$formation = new Formation($db);
$formation->fetch($session->fk_formation);

// Attestation de fin sans résultat d'évaluation fourni : étape de
// confirmation obligatoire, jamais de valeur par défaut inventée. Si
// Moodle a une évaluation de compétences complète pour ce cours et cet
// utilisateur, elle est proposée en suggestion pré-sélectionnée — mais
// la confirmation humaine reste toujours requise, jamais sautée.
if ($type == 'fin' && empty($resultat)) {
    $suggestion = null;
    if ($formation->hasElearningComponent() && !empty($formation->fk_moodle_course) && !empty($inscription->email)) {
        dol_include_once('/gestionformation/class/moodleapi.class.php');
        $moodleapi = new MoodleApi($db);
        $competencyresult = $moodleapi->getCourseCompetencyResult($formation->fk_moodle_course, $inscription->email);
        if ($competencyresult !== false && !empty($competencyresult['found'])) {
            $suggestion = $competencyresult['resultat'];
        }
    }

    llxHeader('', $langs->trans('AttestationFin'));
    print load_fiche_titre($langs->trans('AttestationResultatQuestion'), '', 'generic');
    print '<p class="opacitymedium">' . $langs->trans('AttestationResultatHelp') . '</p>';

    if ($suggestion) {
        print '<p><strong>' . $langs->trans('AttestationSuggestionMoodle', $langs->trans('AttestationResultat' . ucfirst($suggestion))) . '</strong></p>';
    }

    print '<div class="center">';
    foreach (['atteints', 'partiels', 'non_atteints'] as $choice) {
        $highlight = ($choice === $suggestion) ? ' button-save' : '';
        print '<a class="button' . $highlight . '" style="margin: 5px;" href="attestation.php?type=fin&iid=' . $iid . '&resultat=' . $choice . '">';
        print $langs->trans('AttestationResultat' . ucfirst($choice));
        if ($choice === $suggestion) {
            print ' (' . $langs->trans('Suggested') . ')';
        }
        print '</a>';
    }
    print '</div>';

    llxFooter();
    $db->close();
    exit;
}

$pdf = AttestationBuilder::build($db, $langs, $mysoc, $conf, $inscription, $session, $formation, $type, $resultat);

$fullname = trim($inscription->firstname . ' ' . $inscription->lastname);
$filename = ($type == 'entree' ? 'attestation_entree_' : 'attestation_fin_') . dol_sanitizeFileName($fullname) . '.pdf';
$pdf->Output($filename, 'D');

$db->close();
