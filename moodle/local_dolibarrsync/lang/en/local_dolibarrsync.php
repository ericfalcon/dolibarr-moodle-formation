<?php
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Dolibarr Sync';
$string['manualenrolnotfound'] = 'Manual enrolment method is not enabled on this course.';
$string['studentrolenotfound'] = 'The "Student" role (shortname student) could not be found on this Moodle instance.';
$string['inactivitythreshold'] = 'Inactivity threshold (minutes)';
$string['inactivitythreshold_desc'] = 'Idle time, in minutes, beyond which two consecutive actions are considered to belong to separate connection sessions. Used to estimate connection time (remote attendance tracking, progress tracking, funder hour justification). Defaults to 20 minutes, adjustable to your own criteria.';
$string['sendnewuserpasswords'] = 'Send credentials to new accounts';
$string['sendnewuserpasswords_desc'] = 'When an enrolment from Dolibarr creates a Moodle account, the "Send new user passwords" scheduled task generates a password, emails it to the learner and forces a change at first login. Disable this if your users sign in through SSO (CAS, OAuth 2, LDAP…).';
