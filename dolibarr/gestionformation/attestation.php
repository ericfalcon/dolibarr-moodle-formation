<?php
/**
 * Génère une attestation (entrée ou fin de formation) au format PDF
 * pour une inscription donnée, et la propose au téléchargement direct.
 *
 * Approche volontairement simple : un PDF généré à la volée avec la
 * bibliothèque PDF standard de Dolibarr (helper pdf_getInstance(),
 * même mécanisme que les factures/devis), plutôt qu'un système de
 * modèles ODT personnalisables — plus rapide à livrer, sans dépendre
 * d'un fichier modèle à fournir. Peut évoluer vers un vrai modèle ODT
 * plus tard si le besoin de personnalisation graphique se confirme.
 *
 * L'attestation de fin utilise les données réelles d'émargement quand
 * elles existent (nombre de séances émargées / total), cohérent avec
 * le principe du module : préférer les faits constatés aux données
 * déclaratives.
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/formationsession.class.php');
dol_include_once('/gestionformation/class/formationinscription.class.php');
dol_include_once('/gestionformation/class/formationseance.class.php');
dol_include_once('/gestionformation/class/formationemargement.class.php');
require_once DOL_DOCUMENT_ROOT . '/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/company.lib.php';

global $db, $langs, $user, $conf, $mysoc;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$type = GETPOST('type', 'aZ09'); // 'entree' ou 'fin'
$iid = GETPOST('iid', 'int');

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

// Données réelles d'émargement pour l'attestation de fin (présentiel) :
// nombre de séances où la personne a effectivement émargé, sur le
// nombre total de séances de la session.
$nbseancestotal = 0;
$nbseancesemargees = 0;
if ($type == 'fin') {
    $seanceobj = new FormationSeance($db);
    $seances = $seanceobj->fetchAllForSession($session->id);
    $nbseancestotal = count($seances);

    if ($nbseancestotal > 0) {
        $emargementobj = new FormationEmargement($db);
        foreach ($seances as $s) {
            $emargements = $emargementobj->fetchAllForSeance($s->id);
            if (isset($emargements[$inscription->id])) {
                $nbseancesemargees++;
            }
        }
    }
}

$pdf = pdf_getInstance();
$pdf->SetAutoPageBreak(1, 20);
$pdf->AddPage();
$pdf->SetFont('', '', 11);

$orgname = !empty($mysoc->name) ? $mysoc->name : $conf->global->MAIN_INFO_SOCIETE_NOM;
$today = dol_print_date(dol_now(), 'day');

$pdf->SetFont('', 'B', 16);
$pdf->Cell(0, 15, $langs->trans($type == 'entree' ? 'AttestationEntreeTitle' : 'AttestationFinTitle'), 0, 1, 'C');
$pdf->Ln(10);

$pdf->SetFont('', '', 11);

$fullname = trim($inscription->firstname . ' ' . $inscription->lastname);
$modalitelabel = $langs->trans('Modalite' . ucfirst($formation->modalite));
$datedebut = $session->date_debut_globale ? dol_print_date($session->date_debut_globale, 'day') : '';
$datefin = $session->date_fin_globale ? dol_print_date($session->date_fin_globale, 'day') : '';

$intro = $langs->trans('AttestationIntro', dol_escape_htmltag($orgname));
$pdf->MultiCell(0, 8, $intro, 0, 'L');
$pdf->Ln(4);

if ($type == 'entree') {
    $corps = $langs->trans('AttestationEntreeCorps',
        $fullname,
        $formation->label,
        $datedebut,
        $modalitelabel
    );
} else {
    $assiduite = '';
    if ($nbseancestotal > 0) {
        $assiduite = ' ' . $langs->trans('AttestationAssiduite', $nbseancesemargees, $nbseancestotal);
    }
    $corps = $langs->trans('AttestationFinCorps',
        $fullname,
        $formation->label,
        $datedebut,
        $datefin,
        $modalitelabel
    ) . $assiduite;
}

$pdf->MultiCell(0, 8, $corps, 0, 'L');
$pdf->Ln(20);

$pdf->Cell(0, 8, $langs->trans('AttestationDoneAt', $today), 0, 1, 'R');
$pdf->Ln(15);
$pdf->Cell(0, 8, $langs->trans('AttestationSignature'), 0, 1, 'R');

$filename = ($type == 'entree' ? 'attestation_entree_' : 'attestation_fin_') . dol_sanitizeFileName($fullname) . '.pdf';
$pdf->Output($filename, 'D');

$db->close();
