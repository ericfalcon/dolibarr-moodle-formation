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
 * Liste les Companies IOMAD, pour permettre le rattachement d'un tiers
 * Dolibarr à une Company existante (jamais de création automatique de
 * Company depuis Dolibarr — cf. cahier des charges section 5.5 : toute
 * action de ce type reste une validation humaine côté Moodle).
 *
 * Repose sur la table 'company' d'IOMAD (non-core, moins stable que le
 * cœur Moodle) — retourne une liste vide si IOMAD n'est pas installé,
 * plutôt que de lever une erreur.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_iomad_companies extends \core_external\external_api {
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
        global $CFG, $DB;

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/course:view', $context);

        $hasiomad = file_exists($CFG->dirroot . '/local/iomad/lib.php');
        if (!$hasiomad || !$DB->get_manager()->table_exists('company')) {
            return [];
        }

        $companies = $DB->get_records('company', null, 'name ASC', 'id, name, shortname, city, country');

        $result = [];
        foreach ($companies as $c) {
            $result[] = [
                'companyid' => (int) $c->id,
                'name'      => $c->name,
                'shortname' => (string) $c->shortname,
                'city'      => (string) ($c->city ?? ''),
                'country'   => (string) ($c->country ?? ''),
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
                'companyid' => new \core_external\external_value(PARAM_INT, 'ID de la Company IOMAD'),
                'name'      => new \core_external\external_value(PARAM_TEXT, 'Nom de la Company'),
                'shortname' => new \core_external\external_value(PARAM_TEXT, 'Nom court'),
                'city'      => new \core_external\external_value(PARAM_TEXT, 'Ville'),
                'country'   => new \core_external\external_value(PARAM_TEXT, 'Pays (code)'),
            ])
        );
    }
}
