<?php

use PHPUnit\Framework\TestCase;

require_once GF_MODULE_DIR . '/class/bpfcalculator.class.php';
require_once GF_MODULE_DIR . '/class/bpfcollector.class.php';

/**
 * Extraction des données BPF depuis les tables du module (SQLite).
 */
class BpfCollectorTest extends TestCase
{
    /** @var FakeDoliDB */
    private $db;

    protected function setUp(): void
    {
        $this->db = new FakeDoliDB();
        foreach ([
            'llx_formation.sql', 'llx_formation_session.sql', 'llx_formation_emargement.sql',
            'llx_formation_add_bpf.key.sql', 'llx_formation_session_add_bpf.key.sql',
            'llx_formation_inscription_add_bpf.key.sql',
        ] as $file) {
            $this->db->loadModuleSql($file);
        }
    }

    private function insert(string $table, array $row): int
    {
        $row += ['entity' => 1];
        if (in_array($table, ['formation', 'formation_session', 'formation_seance', 'formation_inscription', 'formation_emargement'], true)) {
            $row += ['fk_user_creat' => 1];
        }
        if ($table !== 'formation_emargement') {
            $row += ['date_creation' => '2026-01-01 00:00:00'];
        }
        $cols = implode(',', array_keys($row));
        $vals = implode(',', array_map(function ($v) {
            return $v === null ? 'NULL' : $this->db->pdo->quote((string) $v);
        }, $row));
        $ok = $this->db->pdo->exec('INSERT INTO llx_' . $table . ' (' . $cols . ') VALUES (' . $vals . ')');
        $this->assertNotFalse($ok, implode(' ', $this->db->pdo->errorInfo()));
        return (int) $this->db->pdo->lastInsertId();
    }

    public function testSeanceHours(): void
    {
        $this->assertSame(3.5, BpfCollector::seanceHours('09:00', '12:30'));
        $this->assertSame(7.0, BpfCollector::seanceHours('09:00:00', '16:00:00'));
        $this->assertSame(0.0, BpfCollector::seanceHours(null, '12:00'));
        $this->assertSame(0.0, BpfCollector::seanceHours('14:00', '12:00'));
    }

    public function testCollectsHoursFromAttendanceAndSubcontracting(): void
    {
        $f = $this->insert('formation', ['ref' => 'F1', 'label' => 'Excel', 'duree_heures' => 14,
            'bpf_objectif' => 'rs', 'nsf_code' => '326', 'nsf_libelle' => 'Informatique']);

        // Session propre : deux séances en 2026, une en 2027.
        $s1 = $this->insert('formation_session', ['fk_formation' => $f, 'ref' => 'S1',
            'date_debut_globale' => '2026-03-01', 'date_fin_globale' => '2026-03-31']);
        $se1 = $this->insert('formation_seance', ['fk_session' => $s1, 'date_seance' => '2026-03-02',
            'heure_debut' => '09:00', 'heure_fin' => '12:30', 'fk_formateur' => 4]);
        $se2 = $this->insert('formation_seance', ['fk_session' => $s1, 'date_seance' => '2026-03-03',
            'heure_debut' => '09:00', 'heure_fin' => '12:30', 'fk_formateur' => 4]);
        $this->insert('formation_seance', ['fk_session' => $s1, 'date_seance' => '2027-01-05',
            'heure_debut' => '09:00', 'heure_fin' => '12:30', 'fk_formateur' => 4]);
        $i1 = $this->insert('formation_inscription', ['fk_session' => $s1, 'email' => 'a@example.com',
            'lastname' => 'Dupont', 'bpf_financement' => 'opco_plan', 'montant_ht' => 900]);
        $i2 = $this->insert('formation_inscription', ['fk_session' => $s1, 'email' => 'b@example.com',
            'lastname' => 'Martin', 'bpf_activite' => 'soustraitance_recue']);
        foreach ([[$i1, $se1], [$i1, $se2], [$i2, $se1]] as [$i, $se]) {
            $this->insert('formation_emargement', ['fk_seance' => $se, 'fk_inscription' => $i,
                'date_heure_signature' => '2026-03-02 09:05:00']);
        }

        // Session confiée à un sous-traitant, sans séance, terminée en 2026.
        $s2 = $this->insert('formation_session', ['fk_formation' => $f, 'ref' => 'S2',
            'date_debut_globale' => '2026-05-01', 'date_fin_globale' => '2026-05-31',
            'bpf_activite' => 'soustraitance_donnee', 'fk_soc_soustraitant' => 12, 'montant_soustraitance_ht' => 1500]);
        $this->insert('formation_inscription', ['fk_session' => $s2, 'email' => 'c@example.com',
            'lastname' => 'Durand', 'statut' => 'termine', 'bpf_financement' => 'cpf', 'montant_ht' => 2000]);
        $this->insert('formation_inscription', ['fk_session' => $s2, 'email' => 'd@example.com',
            'lastname' => 'Petit', 'statut' => 'inscrit', 'heures_realisees' => 5]);

        // Session de 2025 : hors période.
        $s3 = $this->insert('formation_session', ['fk_formation' => $f, 'ref' => 'S3',
            'date_debut_globale' => '2025-05-01', 'date_fin_globale' => '2025-05-31']);
        $this->insert('formation_inscription', ['fk_session' => $s3, 'email' => 'e@example.com',
            'lastname' => 'Ancien', 'statut' => 'termine']);

        $collector = new BpfCollector($this->db);
        $data = $collector->collect('2026-01-01', '2026-12-31');
        $this->assertIsArray($data);

        $byname = [];
        foreach ($collector->details as $d) {
            $byname[explode(' / ', $d['ref'])[1]] = $d;
        }
        $this->assertSame(['Dupont', 'Martin', 'Durand', 'Petit'], array_keys($byname));
        $this->assertSame(7.0, $byname['Dupont']['heures']);
        $this->assertSame(3.5, $byname['Martin']['heures']);
        $this->assertSame('soustraitance_recue', $byname['Martin']['activite']);
        $this->assertSame(14.0, $byname['Durand']['heures']);
        $this->assertSame('soustraitance_donnee', $byname['Durand']['activite']);
        $this->assertSame(5.0, $byname['Petit']['heures']);
        $this->assertSame([1500.0], $data['achats']);
        // Deux séances 2026 de S1 + la session S2 confiée sans séance.
        $this->assertCount(3, $data['seances']);

        $r = BpfCalculator::compute($data['stagiaires'], $data['seances'], $data['achats']);
        $this->assertSame(['nb' => 1, 'heures' => 3.5], $r['G']);
        $this->assertSame(3, $r['totals']['F1']['nb']);
        $this->assertSame(['nb' => 2, 'heures' => 19.0], $r['F2']);
        $this->assertSame(['nb' => 1, 'heures' => 7.0], $r['E']['internes']);
        $this->assertSame(['nb' => 1, 'heures' => 14.0], $r['E']['externes']);
        $this->assertSame(900.0, $r['C']['c2h']);
        $this->assertSame(2000.0, $r['C']['c2e']);
        $this->assertSame(1500.0, $r['D']['achats']);
    }
}
