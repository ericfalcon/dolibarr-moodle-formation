<?php
/**
 * Émargement self-service : le participant ouvre son lien personnel
 * (token unique, cf. cahier des charges section 5.4) et confirme sa
 * présence lui-même, sans compte Dolibarr.
 *
 * Sécurité : NOLOGIN volontaire (page publique), mais le token fait
 * office de secret d'accès — long, aléatoire, non deviné, à usage
 * unique par inscription. Fenêtre horaire appliquée : hors du créneau
 * de la séance (± tolérance), la confirmation est refusée.
 */

if (!defined('NOLOGIN')) {
    define('NOLOGIN', 1);
}
if (!defined('NOCSRFCHECK')) {
    define('NOCSRFCHECK', 1); // lien ouvert depuis un appareil externe, sans session Dolibarr
}

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/formationseance.class.php');
dol_include_once('/gestionformation/class/formationsession.class.php');
dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/formationinscription.class.php');
dol_include_once('/gestionformation/class/formationemargement.class.php');
dol_include_once('/gestionformation/class/selfcheckinwindow.class.php');
dol_include_once('/gestionformation/class/formationsignature.class.php');

global $db, $langs, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

// Tolérance avant/après le créneau déclaré de la séance. Choix par
// défaut assumé faute d'exigence stricte définie au cahier des charges
// (section 5.4, question restée ouverte) — ajustable ici si besoin.
// Cette valeur est dupliquée dans le texte d'aide de emargement.php
// (ShowSelfCheckinLinks) : la garder synchronisée si modifiée.
const GF_QRCODE_TOLERANCE_MINUTES = 30;

// Version du script de signature (contournement du cache navigateur).
const GF_SIGNATUREPAD_VERSION = '1';

$seanceid = GETPOST('seance', 'int');
$token = GETPOST('token', 'alpha');
$action = GETPOST('action', 'aZ09');

$seance = new FormationSeance($db);
$inscription = new FormationInscription($db);

$error = null;
$success = false;
$alreadydone = false;
$signatureerror = null;

// Signature manuscrite obligatoire par défaut (réglage du module) : la
// simple confirmation reste possible si l'organisme la désactive.
$signaturerequired = getDolGlobalInt('GESTIONFORMATION_SIGNATURE_REQUIRED', 1) === 1;

if ($seance->fetch($seanceid) <= 0) {
    $error = 'LinkInvalid';
} else {
    $found = $inscription->fetchByToken($token);
    if (!$found || $found->fk_session != $seance->fk_session) {
        $error = 'LinkInvalid';
    } else {
        $inscription = $found;

        // Créneau : date de la séance ± tolérance, toute la journée si
        // aucune heure n'est renseignée (cf. FormationSelfCheckinWindow).
        [$windowstart, $windowend] = FormationSelfCheckinWindow::compute(
            (int) $seance->date_seance,
            $seance->heure_debut,
            $seance->heure_fin,
            GF_QRCODE_TOLERANCE_MINUTES
        );

        $now = dol_now(); // timestamp Unix "brut", correct par construction (indépendant du fuseau)

        if (!FormationSelfCheckinWindow::isOpen($now, [$windowstart, $windowend])) {
            $error = 'OutsideWindow';
        } else {
            $existingemargements = (new FormationEmargement($db))->fetchAllForSeance($seance->id);
            if (isset($existingemargements[$inscription->id])) {
                $alreadydone = true;
            } elseif ($action == 'confirm') {
                $signature = new FormationSignature();
                $signaturedata = GETPOST('signature', 'none');
                $hassignature = $signaturedata !== '' && $signature->validate($signaturedata);
                if ($signaturedata !== '' && !$hassignature) {
                    $signatureerror = $signature->error;
                } elseif ($signaturerequired && !$hassignature) {
                    $signatureerror = 'SignatureRequired';
                }
            }
            if ($action == 'confirm' && !$alreadydone && $signatureerror === null) {
                // INSERT SQL direct plutôt que FormationEmargement::create() :
                // le passage par CommonObject::createCommon() a échoué sur
                // fk_user_creat malgré deux correctifs successifs ($user->id
                // puis fixation directe de la propriété), sans qu'on puisse
                // observer la cause exacte sans accès de debug en direct au
                // serveur. Un INSERT explicite élimine toute ambiguïté sur
                // ce que Dolibarr fait en interne pour ce cas précis
                // (création anonyme depuis une page publique NOLOGIN).
                $ip = $_SERVER['REMOTE_ADDR'] ?? null;
                $useragent = isset($_SERVER['HTTP_USER_AGENT']) ? dol_trunc($_SERVER['HTTP_USER_AGENT'], 255, 'right', 'UTF-8', 1) : null;
                $sqlinsert = 'INSERT INTO ' . MAIN_DB_PREFIX . 'formation_emargement';
                $sqlinsert .= ' (entity, fk_seance, fk_inscription, date_heure_signature, methode, ip_signature, fk_user_creat,';
                $sqlinsert .= ' signature_png, signature_sha256, user_agent)';
                $sqlinsert .= ' VALUES (';
                $sqlinsert .= (int) $conf->entity . ', ';
                $sqlinsert .= (int) $seance->id . ', ';
                $sqlinsert .= (int) $inscription->id . ', ';
                $sqlinsert .= "'" . $db->idate(dol_now()) . "', ";
                $sqlinsert .= "'qrcode', ";
                $sqlinsert .= ($ip ? "'" . $db->escape($ip) . "'" : 'NULL') . ', ';
                $sqlinsert .= '0, ';
                $sqlinsert .= ($hassignature ? "'" . $db->escape($signature->base64) . "'" : 'NULL') . ', ';
                $sqlinsert .= ($hassignature ? "'" . $db->escape($signature->sha256) . "'" : 'NULL') . ', ';
                $sqlinsert .= ($useragent ? "'" . $db->escape($useragent) . "'" : 'NULL') . ')';

                $resqlinsert = $db->query($sqlinsert);
                if ($resqlinsert) {
                    $success = true;
                    if ($inscription->statut == 'inscrit') {
                        $sqlupdate = 'UPDATE ' . MAIN_DB_PREFIX . 'formation_inscription';
                        $sqlupdate .= " SET statut = 'present' WHERE rowid = " . (int) $inscription->id;
                        $db->query($sqlupdate);
                    }
                } else {
                    // Détail SQL consigné côté serveur uniquement : jamais
                    // affiché sur cette page publique (fuite d'informations
                    // sur la structure de la base).
                    $error = 'TechnicalError';
                    dol_syslog('gestionformation emargement_public: échec INSERT émargement (séance ' . (int) $seance->id . ', inscription ' . (int) $inscription->id . ') : ' . $db->lasterror(), LOG_ERR);
                }
            }
        }
    }
}

// Page minimaliste, sans le layout complet Dolibarr (llxHeader), car
// destinée à s'afficher sur le téléphone du participant.
header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo $langs->trans('Emargement'); ?></title>
<style>
  body { font-family: Arial, sans-serif; max-width: 480px; margin: 40px auto; padding: 20px; text-align: center; }
  .box { border-radius: 8px; padding: 24px; }
  .ok { background: #e6f4ea; color: #1e7e34; }
  .err { background: #fde8e8; color: #b02a2a; }
  .info { background: #eef3fb; color: #234; }
  button { font-size: 1.1em; padding: 12px 24px; border-radius: 6px; border: none; background: #331E6D; color: white; cursor: pointer; margin-top: 16px; }
  .gf-pad { margin-top: 12px; text-align: left; }
  .gf-pad canvas { display: block; width: 100%; height: 180px; background: #fff; border: 2px dashed #8a8fb0; border-radius: 6px; touch-action: none; }
  .gf-pad.gf-signed canvas { border-style: solid; border-color: #331E6D; }
  .gf-pad.gf-signature-missing canvas { border-color: #b02a2a; }
  .gf-pad .gf-hint { font-size: 0.85em; color: #555; margin: 6px 0 0; }
  .gf-pad .gf-missing { display: none; color: #b02a2a; font-size: 0.9em; margin: 6px 0 0; }
  .gf-pad.gf-signature-missing .gf-missing { display: block; }
  button.gf-secondary { background: #e4e6f0; color: #234; font-size: 0.9em; padding: 8px 14px; margin-top: 8px; }
</style>
</head>
<body>
<?php if ($error == 'LinkInvalid'): ?>
  <div class="box err"><?php echo $langs->trans('QrLinkInvalid'); ?></div>
<?php elseif ($error == 'OutsideWindow'): ?>
  <div class="box err">
    <?php echo $langs->trans('QrOutsideWindow'); ?>
    <p style="font-size:0.85em; margin-top:10px;">
      <?php echo $langs->trans('QrWindowInfo',
        dol_print_date($windowstart, 'dayhour'),
        dol_print_date($windowend, 'dayhour')
      ); ?>
    </p>
  </div>
<?php elseif ($error == 'TechnicalError'): ?>
  <div class="box err">
    <?php echo $langs->trans('QrTechnicalError'); ?>
  </div>
<?php elseif ($success): ?>
  <div class="box ok"><?php echo $langs->trans('QrSuccess', dol_escape_htmltag($inscription->firstname)); ?></div>
<?php elseif ($alreadydone): ?>
  <div class="box info"><?php echo $langs->trans('QrAlreadyDone', dol_escape_htmltag($inscription->firstname)); ?></div>
<?php else: ?>
  <div class="box info">
    <p><?php echo $langs->trans('QrConfirmPrompt', dol_escape_htmltag($inscription->firstname)); ?></p>
    <?php if ($signatureerror): ?>
      <p style="color:#b02a2a;"><?php echo $langs->trans($signatureerror); ?></p>
    <?php endif; ?>
    <form method="POST">
      <input type="hidden" name="seance" value="<?php echo (int) $seance->id; ?>">
      <input type="hidden" name="token" value="<?php echo dol_escape_htmltag($token); ?>">
      <input type="hidden" name="action" value="confirm">
      <?php if ($signaturerequired): ?>
        <div class="gf-pad" data-gf-signature>
          <canvas aria-label="<?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('SignHere')); ?>"></canvas>
          <input type="hidden" name="signature" value="">
          <p class="gf-hint"><?php echo $langs->trans('SignHereHelp'); ?></p>
          <p class="gf-missing"><?php echo $langs->trans('SignatureRequired'); ?></p>
          <button type="button" class="gf-secondary" data-gf-clear><?php echo $langs->trans('SignatureClear'); ?></button>
        </div>
      <?php endif; ?>
      <button type="submit"><?php echo $langs->trans($signaturerequired ? 'QrSignAndConfirmButton' : 'QrConfirmButton'); ?></button>
    </form>
  </div>
  <?php if ($signaturerequired): ?>
    <script src="js/signaturepad.js?v=<?php echo dol_escape_htmltag(GF_SIGNATUREPAD_VERSION); ?>"></script>
  <?php endif; ?>
<?php endif; ?>
</body>
</html>
