<?php
/**
 * Construit le PDF d'attestation (entrée ou fin de formation), sans
 * l'envoyer nulle part — à la charge de l'appelant de le télécharger
 * (attestation.php, génération manuelle) ou de l'attacher à un email
 * (FormationCronJobs::sendAttestations(), génération automatique).
 * Factorisé ici pour ne jamais dupliquer la mise en forme entre les
 * deux usages.
 */

require_once DOL_DOCUMENT_ROOT . '/core/lib/pdf.lib.php';

class AttestationBuilder
{
    /**
     * @param string $type 'entree' ou 'fin'
     * @return TCPDF
     */
    public static function build($db, $langs, $mysoc, $conf, FormationInscription $inscription, FormationSession $session, Formation $formation, string $type)
    {
        dol_include_once('/gestionformation/class/formationseance.class.php');
        dol_include_once('/gestionformation/class/formationemargement.class.php');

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

        return $pdf;
    }
}
