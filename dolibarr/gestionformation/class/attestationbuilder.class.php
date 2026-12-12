<?php
/**
 * Construit le PDF d'attestation (entrée ou fin de formation).
 *
 * Contenu aligné sur les mentions attendues d'une attestation de fin
 * de formation en droit français (art. L.6353-1 du Code du travail :
 * objectifs, nature, durée de l'action, résultats de l'évaluation des
 * acquis). Point important : l'attestation d'entrée n'a PAS de base
 * légale propre (seule la fin de formation est visée par cet article)
 * — elle reprend le même socle d'identification à titre factuel/
 * administratif, sans prétendre à une conformité qui n'existe pas
 * pour ce cas précis.
 *
 * Le résultat de l'évaluation des acquis (attestation de fin
 * uniquement) n'est JAMAIS déduit ou inventé automatiquement — une
 * affirmation d'acquis non vérifiée serait une attestation de
 * complaisance. Il doit être fourni explicitement par la personne qui
 * génère le document (cf. attestation.php, étape de confirmation).
 * C'est pourquoi la génération automatique par cron (FormationCronJobs)
 * ne couvre que l'attestation d'entrée, jamais celle de fin.
 *
 * Deux pièges classiques de génération PDF Dolibarr évités ici :
 *  - $langs->trans() encode automatiquement les accents en entités
 *    HTML (pensé pour un affichage web) ; transnoentitiesnoconv()
 *    retourne le texte brut attendu par TCPDF.
 *  - convToOutputCharset() sur chaque texte avant Cell()/MultiCell(),
 *    convention standard des générateurs PDF du cœur Dolibarr.
 */

require_once DOL_DOCUMENT_ROOT . '/core/lib/pdf.lib.php';

class AttestationBuilder
{
    /**
     * @param string $type 'entree' ou 'fin'
     * @param string|null $resultatevaluation Pour $type='fin' uniquement :
     *   'atteints', 'partiels' ou 'non_atteints' — jamais déduit
     *   automatiquement, doit être fourni explicitement par l'appelant.
     * @return TCPDF
     */
    public static function build($db, $langs, $mysoc, $conf, FormationInscription $inscription, FormationSession $session, Formation $formation, string $type, ?string $resultatevaluation = null)
    {
        dol_include_once('/gestionformation/class/formationseance.class.php');
        dol_include_once('/gestionformation/class/formationemargement.class.php');

        $seanceobj = new FormationSeance($db);
        $seances = $seanceobj->fetchAllForSession($session->id);
        $nbseancestotal = count($seances);

        $nbseancesemargees = 0;
        if ($type == 'fin' && $nbseancestotal > 0) {
            $emargementobj = new FormationEmargement($db);
            foreach ($seances as $s) {
                $emargements = $emargementobj->fetchAllForSeance($s->id);
                if (isset($emargements[$inscription->id])) {
                    $nbseancesemargees++;
                }
            }
        }

        // Lieu(x) : distincts des séances présentielles, sinon mention
        // "à distance" pour une formation sans composante présentielle.
        $lieux = [];
        foreach ($seances as $s) {
            if ($s->type_seance != 'distanciel_synchrone' && !empty($s->lieu)) {
                $lieux[$s->lieu] = true;
            }
        }
        $lieulabel = !empty($lieux)
            ? implode(', ', array_keys($lieux))
            : $langs->transnoentitiesnoconv('AttestationADistance');

        $pdf = pdf_getInstance();
        $pdf->SetAutoPageBreak(1, 20);
        $pdf->AddPage();
        $pdf->SetFont('', '', 10);

        $orgname = !empty($mysoc->name) ? $mysoc->name : getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
        $siret = !empty($mysoc->idprof1) ? $mysoc->idprof1 : (!empty($mysoc->siret) ? $mysoc->siret : '');
        $nda = getDolGlobalString('MOODLESYNC_NDA');
        $today = dol_print_date(dol_now(), 'day');

        // En-tête identification de l'organisme.
        $pdf->MultiCell(0, 5, $langs->convToOutputCharset($orgname), 0, 'L');
        if (!empty($siret)) {
            $pdf->MultiCell(0, 5, $langs->convToOutputCharset($langs->transnoentitiesnoconv('AttestationSiret', $siret)), 0, 'L');
        }
        if (!empty($nda)) {
            $pdf->MultiCell(0, 5, $langs->convToOutputCharset($langs->transnoentitiesnoconv('AttestationNda', $nda)), 0, 'L');
        }
        $pdf->Ln(8);

        $pdf->SetFont('', 'B', 15);
        $pdf->Cell(0, 12, $langs->convToOutputCharset($langs->transnoentitiesnoconv($type == 'entree' ? 'AttestationEntreeTitle' : 'AttestationFinTitle')), 0, 1, 'C');
        $pdf->Ln(6);

        $pdf->SetFont('', '', 10);

        $fullname = trim($inscription->firstname . ' ' . $inscription->lastname);
        $modalitelabel = $langs->transnoentitiesnoconv('Modalite' . ucfirst($formation->modalite));
        $datedebut = $session->date_debut_globale ? dol_print_date($session->date_debut_globale, 'day') : '';
        $datefin = $session->date_fin_globale ? dol_print_date($session->date_fin_globale, 'day') : '';
        $duree = !empty($formation->duree) ? $formation->duree : $langs->transnoentitiesnoconv('AttestationNotSpecified');
        $objectifs = !empty($formation->description) ? $formation->description : $langs->transnoentitiesnoconv('AttestationNotSpecified');

        $intro = $langs->transnoentitiesnoconv('AttestationIntro', $orgname);
        $pdf->MultiCell(0, 6, $langs->convToOutputCharset($intro), 0, 'L');
        $pdf->Ln(3);

        // Bloc identification factuelle : stagiaire, intitulé, nature,
        // objectifs, durée, dates, modalité, lieu — commun aux deux types.
        $lignes = [
            $langs->transnoentitiesnoconv('AttestationStagiaire', $fullname),
            $langs->transnoentitiesnoconv('AttestationIntitule', $formation->label),
            $langs->transnoentitiesnoconv('AttestationNature'),
            $langs->transnoentitiesnoconv('AttestationObjectifs', $objectifs),
            $langs->transnoentitiesnoconv('AttestationDuree', $duree),
            $type == 'entree'
                ? $langs->transnoentitiesnoconv('AttestationDateEntree', $datedebut)
                : $langs->transnoentitiesnoconv('AttestationDatesFin', $datedebut, $datefin),
            $langs->transnoentitiesnoconv('AttestationModaliteLigne', $modalitelabel),
            $langs->transnoentitiesnoconv('AttestationLieuLigne', $lieulabel),
        ];
        foreach ($lignes as $ligne) {
            $pdf->MultiCell(0, 6, $langs->convToOutputCharset($ligne), 0, 'L');
        }
        $pdf->Ln(4);

        if ($type == 'fin') {
            // Résultats de l'évaluation des acquis — mention légale
            // centrale (art. L.6353-1), jamais générée sans choix
            // explicite de la personne qui édite le document.
            $resultatlabel = $langs->transnoentitiesnoconv('AttestationResultat' . ucfirst($resultatevaluation ?: 'nonrenseigne'));
            $pdf->SetFont('', 'B', 10);
            $pdf->MultiCell(0, 6, $langs->convToOutputCharset($langs->transnoentitiesnoconv('AttestationResultatsEvaluation', $resultatlabel)), 0, 'L');
            $pdf->SetFont('', '', 10);
            $pdf->Ln(2);

            if ($nbseancestotal > 0) {
                $pdf->MultiCell(0, 6, $langs->convToOutputCharset($langs->transnoentitiesnoconv('AttestationAssiduite', $nbseancesemargees, $nbseancestotal)), 0, 'L');
            }
        }

        $pdf->Ln(15);
        $pdf->Cell(0, 6, $langs->convToOutputCharset($langs->transnoentitiesnoconv('AttestationDoneAt', $today)), 0, 1, 'R');
        $pdf->Ln(15);
        $pdf->Cell(0, 6, $langs->convToOutputCharset($langs->transnoentitiesnoconv('AttestationSignature')), 0, 1, 'R');

        return $pdf;
    }
}
