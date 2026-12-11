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

defined('MOODLE_INTERNAL') || die();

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
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrol_user extends \core_external\external_api {
    /**
     * Paramètres de la fonction externe.
     *
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters() {
        return new \core_external\external_function_parameters([
            'courseid'      => new \core_external\external_value(PARAM_INT, 'ID du cours Moodle'),
            'useremail'     => new \core_external\external_value(PARAM_EMAIL, 'E-mail du participant (clé de matching)'),
            'userfirstname' => new \core_external\external_value(PARAM_TEXT, 'Prénom (utilisé seulement si création de compte)'),
            'userlastname'  => new \core_external\external_value(PARAM_TEXT, 'Nom (utilisé seulement si création de compte)'),
            'groupname' => new \core_external\external_value(
                PARAM_TEXT,
                'Nom du groupe (généré côté Dolibarr, ex. Session_2026-07)'
            ),
            'timestart' => new \core_external\external_value(
                PARAM_INT,
                'Timestamp Unix de début d\'inscription',
                VALUE_DEFAULT,
                0
            ),
            'timeend' => new \core_external\external_value(
                PARAM_INT,
                'Timestamp Unix de fin d\'inscription',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Exécute la fonction externe.
     *
     * @param int $courseid ID du cours Moodle
     * @param string $useremail E-mail du participant (clé de matching)
     * @param string $userfirstname Prénom (utilisé seulement si création de compte)
     * @param string $userlastname Nom (utilisé seulement si création de compte)
     * @param string $groupname Nom du groupe (généré côté Dolibarr, ex. Session_2026-07)
     * @param int $timestart Timestamp Unix de début d'inscription
     * @param int $timeend Timestamp Unix de fin d'inscription
     * @return array
     */
    public static function execute($courseid, $useremail, $userfirstname, $userlastname, $groupname, $timestart = 0, $timeend = 0) {
        global $DB, $CFG;

        $params = self::validate_parameters(self::execute_parameters(), compact(
            'courseid',
            'useremail',
            'userfirstname',
            'userlastname',
            'groupname',
            'timestart',
            'timeend'
        ));

        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('enrol/manual:enrol', $context);

        $transaction = $DB->start_delegated_transaction();

        try {
            // 1. Utilisateur : recherche par e-mail, création sinon.
            $user = self::find_user_by_email($params['useremail']);
            $usercreated = false;
            $credentialsqueued = false;
            $accountreactivated = false;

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

                // Identifiants : le mot de passe aléatoire ci-dessus n'est
                // connu de personne. Le compte est mis en file d'attente
                // pour la tâche planifiée du plugin
                // (\local_dolibarrsync\task\send_credentials, chaque
                // minute) qui génère un nouveau mot de passe, l'envoie par
                // email et force son changement à la première connexion,
                // dans la limite d'emails par minute réglée dans le plugin
                // (la tâche native de Moodle, elle, enverrait tout d'un
                // coup). L'email part donc après la validation de cette
                // transaction : un compte annulé par rollback ne reçoit
                // jamais d'identifiants. Désactivable dans les réglages du
                // plugin (sites en SSO, où l'email est inutile).
                if (self::send_new_user_passwords_enabled()) {
                    set_user_preference(\local_dolibarrsync\task\send_credentials::PREFERENCE, 1, $user);
                    $credentialsqueued = true;
                }
            }

            // Compte suspendu par le plugin faute d'inscription active
            // (réglage suspendidleaccounts) : réactivé par la nouvelle
            // inscription. Une suspension posée par un administrateur est
            // conservée.
            if (!$usercreated) {
                $accountreactivated = \local_dolibarrsync\account_suspension::reactivate($user);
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

            // Statut actif explicite : sans lui, Moodle met à jour les dates
            // d'une inscription existante mais la laisse suspendue (après
            // une désinscription depuis Dolibarr ou une fin de session).
            $manualplugin->enrol_user(
                $manualinstance,
                $user->id,
                $studentroleid,
                $params['timestart'],
                $params['timeend'],
                ENROL_USER_ACTIVE
            );

            // 4. Ajout au groupe.
            if (!groups_is_member($groupid, $user->id)) {
                groups_add_member($groupid, $user->id);
            }

            $transaction->allow_commit();

            return [
                'success'           => true,
                'userid'            => $user->id,
                'usercreated'       => $usercreated,
                'credentialsqueued' => $credentialsqueued,
                'accountreactivated' => $accountreactivated,
                'groupid'           => $groupid,
                'groupcreated'      => $groupcreated,
                'message'           => 'Inscription réalisée avec succès.',
            ];
        } catch (\Throwable $e) {
            // La méthode rollback() annule la transaction PUIS relance l'exception :
            // sans ce try/catch, le retour structuré ci-dessous n'était
            // jamais atteint et Dolibarr recevait une exception brute.
            try {
                $transaction->rollback($e);
            } catch (\Throwable $rethrown) {
                // Attendu : on renvoie l'erreur sous forme structurée.
                unset($rethrown);
            }
            return [
                'success'           => false,
                'userid'            => 0,
                'usercreated'       => false,
                'credentialsqueued' => false,
                'accountreactivated' => false,
                'groupid'           => 0,
                'groupcreated'      => false,
                'message'           => $e->getMessage(),
            ];
        }
    }

    /**
     * Recherche le compte local correspondant à un e-mail, sans tenir
     * compte de la casse (Moodle stocke l'adresse telle que saisie).
     * Refuse de choisir si plusieurs comptes partagent l'adresse
     * (possible avec allowaccountssameemail) : inscrire le mauvais
     * compte serait pire qu'une erreur explicite.
     *
     * @param string $email Adresse email recherchée
     * @return \stdClass|null
     */
    public static function find_user_by_email(string $email): ?\stdClass {
        global $DB, $CFG;

        $select = $DB->sql_equal('email', ':email', false) . ' AND deleted = 0 AND mnethostid = :mnethostid';
        $users = $DB->get_records_select('user', $select, [
            'email'      => $email,
            'mnethostid' => $CFG->mnet_localhost_id,
        ], 'id ASC', '*', 0, 2);

        if (count($users) > 1) {
            throw new \moodle_exception('multipleusersemail', 'local_dolibarrsync', '', $email);
        }
        return $users ? reset($users) : null;
    }

    /**
     * Envoi des identifiants aux comptes créés : activé par défaut, y
     * compris tant que le réglage n'a jamais été enregistré (false).
     */
    private static function send_new_user_passwords_enabled(): bool {
        $value = get_config('local_dolibarrsync', 'sendnewuserpasswords');
        return $value === false ? true : (bool) $value;
    }

    /**
     * Recherche un groupe par nom sur le cours, le crée s'il n'existe pas.
     *
     * @param int $courseid ID du cours
     * @param string $groupname Nom du groupe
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
     *
     * @param string $email Adresse email du participant
     * @return string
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

    /**
     * Structure de la valeur de retour.
     *
     * @return \core_external\external_description
     */
    public static function execute_returns() {
        return new \core_external\external_single_structure([
            'success'      => new \core_external\external_value(PARAM_BOOL, 'Succès global de l\'opération'),
            'userid'       => new \core_external\external_value(PARAM_INT, 'ID utilisateur Moodle (0 si échec)'),
            'usercreated'  => new \core_external\external_value(PARAM_BOOL, 'Un nouveau compte a-t-il été créé'),
            'credentialsqueued' => new \core_external\external_value(
                PARAM_BOOL,
                'Envoi des identifiants par email programmé (nouveau compte uniquement)'
            ),
            'accountreactivated' => new \core_external\external_value(
                PARAM_BOOL,
                'Compte suspendu par le plugin faute d\'inscription active, réactivé par cette inscription'
            ),
            'groupid'      => new \core_external\external_value(PARAM_INT, 'ID du groupe (0 si échec)'),
            'groupcreated' => new \core_external\external_value(PARAM_BOOL, 'Un nouveau groupe a-t-il été créé'),
            'message'      => new \core_external\external_value(PARAM_TEXT, 'Message de succès ou détail d\'erreur'),
        ]);
    }
}
