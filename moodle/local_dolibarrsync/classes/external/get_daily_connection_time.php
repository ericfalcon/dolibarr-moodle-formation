<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

/**
 * Calcule un temps de connexion approximatif pour une journée donnée,
 * à partir des logs Moodle réels (mdl_logstore_standard_log) : écart
 * entre la première et la dernière activité de l'utilisateur sur ce
 * cours ce jour-là. C'est une estimation usuelle en l'absence de plugin
 * de suivi de session dédié — pas une mesure de présence continue, mais
 * un signal exploitable (nombre d'événements + amplitude horaire).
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
            return ['found' => false, 'eventcount' => 0, 'totalseconds' => 0, 'firstaccess' => 0, 'lastaccess' => 0];
        }

        $daystart = $params['date'] > 0 ? usergetmidnight($params['date']) : usergetmidnight(time());
        $dayend = $daystart + 86400;

        $sql = "SELECT MIN(timecreated) as tmin, MAX(timecreated) as tmax, COUNT(*) as cnt
                  FROM {logstore_standard_log}
                 WHERE userid = :userid AND courseid = :courseid
                   AND timecreated >= :daystart AND timecreated < :dayend";
        $result = $DB->get_record_sql($sql, [
            'userid' => $user->id,
            'courseid' => $params['courseid'],
            'daystart' => $daystart,
            'dayend' => $dayend,
        ]);

        $eventcount = (int) ($result->cnt ?? 0);
        $firstaccess = $eventcount > 0 ? (int) $result->tmin : 0;
        $lastaccess = $eventcount > 0 ? (int) $result->tmax : 0;
        // Amplitude entre premier et dernier événement du jour. Un
        // événement isolé ne donne aucune durée mesurable (0s), plutôt
        // que d'inventer une valeur arbitraire.
        $totalseconds = $eventcount > 1 ? ($lastaccess - $firstaccess) : 0;

        return [
            'found'        => true,
            'eventcount'   => $eventcount,
            'totalseconds' => $totalseconds,
            'firstaccess'  => $firstaccess,
            'lastaccess'   => $lastaccess,
        ];
    }

    public static function execute_returns() {
        return new \external_single_structure([
            'found'        => new \external_value(PARAM_BOOL, 'Utilisateur trouvé sur cette instance'),
            'eventcount'   => new \external_value(PARAM_INT, 'Nombre d\'événements de log ce jour-là sur ce cours'),
            'totalseconds' => new \external_value(PARAM_INT, 'Amplitude en secondes entre le premier et le dernier événement (0 si moins de 2 événements)'),
            'firstaccess'  => new \external_value(PARAM_INT, 'Timestamp Unix du premier événement du jour (0 si aucun)'),
            'lastaccess'   => new \external_value(PARAM_INT, 'Timestamp Unix du dernier événement du jour (0 si aucun)'),
        ]);
    }
}
