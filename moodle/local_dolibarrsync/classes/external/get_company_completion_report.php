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

require_once($CFG->libdir . '/completionlib.php');

/**
 * Rapport de complétion consolidé pour tous les utilisateurs d'une
 * Company IOMAD sur un cours donné — évite un appel API par utilisateur
 * depuis Dolibarr (cahier des charges section 5.5 : reporting par
 * entreprise cliente).
 *
 * Repose sur la table 'company_users' d'IOMAD (non-core) pour le
 * rattachement utilisateur/company. Retourne une liste vide si IOMAD
 * n'est pas installé ou si la Company n'a aucun utilisateur.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_company_completion_report extends \core_external\external_api {
    /**
     * Paramètres de la fonction externe.
     *
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters() {
        return new \core_external\external_function_parameters([
            'companyid' => new \core_external\external_value(PARAM_INT, 'ID de la Company IOMAD'),
            'courseid'  => new \core_external\external_value(PARAM_INT, 'ID du cours Moodle'),
        ]);
    }

    /**
     * Exécute la fonction externe.
     *
     * @param int $companyid ID de la Company IOMAD
     * @param int $courseid ID du cours Moodle
     * @return array
     */
    public static function execute($companyid, $courseid) {
        global $CFG, $DB;

        $params = self::validate_parameters(self::execute_parameters(), compact('companyid', 'courseid'));

        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('report/completion:view', $context);

        $hasiomad = file_exists($CFG->dirroot . '/local/iomad/lib.php');
        if (!$hasiomad || !$DB->get_manager()->table_exists('company_users')) {
            return [];
        }

        $sql = "SELECT u.id, u.email, u.firstname, u.lastname
                  FROM {company_users} cu
                  JOIN {user} u ON u.id = cu.userid
                 WHERE cu.companyid = :companyid AND u.deleted = 0
              ORDER BY u.lastname ASC";
        $users = $DB->get_records_sql($sql, ['companyid' => $params['companyid']]);

        $course = get_course($params['courseid']);
        $completion = new \completion_info($course);
        $completionenabled = $completion->is_enabled($course);

        $result = [];
        foreach ($users as $u) {
            $isenrolled = is_enrolled($context, $u->id);
            $progress = 0;
            $completedstatus = false;

            if ($isenrolled) {
                if ($completionenabled) {
                    $progress = (int) round(\core_completion\progress::get_course_progress_percentage($course, $u->id) ?? 0);
                }
                $completedstatus = (bool) $completion->is_course_complete($u->id);
            }

            $lastaccess = $DB->get_field(
                'user_lastaccess',
                'timeaccess',
                ['courseid' => $params['courseid'], 'userid' => $u->id]
            ) ?: 0;

            $result[] = [
                'userid'    => (int) $u->id,
                'email'     => $u->email,
                'firstname' => $u->firstname,
                'lastname'  => $u->lastname,
                'enrolled'  => $isenrolled,
                'progress'  => $progress,
                'completed' => $completedstatus,
                'lastaccess' => (int) $lastaccess,
            ];
        }

        return $result;
    }

    /**
     * Structure de la valeur de retour.
     *
     * @return \core_external\external_description
     */
    public static function execute_returns() {
        return new \core_external\external_multiple_structure(
            new \core_external\external_single_structure([
                'userid'     => new \core_external\external_value(PARAM_INT, 'ID utilisateur Moodle'),
                'email'      => new \core_external\external_value(PARAM_EMAIL, 'E-mail'),
                'firstname'  => new \core_external\external_value(PARAM_TEXT, 'Prénom'),
                'lastname'   => new \core_external\external_value(PARAM_TEXT, 'Nom'),
                'enrolled'   => new \core_external\external_value(PARAM_BOOL, 'Inscrit sur ce cours'),
                'progress'   => new \core_external\external_value(PARAM_INT, 'Pourcentage de progression (0 si non inscrit)'),
                'completed'  => new \core_external\external_value(PARAM_BOOL, 'Cours terminé'),
                'lastaccess' => new \core_external\external_value(PARAM_INT, 'Timestamp Unix de dernier accès (0 si jamais)'),
            ])
        );
    }
}
