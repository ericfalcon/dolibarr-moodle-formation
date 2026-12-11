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
 * Compatibilité entre versions de Moodle (4.2 à 5.3).
 *
 * Moodle 5.3 déprécie user_create_user() et user_update_user() au profit
 * de \core\user::create_user() et \core\user::update_user() (MDL-82650),
 * absentes des versions précédentes.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class compat {
    /**
     * Crée un compte utilisateur.
     *
     * @param \stdClass $user Données du compte
     * @param bool $updatepassword Hacher et enregistrer le mot de passe fourni
     * @param bool $triggerevent Déclencher l'événement user_created
     * @return int ID du compte créé
     */
    public static function create_user(\stdClass $user, bool $updatepassword = true, bool $triggerevent = true): int {
        global $CFG;

        if (method_exists(\core\user::class, 'create_user')) {
            return \core\user::create_user($user, $updatepassword, $triggerevent);
        }
        require_once($CFG->dirroot . '/user/lib.php');
        return user_create_user($user, $updatepassword, $triggerevent);
    }

    /**
     * Met à jour un compte utilisateur.
     *
     * @param \stdClass $user Champs à mettre à jour (id obligatoire)
     * @param bool $updatepassword Hacher et enregistrer le mot de passe fourni
     * @param bool $triggerevent Déclencher l'événement user_updated
     */
    public static function update_user(\stdClass $user, bool $updatepassword = true, bool $triggerevent = true): void {
        global $CFG;

        if (method_exists(\core\user::class, 'update_user')) {
            \core\user::update_user($user, $updatepassword, $triggerevent);
            return;
        }
        require_once($CFG->dirroot . '/user/lib.php');
        user_update_user($user, $updatepassword, $triggerevent);
    }
}
