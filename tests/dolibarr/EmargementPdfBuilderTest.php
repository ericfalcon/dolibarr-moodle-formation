<?php
use PHPUnit\Framework\TestCase;

require_once GF_MODULE_DIR . '/class/emargementpdfbuilder.class.php';

/**
 * @covers EmargementPdfBuilder
 * @requires extension gd
 */
class EmargementPdfBuilderTest extends TestCase
{
    public static function signaturePng(): string
    {
        $img = imagecreatetruecolor(600, 200);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagesetthickness($img, 4);
        imageline($img, 20, 160, 300, 30, imagecolorallocate($img, 20, 20, 60));
        imageline($img, 300, 30, 580, 170, imagecolorallocate($img, 20, 20, 60));
        ob_start();
        imagepng($img);
        return base64_encode(ob_get_clean());
    }

    public static function labels(): array
    {
        return array_combine(EmargementPdfBuilder::LABEL_KEYS, [
            "Feuille d'émargement", 'Formation', 'Session', 'Date', 'Horaires', 'Lieu', 'Formateur',
            'Participant', 'Signature', 'Horodatage', 'Mode', 'Signé (lien personnel)', 'Signé sur place',
            'Coché par le formateur', 'Absent', 'Signature du formateur', 'Non signée',
            'Horodatage serveur ; empreinte SHA-256 de chaque signature conservée.', 'SIRET', 'NDA', 'Page',
        ]);
    }

    /**
     * Document de test : $seances séances de $participants participants.
     */
    public static function doc(int $seances = 1, int $participants = 4, bool $formateurSigned = true): array
    {
        $png = self::signaturePng();
        $modes = ['distant', 'surplace', 'coche', 'absent'];
        $doc = [
            'organisme' => ['name' => 'Organisme Test', 'siret' => '123 456 789 00012', 'nda' => '11 75 00000 75'],
            'formation' => 'Initiation à la bureautique',
            'session'   => 'SESS-2026-01',
            'labels'    => self::labels(),
            'seances'   => [],
        ];
        for ($s = 0; $s < $seances; $s++) {
            $list = [];
            for ($p = 0; $p < $participants; $p++) {
                $mode = $modes[$p % 4];
                $signed = in_array($mode, ['distant', 'surplace'], true);
                $list[] = [
                    'nom'    => 'Élève ' . ($p + 1) . ' Durand',
                    'mode'   => $mode,
                    'date'   => $mode === 'absent' ? '' : '25/08/2026 09:0' . ($p % 10),
                    'png'    => $signed ? $png : null,
                    'sha256' => $signed ? hash('sha256', 'x' . $p) : null,
                ];
            }
            $doc['seances'][] = [
                'date' => '25/08/2026', 'horaire' => '09:00 - 12:30', 'lieu' => 'Salle A', 'formateur' => 'Marie Formatrice',
                'formateur_signature' => $formateurSigned ? ['png' => $png, 'sha256' => hash('sha256', 'f'), 'date' => '25/08/2026 12:31'] : null,
                'participants' => $list,
            ];
        }
        return $doc;
    }

    public function testLabelsCoverAllKeys(): void
    {
        $this->assertCount(count(EmargementPdfBuilder::LABEL_KEYS), self::labels());
    }

    public function testOnePagePerSeance(): void
    {
        $pdf = EmargementPdfBuilder::build(self::doc(3, 4));
        $pages = $pdf->getNumPages(); // avant Output(), qui libère le document

        $this->assertSame(3, $pages);
        $this->assertStringStartsWith('%PDF-', $pdf->Output('', 'S'));
    }

    public function testLongListBreaksPages(): void
    {
        $pdf = EmargementPdfBuilder::build(self::doc(1, 30));

        $this->assertGreaterThanOrEqual(3, $pdf->getNumPages());
    }

    public function testUnsignedFormateurAndNoSeance(): void
    {
        $this->assertStringStartsWith('%PDF-', EmargementPdfBuilder::build(self::doc(1, 2, false))->Output('', 'S'));

        $empty = self::doc(0);
        $this->assertSame(1, EmargementPdfBuilder::build($empty)->getNumPages());
    }
}
