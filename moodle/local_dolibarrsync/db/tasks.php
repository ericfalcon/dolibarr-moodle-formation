<?php
// Tâches planifiées du plugin local_dolibarrsync.

defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        'classname' => 'local_dolibarrsync\task\send_credentials',
        'blocking'  => 0,
        'minute'    => '*',
        'hour'      => '*',
        'day'       => '*',
        'month'     => '*',
        'dayofweek' => '*',
    ],
];
