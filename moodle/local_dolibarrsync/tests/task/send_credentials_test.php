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

namespace local_dolibarrsync\task;

/**
 * Tests de la tâche d'envoi plafonné des identifiants.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_dolibarrsync\task\send_credentials
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_dolibarrsync\task\send_credentials::class)]
final class send_credentials_test extends \advanced_testcase {
    /**
     * Crée $count comptes en attente d'identifiants.
     *
     * @param int $count Nombre de comptes à créer
     * @return \stdClass[]
     */
    private function create_pending_users(int $count): array {
        $users = [];
        for ($i = 0; $i < $count; $i++) {
            $user = $this->getDataGenerator()->create_user();
            set_user_preference(send_credentials::PREFERENCE, 1, $user);
            $users[] = $user;
        }
        return $users;
    }

    /**
     * Exécute la tâche et renvoie sa sortie (mtrace).
     *
     * @return string
     */
    private function run_task(): string {
        $task = new send_credentials();
        ob_start();
        $task->execute();
        return ob_get_clean();
    }

    public function test_sends_credentials_and_forces_password_change(): void {
        $this->resetAfterTest();
        [$user] = $this->create_pending_users(1);
        $sink = $this->redirectEmails();

        $this->run_task();

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame($user->email, $messages[0]->to);
        // Par identifiant (et non par objet) : l'objet $user garde en cache
        // les préférences lues avant l'exécution de la tâche.
        $this->assertNull(get_user_preferences(send_credentials::PREFERENCE, null, $user->id));
        $this->assertEquals(1, get_user_preferences('auth_forcepasswordchange', null, $user->id));
    }

    public function test_respects_default_limit_of_25_per_run(): void {
        $this->resetAfterTest();
        $this->create_pending_users(30);
        $sink = $this->redirectEmails();

        $output = $this->run_task();
        $this->assertCount(25, $sink->get_messages());
        $this->assertStringContainsString('5 en attente', $output);

        $sink->clear();
        $this->run_task();
        $this->assertCount(5, $sink->get_messages());
    }

    public function test_respects_configured_limit_oldest_first(): void {
        $this->resetAfterTest();
        set_config('maxemailsperminute', 2, 'local_dolibarrsync');
        $users = $this->create_pending_users(3);
        $sink = $this->redirectEmails();

        $this->run_task();

        $recipients = array_map(fn($m) => $m->to, $sink->get_messages());
        $this->assertEqualsCanonicalizing([$users[0]->email, $users[1]->email], $recipients);
        $this->assertEquals(1, get_user_preferences(send_credentials::PREFERENCE, null, $users[2]->id));
    }

    public function test_skips_suspended_and_users_without_email(): void {
        $this->resetAfterTest();
        $suspended = $this->getDataGenerator()->create_user(['suspended' => 1]);
        set_user_preference(send_credentials::PREFERENCE, 1, $suspended);
        $noemail = $this->getDataGenerator()->create_user(['email' => '']);
        set_user_preference(send_credentials::PREFERENCE, 1, $noemail);
        $sink = $this->redirectEmails();

        $this->run_task();

        $this->assertCount(0, $sink->get_messages());
    }
}
