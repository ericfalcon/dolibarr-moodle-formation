<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');
require_once($CFG->dirroot . '/enrol/manual/lib.php');

/**
 * Suspend (jamais ne supprime) les inscriptions manuelles dont la date
 * de fin (timeend) est dépassée et encore actives — une suppression
 * pure et simple de l'inscription est une mauvaise pratique côté
 * Moodle (risque de problèmes de base de données ultérieurs, cf.
 * discussion du 27/08) ; la suspension est réversible et propre.
 *
 * Ne fait rien de plus que suspendre côté Moodle : ne touche jamais
 * aux tables du module Dolibarr — c'est au cron Dolibarr
 * (scripts/sync_check.php) de mettre à jour ses propres statuts
 * d'inscription à partir de ses propres dates de session.
 */
class suspend_expired_enrolments extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([]);
    }

    public static function execute() {
        global $DB;

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('enrol/manual:enrol', $context);

        $sql = "SELECT ue.id, ue.userid, ue.enrolid, e.courseid
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
                 WHERE e.enrol = 'manual'
                   AND ue.timeend > 0
                   AND ue.timeend < :now
                   AND ue.status = 0";
        $expired = $DB->get_records_sql($sql, ['now' => time()]);

        $manualplugin = enrol_get_plugin('manual');
        $suspendedcount = 0;

        foreach ($expired as $row) {
            $instance = $DB->get_record('enrol', ['id' => $row->enrolid]);
            if (!$instance) {
                continue;
            }
            $manualplugin->update_user_enrol($instance, $row->userid, ENROL_USER_SUSPENDED);
            $suspendedcount++;
        }

        return ['suspendedcount' => $suspendedcount];
    }

    public static function execute_returns() {
        return new \external_single_structure([
            'suspendedcount' => new \external_value(PARAM_INT, 'Nombre d\'inscriptions manuelles suspendues'),
        ]);
    }
}
