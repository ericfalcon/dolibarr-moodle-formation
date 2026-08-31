<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');
require_once($CFG->dirroot . '/local/dolibarrsync/lib.php');

/**
 * Cumule un temps de connexion sur une période donnée (ex. toute la
 * durée d'une session), à partir des logs Moodle réels regroupés en
 * sessions d'activité (cf. local_dolibarrsync_compute_session_stats
 * dans lib.php — silences de plus de 20 minutes = coupure), utile pour
 * justifier un volume d'heures auprès d'un financeur de formation.
 *
 * C'est une estimation basée sur l'ensemble des actions journalisées
 * par Moodle (mdl_logstore_standard_log), pas une mesure de temps de
 * travail effectif garantie au sens strict — mais nettement plus fiable
 * qu'une simple amplitude premier/dernier événement sur toute la période.
 */
class get_total_connection_time extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([
            'courseid'  => new \external_value(PARAM_INT, 'ID du cours Moodle'),
            'useremail' => new \external_value(PARAM_EMAIL, 'E-mail du participant'),
            'datestart' => new \external_value(PARAM_INT, 'Timestamp Unix de début de période'),
            'dateend'   => new \external_value(PARAM_INT, 'Timestamp Unix de fin de période (0 = maintenant)', VALUE_DEFAULT, 0),
        ]);
    }

    public static function execute($courseid, $useremail, $datestart, $dateend = 0) {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), compact('courseid', 'useremail', 'datestart', 'dateend'));

        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('report/completion:view', $context);

        $user = $DB->get_record('user', ['email' => $params['useremail'], 'deleted' => 0]);
        if (!$user) {
            return ['found' => false, 'totalseconds' => 0, 'sessioncount' => 0, 'activedays' => 0, 'eventcount' => 0, 'firstaccess' => 0, 'lastaccess' => 0];
        }

        $dateend = $params['dateend'] > 0 ? $params['dateend'] : time();

        $sql = "SELECT timecreated
                  FROM {logstore_standard_log}
                 WHERE userid = :userid AND courseid = :courseid
                   AND timecreated >= :datestart AND timecreated < :dateend
              ORDER BY timecreated ASC";
        $timestamps = $DB->get_fieldset_sql($sql, [
            'userid' => $user->id,
            'courseid' => $params['courseid'],
            'datestart' => $params['datestart'],
            'dateend' => $dateend,
        ]);

        $threshold = ((int) (get_config('local_dolibarrsync', 'inactivitythreshold') ?: 20)) * 60;
        $stats = local_dolibarrsync_compute_session_stats($timestamps, $threshold);

        return [
            'found'        => true,
            'totalseconds' => $stats['totalseconds'],
            'sessioncount' => $stats['sessioncount'],
            'activedays'   => $stats['activedays'],
            'eventcount'   => $stats['eventcount'],
            'firstaccess'  => $stats['firstaccess'],
            'lastaccess'   => $stats['lastaccess'],
        ];
    }

    public static function execute_returns() {
        return new \external_single_structure([
            'found'        => new \external_value(PARAM_BOOL, 'Utilisateur trouvé sur cette instance'),
            'totalseconds' => new \external_value(PARAM_INT, 'Somme des durées des sessions d\'activité détectées sur la période (secondes)'),
            'sessioncount' => new \external_value(PARAM_INT, 'Nombre de sessions d\'activité détectées (silences > 20 min = coupure)'),
            'activedays'   => new \external_value(PARAM_INT, 'Nombre de jours calendaires distincts avec au moins une activité'),
            'eventcount'   => new \external_value(PARAM_INT, 'Nombre total d\'événements de log sur la période'),
            'firstaccess'  => new \external_value(PARAM_INT, 'Timestamp Unix du tout premier événement de la période (0 si aucun)'),
            'lastaccess'   => new \external_value(PARAM_INT, 'Timestamp Unix du dernier événement de la période (0 si aucun)'),
        ]);
    }
}
