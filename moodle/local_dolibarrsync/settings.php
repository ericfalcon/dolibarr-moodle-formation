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

/**
 * Admin settings for local_dolibarrsync.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_dolibarrsync', get_string('pluginname', 'local_dolibarrsync'));
    $ADMIN->add('localplugins', $settings);

    $settings->add(new admin_setting_configtext(
        'local_dolibarrsync/inactivitythreshold',
        get_string('inactivitythreshold', 'local_dolibarrsync'),
        get_string('inactivitythreshold_desc', 'local_dolibarrsync'),
        20,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_dolibarrsync/sendnewuserpasswords',
        get_string('sendnewuserpasswords', 'local_dolibarrsync'),
        get_string('sendnewuserpasswords_desc', 'local_dolibarrsync'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_dolibarrsync/suspendidleaccounts',
        get_string('suspendidleaccounts', 'local_dolibarrsync'),
        get_string('suspendidleaccounts_desc', 'local_dolibarrsync'),
        0
    ));

    $settings->add(new admin_setting_configtext(
        'local_dolibarrsync/maxemailsperminute',
        get_string('maxemailsperminute', 'local_dolibarrsync'),
        get_string('maxemailsperminute_desc', 'local_dolibarrsync'),
        25,
        PARAM_INT
    ));
}
