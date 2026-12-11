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
use core_privacy\local\request\writer;
use local_dolibarrsync\task\send_credentials;

/**
 * Tests de l'API Privacy.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_dolibarrsync\privacy\provider
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_dolibarrsync\privacy\provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('local_dolibarrsync'))->get_collection();

        $names = array_map(fn($item) => $item->get_name(), $items);
        $this->assertContains(send_credentials::PREFERENCE, $names);
        $this->assertContains(\local_dolibarrsync\account_suspension::PREFERENCE, $names);
        $this->assertContains('dolibarr', $names);
    }

    public function test_export_user_preferences(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        set_user_preference(send_credentials::PREFERENCE, 1, $user);
        set_user_preference(\local_dolibarrsync\account_suspension::PREFERENCE, 1, $user);

        provider::export_user_preferences($user->id);

        $writer = writer::with_context(\context_system::instance());
        $this->assertTrue($writer->has_any_data());
        $prefs = $writer->get_user_preferences('local_dolibarrsync');
        $this->assertSame(get_string('yes'), $prefs->{send_credentials::PREFERENCE}->value);
        $this->assertSame(get_string('yes'), $prefs->{\local_dolibarrsync\account_suspension::PREFERENCE}->value);
    }

    public function test_export_without_preference_exports_nothing(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();

        provider::export_user_preferences($user->id);

        $this->assertFalse(writer::with_context(\context_system::instance())->has_any_data());
    }
}
