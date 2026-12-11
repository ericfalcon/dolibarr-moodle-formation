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

namespace local_dolibarrsync\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;

/**
 * API Privacy (RGPD) de local_dolibarrsync.
 *
 * Le plugin n'a aucune table propre. Il déclare :
 *  - la préférence utilisateur posée sur un compte créé depuis Dolibarr,
 *    en attente d'envoi de ses identifiants (supprimée après l'envoi) ;
 *  - la préférence posée sur un compte suspendu par le plugin faute
 *    d'inscription active (supprimée à la réactivation) ;
 *  - les données transmises au système externe Dolibarr via le service
 *    web (identité, suivi d'activité, complétion, compétences). Ces
 *    données sont ensuite sous la responsabilité de l'instance Dolibarr.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * Décrit les données personnelles stockées ou transmises.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_user_preference(
            \local_dolibarrsync\task\send_credentials::PREFERENCE,
            'privacy:metadata:preference:sendcredentials'
        );
        $collection->add_user_preference(
            \local_dolibarrsync\account_suspension::PREFERENCE,
            'privacy:metadata:preference:suspendedbysync'
        );

        $collection->add_external_location_link('dolibarr', [
            'email'            => 'privacy:metadata:dolibarr:email',
            'firstname'        => 'privacy:metadata:dolibarr:firstname',
            'lastname'         => 'privacy:metadata:dolibarr:lastname',
            'connectiontime'   => 'privacy:metadata:dolibarr:connectiontime',
            'completion'       => 'privacy:metadata:dolibarr:completion',
            'competencyresult' => 'privacy:metadata:dolibarr:competencyresult',
        ], 'privacy:metadata:dolibarr');

        return $collection;
    }

    /**
     * Exporte les préférences du plugin pour un utilisateur.
     *
     * @param int $userid
     */
    public static function export_user_preferences(int $userid) {
        $pending = get_user_preferences(\local_dolibarrsync\task\send_credentials::PREFERENCE, null, $userid);
        if ($pending !== null) {
            writer::export_user_preference(
                'local_dolibarrsync',
                \local_dolibarrsync\task\send_credentials::PREFERENCE,
                transform::yesno((bool) $pending),
                get_string('privacy:metadata:preference:sendcredentials', 'local_dolibarrsync')
            );
        }
        $suspended = get_user_preferences(\local_dolibarrsync\account_suspension::PREFERENCE, null, $userid);
        if ($suspended !== null) {
            writer::export_user_preference(
                'local_dolibarrsync',
                \local_dolibarrsync\account_suspension::PREFERENCE,
                transform::yesno((bool) $suspended),
                get_string('privacy:metadata:preference:suspendedbysync', 'local_dolibarrsync')
            );
        }
    }
}
