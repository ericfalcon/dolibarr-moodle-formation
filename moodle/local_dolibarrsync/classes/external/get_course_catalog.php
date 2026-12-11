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

require_once($CFG->dirroot . '/course/lib.php');

/**
 * Retourne le catalogue de cours visibles, enrichi des informations
 * IOMAD (company, licences) si le plugin IOMAD est installé.
 * Consommée par le module Dolibarr pour peupler l'écran d'import
 * (llx_formation_moodle_import) — jamais pour créer des formations
 * automatiquement.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_course_catalog extends \core_external\external_api {
    /**
     * Paramètres de la fonction externe.
     *
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters() {
        return new \core_external\external_function_parameters([
            'categoryid' => new \core_external\external_value(PARAM_INT, 'Filtrer par catégorie (0 = toutes)', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Exécute la fonction externe.
     *
     * @param int $categoryid Filtrer par catégorie (0 = toutes)
     * @return array
     */
    public static function execute($categoryid = 0) {
        global $DB, $CFG;

        $params = self::validate_parameters(self::execute_parameters(), ['categoryid' => $categoryid]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/course:view', $context);

        $hasiomad = file_exists($CFG->dirroot . '/local/iomad/lib.php');

        $conditions = ['visible' => 1];
        if (!empty($params['categoryid'])) {
            $conditions['category'] = $params['categoryid'];
        }

        $courses = $DB->get_records(
            'course',
            $conditions,
            'fullname ASC',
            'id, fullname, shortname, category, summary, idnumber'
        );

        $result = [];
        foreach ($courses as $course) {
            if ($course->id == SITEID) {
                continue; // Ignorer le cours "site" (id=1).
            }

            $category = $DB->get_record('course_categories', ['id' => $course->category], 'id, name');

            $entry = [
                'courseid'     => (int) $course->id,
                'fullname'     => $course->fullname,
                'shortname'    => $course->shortname,
                'idnumber'     => (string) $course->idnumber,
                'categoryid'   => (int) $course->category,
                'categoryname' => $category ? $category->name : '',
                'summary'      => strip_tags($course->summary ?? ''),
                'imageurl'     => self::get_course_image_url($course->id),
            ];

            if ($hasiomad) {
                // Prévu pour une itération ultérieure : places restantes / prix
                // via les tables company_course et companylicense d'IOMAD.
                $entry['companyids'] = self::get_iomad_company_ids($course->id);
            } else {
                $entry['companyids'] = [];
            }

            $result[] = $entry;
        }

        return $result;
    }

    /**
     * URL associée au cours (lien vers sa page, en attendant l'image de présentation).
     *
     * @param int $courseid ID du cours
     * @return string
     */
    private static function get_course_image_url(int $courseid): string {
        // Implémentation simplifiée : à raccorder à get_course_overviewfiles()
        // pour extraire la véritable image de présentation du cours.
        global $CFG;
        return $CFG->wwwroot . '/course/view.php?id=' . $courseid;
    }

    /**
     * Companies IOMAD auxquelles le cours est rattaché (vide sans IOMAD).
     *
     * @param int $courseid ID du cours
     * @return int[]
     */
    private static function get_iomad_company_ids(int $courseid): array {
        global $DB;
        if (!$DB->get_manager()->table_exists('company_course')) {
            return [];
        }
        $records = $DB->get_records('company_course', ['courseid' => $courseid], '', 'companyid');
        return array_map('intval', array_keys($records));
    }

    /**
     * Structure de la valeur de retour.
     *
     * @return \core_external\external_description
     */
    public static function execute_returns() {
        return new \core_external\external_multiple_structure(
            new \core_external\external_single_structure([
                'courseid'     => new \core_external\external_value(PARAM_INT, 'ID du cours Moodle'),
                'fullname'     => new \core_external\external_value(PARAM_TEXT, 'Nom complet du cours'),
                'shortname'    => new \core_external\external_value(PARAM_TEXT, 'Nom court du cours'),
                'idnumber'     => new \core_external\external_value(PARAM_RAW, 'Identifiant externe éventuel'),
                'categoryid'   => new \core_external\external_value(PARAM_INT, 'ID de catégorie Moodle'),
                'categoryname' => new \core_external\external_value(PARAM_TEXT, 'Nom de catégorie Moodle'),
                'summary'      => new \core_external\external_value(PARAM_RAW, 'Résumé du cours (HTML retiré)'),
                'imageurl'     => new \core_external\external_value(PARAM_URL, 'URL de l\'image ou de la page du cours'),
                'companyids'   => new \core_external\external_multiple_structure(
                    new \core_external\external_value(PARAM_INT, 'ID de company IOMAD rattachée'),
                    'Companies IOMAD ayant accès à ce cours (vide si pas IOMAD)'
                ),
            ])
        );
    }
}
