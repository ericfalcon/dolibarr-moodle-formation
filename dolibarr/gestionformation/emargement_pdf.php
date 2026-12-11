<?php
/**
 * Feuille d'émargement PDF d'une séance (?seance=ID) ou de toutes les
 * séances présentielles d'une session (?session=ID).
 *
 * Collecte les données (participants, émargements, signatures,
 * signature du formateur) puis délègue la mise en page à
 * EmargementPdfBuilder, qui ne lit pas la base.
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/formationsession.class.php');
dol_include_once('/gestionformation/class/formationseance.class.php');
dol_include_once('/gestionformation/class/formationinscription.class.php');
dol_include_once('/gestionformation/class/formationemargement.class.php');
dol_include_once('/gestionformation/class/emargementpdfbuilder.class.php');

global $db, $langs, $user, $conf, $mysoc;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$seanceobj = new FormationSeance($db);
$session = new FormationSession($db);
$seances = [];

if (GETPOST('seance', 'int')) {
    if ($seanceobj->fetch(GETPOST('seance', 'int')) <= 0) {
        accessforbidden();
    }
    $session->fetch($seanceobj->fk_session);
    $seances = [$seanceobj];
} elseif ($session->fetch(GETPOST('session', 'int')) > 0) {
    $seances = $seanceobj->fetchAllForSession($session->id);
} else {
    accessforbidden();
}
// Les séances distancielles sont justifiées par les journaux Moodle,
// pas par une feuille signée.
$seances = array_values(array_filter($seances, function ($s) {
    return $s->type_seance != 'distanciel_synchrone';
}));
if (empty($seances)) {
    setEventMessages($langs->trans('NoPresentielSeance'), null, 'warnings');
    header('Location: ' . gestionformation_url('session_card.php') . '?id=' . (int) $session->id);
    exit;
}

$formation = new Formation($db);
$formation->fetch($session->fk_formation);
$inscriptions = (new FormationInscription($db))->fetchAllForSession($session->id);

$t = function ($key) use ($langs) {
    return $langs->transnoentitiesnoconv($key);
};
$labels = [];
foreach (EmargementPdfBuilder::LABEL_KEYS as $key) {
    $labels[$key] = $t('EmargementPdf_' . $key);
}

$doc = [
    'organisme' => [
        'name'  => !empty($mysoc->name) ? $mysoc->name : getDolGlobalString('MAIN_INFO_SOCIETE_NOM'),
        'siret' => !empty($mysoc->idprof1) ? $mysoc->idprof1 : '',
        'nda'   => getDolGlobalString('MOODLESYNC_NDA'),
    ],
    'formation' => $formation->label,
    'session'   => $session->ref,
    'labels'    => $labels,
    'seances'   => [],
];

$emargementobj = new FormationEmargement($db);
$usercache = [];
$username = function ($userid) use ($db, &$usercache) {
    if (empty($userid)) {
        return '';
    }
    if (!isset($usercache[$userid])) {
        $u = new User($db);
        $usercache[$userid] = $u->fetch($userid) > 0 ? $u->getFullName($GLOBALS['langs']) : '';
    }
    return $usercache[$userid];
};

foreach ($seances as $seance) {
    $emargements = $emargementobj->fetchAllForSeance($seance->id);
    $signatures = $emargementobj->fetchSignaturesForSeance($seance->id);

    $participants = [];
    foreach ($inscriptions as $insc) {
        if ($insc->statut == 'abandon' && !isset($emargements[$insc->id])) {
            continue;
        }
        $em = $emargements[$insc->id] ?? null;
        $sig = $signatures[$insc->id] ?? null;
        if (!$em) {
            $mode = 'absent';
        } elseif ($sig) {
            $mode = $em->methode == 'qrcode' ? 'distant' : 'surplace';
        } else {
            $mode = 'coche';
        }
        $participants[] = [
            'nom'    => trim($insc->lastname . ' ' . $insc->firstname),
            'mode'   => $mode,
            'date'   => $em ? dol_print_date($em->date_heure_signature, 'dayhour') : '',
            'png'    => $sig ? $sig['png'] : null,
            'sha256' => $sig ? $sig['sha256'] : null,
        ];
    }

    $formateursig = $seance->fetchFormateurSignature();
    $doc['seances'][] = [
        'date'      => dol_print_date($seance->date_seance, 'daytext'),
        'horaire'   => trim(substr((string) $seance->heure_debut, 0, 5) . ' - ' . substr((string) $seance->heure_fin, 0, 5), ' -'),
        'lieu'      => (string) $seance->lieu,
        'formateur' => $username($seance->fk_formateur) ?: ($formateursig ? $username($formateursig['fk_user']) : ''),
        'formateur_signature' => $formateursig ? [
            'png'    => $formateursig['png'],
            'sha256' => $formateursig['sha256'],
            'date'   => dol_print_date($formateursig['date'], 'dayhour'),
        ] : null,
        'participants' => $participants,
    ];
}

$pdf = EmargementPdfBuilder::build($doc);
$filename = dol_sanitizeFileName('emargement_' . $session->ref . (count($seances) === 1 ? '_' . dol_print_date($seances[0]->date_seance, '%Y%m%d') : '') . '.pdf');
$pdf->Output($filename, 'I');
