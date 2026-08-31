<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');
require_once($CFG->dirroot . '/local/dolibarrsync/lib.php');

/**
 * Calcule un temps de connexion pour une journée donnée, à partir des
 * logs Moodle réels (mdl_logstore_standard_log), regroupés en sessions
 * d'activité séparées par des silences de plus de 20 minutes (cf.
 * local_dolibarrsync_compute_session_stats dans lib.php) — pas une
 * simple amplitude premier/dernier événement, qui surestimait
 * grossièrement dès qu'il y avait un long silence dans la journée.
 *
 * Nécessite que le plugin de journalisation standard (logstore_standard)
 * soit actif ; sinon retourne found=true avec 0 événement.
 */
class get_daily_connection_time extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([
            'courseid'  => new \external_value(PARAM_INT, 'ID du cours Moodle'),
            'useremail' => new \external_value(PARAM_EMAIL, 'E-mail du participant'),
            'date'      => new \external_value(PARAM_INT, 'Timestamp Unix de la journée à analyser (0 = aujourd\'hui, serveur Moodle)', VALUE_DEFAULT, 0),
        ]);
    }

    public static function execute($courseid, $useremail, $date = 0) {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), compact('courseid', 'useremail', 'date'));

        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('report/completion:view', $context);

        $user = $DB->get_record('user', ['email' => $params['useremail'], 'deleted' => 0]);
        if (!$user) {
            return ['found' => false, 'eventcount' => 0, 'sessioncount' => 0, 'totalseconds' => 0, 'firstaccess' => 0, 'lastaccess' => 0];
        }

        $daystart = $params['date'] > 0 ? usergetmidnight($params['date']) : usergetmidnight(time());
        $dayend = $daystart + 86400;

        $sql = "SELECT timecreated
                  FROM {logstore_standard_log}
                 WHERE userid = :userid AND courseid = :courseid
                   AND timecreated >= :daystart AND timecreated < :dayend
              ORDER BY timecreated ASC";
        $timestamps = $DB->get_fieldset_sql($sql, [
            'userid' => $user->id,
            'courseid' => $params['courseid'],
            'daystart' => $daystart,
            'dayend' => $dayend,
        ]);

        $threshold = ((int) (get_config('local_dolibarrsync', 'inactivitythreshold') ?: 20)) * 60;
        $stats = local_dolibarrsync_compute_session_stats($timestamps, $threshold);

        return [
            'found'        => true,
            'eventcount'   => $stats['eventcount'],
            'sessioncount' => $stats['sessioncount'],
            'totalseconds' => $stats['totalseconds'],
            'firstaccess'  => $stats['firstaccess'],
            'lastaccess'   => $stats['lastaccess'],
        ];
    }

    public static function execute_returns() {
        return new \external_single_structure([
            'found'        => new \external_value(PARAM_BOOL, 'Utilisateur trouvé sur cette instance'),
            'eventcount'   => new \external_value(PARAM_INT, 'Nombre d\'événements de log ce jour-là sur ce cours'),
            'sessioncount' => new \external_value(PARAM_INT, 'Nombre de sessions d\'activité détectées (silences > 20 min = coupure)'),
            'totalseconds' => new \external_value(PARAM_INT, 'Somme des durées des sessions d\'activité détectées (secondes)'),
            'firstaccess'  => new \external_value(PARAM_INT, 'Timestamp Unix du premier événement du jour (0 si aucun)'),
            'lastaccess'   => new \external_value(PARAM_INT, 'Timestamp Unix du dernier événement du jour (0 si aucun)'),
        ]);
    }
}
