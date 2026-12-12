<?php
// Configure le service web Dolibarr comme le décrit l'écran de configuration du module.
define('CLI_SCRIPT', true);
require($argv[1] . '/config.php');
require_once($CFG->dirroot . '/course/lib.php');
global $DB;
set_config('enablewebservices', 1);
set_config('webserviceprotocols', 'rest');
set_config('suspendidleaccounts', 1, 'local_dolibarrsync');
$service = $DB->get_record('external_services', ['shortname' => 'dolibarrsync'], '*', MUST_EXIST);
$DB->set_field('external_services', 'enabled', 1, ['id' => $service->id]);
// Compte dédié + rôle système avec les 5 capacités documentées.
$user = $DB->get_record('user', ['username' => 'dolibarr_sync']);
if (!$user) {
    $u = (object) ['username' => 'dolibarr_sync', 'password' => 'Sync1234!x', 'firstname' => 'Dolibarr', 'lastname' => 'Sync',
        'email' => 'sync@example.com', 'auth' => 'manual', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id];
    $u->id = \local_dolibarrsync\compat::create_user($u);
    $user = $DB->get_record('user', ['id' => $u->id]);
}
$roleid = $DB->get_field('role', 'id', ['shortname' => 'dolibarrsync']);
if (!$roleid) {
    $roleid = create_role('Dolibarr sync', 'dolibarrsync', '');
    set_role_contextlevels($roleid, [CONTEXT_SYSTEM]);
    $sys = context_system::instance();
    foreach (['moodle/course:view', 'enrol/manual:enrol', 'report/completion:view', 'moodle/course:managegroups', 'webservice/rest:use'] as $cap) {
        assign_capability($cap, CAP_ALLOW, $roleid, $sys->id, true);
    }
    role_assign($roleid, $user->id, $sys->id);
}
if (!$DB->record_exists('external_services_users', ['externalserviceid' => $service->id, 'userid' => $user->id])) {
    $DB->insert_record('external_services_users', (object) ['externalserviceid' => $service->id, 'userid' => $user->id, 'timecreated' => time()]);
}
$token = $DB->get_field('external_tokens', 'token', ['userid' => $user->id, 'externalserviceid' => $service->id]);
if (!$token) {
    $token = \core_external\util::generate_token(EXTERNAL_TOKEN_PERMANENT, $service, $user->id, context_system::instance());
}
$course = $DB->get_record('course', ['shortname' => 'EXCEL-E']);
if (!$course) {
    $course = create_course((object) ['fullname' => 'Excel avancé (e-learning)', 'shortname' => 'EXCEL-E', 'category' => 1,
        'enablecompletion' => 1]);
}
echo "MOODLE_TOKEN=$token\nMOODLE_COURSE={$course->id}\n";
