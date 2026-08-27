<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

/**
 * Liste les Companies IOMAD, pour permettre le rattachement d'un tiers
 * Dolibarr à une Company existante (jamais de création automatique de
 * Company depuis Dolibarr — cf. cahier des charges section 5.5 : toute
 * action de ce type reste une validation humaine côté Moodle).
 *
 * Repose sur la table 'company' d'IOMAD (non-core, moins stable que le
 * cœur Moodle) — retourne une liste vide si IOMAD n'est pas installé,
 * plutôt que de lever une erreur.
 */
class get_iomad_companies extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([]);
    }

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

    public static function execute_returns() {
        return new \external_multiple_structure(
            new \external_single_structure([
                'companyid' => new \external_value(PARAM_INT, 'ID de la Company IOMAD'),
                'name'      => new \external_value(PARAM_TEXT, 'Nom de la Company'),
                'shortname' => new \external_value(PARAM_TEXT, 'Nom court'),
                'city'      => new \external_value(PARAM_TEXT, 'Ville'),
                'country'   => new \external_value(PARAM_TEXT, 'Pays (code)'),
            ])
        );
    }
}
