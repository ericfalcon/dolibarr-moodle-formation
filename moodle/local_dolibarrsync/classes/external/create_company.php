<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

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
 */
class create_company extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([
            'name'      => new \external_value(PARAM_TEXT, 'Nom complet de la company'),
            'shortname' => new \external_value(PARAM_TEXT, 'Shortname unique de la company'),
            'city'      => new \external_value(PARAM_TEXT, 'Ville', VALUE_DEFAULT, ''),
            'country'   => new \external_value(PARAM_TEXT, 'Code pays ISO 2 lettres', VALUE_DEFAULT, 'FR'),
        ]);
    }

    public static function execute($name, $shortname, $city = '', $country = 'FR') {
        global $DB, $CFG;

        $params = self::validate_parameters(self::execute_parameters(), compact('name', 'shortname', 'city', 'country'));

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/course:managegroups', $context); // pas de capacité IOMAD dédiée fiable connue ; proxy le plus proche parmi celles déjà attribuées au compte de service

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
            return ['success' => true, 'companyid' => (int) $newid, 'message' => 'Company créée (configuration minimale — compléter si besoin via l\'admin IOMAD).'];
        } catch (\Exception $e) {
            return ['success' => false, 'companyid' => 0, 'message' => $e->getMessage()];
        }
    }

    public static function execute_returns() {
        return new \external_single_structure([
            'success'   => new \external_value(PARAM_BOOL, 'Succès de la création'),
            'companyid' => new \external_value(PARAM_INT, 'ID de la company créée (0 si échec)'),
            'message'   => new \external_value(PARAM_TEXT, 'Message de succès ou détail d\'erreur réel'),
        ]);
    }
}
