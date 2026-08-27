<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

/**
 * Recherche une Company IOMAD existante, par ID ou par shortname.
 * Fonction en lecture seule uniquement — aucune modification. Retourne
 * found=false (pas une erreur) si IOMAD n'est pas installé ou si aucune
 * company ne correspond, pour laisser l'appelant décider quoi faire.
 */
class get_company_info extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([
            'companyid' => new \external_value(PARAM_INT, 'ID de la company IOMAD (0 = ignorer, chercher par shortname)', VALUE_DEFAULT, 0),
            'shortname' => new \external_value(PARAM_TEXT, 'Shortname de la company (ignoré si companyid fourni)', VALUE_DEFAULT, ''),
        ]);
    }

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
        } elseif (!empty($params['shortname'])) {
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

    public static function execute_returns() {
        return new \external_single_structure([
            'found'     => new \external_value(PARAM_BOOL, 'Une company correspondante a-t-elle été trouvée'),
            'companyid' => new \external_value(PARAM_INT, 'ID de la company (0 si non trouvée)'),
            'name'      => new \external_value(PARAM_TEXT, 'Nom complet de la company'),
            'shortname' => new \external_value(PARAM_TEXT, 'Shortname de la company'),
            'city'      => new \external_value(PARAM_TEXT, 'Ville de la company'),
            'suspended' => new \external_value(PARAM_BOOL, 'La company est-elle suspendue'),
        ]);
    }
}
