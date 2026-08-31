<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

/**
 * Suspend ou réactive une Company IOMAD (champ 'suspended' de la table
 * 'company') — action réversible et non destructive volontairement :
 * jamais de suppression réelle de company via cette API. La suppression
 * effective reste une action manuelle côté admin Moodle/IOMAD, en
 * dehors de ce connecteur (cahier des charges section 5.5 : aucune
 * action destructive automatique ou irréversible depuis Dolibarr).
 */
class update_company_status extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([
            'companyid' => new \external_value(PARAM_INT, 'ID de la Company IOMAD'),
            'suspended' => new \external_value(PARAM_BOOL, 'true = suspendre, false = réactiver'),
        ]);
    }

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
            return ['success' => false, 'message' => 'La colonne "suspended" n\'existe pas sur cette version d\'IOMAD — action non supportée.'];
        }

        $DB->set_field('company', 'suspended', $params['suspended'] ? 1 : 0, ['id' => $params['companyid']]);

        return [
            'success' => true,
            'message' => $params['suspended'] ? 'Company suspendue.' : 'Company réactivée.',
        ];
    }

    public static function execute_returns() {
        return new \external_single_structure([
            'success' => new \external_value(PARAM_BOOL, 'Succès de l\'opération'),
            'message' => new \external_value(PARAM_TEXT, 'Message de succès ou détail d\'erreur'),
        ]);
    }
}
