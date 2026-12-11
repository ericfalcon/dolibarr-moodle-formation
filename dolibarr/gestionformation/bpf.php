<?php
/**
 * Bilan pédagogique et financier (cerfa 10443) : pré-remplissage des
 * cadres C à G pour un exercice, à partir des formations, sessions,
 * inscriptions et émargements du module. Les montants de charges
 * globales (total, salaires des formateurs) restent à reprendre de la
 * comptabilité.
 *
 * Paramètres : year (exercice, début selon SOCIETE_FISCAL_MONTH_START),
 * action=csv pour l'export.
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/bpfcalculator.class.php');
dol_include_once('/gestionformation/class/bpfcollector.class.php');

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$startmonth = max(1, min(12, getDolGlobalInt('SOCIETE_FISCAL_MONTH_START', 1)));
$defaultyear = (int) date('Y') - 1;
$year = GETPOST('year', 'int') ?: $defaultyear;
$from = sprintf('%04d-%02d-01', $year, $startmonth);
$to = date('Y-m-d', strtotime($from . ' +1 year -1 day'));
$action = GETPOST('action', 'aZ09');

$collector = new BpfCollector($db);
$data = $collector->collect($from, $to);
if ($data === false) {
    dol_syslog('gestionformation bpf: ' . $db->lasterror(), LOG_ERR);
    $data = ['stagiaires' => [], 'seances' => [], 'achats' => []];
    setEventMessages($langs->trans('BpfSqlError'), null, 'errors');
}
$bpf = BpfCalculator::compute($data['stagiaires'], $data['seances'], $data['achats']);
$warnings = array_values(array_unique(array_merge($collector->warnings, $bpf['warnings']), SORT_REGULAR));

$t = function ($key) use ($langs) {
    return $langs->transnoentitiesnoconv($key);
};
$h = function ($v) {
    return price2num($v, 2);
};

// Lignes du formulaire, dans l'ordre du cerfa : [cadre, libellé, valeur 1, valeur 2].
$rows = [];
foreach (BpfCalculator::C_LINES as $line) {
    $rows[] = ['C', $t('BpfC_' . $line), price2num($bpf['C'][$line], 'MT'), ''];
    if ($line === 'c2h') {
        $rows[] = ['C', $t('BpfC_c2_total'), price2num($bpf['totals']['C2'], 'MT'), ''];
    }
}
$rows[] = ['C', $t('BpfC_total'), price2num($bpf['totals']['C'], 'MT'), ''];
$rows[] = ['D', $t('BpfD_total'), '', ''];
$rows[] = ['D', $t('BpfD_salaires'), '', ''];
$rows[] = ['D', $t('BpfD_achats'), price2num($bpf['D']['achats'], 'MT'), ''];
$rows[] = ['E', $t('BpfE_internes'), $bpf['E']['internes']['nb'], $h($bpf['E']['internes']['heures'])];
$rows[] = ['E', $t('BpfE_externes'), $bpf['E']['externes']['nb'], $h($bpf['E']['externes']['heures'])];
foreach (BpfCalculator::TYPES_STAGIAIRE as $type) {
    $rows[] = ['F-1', $t('BpfTypeStagiaire_' . $type), $bpf['F1'][$type]['nb'], $h($bpf['F1'][$type]['heures'])];
}
$rows[] = ['F-1', $t('Total'), $bpf['totals']['F1']['nb'], $h($bpf['totals']['F1']['heures'])];
$rows[] = ['F-2', $t('BpfF2'), $bpf['F2']['nb'], $h($bpf['F2']['heures'])];
foreach (BpfCalculator::OBJECTIFS as $obj) {
    $rows[] = ['F-3', $t('BpfObjectif_' . $obj), $bpf['F3'][$obj]['nb'], $h($bpf['F3'][$obj]['heures'])];
}
foreach ($bpf['F4'] as $spec) {
    $label = $spec['code'] === '' ? $t('BpfF4_autres') : ($spec['code'] === '?' ? $t('BpfF4_inconnue') : $spec['code'] . ' — ' . $spec['libelle']);
    $rows[] = ['F-4', $label, $spec['nb'], $h($spec['heures'])];
}
$rows[] = ['G', $t('BpfG'), $bpf['G']['nb'], $h($bpf['G']['heures'])];

if ($action == 'csv') {
    $filename = 'bpf_' . $year . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM : accents corrects dans Excel
    fputcsv($out, [$t('BpfCadre'), $t('Label'), $t('BpfValeur1'), $t('BpfValeur2')], ';');
    // Virgule décimale : nombres reconnus par un tableur en français.
    $num = function ($v) {
        return is_numeric($v) ? str_replace('.', ',', (string) $v) : $v;
    };
    foreach ($rows as $row) {
        fputcsv($out, array_map($num, $row), ';');
    }
    fputcsv($out, [], ';');
    fputcsv($out, [$t('BpfDetail'), $t('BpfActivite'), $t('BpfFinancement'), $t('BpfHeures'), $t('BpfMontantHt'), $t('BpfSourceHeures')], ';');
    foreach ($collector->details as $d) {
        fputcsv($out, [
            $d['ref'], $t('BpfActivite_' . $d['activite']),
            $d['financement'] ? $t('BpfFinancement_' . $d['financement']) : '',
            $num($h($d['heures'])), $d['montant_ht'] !== null ? $num(price2num($d['montant_ht'], 'MT')) : '', $t($d['source']),
        ], ';');
    }
    fclose($out);
    exit;
}

llxHeader('', $langs->trans('Bpf'));

gestionformation_breadcrumb([
    ['label' => $langs->trans('Formations'), 'url' => gestionformation_url('list.php')],
    ['label' => $langs->trans('Bpf'), 'url' => null],
]);

$titleactions = '<form method="GET" action="' . $_SERVER['PHP_SELF'] . '" style="display:inline-flex;gap:6px;align-items:center;">'
    . $langs->trans('BpfExercice') . ' <select name="year" onchange="this.form.submit()">';
for ($y = (int) date('Y'); $y >= (int) date('Y') - 6; $y--) {
    $titleactions .= '<option value="' . $y . '"' . ($y == $year ? ' selected' : '') . '>' . $y . '</option>';
}
$titleactions .= '</select></form> <a class="butAction" href="' . $_SERVER['PHP_SELF'] . '?year=' . $year . '&action=csv&token=' . newToken() . '">' . $langs->trans('BpfExportCsv') . '</a>';
print load_fiche_titre($langs->trans('BpfTitle'), $titleactions, 'generic');

print '<p class="opacitymedium">' . $langs->trans('BpfPeriod', dol_print_date(dol_stringtotime($from), 'day'), dol_print_date(dol_stringtotime($to), 'day')) . ' ' . $langs->trans('BpfIntro') . '</p>';

if ($warnings) {
    print '<div class="warning"><strong>' . $langs->trans('BpfWarnings', count($warnings)) . '</strong><ul style="margin:5px 0 0 20px;">';
    foreach (array_slice($warnings, 0, 30) as $w) {
        print '<li>' . $langs->trans($w[0], dol_escape_htmltag($w[1])) . '</li>';
    }
    if (count($warnings) > 30) {
        print '<li>…</li>';
    }
    print '</ul></div>';
}

$sectiontitles = [
    'C' => ['BpfSectionC', 'BpfMontantHt', ''],
    'D' => ['BpfSectionD', 'BpfMontantHt', ''],
    'E' => ['BpfSectionE', 'BpfNombre', 'BpfHeures'],
    'F-1' => ['BpfSectionF1', 'BpfStagiaires', 'BpfHeuresStagiaires'],
    'F-2' => ['BpfSectionF2', 'BpfStagiaires', 'BpfHeuresStagiaires'],
    'F-3' => ['BpfSectionF3', 'BpfStagiaires', 'BpfHeuresStagiaires'],
    'F-4' => ['BpfSectionF4', 'BpfStagiaires', 'BpfHeuresStagiaires'],
    'G' => ['BpfSectionG', 'BpfStagiaires', 'BpfHeuresStagiaires'],
];
$current = null;
print '<div class="div-table-responsive"><table class="noborder centpercent">';
foreach ($rows as $row) {
    if ($row[0] !== $current) {
        $current = $row[0];
        [$title, $col1, $col2] = $sectiontitles[$current];
        print '<tr class="liste_titre"><td>' . $current . ' — ' . $langs->trans($title) . '</td>'
            . '<td class="right">' . $langs->trans($col1) . '</td><td class="right">' . ($col2 ? $langs->trans($col2) : '') . '</td></tr>';
        if ($current === 'D') {
            print '<tr><td colspan="3" class="opacitymedium small">' . $langs->trans('BpfSectionDHelp') . '</td></tr>';
        }
    }
    $istotal = in_array($row[1], [$t('Total'), $t('BpfC_total'), $t('BpfC_c2_total')], true);
    print '<tr class="oddeven"><td>' . ($istotal ? '<strong>' . dol_escape_htmltag($row[1]) . '</strong>' : dol_escape_htmltag($row[1])) . '</td>';
    $isamount = in_array($current, ['C', 'D'], true);
    $v1 = $row[2] === '' ? '<span class="opacitymedium">' . $langs->trans('BpfFromAccounting') . '</span>' : ($isamount ? price($row[2]) : dol_escape_htmltag((string) $row[2]));
    print '<td class="right">' . $v1 . '</td><td class="right">' . dol_escape_htmltag((string) $row[3]) . '</td></tr>';
}
print '</table></div>';

// Détail par stagiaire, pour contrôler l'origine des chiffres.
print '<br><details><summary style="cursor:pointer;">' . $langs->trans('BpfDetail') . ' (' . count($collector->details) . ')</summary>';
print '<table class="noborder centpercent"><tr class="liste_titre"><td>' . $langs->trans('Session') . ' / ' . $langs->trans('Lastname') . '</td>'
    . '<td>' . $langs->trans('BpfActivite') . '</td><td>' . $langs->trans('BpfFinancement') . '</td>'
    . '<td class="right">' . $langs->trans('BpfHeures') . '</td><td>' . $langs->trans('BpfSourceHeures') . '</td>'
    . '<td class="right">' . $langs->trans('BpfMontantHt') . '</td></tr>';
foreach ($collector->details as $d) {
    print '<tr class="oddeven"><td><a href="' . gestionformation_url('session_card.php') . '?id=' . $d['fk_session'] . '&action=editbpf&iid=' . $d['fk_inscription'] . '&token=' . newToken() . '#bpfform">' . dol_escape_htmltag($d['ref']) . '</a></td>';
    print '<td>' . $langs->trans('BpfActivite_' . $d['activite']) . '</td>';
    print '<td>' . ($d['financement'] ? $langs->trans('BpfFinancement_' . $d['financement']) : '') . '</td>';
    print '<td class="right">' . $h($d['heures']) . '</td><td class="opacitymedium">' . $langs->trans($d['source']) . '</td>';
    print '<td class="right">' . ($d['montant_ht'] !== null ? price($d['montant_ht']) : '') . '</td></tr>';
}
print '</table></details>';

llxFooter();
$db->close();
