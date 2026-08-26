<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

/**
 * Cumule un temps de connexion estimé sur une période donnée (ex. toute
 * la durée d'une session), utile pour justifier un volume d'heures
 * auprès d'un financeur de formation — même si, pour un parcours 100%
 * asynchrone, cette notion a ses limites intrinsèques (l'amplitude
 * entre deux clics n'est pas du temps de travail effectif garanti).
 *
 * Calcul jour par jour (même méthode que get_daily_connection_time),
 * sommé côté Moodle en une seule requête groupée — évite un appel API
 * par jour depuis Dolibarr sur une session de plusieurs semaines.
 */
class get_total_connection_time extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([
            'courseid'  => new \external_value(PARAM_INT, 'ID du cours Moodle'),
            'useremail' => new \external_value(PARAM_EMAIL, 'E-mail du participant'),
            'datestart' => new \external_value(PARAM_INT, 'Timestamp Unix de début de période'),
            'dateend'   => new \external_value(PARAM_INT, 'Timestamp Unix de fin de période (0 = maintenant)', VALUE_DEFAULT, 0),
        ]);
    }

    public static function execute($courseid, $useremail, $datestart, $dateend = 0) {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), compact('courseid', 'useremail', 'datestart', 'dateend'));

        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('report/completion:view', $context);

        $user = $DB->get_record('user', ['email' => $params['useremail'], 'deleted' => 0]);
        if (!$user) {
            return ['found' => false, 'totalseconds' => 0, 'activedays' => 0, 'eventcount' => 0, 'firstaccess' => 0, 'lastaccess' => 0];
        }

        $dateend = $params['dateend'] > 0 ? $params['dateend'] : time();

        // Groupement par jour calendaire (fuseau du serveur Moodle) :
        // amplitude min/max par jour, sommée ensuite en PHP.
        $sql = "SELECT FLOOR(timecreated / 86400) as daybucket,
                       MIN(timecreated) as tmin, MAX(timecreated) as tmax, COUNT(*) as cnt
                  FROM {logstore_standard_log}
                 WHERE userid = :userid AND courseid = :courseid
                   AND timecreated >= :datestart AND timecreated < :dateend
              GROUP BY FLOOR(timecreated / 86400)";
        $rows = $DB->get_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $params['courseid'],
            'datestart' => $params['datestart'],
            'dateend' => $dateend,
        ]);

        $totalseconds = 0;
        $activedays = 0;
        $eventcount = 0;
        $firstaccess = 0;
        $lastaccess = 0;

        foreach ($rows as $row) {
            $eventcount += (int) $row->cnt;
            if ((int) $row->cnt > 1) {
                $totalseconds += ((int) $row->tmax - (int) $row->tmin);
            }
            $activedays++;
            if ($firstaccess == 0 || $row->tmin < $firstaccess) {
                $firstaccess = (int) $row->tmin;
            }
            if ($row->tmax > $lastaccess) {
                $lastaccess = (int) $row->tmax;
            }
        }

        return [
            'found'        => true,
            'totalseconds' => $totalseconds,
            'activedays'   => $activedays,
            'eventcount'   => $eventcount,
            'firstaccess'  => $firstaccess,
            'lastaccess'   => $lastaccess,
        ];
    }

    public static function execute_returns() {
        return new \external_single_structure([
            'found'        => new \external_value(PARAM_BOOL, 'Utilisateur trouvé sur cette instance'),
            'totalseconds' => new \external_value(PARAM_INT, 'Somme des amplitudes quotidiennes sur la période (secondes)'),
            'activedays'   => new \external_value(PARAM_INT, 'Nombre de jours distincts avec au moins une activité'),
            'eventcount'   => new \external_value(PARAM_INT, 'Nombre total d\'événements de log sur la période'),
            'firstaccess'  => new \external_value(PARAM_INT, 'Timestamp Unix du tout premier événement de la période (0 si aucun)'),
            'lastaccess'   => new \external_value(PARAM_INT, 'Timestamp Unix du dernier événement de la période (0 si aucun)'),
        ]);
    }
}
