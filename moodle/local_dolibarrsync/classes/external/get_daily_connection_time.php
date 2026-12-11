<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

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
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_daily_connection_time extends \core_external\external_api {
    /**
     * Paramètres de la fonction externe.
     *
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters() {
        return new \core_external\external_function_parameters([
            'courseid'  => new \core_external\external_value(PARAM_INT, 'ID du cours Moodle'),
            'useremail' => new \core_external\external_value(PARAM_EMAIL, 'E-mail du participant'),
            'date' => new \core_external\external_value(
                PARAM_INT,
                'Timestamp Unix de la journée à analyser (0 = aujourd\'hui, serveur Moodle)',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Exécute la fonction externe.
     *
     * @param int $courseid ID du cours Moodle
     * @param string $useremail E-mail du participant
     * @param int $date Timestamp Unix de la journée à analyser (0 = aujourd'hui, serveur Moodle)
     * @return array
     */
    public static function execute($courseid, $useremail, $date = 0) {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), compact('courseid', 'useremail', 'date'));

        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('report/completion:view', $context);

        $user = $DB->get_record('user', ['email' => $params['useremail'], 'deleted' => 0]);
        if (!$user) {
            return [
                'found' => false,
                'eventcount' => 0,
                'sessioncount' => 0,
                'totalseconds' => 0,
                'firstaccess' => 0,
                'lastaccess' => 0,
            ];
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

    /**
     * Structure de la valeur de retour.
     *
     * @return \core_external\external_description
     */
    public static function execute_returns() {
        return new \core_external\external_single_structure([
            'found'        => new \core_external\external_value(PARAM_BOOL, 'Utilisateur trouvé sur cette instance'),
            'eventcount'   => new \core_external\external_value(PARAM_INT, 'Nombre d\'événements de log ce jour-là sur ce cours'),
            'sessioncount' => new \core_external\external_value(
                PARAM_INT,
                'Nombre de sessions d\'activité détectées (silences > 20 min = coupure)'
            ),
            'totalseconds' => new \core_external\external_value(
                PARAM_INT,
                'Somme des durées des sessions d\'activité détectées (secondes)'
            ),
            'firstaccess' => new \core_external\external_value(
                PARAM_INT,
                'Timestamp Unix du premier événement du jour (0 si aucun)'
            ),
            'lastaccess' => new \core_external\external_value(
                PARAM_INT,
                'Timestamp Unix du dernier événement du jour (0 si aucun)'
            ),
        ]);
    }
}
