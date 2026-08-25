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

global $db, $langs, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

// Tolérance avant/après le créneau déclaré de la séance. Choix par
// défaut assumé faute d'exigence stricte définie au cahier des charges
// (section 5.4, question restée ouverte) — ajustable ici si besoin.
// Cette valeur est dupliquée dans le texte d'aide de emargement.php
// (ShowSelfCheckinLinks) : la garder synchronisée si modifiée.
const GF_QRCODE_TOLERANCE_MINUTES = 30;

$seanceid = GETPOST('seance', 'int');
$token = GETPOST('token', 'alpha');
$action = GETPOST('action', 'aZ09');

$seance = new FormationSeance($db);
$inscription = new FormationInscription($db);

$error = null;
$success = false;
$alreadydone = false;

if ($seance->fetch($seanceid) <= 0) {
    $error = 'LinkInvalid';
} else {
    $found = $inscription->fetchByToken($token);
    if (!$found || $found->fk_session != $seance->fk_session) {
        $error = 'LinkInvalid';
    } else {
        $inscription = $found;

        // Fenêtre horaire : date de la séance ± tolérance. Si aucune
        // heure n'est renseignée sur la séance, on autorise toute la
        // journée de la date déclarée.
        $now = dol_now();
        // dol_getdate() plutôt que date() natif : cf. correctif identique
        // dans emargement.php (écart de fuseau horaire constaté le 25/08).
        $seancedateparts = dol_getdate($seance->date_seance);
        $daystart = dol_mktime(0, 0, 0, $seancedateparts['mon'], $seancedateparts['mday'], $seancedateparts['year']);
        $windowstart = $daystart - (GF_QRCODE_TOLERANCE_MINUTES * 60);
        $windowend = $daystart + 86400 + (GF_QRCODE_TOLERANCE_MINUTES * 60);

        if ($seance->heure_debut) {
            [$hh, $mm] = array_map('intval', explode(':', $seance->heure_debut));
            $windowstart = $daystart + ($hh * 3600) + ($mm * 60) - (GF_QRCODE_TOLERANCE_MINUTES * 60);
        }
        if ($seance->heure_fin) {
            [$hh, $mm] = array_map('intval', explode(':', $seance->heure_fin));
            $windowend = $daystart + ($hh * 3600) + ($mm * 60) + (GF_QRCODE_TOLERANCE_MINUTES * 60);
        }

        if ($now < $windowstart || $now > $windowend) {
            $error = 'OutsideWindow';
            $debugwindowstart = $windowstart;
            $debugwindowend = $windowend;
            $debugnow = $now;
        } else {
            $existingemargements = (new FormationEmargement($db))->fetchAllForSeance($seance->id);
            if (isset($existingemargements[$inscription->id])) {
                $alreadydone = true;
            } elseif ($action == 'confirm') {
                $emargement = new FormationEmargement($db);
                $emargement->fk_seance = $seance->id;
                $emargement->fk_inscription = $inscription->id;
                $emargement->methode = 'qrcode';
                $emargement->ip_signature = $_SERVER['REMOTE_ADDR'] ?? null;

                // Utilisateur anonyme fourni par main.inc.php même en
                // NOLOGIN (id=0) : pas besoin d'en instancier un autre.
                global $user;

                if ($emargement->create($user) > 0) {
                    $success = true;
                    if ($inscription->statut == 'inscrit') {
                        $inscription->statut = 'present';
                        $inscription->update($user);
                    }
                } else {
                    $error = 'TechnicalError';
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
</style>
</head>
<body>
<?php if ($error == 'LinkInvalid'): ?>
  <div class="box err"><?php echo $langs->trans('QrLinkInvalid'); ?></div>
<?php elseif ($error == 'OutsideWindow'): ?>
  <div class="box err">
    <?php echo $langs->trans('QrOutsideWindow'); ?>
    <p style="font-size:0.85em; margin-top:10px;">
      <?php echo $langs->trans('QrWindowDebug',
        dol_print_date($debugwindowstart, 'dayhour'),
        dol_print_date($debugwindowend, 'dayhour'),
        dol_print_date($debugnow, 'dayhour')
      ); ?>
    </p>
  </div>
<?php elseif ($error == 'TechnicalError'): ?>
  <div class="box err"><?php echo $langs->trans('QrTechnicalError'); ?></div>
<?php elseif ($success): ?>
  <div class="box ok"><?php echo $langs->trans('QrSuccess', dol_escape_htmltag($inscription->firstname)); ?></div>
<?php elseif ($alreadydone): ?>
  <div class="box info"><?php echo $langs->trans('QrAlreadyDone', dol_escape_htmltag($inscription->firstname)); ?></div>
<?php else: ?>
  <div class="box info">
    <p><?php echo $langs->trans('QrConfirmPrompt', dol_escape_htmltag($inscription->firstname)); ?></p>
    <form method="POST">
      <input type="hidden" name="seance" value="<?php echo (int) $seance->id; ?>">
      <input type="hidden" name="token" value="<?php echo dol_escape_htmltag($token); ?>">
      <input type="hidden" name="action" value="confirm">
      <button type="submit"><?php echo $langs->trans('QrConfirmButton'); ?></button>
    </form>
  </div>
<?php endif; ?>
</body>
</html>
