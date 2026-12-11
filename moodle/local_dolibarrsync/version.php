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
 * Plugin local_dolibarrsync
 * Expose une API métier consolidée pour la synchronisation avec Dolibarr
 * (catalogue de cours, inscription avec dates et groupe, détection IOMAD).
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_dolibarrsync';
$plugin->version   = 2026121103; // YYYYMMDDXX.
$plugin->release   = '0.12.0';
$plugin->requires  = 2023042400; // Moodle 4.2+ (API \core_external).
$plugin->maturity  = MATURITY_ALPHA;
