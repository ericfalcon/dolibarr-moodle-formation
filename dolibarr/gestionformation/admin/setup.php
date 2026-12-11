<?php
/**
 * Page de configuration du module gestionformation :
 * URL de l'instance Moodle, token du service web, test de connexion
 * et téléchargement du plugin Moodle embarqué.
 */

$gf_dir = __DIR__;
$gf_levels = 2;
require __DIR__ . '/../inc/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
dol_include_once('/gestionformation/class/moodleapi.class.php');

global $db, $langs, $user, $conf;

$langs->loadLangs(['admin', 'gestionformation@gestionformation']);

if (!$user->admin) {
    accessforbidden();
}

$action = GETPOST('action', 'aZ09');

// Sauvegarde de la configuration.
if ($action == 'update') {
    $url = GETPOST('MOODLESYNC_URL', 'alpha');
    $token = GETPOST('MOODLESYNC_TOKEN', 'alpha');
    $nda = GETPOST('MOODLESYNC_NDA', 'alpha');
    $maxmails = (int) GETPOST('GESTIONFORMATION_MAIL_MAX_PER_MINUTE', 'int');

    dolibarr_set_const($db, 'MOODLESYNC_URL', $url, 'chaine', 0, '', $conf->entity);
    dolibarr_set_const($db, 'MOODLESYNC_TOKEN', $token, 'chaine', 0, '', $conf->entity);
    dolibarr_set_const($db, 'MOODLESYNC_NDA', $nda, 'chaine', 0, '', $conf->entity);
    // Global (entité 0) : la limite est celle du compte d'envoi, commune
    // à toute l'instance, comme le compteur de FormationMailThrottle.
    dolibarr_set_const($db, 'GESTIONFORMATION_MAIL_MAX_PER_MINUTE', $maxmails > 0 ? $maxmails : 25, 'chaine', 0, '', 0);
    dolibarr_set_const($db, 'GESTIONFORMATION_SIGNATURE_REQUIRED', GETPOST('GESTIONFORMATION_SIGNATURE_REQUIRED', 'int') ? 1 : 0, 'chaine', 0, '', $conf->entity);
    dolibarr_set_const($db, 'GESTIONFORMATION_LHEO_APPRENTISSAGE_KEY', trim(GETPOST('GESTIONFORMATION_LHEO_APPRENTISSAGE_KEY', 'alphanohtml')), 'chaine', 0, '', $conf->entity);

    setEventMessages($langs->trans('SetupSaved'), null);
    header('Location: setup.php');
    exit;
}

// Test de connexion : appel réel à local_dolibarrsync_get_platform_capabilities.
$capabilities = null;
$capabilitiesError = null;
if ($action == 'testconnection') {
    $moodleapi = new MoodleApi($db);
    $capabilities = $moodleapi->getPlatformCapabilities();
    if ($capabilities === false) {
        $capabilitiesError = $moodleapi->error;
    } else {
        // Persisté pour conditionner l'affichage des menus IOMAD (les
        // écrans Entreprises/Reporting ne doivent apparaître que si
        // IOMAD est réellement détecté sur l'instance connectée).
        dolibarr_set_const($db, 'MOODLESYNC_HAS_IOMAD', !empty($capabilities['has_iomad']) ? 1 : 0, 'chaine', 0, '', $conf->entity);
    }
}

$page_name = $langs->trans('GestionFormationSetup');
llxHeader('', $page_name);

// gestionformation_url() résout par défaut relativement au dossier de
// CE fichier (admin/) : on ajuste avec '../' puisque list.php est un
// niveau au-dessus.
gestionformation_breadcrumb([
    ['label' => $langs->trans('Formations'), 'url' => gestionformation_url('../list.php')],
    ['label' => $langs->trans('Setup'), 'url' => null],
]);

print load_fiche_titre($page_name, '', 'title_setup');

$manifestpath = __DIR__ . '/../moodle_plugin/version.json';
$manifest = file_exists($manifestpath) ? json_decode(file_get_contents($manifestpath), true) : null;

// Plugin Moodle : téléchargement direct depuis Dolibarr, en tête de page
// pour que l'administrateur n'ait pas à le chercher sur le serveur.
if ($manifest) {
    $moodleurl = rtrim(getDolGlobalString('MOODLESYNC_URL'), '/');
    print '<div class="info" style="margin-bottom: 15px;">';
    print '<strong>' . $langs->trans('MoodlePluginBoxTitle') . '</strong> — ' . $langs->trans('MoodlePluginBoxIntro');
    print '<div style="margin: 10px 0;"><a class="button" href="' . gestionformation_url('../moodle_plugin_download.php') . '">'
        . img_picto('', 'download', 'class="pictofixedwidth"') . $langs->trans('DownloadMoodlePlugin') . ' (v' . dol_escape_htmltag($manifest['version']) . ')</a>';
    if ($moodleurl !== '') {
        print ' <a class="button" href="' . dol_escape_htmltag($moodleurl . '/admin/tool/installaddon/index.php') . '" target="_blank" rel="noopener">'
            . $langs->trans('OpenMoodlePluginInstaller') . '</a>';
    }
    print '</div>';
    print '<ol style="margin: 0 0 0 20px;">';
    print '<li>' . $langs->trans('MoodlePluginInstallStep1') . '</li>';
    print '<li>' . $langs->trans('MoodlePluginInstallStep2') . '</li>';
    print '<li>' . $langs->trans('MoodlePluginInstallStep3') . '</li>';
    print '</ol></div>';
}

print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="update">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>' . $langs->trans('Parameter') . '</td><td>' . $langs->trans('Value') . '</td></tr>';

print '<tr class="oddeven"><td>' . $langs->trans('MoodleUrl') . '</td><td>';
print '<input type="text" name="MOODLESYNC_URL" class="minwidth400" value="' . dol_escape_htmltag(getDolGlobalString('MOODLESYNC_URL')) . '" placeholder="https://moodle.mondomaine.fr">';
print '</td></tr>';

print '<tr class="oddeven"><td>' . $langs->trans('MoodleToken') . '</td><td>';
print '<input type="password" name="MOODLESYNC_TOKEN" class="minwidth400" value="' . dol_escape_htmltag(getDolGlobalString('MOODLESYNC_TOKEN')) . '" autocomplete="new-password">';
print '</td></tr>';

print '<tr class="oddeven"><td>' . $langs->trans('NdaLabel') . ' <span class="opacitymedium">(' . $langs->trans('UsedForAttestations') . ')</span></td><td>';
print '<input type="text" name="MOODLESYNC_NDA" class="minwidth200" value="' . dol_escape_htmltag(getDolGlobalString('MOODLESYNC_NDA')) . '" placeholder="11 75 XXXXX 75">';
print '</td></tr>';

print '<tr class="oddeven"><td>' . $langs->trans('MailMaxPerMinute') . '<br><span class="opacitymedium small">' . $langs->trans('MailMaxPerMinuteHelp') . '</span></td><td>';
print '<input type="number" min="1" name="GESTIONFORMATION_MAIL_MAX_PER_MINUTE" class="width75" value="' . getDolGlobalInt('GESTIONFORMATION_MAIL_MAX_PER_MINUTE', 25) . '">';
print '</td></tr>';

print '<tr class="oddeven"><td>' . $langs->trans('SignatureRequiredSetting') . '<br><span class="opacitymedium small">' . $langs->trans('SignatureRequiredSettingHelp') . '</span></td><td>';
print '<input type="checkbox" name="GESTIONFORMATION_SIGNATURE_REQUIRED" value="1"' . (getDolGlobalInt('GESTIONFORMATION_SIGNATURE_REQUIRED', 1) ? ' checked' : '') . '>';
print '</td></tr>';

print '<tr class="oddeven"><td>' . $langs->trans('LheoApprentissageKey') . '<br><span class="opacitymedium small">' . $langs->trans('LheoApprentissageKeyHelp') . '</span></td><td>';
print '<input type="password" name="GESTIONFORMATION_LHEO_APPRENTISSAGE_KEY" class="minwidth400" value="' . dol_escape_htmltag(getDolGlobalString('GESTIONFORMATION_LHEO_APPRENTISSAGE_KEY')) . '" autocomplete="new-password">';
print '</td></tr>';

print '</table>';

print '<div class="center"><br><input type="submit" class="button button-save" value="' . $langs->trans('Save') . '"></div>';
print '</form>';

// Bloc de test de connexion / détection de capacités.
print '<br><div class="fichecenter">';
print '<h3>' . $langs->trans('TestConnection') . '</h3>';

print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="testconnection">';
print '<input type="submit" class="button" value="' . $langs->trans('TestConnection') . '">';
print '</form>';

if ($action == 'testconnection') {
    if ($capabilitiesError) {
        print '<div class="error" style="margin-top: 10px;">' . dol_escape_htmltag($capabilitiesError) . '</div>';
    } elseif (is_array($capabilities)) {
        print '<table class="noborder centpercent" style="margin-top: 10px;">';
        print '<tr class="oddeven"><td>' . $langs->trans('ConnectionSuccess') . '</td><td>'
            . ($capabilities['has_iomad'] ? $langs->trans('IomadDetected') : $langs->trans('IomadNotDetected'))
            . '</td></tr>';
        print '<tr class="oddeven"><td>Moodle</td><td>' . dol_escape_htmltag($capabilities['moodle_release']) . '</td></tr>';
        print '<tr class="oddeven"><td>' . $langs->trans('MoodlePluginVersion') . '</td><td>'
            . dol_escape_htmltag($capabilities['plugin_version']) . '</td></tr>';
        print '<tr class="oddeven"><td>Features</td><td>' . implode(', ', array_map('dol_escape_htmltag', $capabilities['features'])) . '</td></tr>';
        print '</table>';

        // Comparaison avec le plugin embarqué dans ce module. On ne peut
        // pas installer à distance (Moodle l'interdit à juste titre) :
        // on fournit le zip et le lien direct vers l'installateur Moodle.
        $installedbuild = (int) ($capabilities['plugin_version'] ?? 0);
        $embeddedbuild = (int) ($manifest['build'] ?? 0);
        if ($embeddedbuild > 0 && $installedbuild > 0 && $installedbuild < $embeddedbuild) {
            $moodleurl = rtrim(getDolGlobalString('MOODLESYNC_URL'), '/');
            print '<div class="warning" style="margin-top: 10px;">';
            print $langs->trans('MoodlePluginOutdated', dol_escape_htmltag($capabilities['plugin_version']), dol_escape_htmltag($manifest['version'] . ' (' . $embeddedbuild . ')'));
            print '<ol style="margin: 8px 0 0 20px;">';
            print '<li><a href="' . gestionformation_url('../moodle_plugin_download.php') . '">' . $langs->trans('MoodlePluginUpdateStep1', dol_escape_htmltag($manifest['version'])) . '</a></li>';
            print '<li><a href="' . dol_escape_htmltag($moodleurl . '/admin/tool/installaddon/index.php') . '" target="_blank" rel="noopener">' . $langs->trans('MoodlePluginUpdateStep2') . '</a></li>';
            print '<li>' . $langs->trans('MoodlePluginUpdateStep3') . '</li>';
            print '</ol></div>';
        } elseif ($embeddedbuild > 0 && $installedbuild >= $embeddedbuild) {
            print '<div class="ok" style="margin-top: 10px;">' . $langs->trans('MoodlePluginUpToDate') . '</div>';
        }
    }
}

print '<p style="margin-top: 15px;">';
if ($manifest) {
    print '<a class="button" href="' . gestionformation_url('../moodle_plugin_download.php') . '">' . $langs->trans('DownloadMoodlePlugin') . ' (v' . dol_escape_htmltag($manifest['version']) . ')</a>';
} else {
    print $langs->trans('DownloadMoodlePlugin') . ' — <em>(manifest introuvable)</em>';
}
print '</p>';
print '</div>';

// Notice pas-à-pas de création du token Moodle, pour ne pas dépendre
// d'une documentation externe. Affichée directement dans l'écran de config.
print '<br><div class="fichecenter">';
print '<h3>' . $langs->trans('HowToCreateMoodleToken') . '</h3>';
print '<ol>';
print '<li>' . $langs->trans('TokenStep1') . '</li>';
print '<li>' . $langs->trans('TokenStep2') . '</li>';
print '<li>' . $langs->trans('TokenStep3') . '</li>';
print '<li>' . $langs->trans('TokenStep3b') . '</li>';
print '<li>' . $langs->trans('TokenStep4') . '</li>';
print '<li>' . $langs->trans('TokenStep5') . '</li>';
print '<li>' . $langs->trans('TokenStep6') . '</li>';
print '<li>' . $langs->trans('TokenStep7') . '</li>';
print '</ol>';
print '</div>';

llxFooter();
$db->close();
