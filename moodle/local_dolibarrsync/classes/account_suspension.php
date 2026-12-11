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

namespace local_dolibarrsync;

/**
 * Suspension des comptes Moodle restés sans inscription active après une
 * désinscription depuis Dolibarr (réglage suspendidleaccounts, désactivé
 * par défaut).
 *
 * Le compte n'est jamais supprimé. Une préférence utilisateur mémorise
 * que la suspension vient du plugin : seule une suspension posée par le
 * plugin est levée automatiquement à la prochaine inscription depuis
 * Dolibarr ; un compte suspendu par un administrateur le reste.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class account_suspension {
    /** @var string Préférence posée sur un compte suspendu par le plugin. */
    const PREFERENCE = 'local_dolibarrsync_suspendedbysync';

    /**
     * Le réglage est-il activé ?
     *
     * @return bool
     */
    public static function enabled(): bool {
        return (bool) get_config('local_dolibarrsync', 'suspendidleaccounts');
    }

    /**
     * L'utilisateur a-t-il au moins une inscription active sur la
     * plateforme (inscription et méthode actives, date de fin non dépassée) ?
     *
     * @param int $userid
     * @return bool
     */
    public static function has_active_enrolment(int $userid): bool {
        global $DB;

        $sql = 'SELECT 1
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
                 WHERE ue.userid = :userid
                   AND ue.status = :uestatus
                   AND e.status = :estatus
                   AND (ue.timeend = 0 OR ue.timeend > :now)';
        return $DB->record_exists_sql($sql, [
            'userid'   => $userid,
            'uestatus' => ENROL_USER_ACTIVE,
            'estatus'  => ENROL_INSTANCE_ENABLED,
            'now'      => time(),
        ]);
    }

    /**
     * Suspend le compte s'il ne lui reste aucune inscription active et que
     * le réglage est activé. Jamais pour un administrateur du site ni pour
     * le compte qui appelle le service web.
     *
     * @param \stdClass $user
     * @return bool Le compte a-t-il été suspendu par cet appel
     */
    public static function suspend_if_idle(\stdClass $user): bool {
        global $CFG, $USER;

        $protected = is_siteadmin($user->id) || (int) $user->id === (int) $USER->id || isguestuser($user);
        if (!self::enabled() || !empty($user->suspended) || !empty($user->deleted) || $protected) {
            return false;
        }
        if (self::has_active_enrolment((int) $user->id)) {
            return false;
        }

        require_once($CFG->dirroot . '/user/lib.php');
        user_update_user((object) ['id' => $user->id, 'suspended' => 1], false, true);
        set_user_preference(self::PREFERENCE, 1, $user->id);
        // Moodle 4.5 renomme kill_user_sessions en destroy_user_sessions.
        if (method_exists(\core\session\manager::class, 'destroy_user_sessions')) {
            \core\session\manager::destroy_user_sessions($user->id);
        } else {
            \core\session\manager::kill_user_sessions($user->id);
        }
        return true;
    }

    /**
     * Lève une suspension posée par le plugin (jamais celle d'un
     * administrateur).
     *
     * @param \stdClass $user
     * @return bool Le compte a-t-il été réactivé par cet appel
     */
    public static function reactivate(\stdClass $user): bool {
        global $CFG;

        if (!get_user_preferences(self::PREFERENCE, null, $user->id)) {
            return false;
        }
        // Préférence retirée dans tous les cas : si un administrateur a
        // déjà réactivé le compte, une suspension qu'il poserait plus tard
        // ne doit pas être levée par le plugin.
        unset_user_preference(self::PREFERENCE, $user->id);
        if (empty($user->suspended)) {
            return false;
        }

        require_once($CFG->dirroot . '/user/lib.php');
        user_update_user((object) ['id' => $user->id, 'suspended' => 0], false, true);
        return true;
    }
}
