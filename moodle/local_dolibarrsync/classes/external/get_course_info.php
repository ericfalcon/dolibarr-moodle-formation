<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

/**
 * Retourne les informations détaillées d'un cours Moodle donné : nom
 * complet, nom court, et les Companies IOMAD auxquelles il appartient
 * ou avec lesquelles il est partagé (table 'company_course' d'IOMAD).
 * Utilisée pour afficher plus qu'un simple ID de cours sur la fiche
 * formation côté Dolibarr.
 */
class get_course_info extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([
            'courseid' => new \external_value(PARAM_INT, 'ID du cours Moodle'),
        ]);
    }

    public static function execute($courseid) {
        global $CFG, $DB;

        $params = self::validate_parameters(self::execute_parameters(), compact('courseid'));

        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('moodle/course:view', $context);

        $course = $DB->get_record('course', ['id' => $params['courseid']], 'id, fullname, shortname, category');
        if (!$course) {
            return ['found' => false, 'fullname' => '', 'shortname' => '', 'categoryname' => '', 'companies' => []];
        }

        $category = $DB->get_record('course_categories', ['id' => $course->category], 'name');

        $companies = [];
        $hasiomad = file_exists($CFG->dirroot . '/local/iomad/lib.php');
        if ($hasiomad && $DB->get_manager()->table_exists('company_course')) {
            $sql = "SELECT c.id, c.name, c.shortname
                      FROM {company_course} cc
                      JOIN {company} c ON c.id = cc.companyid
                     WHERE cc.courseid = :courseid";
            $records = $DB->get_records_sql($sql, ['courseid' => $params['courseid']]);
            foreach ($records as $c) {
                $companies[] = [
                    'companyid' => (int) $c->id,
                    'name'      => $c->name,
                    'shortname' => (string) $c->shortname,
                ];
            }
        }

        return [
            'found'        => true,
            'fullname'     => $course->fullname,
            'shortname'    => $course->shortname,
            'categoryname' => $category ? $category->name : '',
            'companies'    => $companies,
        ];
    }

    public static function execute_returns() {
        return new \external_single_structure([
            'found'        => new \external_value(PARAM_BOOL, 'Cours trouvé'),
            'fullname'     => new \external_value(PARAM_TEXT, 'Nom complet du cours'),
            'shortname'    => new \external_value(PARAM_TEXT, 'Nom court du cours'),
            'categoryname' => new \external_value(PARAM_TEXT, 'Nom de catégorie Moodle'),
            'companies'    => new \external_multiple_structure(
                new \external_single_structure([
                    'companyid' => new \external_value(PARAM_INT, 'ID de la Company IOMAD'),
                    'name'      => new \external_value(PARAM_TEXT, 'Nom de la Company'),
                    'shortname' => new \external_value(PARAM_TEXT, 'Nom court de la Company'),
                ]),
                'Companies IOMAD propriétaires ou partagées sur ce cours (vide si pas IOMAD)'
            ),
        ]);
    }
}
