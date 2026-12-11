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

use local_dolibarrsync\task\send_credentials;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Tests de la fonction externe enrol_user.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_dolibarrsync\external\enrol_user
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_dolibarrsync\external\enrol_user::class)]
final class enrol_user_test extends \externallib_advanced_testcase {
    /** @var \stdClass */
    private $course;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
    }

    /**
     * Appelle la fonction comme le ferait le service web (nettoyage des
     * valeurs de retour compris).
     *
     * @param string $email Email du participant
     * @param string $group Nom du groupe
     * @param int $timestart Début d'inscription
     * @param int $timeend Fin d'inscription
     * @return array
     */
    private function call(string $email, string $group = 'Session_A', int $timestart = 0, int $timeend = 0): array {
        $result = enrol_user::execute($this->course->id, $email, 'Jeanne', 'Martin', $group, $timestart, $timeend);
        return \core_external\external_api::clean_returnvalue(enrol_user::execute_returns(), $result);
    }

    public function test_creates_user_enrols_and_groups(): void {
        global $DB;

        $result = $this->call('jeanne.martin@example.com', 'Session_A', 1000, 2000);

        $this->assertTrue($result['success']);
        $this->assertTrue($result['usercreated']);
        $this->assertTrue($result['groupcreated']);
        $this->assertTrue($result['credentialsqueued']);

        $user = $DB->get_record('user', ['id' => $result['userid']], '*', MUST_EXIST);
        $this->assertSame('jeanne.martin@example.com', $user->email);
        $this->assertSame('jeannemartin', $user->username);
        $this->assertSame('manual', $user->auth);

        $context = \context_course::instance($this->course->id);
        $this->assertTrue(is_enrolled($context, $user));
        $studentroleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $this->assertTrue(user_has_role_assignment($user->id, $studentroleid, $context->id));
        $this->assertTrue(groups_is_member($result['groupid'], $user->id));

        $ue = $DB->get_record_sql('SELECT ue.* FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                   WHERE e.courseid = ? AND ue.userid = ?', [$this->course->id, $user->id]);
        $this->assertEquals(1000, $ue->timestart);
        $this->assertEquals(2000, $ue->timeend);

        $this->assertEquals(1, get_user_preferences(send_credentials::PREFERENCE, null, $user));
    }

    public function test_existing_user_matched_case_insensitively(): void {
        $existing = $this->getDataGenerator()->create_user(['email' => 'Paul.Durand@Example.com']);

        $result = $this->call('paul.durand@example.com');

        $this->assertTrue($result['success']);
        $this->assertFalse($result['usercreated']);
        $this->assertFalse($result['credentialsqueued']);
        $this->assertEquals($existing->id, $result['userid']);
        $this->assertNull(get_user_preferences(send_credentials::PREFERENCE, null, $existing));
    }

    public function test_existing_group_is_reused(): void {
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id, 'name' => 'Session_B']);

        $result = $this->call('a@example.com', 'Session_B');

        $this->assertTrue($result['success']);
        $this->assertFalse($result['groupcreated']);
        $this->assertEquals($group->id, $result['groupid']);
    }

    public function test_duplicate_email_is_refused(): void {
        global $DB;
        set_config('allowaccountssameemail', 1);
        $this->getDataGenerator()->create_user(['email' => 'double@example.com']);
        $this->getDataGenerator()->create_user(['email' => 'DOUBLE@example.com']);
        $before = $DB->count_records('user');

        $result = $this->call('double@example.com');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('double@example.com', $result['message']);
        $this->assertSame($before, $DB->count_records('user'));
    }

    public function test_error_is_returned_structured(): void {
        global $DB;
        // Pas de méthode d'inscription manuelle : l'appel doit échouer
        // proprement, sans exception, avec un message lisible.
        //
        // L'annulation réelle en base n'est pas vérifiable ici : PHPUnit
        // (Moodle 4.5) exécute chaque test dans sa propre transaction, si
        // bien que notre transaction n'est jamais la plus externe. En
        // service web réel, elle l'est et le compte créé est annulé.
        $DB->delete_records('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual']);

        $result = $this->call('nouveau@example.com');

        $this->assertFalse($result['success']);
        $this->assertSame(0, $result['userid']);
        $this->assertFalse($result['usercreated']);
        $this->assertSame(get_string('manualenrolnotfound', 'local_dolibarrsync'), $result['message']);
    }

    public function test_credentials_not_queued_when_disabled(): void {
        set_config('sendnewuserpasswords', 0, 'local_dolibarrsync');

        $result = $this->call('sso@example.com');

        $this->assertTrue($result['success']);
        $this->assertTrue($result['usercreated']);
        $this->assertFalse($result['credentialsqueued']);
        $this->assertNull(get_user_preferences(send_credentials::PREFERENCE, null, $result['userid']));
    }

    public function test_username_is_made_unique(): void {
        $this->getDataGenerator()->create_user(['username' => 'homonyme', 'email' => 'autre@example.org']);

        $result = $this->call('homonyme@example.com');

        $this->assertTrue($result['success']);
        $this->assertSame('homonyme1', \core_user::get_user($result['userid'])->username);
    }

    public function test_requires_enrol_capability(): void {
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $this->course->id, 'student');
        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        enrol_user::execute($this->course->id, 'x@example.com', 'X', 'Y', 'G');
    }
}
