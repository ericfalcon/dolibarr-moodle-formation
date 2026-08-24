<?php
namespace local_dolibarrsync\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->dirroot . '/enrol/manual/lib.php');

/**
 * Inscrit un utilisateur à un cours en une seule transaction :
 *  1. Recherche/création de l'utilisateur (matching par e-mail)
 *  2. Recherche/création du groupe
 *  3. Inscription manuelle avec timestart/timeend
 *  4. Ajout au groupe
 *
 * Retourne un résultat structuré unique pour éviter les allers-retours
 * multiples côté Dolibarr.
 */
class enrol_user extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([
            'courseid'      => new \external_value(PARAM_INT, 'ID du cours Moodle'),
            'useremail'     => new \external_value(PARAM_EMAIL, 'E-mail du participant (clé de matching)'),
            'userfirstname' => new \external_value(PARAM_TEXT, 'Prénom (utilisé seulement si création de compte)'),
            'userlastname'  => new \external_value(PARAM_TEXT, 'Nom (utilisé seulement si création de compte)'),
            'groupname'     => new \external_value(PARAM_TEXT, 'Nom du groupe (généré côté Dolibarr, ex. Session_2026-07)'),
            'timestart'     => new \external_value(PARAM_INT, 'Timestamp Unix de début d\'inscription', VALUE_DEFAULT, 0),
            'timeend'       => new \external_value(PARAM_INT, 'Timestamp Unix de fin d\'inscription', VALUE_DEFAULT, 0),
        ]);
    }

    public static function execute($courseid, $useremail, $userfirstname, $userlastname, $groupname, $timestart = 0, $timeend = 0) {
        global $DB, $CFG;

        $params = self::validate_parameters(self::execute_parameters(), compact(
            'courseid', 'useremail', 'userfirstname', 'userlastname', 'groupname', 'timestart', 'timeend'
        ));

        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('enrol/manual:enrol', $context);

        $transaction = $DB->start_delegated_transaction();

        try {
            // 1. Utilisateur : recherche par e-mail, création sinon.
            $user = $DB->get_record('user', ['email' => $params['useremail'], 'deleted' => 0]);
            $usercreated = false;

            if (!$user) {
                $newuser = new \stdClass();
                $newuser->email     = $params['useremail'];
                $newuser->username  = self::generate_username($params['useremail']);
                $newuser->firstname = $params['userfirstname'];
                $newuser->lastname  = $params['userlastname'];
                $newuser->auth      = 'manual';
                $newuser->confirmed = 1;
                $newuser->mnethostid = $CFG->mnet_localhost_id;
                $newuser->password  = generate_password(12);

                require_once($CFG->dirroot . '/user/lib.php');
                $newuser->id = user_create_user($newuser, true, false);
                $user = $DB->get_record('user', ['id' => $newuser->id]);
                $usercreated = true;
            }

            // 2. Groupe : recherche par nom sur ce cours, création sinon.
            [$groupid, $groupcreated] = self::get_or_create_group($params['courseid'], $params['groupname']);

            // 3. Inscription manuelle avec dates.
            $course = get_course($params['courseid']);
            $enrolinstances = enrol_get_instances($params['courseid'], true);
            $manualinstance = null;
            foreach ($enrolinstances as $instance) {
                if ($instance->enrol === 'manual') {
                    $manualinstance = $instance;
                    break;
                }
            }
            if (!$manualinstance) {
                throw new \moodle_exception('manualenrolnotfound', 'local_dolibarrsync');
            }

            $manualplugin = enrol_get_plugin('manual');

            // Rôle "Étudiant" explicite : passer null laisse Moodle sans
            // rôle assigné sur certaines configurations (constaté en test
            // réel le 24/08 : participant inscrit mais "Aucun rôle").
            $studentroleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
            if (!$studentroleid) {
                throw new \moodle_exception('studentrolenotfound', 'local_dolibarrsync');
            }

            $manualplugin->enrol_user(
                $manualinstance,
                $user->id,
                $studentroleid,
                $params['timestart'],
                $params['timeend']
            );

            // 4. Ajout au groupe.
            if (!groups_is_member($groupid, $user->id)) {
                groups_add_member($groupid, $user->id);
            }

            $transaction->allow_commit();

            return [
                'success'      => true,
                'userid'       => $user->id,
                'usercreated'  => $usercreated,
                'groupid'      => $groupid,
                'groupcreated' => $groupcreated,
                'message'      => 'Inscription réalisée avec succès.',
            ];

        } catch (\Exception $e) {
            $transaction->rollback($e);
            return [
                'success'      => false,
                'userid'       => 0,
                'usercreated'  => false,
                'groupid'      => 0,
                'groupcreated' => false,
                'message'      => $e->getMessage(),
            ];
        }
    }

    /**
     * Recherche un groupe par nom sur le cours, le crée s'il n'existe pas.
     * @return array{0:int,1:bool} [groupid, groupcreated]
     */
    private static function get_or_create_group(int $courseid, string $groupname): array {
        global $DB;

        $existing = $DB->get_record('groups', ['courseid' => $courseid, 'name' => $groupname]);
        if ($existing) {
            return [(int) $existing->id, false];
        }

        $group = new \stdClass();
        $group->courseid = $courseid;
        $group->name = $groupname;
        $newgroupid = groups_create_group($group);
        return [$newgroupid, true];
    }

    /**
     * Génère un username Moodle valide et unique à partir d'un e-mail.
     */
    private static function generate_username(string $email): string {
        global $DB;

        $base = strtolower(preg_replace('/[^a-z0-9]/i', '', strstr($email, '@', true)));
        if ($base === '') {
            $base = 'user';
        }

        $username = $base;
        $i = 1;
        while ($DB->record_exists('user', ['username' => $username, 'deleted' => 0])) {
            $username = $base . $i;
            $i++;
        }
        return $username;
    }

    public static function execute_returns() {
        return new \external_single_structure([
            'success'      => new \external_value(PARAM_BOOL, 'Succès global de l\'opération'),
            'userid'       => new \external_value(PARAM_INT, 'ID utilisateur Moodle (0 si échec)'),
            'usercreated'  => new \external_value(PARAM_BOOL, 'Un nouveau compte a-t-il été créé'),
            'groupid'      => new \external_value(PARAM_INT, 'ID du groupe (0 si échec)'),
            'groupcreated' => new \external_value(PARAM_BOOL, 'Un nouveau groupe a-t-il été créé'),
            'message'      => new \external_value(PARAM_TEXT, 'Message de succès ou détail d\'erreur'),
        ]);
    }
}
