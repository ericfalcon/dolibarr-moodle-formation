<?php

use PHPUnit\Framework\TestCase;

require_once GF_MODULE_DIR . '/class/bpfcalculator.class.php';

/**
 * Règles de répartition du BPF, en particulier la sous-traitance.
 */
class BpfCalculatorTest extends TestCase
{
    private function stagiaire(array $over = []): array
    {
        return array_merge([
            'ref' => 'S1 / Dupont', 'activite' => 'propre', 'type_stagiaire' => 'salarie',
            'financement' => 'opco_plan', 'heures' => 14.0, 'montant_ht' => 1000.0,
            'objectif' => 'rs', 'nsf_code' => '326', 'nsf_libelle' => 'Informatique',
        ], $over);
    }

    public function testOwnActivityGoesToFAndC(): void
    {
        $r = BpfCalculator::compute([$this->stagiaire()], []);
        $this->assertSame(['nb' => 1, 'heures' => 14.0], $r['F1']['salarie']);
        $this->assertSame(['nb' => 0, 'heures' => 0.0], $r['F2']);
        $this->assertSame(['nb' => 0, 'heures' => 0.0], $r['G']);
        $this->assertSame(1000.0, $r['C']['c2h']);
        $this->assertSame(['nb' => 1, 'heures' => 14.0], $r['F3']['rs']);
        $this->assertSame('326', $r['F4'][0]['code']);
        $this->assertSame([], $r['warnings']);
    }

    public function testSubcontractedForAnotherOrganisationGoesToGOnly(): void
    {
        $r = BpfCalculator::compute([$this->stagiaire(['activite' => 'soustraitance_recue', 'financement' => 'cpf'])], []);
        $this->assertSame(['nb' => 1, 'heures' => 14.0], $r['G']);
        $this->assertSame(0, $r['totals']['F1']['nb']);
        $this->assertSame(['nb' => 0, 'heures' => 0.0], $r['F3']['rs']);
        $this->assertSame([], $r['F4']);
        // Produits : toujours un contrat avec un autre organisme de formation.
        $this->assertSame(1000.0, $r['C']['c10']);
        $this->assertSame(0.0, $r['C']['c2e']);
    }

    public function testDelegatedToSubcontractorCountsInF1AndF2(): void
    {
        $r = BpfCalculator::compute(
            [$this->stagiaire(['activite' => 'soustraitance_donnee']), $this->stagiaire(['ref' => 'S1 / Martin'])],
            [
                ['heures' => 7.0, 'activite' => 'soustraitance_donnee', 'fk_formateur' => null, 'fk_soustraitant' => 12],
                ['heures' => 7.0, 'activite' => 'soustraitance_donnee', 'fk_formateur' => null, 'fk_soustraitant' => 12],
                ['heures' => 3.5, 'activite' => 'propre', 'fk_formateur' => 4, 'fk_soustraitant' => null],
                ['heures' => 3.5, 'activite' => 'soustraitance_recue', 'fk_formateur' => 5, 'fk_soustraitant' => null],
            ],
            [2500.0]
        );
        $this->assertSame(['nb' => 2, 'heures' => 28.0], $r['F1']['salarie']);
        $this->assertSame(['nb' => 1, 'heures' => 14.0], $r['F2']);
        $this->assertSame(['nb' => 1, 'heures' => 14.0], $r['E']['externes']);
        $this->assertSame(['nb' => 2, 'heures' => 7.0], $r['E']['internes']);
        $this->assertSame(2500.0, $r['D']['achats']);
    }

    public function testDefaultsAndWarnings(): void
    {
        $r = BpfCalculator::compute([
            $this->stagiaire(['type_stagiaire' => null, 'financement' => 'particulier', 'objectif' => null, 'nsf_code' => '']),
            $this->stagiaire(['ref' => 'S2 / X', 'type_stagiaire' => null, 'financement' => null]),
        ], []);
        $this->assertSame(1, $r['F1']['particulier']['nb']);
        $this->assertSame(1, $r['F1']['salarie']['nb']);
        $this->assertSame(1000.0, $r['C']['c9']);
        $this->assertSame(1000.0, $r['C']['c1']);
        $this->assertSame(1, $r['F3']['autre']['nb']);
        $codes = array_column($r['warnings'], 0);
        $this->assertContains('BpfWarnNoObjectif', $codes);
        $this->assertContains('BpfWarnNoNsf', $codes);
        $this->assertContains('BpfWarnNoFinancement', $codes);
    }

    public function testZeroHoursCountsAmountsButNoTrainee(): void
    {
        $r = BpfCalculator::compute([$this->stagiaire(['heures' => 0.0])], []);
        $this->assertSame(0, $r['totals']['F1']['nb']);
        $this->assertSame(1000.0, $r['totals']['C']);
    }

    public function testNoWarningForTraineeWithNothingToDeclare(): void
    {
        $r = BpfCalculator::compute([$this->stagiaire(['financement' => null, 'heures' => 0.0, 'montant_ht' => null])], []);
        $this->assertSame([], $r['warnings']);
    }

    public function testNullAmountIsIgnored(): void
    {
        $r = BpfCalculator::compute([$this->stagiaire(['montant_ht' => null])], []);
        $this->assertSame(0.0, $r['totals']['C']);
        $this->assertSame(1, $r['totals']['F1']['nb']);
    }

    public function testTopFiveSpecialitiesThenOthers(): void
    {
        $rows = [];
        foreach (['100', '200', '300', '400', '500', '600', '700'] as $i => $code) {
            $rows[] = $this->stagiaire(['ref' => $code, 'nsf_code' => $code, 'heures' => 10.0 + $i]);
        }
        $r = BpfCalculator::compute($rows, []);
        $this->assertCount(6, $r['F4']);
        $this->assertSame('700', $r['F4'][0]['code']);
        $this->assertSame('autres', $r['F4'][5]['libelle']);
        $this->assertSame(2, $r['F4'][5]['nb']);
        $this->assertSame(21.0, $r['F4'][5]['heures']);
    }
}
