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
 * Suspend ou réactive une Company IOMAD (champ 'suspended' de la table
 * 'company') — action réversible et non destructive volontairement :
 * jamais de suppression réelle de company via cette API. La suppression
 * effective reste une action manuelle côté admin Moodle/IOMAD, en
 * dehors de ce connecteur (cahier des charges section 5.5 : aucune
 * action destructive automatique ou irréversible depuis Dolibarr).
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_company_status extends \core_external\external_api {
    /**
     * Paramètres de la fonction externe.
     *
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters() {
        return new \core_external\external_function_parameters([
            'companyid' => new \core_external\external_value(PARAM_INT, 'ID de la Company IOMAD'),
            'suspended' => new \core_external\external_value(PARAM_BOOL, 'true = suspendre, false = réactiver'),
        ]);
    }

    /**
     * Exécute la fonction externe.
     *
     * @param int $companyid ID de la Company IOMAD
     * @param bool $suspended true = suspendre, false = réactiver
     * @return array
     */
    public static function execute($companyid, $suspended) {
        global $CFG, $DB;

        $params = self::validate_parameters(self::execute_parameters(), compact('companyid', 'suspended'));

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/course:view', $context);

        $hasiomad = file_exists($CFG->dirroot . '/local/iomad/lib.php');
        if (!$hasiomad || !$DB->get_manager()->table_exists('company')) {
            return ['success' => false, 'message' => 'IOMAD non détecté sur cette instance.'];
        }

        $company = $DB->get_record('company', ['id' => $params['companyid']]);
        if (!$company) {
            return ['success' => false, 'message' => 'Company introuvable.'];
        }

        if (!$DB->get_manager()->field_exists('company', 'suspended')) {
            return [
                'success' => false,
                'message' => 'La colonne "suspended" n\'existe pas sur cette version d\'IOMAD — action non supportée.',
            ];
        }

        $DB->set_field('company', 'suspended', $params['suspended'] ? 1 : 0, ['id' => $params['companyid']]);

        return [
            'success' => true,
            'message' => $params['suspended'] ? 'Company suspendue.' : 'Company réactivée.',
        ];
    }

    /**
     * Structure de la valeur de retour.
     *
     * @return \core_external\external_description
     */
    public static function execute_returns() {
        return new \core_external\external_single_structure([
            'success' => new \core_external\external_value(PARAM_BOOL, 'Succès de l\'opération'),
            'message' => new \core_external\external_value(PARAM_TEXT, 'Message de succès ou détail d\'erreur'),
        ]);
    }
}
