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

namespace local_dolibarrsync\task;

/**
 * Envoie leurs identifiants aux comptes créés par enrol_user, dans la
 * limite d'emails par minute réglée dans le plugin (25 par défaut).
 *
 * Même traitement que la tâche native \core\task\send_new_user_passwords_task
 * (setnew_password_and_mail puis changement de mot de passe imposé),
 * mais plafonné : la tâche native envoie tous les comptes en attente
 * d'un coup, ce qui peut dépasser la limite d'un hébergeur de
 * messagerie après une inscription de groupe. Les comptes au-delà du
 * plafond restent en file et partent au passage suivant (chaque minute).
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_credentials extends \core\task\scheduled_task {
    /** Préférence utilisateur posée par enrol_user sur un compte créé. */
    public const PREFERENCE = 'local_dolibarrsync_sendcredentials';

    /** Plafond par défaut si le réglage n'a jamais été enregistré. */
    public const DEFAULT_MAX_PER_MINUTE = 25;

    /**
     * Nom de la tâche affiché aux administrateurs.
     *
     * @return string
     */
    public function get_name() {
        return get_string('tasksendcredentials', 'local_dolibarrsync');
    }

    /**
     * Envoie les identifiants des comptes en attente, dans la limite du plafond.
     */
    public function execute() {
        global $DB;

        $limit = (int) get_config('local_dolibarrsync', 'maxemailsperminute');
        if ($limit <= 0) {
            $limit = self::DEFAULT_MAX_PER_MINUTE;
        }

        $userfieldsapi = \core_user\fields::for_name();
        $namefields = $userfieldsapi->get_sql('u', false, '', '', false)->selects;

        // Plus anciens d'abord : un compte n'attend jamais indéfiniment.
        $sql = "SELECT u.id, u.email, u.auth, u.deleted, u.suspended, u.emailstop,
                       u.mnethostid, u.mailformat, u.username, u.lang, $namefields
                  FROM {user} u
                  JOIN {user_preferences} p ON p.userid = u.id
                 WHERE p.name = :pref AND " . $DB->sql_compare_text('p.value') . " = :value
                       AND u.email <> '' AND u.deleted = 0 AND u.suspended = 0
                       AND u.auth <> 'nologin'
              ORDER BY p.id ASC";
        $users = $DB->get_records_sql($sql, ['pref' => self::PREFERENCE, 'value' => '1'], 0, $limit);

        $sent = 0;
        foreach ($users as $user) {
            // Coût de hachage réduit, comme la tâche native : le hachage
            // est renforcé automatiquement à la première connexion.
            if (setnew_password_and_mail($user, true)) {
                unset_user_preference(self::PREFERENCE, $user);
                set_user_preference('auth_forcepasswordchange', 1, $user);
                $sent++;
            } else {
                mtrace('local_dolibarrsync: échec de l\'envoi des identifiants à l\'utilisateur ' . $user->id);
            }
        }

        $pending = $DB->count_records_select(
            'user_preferences',
            'name = :pref AND ' . $DB->sql_compare_text('value') . ' = :value',
            ['pref' => self::PREFERENCE, 'value' => '1']
        );
        mtrace("local_dolibarrsync: $sent email(s) d'identifiants envoyé(s) (plafond $limit/min), $pending en attente.");
    }
}
