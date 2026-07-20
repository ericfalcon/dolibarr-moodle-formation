<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

/**
 * Détecte la présence d'IOMAD et retourne les capacités de la plateforme.
 * Appelée par Dolibarr au setup et mise en cache côté module.
 */
class get_platform_capabilities extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([]);
    }

    public static function execute() {
        global $CFG;

        $hasiomad = file_exists($CFG->dirroot . '/local/iomad/lib.php');

        $features = ['catalog', 'enrol_with_dates', 'group_autocreate', 'completion_status'];
        if ($hasiomad) {
            $features[] = 'company_mapping';
            $features[] = 'license_pool';
            $features[] = 'manager_hierarchy';
        }

        return [
            'has_iomad'      => $hasiomad,
            'moodle_version' => $CFG->version,
            'moodle_release' => $CFG->release,
            'plugin_version' => get_config('local_dolibarrsync', 'version'),
            'features'       => $features,
        ];
    }

    public static function execute_returns() {
        return new \external_single_structure([
            'has_iomad'      => new \external_value(PARAM_BOOL, 'IOMAD est-il installé sur cette instance'),
            'moodle_version' => new \external_value(PARAM_RAW, 'Version interne de Moodle ($CFG->version)'),
            'moodle_release' => new \external_value(PARAM_TEXT, 'Version lisible de Moodle ($CFG->release)'),
            'plugin_version' => new \external_value(PARAM_RAW, 'Version installée de local_dolibarrsync'),
            'features'       => new \external_multiple_structure(
                new \external_value(PARAM_ALPHANUMEXT, 'Identifiant de fonctionnalité disponible')
            ),
        ]);
    }
}
