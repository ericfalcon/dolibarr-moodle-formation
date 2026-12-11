<?php
/**
 * Feuille d'émargement PDF : une page (ou plus) par séance, avec pour
 * chaque participant sa signature manuscrite si elle existe, l'heure
 * serveur de l'émargement et son mode, puis la signature du formateur.
 *
 * Le générateur ne lit pas la base : il reçoit des données déjà
 * préparées (cf. emargement_pdf.php), ce qui permet de le tester sans
 * instance Dolibarr. Textes en UTF-8, déjà traduits par l'appelant.
 *
 * Structure attendue de $doc :
 *  organisme  : ['name' => string, 'siret' => string, 'nda' => string]
 *  formation  : string (intitulé)
 *  session    : string (référence)
 *  labels     : textes traduits (voir LABEL_KEYS)
 *  seances    : liste de [
 *      'date' => string, 'horaire' => string, 'lieu' => string, 'formateur' => string,
 *      'formateur_signature' => null|['png' => base64, 'sha256' => string, 'date' => string],
 *      'participants' => liste de [
 *          'nom' => string, 'mode' => 'distant'|'surplace'|'coche'|'absent',
 *          'date' => string, 'png' => base64|null, 'sha256' => string|null,
 *      ],
 *  ]
 */

class EmargementPdfBuilder
{
    /** Clés de libellés attendues dans $doc['labels']. */
    public const LABEL_KEYS = [
        'title', 'formation', 'session', 'date', 'horaire', 'lieu', 'formateur',
        'participant', 'signature', 'horodatage', 'mode', 'mode_distant', 'mode_surplace',
        'mode_coche', 'mode_absent', 'formateur_signature', 'formateur_non_signe',
        'preuve', 'siret', 'nda', 'page',
    ];

    /** Hauteur d'une ligne de participant (mm). */
    private const ROW_HEIGHT = 16;

    /**
     * Construit le PDF.
     *
     * @param array $doc Données (voir en-tête de classe)
     * @return TCPDF
     */
    public static function build(array $doc)
    {
        $pdf = function_exists('pdf_getInstance') ? pdf_getInstance() : new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTitle($doc['labels']['title'] . ' — ' . $doc['formation']);

        foreach ($doc['seances'] as $seance) {
            self::renderSeance($pdf, $doc, $seance);
        }
        if (empty($doc['seances'])) {
            $pdf->AddPage();
        }
        return $pdf;
    }

    /**
     * @param TCPDF $pdf
     * @param array $doc
     * @param array $seance
     */
    private static function renderSeance($pdf, array $doc, array $seance): void
    {
        $l = $doc['labels'];
        self::newPage($pdf, $doc, $seance);

        $index = 0;
        foreach ($seance['participants'] as $participant) {
            if ($pdf->GetY() + self::ROW_HEIGHT > 270) {
                self::newPage($pdf, $doc, $seance);
            }
            $index++;
            $y = $pdf->GetY();
            $pdf->SetFont('', '', 9);
            $pdf->Cell(8, self::ROW_HEIGHT, (string) $index, 1, 0, 'C');
            $pdf->Cell(52, self::ROW_HEIGHT, $participant['nom'], 1, 0, 'L', false, '', 1);
            $x = $pdf->GetX();
            $pdf->Cell(55, self::ROW_HEIGHT, '', 1, 0);
            if (!empty($participant['png'])) {
                $pdf->Image('@' . base64_decode($participant['png']), $x + 1, $y + 1, 53, self::ROW_HEIGHT - 4, 'PNG', '', '', true, 300, '', false, false, 0, true);
                $pdf->SetFont('', '', 5);
                $pdf->Text($x + 1, $y + self::ROW_HEIGHT - 3, 'SHA-256 ' . substr((string) $participant['sha256'], 0, 16) . '…');
                $pdf->SetFont('', '', 9);
            }
            $pdf->SetXY($x + 55, $y);
            $pdf->Cell(32, self::ROW_HEIGHT, $participant['date'], 1, 0, 'C');
            $pdf->Cell(33, self::ROW_HEIGHT, $l['mode_' . $participant['mode']] ?? $participant['mode'], 1, 1, 'C', false, '', 1);
        }

        if ($pdf->GetY() + 40 > 285) {
            self::newPage($pdf, $doc, $seance);
        }
        $pdf->Ln(6);
        $pdf->SetFont('', 'B', 10);
        $pdf->Cell(0, 6, $l['formateur_signature'] . ' : ' . $seance['formateur'], 0, 1);
        $sig = $seance['formateur_signature'];
        $y = $pdf->GetY();
        $pdf->Rect(15, $y, 80, 25);
        if ($sig) {
            $pdf->Image('@' . base64_decode($sig['png']), 16, $y + 1, 78, 21, 'PNG', '', '', true, 300, '', false, false, 0, true);
            $pdf->SetFont('', '', 8);
            $pdf->SetXY(100, $y + 2);
            $pdf->MultiCell(95, 5, $l['horodatage'] . ' : ' . $sig['date'] . "\nSHA-256 " . substr($sig['sha256'], 0, 32) . '…', 0, 'L');
        } else {
            $pdf->SetFont('', 'I', 9);
            $pdf->SetXY(100, $y + 2);
            $pdf->Cell(95, 5, $l['formateur_non_signe'], 0, 1);
        }
        $pdf->SetY($y + 28);
        $pdf->SetFont('', 'I', 7);
        $pdf->MultiCell(0, 4, $l['preuve'], 0, 'L');
    }

    /**
     * Nouvelle page avec en-tête de séance et titres de colonnes.
     *
     * @param TCPDF $pdf
     * @param array $doc
     * @param array $seance
     */
    private static function newPage($pdf, array $doc, array $seance): void
    {
        $l = $doc['labels'];
        $org = $doc['organisme'];
        $pdf->AddPage();

        $pdf->SetFont('', 'B', 11);
        $pdf->Cell(0, 6, $org['name'], 0, 1);
        $pdf->SetFont('', '', 8);
        $ids = [];
        if (!empty($org['siret'])) {
            $ids[] = $l['siret'] . ' ' . $org['siret'];
        }
        if (!empty($org['nda'])) {
            $ids[] = $l['nda'] . ' ' . $org['nda'];
        }
        $pdf->Cell(0, 4, implode(' — ', $ids), 0, 1);
        $pdf->Ln(3);

        $pdf->SetFont('', 'B', 14);
        $pdf->Cell(0, 8, $l['title'], 0, 1, 'C');
        $pdf->Ln(1);

        $pdf->SetFont('', '', 9);
        $rows = [
            [$l['formation'], $doc['formation']],
            [$l['session'], $doc['session']],
            [$l['date'], $seance['date'] . ($seance['horaire'] !== '' ? '   ' . $l['horaire'] . ' : ' . $seance['horaire'] : '')],
            [$l['lieu'], $seance['lieu']],
            [$l['formateur'], $seance['formateur']],
        ];
        foreach ($rows as [$label, $value]) {
            $pdf->SetFont('', 'B', 9);
            $pdf->Cell(30, 5, $label, 0, 0);
            $pdf->SetFont('', '', 9);
            $pdf->Cell(0, 5, $value, 0, 1, 'L', false, '', 1);
        }
        $pdf->Ln(3);

        $pdf->SetFont('', 'B', 9);
        $pdf->SetFillColor(235, 235, 245);
        $pdf->Cell(8, 7, '#', 1, 0, 'C', true);
        $pdf->Cell(52, 7, $l['participant'], 1, 0, 'L', true);
        $pdf->Cell(55, 7, $l['signature'], 1, 0, 'C', true);
        $pdf->Cell(32, 7, $l['horodatage'], 1, 0, 'C', true);
        $pdf->Cell(33, 7, $l['mode'], 1, 1, 'C', true);
    }
}
