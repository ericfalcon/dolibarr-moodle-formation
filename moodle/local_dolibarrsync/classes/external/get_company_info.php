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
 * Recherche une Company IOMAD existante, par ID ou par shortname.
 * Fonction en lecture seule uniquement — aucune modification. Retourne
 * found=false (pas une erreur) si IOMAD n'est pas installé ou si aucune
 * company ne correspond, pour laisser l'appelant décider quoi faire.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_company_info extends \core_external\external_api {
    /**
     * Paramètres de la fonction externe.
     *
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters() {
        return new \core_external\external_function_parameters([
            'companyid' => new \core_external\external_value(
                PARAM_INT,
                'ID de la company IOMAD (0 = ignorer, chercher par shortname)',
                VALUE_DEFAULT,
                0
            ),
            'shortname' => new \core_external\external_value(
                PARAM_TEXT,
                'Shortname de la company (ignoré si companyid fourni)',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Exécute la fonction externe.
     *
     * @param int $companyid ID de la company IOMAD (0 = ignorer, chercher par shortname)
     * @param string $shortname Shortname de la company (ignoré si companyid fourni)
     * @return array
     */
    public static function execute($companyid = 0, $shortname = '') {
        global $DB, $CFG;

        $params = self::validate_parameters(self::execute_parameters(), compact('companyid', 'shortname'));

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/course:view', $context);

        if (!file_exists($CFG->dirroot . '/local/iomad/lib.php')) {
            return ['found' => false, 'companyid' => 0, 'name' => '', 'shortname' => '', 'city' => '', 'suspended' => false];
        }

        $company = null;
        if (!empty($params['companyid'])) {
            $company = $DB->get_record('company', ['id' => $params['companyid']]);
        } else if (!empty($params['shortname'])) {
            $company = $DB->get_record('company', ['shortname' => $params['shortname']]);
        }

        if (!$company) {
            return ['found' => false, 'companyid' => 0, 'name' => '', 'shortname' => '', 'city' => '', 'suspended' => false];
        }

        return [
            'found'     => true,
            'companyid' => (int) $company->id,
            'name'      => $company->name,
            'shortname' => $company->shortname,
            'city'      => $company->city ?? '',
            'suspended' => !empty($company->suspended),
        ];
    }

    /**
     * Structure de la valeur de retour.
     *
     * @return \core_external\external_description
     */
    public static function execute_returns() {
        return new \core_external\external_single_structure([
            'found'     => new \core_external\external_value(PARAM_BOOL, 'Une company correspondante a-t-elle été trouvée'),
            'companyid' => new \core_external\external_value(PARAM_INT, 'ID de la company (0 si non trouvée)'),
            'name'      => new \core_external\external_value(PARAM_TEXT, 'Nom complet de la company'),
            'shortname' => new \core_external\external_value(PARAM_TEXT, 'Shortname de la company'),
            'city'      => new \core_external\external_value(PARAM_TEXT, 'Ville de la company'),
            'suspended' => new \core_external\external_value(PARAM_BOOL, 'La company est-elle suspendue'),
        ]);
    }
}
