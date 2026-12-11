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

namespace local_dolibarrsync;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/dolibarrsync/lib.php');

/**
 * Tests du calcul du temps de connexion par sessions d'activité.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::local_dolibarrsync_compute_session_stats
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('local_dolibarrsync_compute_session_stats')]
final class lib_test extends \basic_testcase {
    public function test_no_event(): void {
        $stats = local_dolibarrsync_compute_session_stats([]);
        $this->assertSame(0, $stats['totalseconds']);
        $this->assertSame(0, $stats['sessioncount']);
        $this->assertSame(0, $stats['eventcount']);
        $this->assertSame(0, $stats['activedays']);
    }

    public function test_single_event_counts_zero_seconds(): void {
        $stats = local_dolibarrsync_compute_session_stats([1000]);
        $this->assertSame(0, $stats['totalseconds']);
        $this->assertSame(1, $stats['sessioncount']);
        $this->assertSame(1000, $stats['firstaccess']);
        $this->assertSame(1000, $stats['lastaccess']);
    }

    public function test_events_within_threshold_form_one_session(): void {
        // 0, +10 min, +25 min : écarts < 20 min -> une session de 25 min.
        $stats = local_dolibarrsync_compute_session_stats([0, 600, 1500]);
        $this->assertSame(1500, $stats['totalseconds']);
        $this->assertSame(1, $stats['sessioncount']);
    }

    public function test_long_silence_splits_sessions(): void {
        // Session 1 : 0 -> 600. Silence de 2 h. Session 2 : 7800 -> 8400.
        $stats = local_dolibarrsync_compute_session_stats([0, 600, 7800, 8400]);
        $this->assertSame(1200, $stats['totalseconds']);
        $this->assertSame(2, $stats['sessioncount']);
        $this->assertSame(4, $stats['eventcount']);
    }

    public function test_unsorted_input_and_custom_threshold(): void {
        // Seuil de 5 min : l'écart de 10 min coupe la session.
        $stats = local_dolibarrsync_compute_session_stats(['600', 0, 120], 300);
        $this->assertSame(120, $stats['totalseconds']);
        $this->assertSame(2, $stats['sessioncount']);
        $this->assertSame(0, $stats['firstaccess']);
        $this->assertSame(600, $stats['lastaccess']);
    }

    public function test_active_days(): void {
        $day = 86400;
        $stats = local_dolibarrsync_compute_session_stats([10, 20, $day + 10, 3 * $day]);
        $this->assertSame(3, $stats['activedays']);
    }
}
