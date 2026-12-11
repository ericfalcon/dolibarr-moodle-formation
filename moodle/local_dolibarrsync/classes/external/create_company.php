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
 * Crée une Company IOMAD minimale (nom, shortname, ville).
 *
 * ATTENTION : contrairement au reste de ce plugin, cette fonction n'a
 * jamais été testée en conditions réelles au moment de son écriture
 * (24-25/08). Elle fait un INSERT direct dans mdl_company plutôt que
 * de passer par l'assistant de création complet d'IOMAD (qui crée
 * aussi un département par défaut, une catégorie de cours dédiée, etc.)
 * — la company créée ici est donc minimale et pourra nécessiter un
 * complément de configuration manuel via l'admin IOMAD la première fois.
 * Si l'INSERT échoue, l'erreur SQL réelle est remontée telle quelle
 * (jamais de message générique) pour permettre un diagnostic rapide.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_company extends \core_external\external_api {
    /**
     * Paramètres de la fonction externe.
     *
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters() {
        return new \core_external\external_function_parameters([
            'name'      => new \core_external\external_value(PARAM_TEXT, 'Nom complet de la company'),
            'shortname' => new \core_external\external_value(PARAM_TEXT, 'Shortname unique de la company'),
            'city'      => new \core_external\external_value(PARAM_TEXT, 'Ville', VALUE_DEFAULT, ''),
            'country'   => new \core_external\external_value(PARAM_TEXT, 'Code pays ISO 2 lettres', VALUE_DEFAULT, 'FR'),
        ]);
    }

    /**
     * Exécute la fonction externe.
     *
     * @param string $name Nom complet de la company
     * @param string $shortname Shortname unique de la company
     * @param string $city Ville
     * @param string $country Code pays ISO 2 lettres
     * @return array
     */
    public static function execute($name, $shortname, $city = '', $country = 'FR') {
        global $DB, $CFG;

        $params = self::validate_parameters(self::execute_parameters(), compact('name', 'shortname', 'city', 'country'));

        $context = \context_system::instance();
        self::validate_context($context);
        // Pas de capacité IOMAD dédiée fiable connue : proxy le plus proche
        // parmi celles déjà attribuées au compte de service.
        require_capability('moodle/course:managegroups', $context);

        if (!file_exists($CFG->dirroot . '/local/iomad/lib.php')) {
            return ['success' => false, 'companyid' => 0, 'message' => 'IOMAD n\'est pas installé sur cette instance.'];
        }

        if ($DB->record_exists('company', ['shortname' => $params['shortname']])) {
            return ['success' => false, 'companyid' => 0, 'message' => 'Une company avec ce shortname existe déjà.'];
        }

        $record = new \stdClass();
        $record->name = $params['name'];
        $record->shortname = $params['shortname'];
        $record->city = $params['city'];
        $record->country = $params['country'];
        $record->maildisplay = 2;
        $record->mailformat = 1;
        $record->suspended = 0;

        try {
            $newid = $DB->insert_record('company', $record);
            return [
                'success' => true,
                'companyid' => (int) $newid,
                'message' => 'Company créée (configuration minimale — compléter si besoin via l\'admin IOMAD).',
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'companyid' => 0, 'message' => $e->getMessage()];
        }
    }

    /**
     * Structure de la valeur de retour.
     *
     * @return \core_external\external_description
     */
    public static function execute_returns() {
        return new \core_external\external_single_structure([
            'success'   => new \core_external\external_value(PARAM_BOOL, 'Succès de la création'),
            'companyid' => new \core_external\external_value(PARAM_INT, 'ID de la company créée (0 si échec)'),
            'message'   => new \core_external\external_value(PARAM_TEXT, 'Message de succès ou détail d\'erreur réel'),
        ]);
    }
}
