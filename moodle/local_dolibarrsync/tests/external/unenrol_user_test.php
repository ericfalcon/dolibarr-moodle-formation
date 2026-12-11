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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_dolibarrsync\external\unenrol_user::class)]
/**
 * Tests de la fonction externe unenrol_user.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_dolibarrsync\external\unenrol_user
 */
final class unenrol_user_test extends \externallib_advanced_testcase {
    /** @var \stdClass */
    private $course;

    /** @var \stdClass */
    private $user;

    /** @var \stdClass */
    private $group;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->user = $generator->create_user(['email' => 'Jeanne.Martin@Example.com']);
        $generator->enrol_user($this->user->id, $this->course->id, 'student', 'manual');
        $this->group = $generator->create_group(['courseid' => $this->course->id, 'name' => 'Session_A']);
        $generator->create_group_member(['groupid' => $this->group->id, 'userid' => $this->user->id]);
    }

    /**
     * Appelle la fonction comme le ferait le service web (nettoyage des
     * valeurs de retour compris).
     *
     * @param string $email Email du participant
     * @param string $group Nom du groupe
     * @param bool $suspend Suspendre l'inscription au cours
     * @param int $userid ID utilisateur Moodle connu
     * @return array
     */
    private function call(string $email, string $group = 'Session_A', bool $suspend = true, int $userid = 0): array {
        $result = unenrol_user::execute($this->course->id, $email, $group, $suspend, $userid);
        return \core_external\external_api::clean_returnvalue(unenrol_user::execute_returns(), $result);
    }

    /**
     * Statut de l'inscription manuelle du participant.
     *
     * @return int
     */
    private function enrolment_status(): int {
        global $DB;
        $sql = 'SELECT ue.status FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                 WHERE e.courseid = ? AND e.enrol = ? AND ue.userid = ?';
        return (int) $DB->get_field_sql($sql, [$this->course->id, 'manual', $this->user->id], MUST_EXIST);
    }

    public function test_removes_from_group_and_suspends(): void {
        $result = $this->call('jeanne.martin@example.com');

        $this->assertTrue($result['success']);
        $this->assertEquals($this->user->id, $result['userid']);
        $this->assertTrue($result['groupremoved']);
        $this->assertTrue($result['suspended']);
        $this->assertFalse(groups_is_member($this->group->id, $this->user->id));
        $this->assertSame(ENROL_USER_SUSPENDED, $this->enrolment_status());

        // Jamais de suppression : l'inscription existe toujours, suspendue.
        $context = \context_course::instance($this->course->id);
        $this->assertTrue(is_enrolled($context, $this->user));
        $this->assertFalse(is_enrolled($context, $this->user, '', true));
    }

    public function test_keeps_course_access_when_not_asked_to_suspend(): void {
        $result = $this->call('jeanne.martin@example.com', 'Session_A', false);

        $this->assertTrue($result['success']);
        $this->assertTrue($result['groupremoved']);
        $this->assertFalse($result['suspended']);
        $this->assertSame(ENROL_USER_ACTIVE, $this->enrolment_status());
    }

    public function test_moodle_user_id_takes_precedence_over_email(): void {
        // Adresse modifiée dans Moodle depuis l'inscription : l'ID connu
        // de Dolibarr suffit.
        $result = $this->call('ancienne.adresse@example.com', 'Session_A', true, (int) $this->user->id);

        $this->assertTrue($result['success']);
        $this->assertEquals($this->user->id, $result['userid']);
        $this->assertTrue($result['suspended']);
    }

    public function test_is_idempotent(): void {
        $this->call('jeanne.martin@example.com');

        $result = $this->call('jeanne.martin@example.com');

        $this->assertTrue($result['success']);
        $this->assertFalse($result['groupremoved']);
        $this->assertFalse($result['suspended']);
        $this->assertSame(ENROL_USER_SUSPENDED, $this->enrolment_status());
    }

    public function test_unknown_user_or_group_is_not_an_error(): void {
        $unknown = $this->call('inconnu@example.com');
        $this->assertTrue($unknown['success']);
        $this->assertSame(0, $unknown['userid']);

        $nogroup = $this->call('jeanne.martin@example.com', 'Groupe_inexistant');
        $this->assertTrue($nogroup['success']);
        $this->assertFalse($nogroup['groupremoved']);
        $this->assertTrue($nogroup['suspended']);
        $this->assertTrue(groups_is_member($this->group->id, $this->user->id));
    }

    public function test_enrol_user_reactivates_suspended_enrolment(): void {
        $this->call('jeanne.martin@example.com');
        $this->assertSame(ENROL_USER_SUSPENDED, $this->enrolment_status());

        $enrol = enrol_user::execute($this->course->id, 'jeanne.martin@example.com', 'Jeanne', 'Martin', 'Session_B');

        $this->assertTrue($enrol['success']);
        $this->assertSame(ENROL_USER_ACTIVE, $this->enrolment_status());
        $this->assertTrue(groups_is_member($enrol['groupid'], $this->user->id));
    }

    public function test_account_not_suspended_by_default(): void {
        $result = $this->call('jeanne.martin@example.com');

        $this->assertTrue($result['suspended']);
        $this->assertFalse($result['accountsuspended']);
        $this->assertEquals(0, \core_user::get_user($this->user->id)->suspended);
    }

    public function test_idle_account_is_suspended_then_reactivated_by_enrol_user(): void {
        set_config('suspendidleaccounts', 1, 'local_dolibarrsync');

        $result = $this->call('jeanne.martin@example.com');

        $this->assertTrue($result['accountsuspended']);
        $this->assertEquals(1, \core_user::get_user($this->user->id)->suspended);
        $this->assertEquals(1, get_user_preferences(\local_dolibarrsync\account_suspension::PREFERENCE, null, $this->user->id));

        // Nouvelle inscription depuis Dolibarr : compte réactivé.
        $enrol = enrol_user::execute($this->course->id, 'jeanne.martin@example.com', 'Jeanne', 'Martin', 'Session_B');

        $this->assertTrue($enrol['success']);
        $this->assertTrue($enrol['accountreactivated']);
        $this->assertEquals(0, \core_user::get_user($this->user->id)->suspended);
        $this->assertSame(ENROL_USER_ACTIVE, $this->enrolment_status());
        $this->assertNull(get_user_preferences(\local_dolibarrsync\account_suspension::PREFERENCE, null, $this->user->id));
    }

    public function test_account_with_another_active_enrolment_is_not_suspended(): void {
        set_config('suspendidleaccounts', 1, 'local_dolibarrsync');
        $other = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->user->id, $other->id, 'student');

        $result = $this->call('jeanne.martin@example.com');

        $this->assertTrue($result['suspended'], $result['message']);
        $this->assertFalse($result['accountsuspended']);
        $this->assertEquals(0, \core_user::get_user($this->user->id)->suspended);
    }

    public function test_account_suspended_by_admin_is_not_reactivated(): void {
        set_config('suspendidleaccounts', 1, 'local_dolibarrsync');
        \local_dolibarrsync\compat::update_user((object) ['id' => $this->user->id, 'suspended' => 1], false, false);

        $enrol = enrol_user::execute($this->course->id, 'jeanne.martin@example.com', 'Jeanne', 'Martin', 'Session_B');

        $this->assertTrue($enrol['success']);
        $this->assertFalse($enrol['accountreactivated']);
        $this->assertEquals(1, \core_user::get_user($this->user->id)->suspended);
    }

    public function test_site_admin_is_never_suspended(): void {
        set_config('suspendidleaccounts', 1, 'local_dolibarrsync');
        $admin = get_admin();
        $this->getDataGenerator()->enrol_user($admin->id, $this->course->id, 'student', 'manual');

        $result = $this->call($admin->email, 'Session_A', true, (int) $admin->id);

        $this->assertTrue($result['suspended']);
        $this->assertFalse($result['accountsuspended']);
        $this->assertEquals(0, \core_user::get_user($admin->id)->suspended);
    }

    public function test_requires_enrol_capability(): void {
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $this->course->id, 'student');
        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        unenrol_user::execute($this->course->id, 'jeanne.martin@example.com', 'Session_A');
    }
}
