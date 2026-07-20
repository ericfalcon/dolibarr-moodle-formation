<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Retourne le catalogue de cours visibles, enrichi des informations
 * IOMAD (company, licences) si le plugin IOMAD est installé.
 * Consommée par le module Dolibarr pour peupler l'écran d'import
 * (llx_formation_moodle_import) — jamais pour créer des formations
 * automatiquement.
 */
class get_course_catalog extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([
            'categoryid' => new \external_value(PARAM_INT, 'Filtrer par catégorie (0 = toutes)', VALUE_DEFAULT, 0),
        ]);
    }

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

        $courses = $DB->get_records('course', $conditions, 'fullname ASC',
            'id, fullname, shortname, category, summary, idnumber');

        $result = [];
        foreach ($courses as $course) {
            if ($course->id == SITEID) {
                continue; // ignorer le cours "site" (id=1)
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

    private static function get_course_image_url(int $courseid): string {
        // Implémentation simplifiée : à raccorder à get_course_overviewfiles()
        // pour extraire la véritable image de présentation du cours.
        global $CFG;
        return $CFG->wwwroot . '/course/view.php?id=' . $courseid;
    }

    private static function get_iomad_company_ids(int $courseid): array {
        global $DB;
        if (!$DB->get_manager()->table_exists('company_course')) {
            return [];
        }
        $records = $DB->get_records('company_course', ['courseid' => $courseid], '', 'companyid');
        return array_map('intval', array_keys($records));
    }

    public static function execute_returns() {
        return new \external_multiple_structure(
            new \external_single_structure([
                'courseid'     => new \external_value(PARAM_INT, 'ID du cours Moodle'),
                'fullname'     => new \external_value(PARAM_TEXT, 'Nom complet du cours'),
                'shortname'    => new \external_value(PARAM_TEXT, 'Nom court du cours'),
                'idnumber'     => new \external_value(PARAM_RAW, 'Identifiant externe éventuel'),
                'categoryid'   => new \external_value(PARAM_INT, 'ID de catégorie Moodle'),
                'categoryname' => new \external_value(PARAM_TEXT, 'Nom de catégorie Moodle'),
                'summary'      => new \external_value(PARAM_RAW, 'Résumé du cours (HTML retiré)'),
                'imageurl'     => new \external_value(PARAM_URL, 'URL de l\'image ou de la page du cours'),
                'companyids'   => new \external_multiple_structure(
                    new \external_value(PARAM_INT, 'ID de company IOMAD rattachée'),
                    'Companies IOMAD ayant accès à ce cours (vide si pas IOMAD)'
                ),
            ])
        );
    }
}
