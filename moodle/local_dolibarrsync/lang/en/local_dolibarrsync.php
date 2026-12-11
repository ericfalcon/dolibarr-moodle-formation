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
 * Language strings for local_dolibarrsync.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['inactivitythreshold'] = 'Inactivity threshold (minutes)';
$string['inactivitythreshold_desc'] = 'Idle time, in minutes, beyond which two consecutive actions are considered to belong to separate connection sessions. Used to estimate connection time (remote attendance tracking, progress tracking, funder hour justification). Defaults to 20 minutes, adjustable to your own criteria.';
$string['manualenrolnotfound'] = 'Manual enrolment method is not enabled on this course.';
$string['maxemailsperminute'] = 'Maximum credential emails per minute';
$string['maxemailsperminute_desc'] = 'Sending cap of the "Send credentials to accounts created from Dolibarr" task, which runs every minute. Accounts beyond the cap wait for the next run. Set it according to your mail server limit (25 by default). If Dolibarr uses the same sending account, split the limit between both.';
$string['multipleusersemail'] = 'Several Moodle accounts use the address {$a}: enrolment refused so as not to pick the wrong account. Merge or fix the accounts in Moodle, then retry the enrolment.';
$string['pluginname'] = 'Dolibarr Sync';
$string['privacy:metadata:dolibarr'] = 'The plugin sends data to the training organisation\'s Dolibarr instance through the web service, for the administrative management of training (enrolments, tracking, certificates).';
$string['privacy:metadata:dolibarr:competencyresult'] = 'Aggregated course competency result, used for end-of-training certificates.';
$string['privacy:metadata:dolibarr:completion'] = 'Course enrolment and completion status (progress, completion date).';
$string['privacy:metadata:dolibarr:connectiontime'] = 'Connection time estimated from Moodle logs (first and last access, cumulated duration).';
$string['privacy:metadata:dolibarr:email'] = 'Learner email address, used as the matching key between Moodle and Dolibarr.';
$string['privacy:metadata:dolibarr:firstname'] = 'Learner first name.';
$string['privacy:metadata:dolibarr:lastname'] = 'Learner last name.';
$string['privacy:metadata:preference:sendcredentials'] = 'Indicates that an account created from Dolibarr is waiting for its credentials to be emailed. Removed once sent.';
$string['privacy:metadata:preference:suspendedbysync'] = 'Indicates that the account was suspended by the plugin because it had no active enrolment left after an unenrolment from Dolibarr. Removed when the account is reactivated.';
$string['sendnewuserpasswords'] = 'Send credentials to new accounts';
$string['sendnewuserpasswords_desc'] = 'When an enrolment from Dolibarr creates a Moodle account, the "Send new user passwords" scheduled task generates a password, emails it to the learner and forces a change at first login. Disable this if your users sign in through SSO (CAS, OAuth 2, LDAP…).';
$string['studentrolenotfound'] = 'The "Student" role (shortname student) could not be found on this Moodle instance.';
$string['suspendidleaccounts'] = 'Suspend accounts without active enrolments';
$string['suspendidleaccounts_desc'] = 'When an enrolment is deleted in Dolibarr, the learner is removed from the session group and their course enrolment is suspended. With this option, their Moodle account is suspended too if they have no active enrolment left on the site (the account is never deleted). The account is reactivated automatically at their next enrolment from Dolibarr. Site administrators and accounts suspended by an administrator are never affected.';
$string['tasksendcredentials'] = 'Send credentials to accounts created from Dolibarr';
