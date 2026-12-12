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
 * Retourne le statut d'inscription et de complétion d'un utilisateur
 * sur un cours donné. Consommée par le cron sync_completions.php côté
 * Dolibarr (pull), en complément ou en remplacement du webhook sortant.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_enrolment_status extends \core_external\external_api {
    /**
     * Paramètres de la fonction externe.
     *
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters() {
        return new \core_external\external_function_parameters([
            'courseid'  => new \core_external\external_value(PARAM_INT, 'ID du cours Moodle'),
            'useremail' => new \core_external\external_value(PARAM_EMAIL, 'E-mail du participant'),
        ]);
    }

    /**
     * Exécute la fonction externe.
     *
     * @param int $courseid ID du cours Moodle
     * @param string $useremail E-mail du participant
     * @return array
     */
    public static function execute($courseid, $useremail) {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), compact('courseid', 'useremail'));

        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('report/completion:view', $context);

        $user = $DB->get_record('user', ['email' => $params['useremail'], 'deleted' => 0]);
        if (!$user) {
            return [
                'found' => false, 'enrolled' => false, 'progress' => 0,
                'completed' => false, 'timecompleted' => 0, 'lastaccess' => 0,
            ];
        }

        $course = get_course($params['courseid']);
        $isenrolled = is_enrolled($context, $user->id);

        $completion = new \completion_info($course);
        $completed = $completion->is_course_complete($user->id);

        $ccompl = $DB->get_record('course_completions', ['course' => $params['courseid'], 'userid' => $user->id]);
        $timecompleted = $ccompl->timecompleted ?? 0;

        $lastaccess = $DB->get_field(
            'user_lastaccess',
            'timeaccess',
            ['courseid' => $params['courseid'], 'userid' => $user->id]
        ) ?: 0;

        $progress = 0;
        if ($completion->is_enabled()) {
            $progress = (int) round(\core_completion\progress::get_course_progress_percentage($course, $user->id) ?? 0);
        }

        return [
            'found'         => true,
            'enrolled'      => (bool) $isenrolled,
            'progress'      => $progress,
            'completed'     => (bool) $completed,
            'timecompleted' => (int) $timecompleted,
            'lastaccess'    => (int) $lastaccess,
        ];
    }

    /**
     * Structure de la valeur de retour.
     *
     * @return \core_external\external_description
     */
    public static function execute_returns() {
        return new \core_external\external_single_structure([
            'found'         => new \core_external\external_value(PARAM_BOOL, 'Utilisateur trouvé sur cette instance'),
            'enrolled'      => new \core_external\external_value(PARAM_BOOL, 'Inscrit sur le cours'),
            'progress'      => new \core_external\external_value(PARAM_INT, 'Pourcentage de progression (0-100)'),
            'completed'     => new \core_external\external_value(PARAM_BOOL, 'Cours marqué comme terminé'),
            'timecompleted' => new \core_external\external_value(PARAM_INT, 'Timestamp Unix de complétion (0 si non terminé)'),
            'lastaccess'    => new \core_external\external_value(PARAM_INT, 'Timestamp Unix de dernier accès au cours'),
        ]);
    }
}
