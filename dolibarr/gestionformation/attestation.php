<?php
/**
 * Génère une attestation (entrée ou fin de formation) au format PDF
 * pour une inscription donnée, et la propose au téléchargement direct.
 *
 * La construction du PDF est factorisée dans class/attestationbuilder.class.php,
 * partagée avec la génération automatique (FormationCronJobs::sendAttestations()).
 * Ce fichier reste un simple point d'entrée "téléchargement manuel à la demande" —
 * toujours disponible, indépendamment de ce que l'automatisation a déjà envoyé.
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

$pdf = AttestationBuilder::build($db, $langs, $mysoc, $conf, $inscription, $session, $formation, $type);

$fullname = trim($inscription->firstname . ' ' . $inscription->lastname);
$filename = ($type == 'entree' ? 'attestation_entree_' : 'attestation_fin_') . dol_sanitizeFileName($fullname) . '.pdf';
$pdf->Output($filename, 'D');

$db->close();
