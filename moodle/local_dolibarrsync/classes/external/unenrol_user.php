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
 * Désinscription synchronisée depuis Dolibarr (suppression d'une
 * inscription à une session) :
 *  1. Retrait du participant du groupe de la session
 *  2. Suspension de son inscription manuelle au cours, si Dolibarr le
 *     demande (le participant n'a plus d'autre session sur ce cours)
 *  3. Si le réglage suspendidleaccounts est activé, suspension du compte
 *     quand il ne lui reste aucune inscription active sur la plateforme
 *     (\local_dolibarrsync\account_suspension)
 *
 * Jamais de désinscription définitive : supprimer l'inscription
 * effacerait notes, achèvement et journaux, qui sont des preuves de
 * réalisation de la formation. Une inscription suspendue se réactive
 * d'un clic dans Moodle ou par un nouvel appel à enrol_user.
 *
 * Idempotent : un compte, un groupe ou une inscription introuvable
 * n'est pas une erreur, il n'y a simplement rien à faire.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class unenrol_user extends \core_external\external_api {
    /**
     * Paramètres de la fonction externe.
     *
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters() {
        return new \core_external\external_function_parameters([
            'courseid'  => new \core_external\external_value(PARAM_INT, 'ID du cours Moodle'),
            'useremail' => new \core_external\external_value(
                PARAM_EMAIL,
                'E-mail du participant (utilisé si userid est absent ou introuvable)'
            ),
            'groupname' => new \core_external\external_value(PARAM_TEXT, 'Nom du groupe de la session'),
            'suspend'   => new \core_external\external_value(
                PARAM_BOOL,
                'Suspendre aussi l\'inscription au cours',
                VALUE_DEFAULT,
                true
            ),
            'userid'    => new \core_external\external_value(
                PARAM_INT,
                'ID utilisateur Moodle connu de Dolibarr (0 si inconnu)',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Exécute la fonction externe.
     *
     * @param int $courseid ID du cours Moodle
     * @param string $useremail E-mail du participant
     * @param string $groupname Nom du groupe de la session
     * @param bool $suspend Suspendre aussi l'inscription au cours
     * @param int $userid ID utilisateur Moodle connu de Dolibarr (0 si inconnu)
     * @return array
     */
    public static function execute($courseid, $useremail, $groupname, $suspend = true, $userid = 0) {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), compact(
            'courseid',
            'useremail',
            'groupname',
            'suspend',
            'userid'
        ));

        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('enrol/manual:enrol', $context);

        $transaction = $DB->start_delegated_transaction();

        try {
            $user = null;
            if ($params['userid'] > 0) {
                $user = $DB->get_record('user', ['id' => $params['userid'], 'deleted' => 0]) ?: null;
            }
            if (!$user) {
                $user = enrol_user::find_user_by_email($params['useremail']);
            }

            if (!$user) {
                $transaction->allow_commit();
                return self::result(true, 0, false, false, false, 'Aucun compte Moodle pour ce participant : rien à faire.');
            }

            // 1. Groupe de la session.
            $groupremoved = false;
            $groupid = $DB->get_field('groups', 'id', ['courseid' => $params['courseid'], 'name' => $params['groupname']]);
            if ($groupid && groups_is_member($groupid, $user->id)) {
                groups_remove_member($groupid, $user->id);
                $groupremoved = true;
            }

            // 2. Inscription manuelle (instances désactivées comprises :
            // une inscription existante y reste valable).
            $suspended = false;
            $accountsuspended = false;
            if ($params['suspend']) {
                $manualplugin = enrol_get_plugin('manual');
                foreach (enrol_get_instances($params['courseid'], false) as $instance) {
                    if ($instance->enrol !== 'manual') {
                        continue;
                    }
                    $status = $DB->get_field('user_enrolments', 'status', [
                        'enrolid' => $instance->id,
                        'userid'  => $user->id,
                    ]);
                    if ($status !== false && (int) $status === ENROL_USER_ACTIVE) {
                        $manualplugin->update_user_enrol($instance, $user->id, ENROL_USER_SUSPENDED);
                        $suspended = true;
                    }
                }

                // 3. Compte resté sans inscription active.
                $accountsuspended = \local_dolibarrsync\account_suspension::suspend_if_idle($user);
            }

            $transaction->allow_commit();

            return self::result(true, (int) $user->id, $groupremoved, $suspended, $accountsuspended, 'Désinscription réalisée.');
        } catch (\Throwable $e) {
            // Même logique que enrol_user : rollback() relance l'exception,
            // on renvoie l'erreur sous forme structurée.
            try {
                $transaction->rollback($e);
            } catch (\Throwable $rethrown) {
                unset($rethrown);
            }
            return self::result(false, 0, false, false, false, $e->getMessage());
        }
    }

    /**
     * Construit la valeur de retour.
     *
     * @param bool $success Succès global
     * @param int $userid ID utilisateur Moodle (0 si aucun)
     * @param bool $groupremoved Retiré du groupe de la session
     * @param bool $suspended Inscription au cours suspendue
     * @param bool $accountsuspended Compte Moodle suspendu
     * @param string $message Message de succès ou détail d'erreur
     * @return array
     */
    private static function result(
        bool $success,
        int $userid,
        bool $groupremoved,
        bool $suspended,
        bool $accountsuspended,
        string $message
    ): array {
        return [
            'success'          => $success,
            'userid'           => $userid,
            'groupremoved'     => $groupremoved,
            'suspended'        => $suspended,
            'accountsuspended' => $accountsuspended,
            'message'          => $message,
        ];
    }

    /**
     * Structure de la valeur de retour.
     *
     * @return \core_external\external_description
     */
    public static function execute_returns() {
        return new \core_external\external_single_structure([
            'success'      => new \core_external\external_value(PARAM_BOOL, 'Succès global de l\'opération'),
            'userid'       => new \core_external\external_value(PARAM_INT, 'ID utilisateur Moodle (0 si aucun compte)'),
            'groupremoved' => new \core_external\external_value(PARAM_BOOL, 'Retiré du groupe de la session'),
            'suspended'    => new \core_external\external_value(PARAM_BOOL, 'Inscription au cours suspendue'),
            'accountsuspended' => new \core_external\external_value(
                PARAM_BOOL,
                'Compte Moodle suspendu, faute d\'inscription active (réglage suspendidleaccounts)'
            ),
            'message'      => new \core_external\external_value(PARAM_TEXT, 'Message de succès ou détail d\'erreur'),
        ]);
    }
}
