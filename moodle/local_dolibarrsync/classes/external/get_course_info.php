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

/**
 * Retourne les informations détaillées d'un cours Moodle donné : nom
 * complet, nom court, et les Companies IOMAD auxquelles il appartient
 * ou avec lesquelles il est partagé (table 'company_course' d'IOMAD).
 * Utilisée pour afficher plus qu'un simple ID de cours sur la fiche
 * formation côté Dolibarr.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_course_info extends \core_external\external_api {
    /**
     * Paramètres de la fonction externe.
     *
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters() {
        return new \core_external\external_function_parameters([
            'courseid' => new \core_external\external_value(PARAM_INT, 'ID du cours Moodle'),
        ]);
    }

    /**
     * Exécute la fonction externe.
     *
     * @param int $courseid ID du cours Moodle
     * @return array
     */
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

    /**
     * Structure de la valeur de retour.
     *
     * @return \core_external\external_description
     */
    public static function execute_returns() {
        return new \core_external\external_single_structure([
            'found'        => new \core_external\external_value(PARAM_BOOL, 'Cours trouvé'),
            'fullname'     => new \core_external\external_value(PARAM_TEXT, 'Nom complet du cours'),
            'shortname'    => new \core_external\external_value(PARAM_TEXT, 'Nom court du cours'),
            'categoryname' => new \core_external\external_value(PARAM_TEXT, 'Nom de catégorie Moodle'),
            'companies'    => new \core_external\external_multiple_structure(
                new \core_external\external_single_structure([
                    'companyid' => new \core_external\external_value(PARAM_INT, 'ID de la Company IOMAD'),
                    'name'      => new \core_external\external_value(PARAM_TEXT, 'Nom de la Company'),
                    'shortname' => new \core_external\external_value(PARAM_TEXT, 'Nom court de la Company'),
                ]),
                'Companies IOMAD propriétaires ou partagées sur ce cours (vide si pas IOMAD)'
            ),
        ]);
    }
}
