<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

/**
 * Agrège le résultat des compétences ("échelle des acquis") liées à un
 * cours pour un utilisateur donné, à partir du module Compétences natif
 * de Moodle (tool_lp) — SI ET SEULEMENT SI ce cours a des compétences
 * réellement rattachées et évaluées. Retourne found=false sinon,
 * auquel cas Dolibarr doit demander une confirmation humaine plutôt
 * que de deviner.
 *
 * Territoire jamais testé en conditions réelles à l'écriture (07/09) —
 * noms de tables du module Compétences non vérifiés en direct. Chaque
 * table est vérifiée avec table_exists() avant toute requête, pour
 * dégrader proprement (found=false) plutôt que de planter si absente
 * ou nommée différemment sur une version de Moodle donnée.
 *
 * Politique d'agrégation (assumée, à ajuster si besoin) : toutes les
 * compétences liées au cours prises en compte pour cet utilisateur ;
 * "atteints" si 100% jugées maîtrisées (proficiency=1), "non_atteints"
 * si 0%, "partiels" sinon.
 */
class get_course_competency_result extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([
            'courseid'  => new \external_value(PARAM_INT, 'ID du cours Moodle'),
            'useremail' => new \external_value(PARAM_EMAIL, 'E-mail du participant'),
        ]);
    }

    public static function execute($courseid, $useremail) {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), compact('courseid', 'useremail'));

        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('moodle/course:view', $context);

        $notfound = ['found' => false, 'resultat' => '', 'nbtotal' => 0, 'nbproficient' => 0];

        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('competency_coursecomp') || !$dbman->table_exists('competency_usercompcourse')) {
            return $notfound;
        }

        $user = $DB->get_record('user', ['email' => $params['useremail'], 'deleted' => 0]);
        if (!$user) {
            return $notfound;
        }

        $competencyids = $DB->get_fieldset_select('competency_coursecomp', 'competencyid', 'courseid = :courseid', ['courseid' => $params['courseid']]);
        $nbtotal = count($competencyids);
        if ($nbtotal == 0) {
            return $notfound; // aucune compétence rattachée à ce cours
        }

        list($insql, $inparams) = $DB->get_in_or_equal($competencyids, SQL_PARAMS_NAMED);
        $sql = "SELECT competencyid, proficiency
                  FROM {competency_usercompcourse}
                 WHERE userid = :userid AND courseid = :courseid AND competencyid $insql";
        $inparams['userid'] = $user->id;
        $inparams['courseid'] = $params['courseid'];
        $ratings = $DB->get_records_sql($sql, $inparams);

        if (empty($ratings)) {
            return $notfound; // compétences rattachées mais jamais évaluées pour cet utilisateur
        }

        $nbproficient = 0;
        foreach ($ratings as $r) {
            if (!empty($r->proficiency)) {
                $nbproficient++;
            }
        }

        $nbrated = count($ratings);
        if ($nbrated < $nbtotal) {
            // Certaines compétences pas encore évaluées : résultat
            // incomplet, on ne conclut pas automatiquement.
            return $notfound;
        }

        if ($nbproficient == $nbtotal) {
            $resultat = 'atteints';
        } elseif ($nbproficient == 0) {
            $resultat = 'non_atteints';
        } else {
            $resultat = 'partiels';
        }

        return [
            'found'        => true,
            'resultat'     => $resultat,
            'nbtotal'      => $nbtotal,
            'nbproficient' => $nbproficient,
        ];
    }

    public static function execute_returns() {
        return new \external_single_structure([
            'found'        => new \external_value(PARAM_BOOL, 'true si des compétences complètes ont été trouvées pour ce cours/utilisateur'),
            'resultat'     => new \external_value(PARAM_ALPHANUMEXT, '"atteints", "partiels" ou "non_atteints" (vide si found=false)'),
            'nbtotal'      => new \external_value(PARAM_INT, 'Nombre de compétences rattachées au cours'),
            'nbproficient' => new \external_value(PARAM_INT, 'Nombre de compétences jugées maîtrisées pour cet utilisateur'),
        ]);
    }
}
