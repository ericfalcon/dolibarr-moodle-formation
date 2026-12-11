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
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_total_connection_time extends \core_external\external_api {
    /**
     * Paramètres de la fonction externe.
     *
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters() {
        return new \core_external\external_function_parameters([
            'courseid'  => new \core_external\external_value(PARAM_INT, 'ID du cours Moodle'),
            'useremail' => new \core_external\external_value(PARAM_EMAIL, 'E-mail du participant'),
            'datestart' => new \core_external\external_value(PARAM_INT, 'Timestamp Unix de début de période'),
            'dateend' => new \core_external\external_value(
                PARAM_INT,
                'Timestamp Unix de fin de période (0 = maintenant)',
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
     * @param int $datestart Timestamp Unix de début de période
     * @param int $dateend Timestamp Unix de fin de période (0 = maintenant)
     * @return array
     */
    public static function execute($courseid, $useremail, $datestart, $dateend = 0) {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), compact('courseid', 'useremail', 'datestart', 'dateend'));

        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('report/completion:view', $context);

        $user = $DB->get_record('user', ['email' => $params['useremail'], 'deleted' => 0]);
        if (!$user) {
            return [
                'found' => false,
                'totalseconds' => 0,
                'sessioncount' => 0,
                'activedays' => 0,
                'eventcount' => 0,
                'firstaccess' => 0,
                'lastaccess' => 0,
            ];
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

    /**
     * Structure de la valeur de retour.
     *
     * @return \core_external\external_description
     */
    public static function execute_returns() {
        return new \core_external\external_single_structure([
            'found'        => new \core_external\external_value(PARAM_BOOL, 'Utilisateur trouvé sur cette instance'),
            'totalseconds' => new \core_external\external_value(
                PARAM_INT,
                'Somme des durées des sessions d\'activité détectées sur la période (secondes)'
            ),
            'sessioncount' => new \core_external\external_value(
                PARAM_INT,
                'Nombre de sessions d\'activité détectées (silences > 20 min = coupure)'
            ),
            'activedays' => new \core_external\external_value(
                PARAM_INT,
                'Nombre de jours calendaires distincts avec au moins une activité'
            ),
            'eventcount'   => new \core_external\external_value(PARAM_INT, 'Nombre total d\'événements de log sur la période'),
            'firstaccess' => new \core_external\external_value(
                PARAM_INT,
                'Timestamp Unix du tout premier événement de la période (0 si aucun)'
            ),
            'lastaccess' => new \core_external\external_value(
                PARAM_INT,
                'Timestamp Unix du dernier événement de la période (0 si aucun)'
            ),
        ]);
    }
}
