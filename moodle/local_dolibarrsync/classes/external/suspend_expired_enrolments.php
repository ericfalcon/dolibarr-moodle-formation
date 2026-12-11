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
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class suspend_expired_enrolments extends \core_external\external_api {
    /**
     * Paramètres de la fonction externe.
     *
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters() {
        return new \core_external\external_function_parameters([]);
    }

    /**
     * Exécute la fonction externe.
     *
     * @return array
     */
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

    /**
     * Structure de la valeur de retour.
     *
     * @return \core_external\external_description
     */
    public static function execute_returns() {
        return new \core_external\external_single_structure([
            'suspendedcount' => new \core_external\external_value(PARAM_INT, 'Nombre d\'inscriptions manuelles suspendues'),
        ]);
    }
}
