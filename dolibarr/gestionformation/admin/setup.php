<?php
/**
 * Page de configuration du module gestionformation :
 * URL de l'instance Moodle, token du service web, test de connexion
 * et téléchargement du plugin Moodle embarqué.
 */

require '../../../main.inc.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';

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

    dolibarr_set_const($db, 'MOODLESYNC_URL', $url, 'chaine', 0, '', $conf->entity);
    dolibarr_set_const($db, 'MOODLESYNC_TOKEN', $token, 'chaine', 0, '', $conf->entity);

    setEventMessages($langs->trans('SetupSaved'), null);
    header('Location: setup.php');
    exit;
}

$page_name = $langs->trans('GestionFormationSetup');
llxHeader('', $page_name);

print load_fiche_titre($page_name, '', 'title_setup');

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

print '</table>';

print '<div class="center"><br><input type="submit" class="button button-save" value="' . $langs->trans('Save') . '"></div>';
print '</form>';

// Bloc de test de connexion / détection de capacités.
// L'appel réel à local_dolibarrsync_get_platform_capabilities et le
// téléchargement versionné du plugin seront branchés dans une itération
// suivante (classe class/moodleapi.class.php à écrire).
print '<br><div class="fichecenter">';
print '<h3>' . $langs->trans('TestConnection') . '</h3>';
print '<p>' . $langs->trans('DownloadMoodlePlugin') . ' — <em>(à venir : bouton de test + zip embarqué)</em></p>';
print '</div>';

llxFooter();
$db->close();
