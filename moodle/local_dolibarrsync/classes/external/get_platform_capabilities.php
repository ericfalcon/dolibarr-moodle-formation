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
 * Détecte la présence d'IOMAD et retourne les capacités de la plateforme.
 * Appelée par Dolibarr au setup et mise en cache côté module.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_platform_capabilities extends \core_external\external_api {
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
        global $CFG;

        $hasiomad = file_exists($CFG->dirroot . '/local/iomad/lib.php');

        $features = ['catalog', 'enrol_with_dates', 'group_autocreate', 'completion_status', 'unenrol'];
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

    /**
     * Structure de la valeur de retour.
     *
     * @return \core_external\external_description
     */
    public static function execute_returns() {
        return new \core_external\external_single_structure([
            'has_iomad'      => new \core_external\external_value(PARAM_BOOL, 'IOMAD est-il installé sur cette instance'),
            'moodle_version' => new \core_external\external_value(PARAM_RAW, 'Version interne de Moodle ($CFG->version)'),
            'moodle_release' => new \core_external\external_value(PARAM_TEXT, 'Version lisible de Moodle ($CFG->release)'),
            'plugin_version' => new \core_external\external_value(PARAM_RAW, 'Version installée de local_dolibarrsync'),
            'features'       => new \core_external\external_multiple_structure(
                new \core_external\external_value(PARAM_ALPHANUMEXT, 'Identifiant de fonctionnalité disponible')
            ),
        ]);
    }
}
