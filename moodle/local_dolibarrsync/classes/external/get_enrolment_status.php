<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * Retourne le statut d'inscription et de complétion d'un utilisateur
 * sur un cours donné. Consommée par le cron sync_completions.php côté
 * Dolibarr (pull), en complément ou en remplacement du webhook sortant.
 */
class get_enrolment_status extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([
            'courseid'  => new \external_value(PARAM_INT, 'ID du cours Moodle'),
            'useremail' => new \external_value(PARAM_EMAIL, 'E-mail du participant'),
        ]);
    }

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

        $ccompl = $DB->get_record('course_completions', ['course' => $courseid, 'userid' => $user->id]);
        $timecompleted = $ccompl->timecompleted ?? 0;

        $lastaccess = $DB->get_field('user_lastaccess', 'timeaccess',
            ['courseid' => $courseid, 'userid' => $user->id]) ?: 0;

        $progress = 0;
        if ($completion->is_enabled($course)) {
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

    public static function execute_returns() {
        return new \external_single_structure([
            'found'         => new \external_value(PARAM_BOOL, 'Utilisateur trouvé sur cette instance'),
            'enrolled'      => new \external_value(PARAM_BOOL, 'Inscrit sur le cours'),
            'progress'      => new \external_value(PARAM_INT, 'Pourcentage de progression (0-100)'),
            'completed'     => new \external_value(PARAM_BOOL, 'Cours marqué comme terminé'),
            'timecompleted' => new \external_value(PARAM_INT, 'Timestamp Unix de complétion (0 si non terminé)'),
            'lastaccess'    => new \external_value(PARAM_INT, 'Timestamp Unix de dernier accès au cours'),
        ]);
    }
}
