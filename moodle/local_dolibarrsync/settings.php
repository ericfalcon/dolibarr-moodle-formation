<?php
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
}
