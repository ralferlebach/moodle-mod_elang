<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Plugin version definition for mod_elang.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component    = 'mod_elang';
$plugin->version      = 2026122201;

// Moodle 4.5.0 LTS — hard minimum. The plugin runs on PHP 8.1 (Moodle 4.5)
// through PHP 8.4 (Moodle 5.2+), so no language feature above PHP 8.1 may be used.
// CI executes PHP 8.1 (Moodle 4.5 / MySQL 8.0) through 8.4 in blocking jobs and
// also checks 8.1 compatibility statically (#50, docs/dev/support-matrix.md).
$plugin->requires     = 2024100700;

// Supported from Moodle 4.5 LTS through 5.3 LTS. Every release in this range is
// installed and tested in blocking CI jobs; 5.3 needs PHP 8.3+, PostgreSQL 17+
// or MariaDB 11.4+, so its jobs run on those. Moodle main (the next release) is
// exercised in non-blocking CI jobs only and is not declared here.
$plugin->supported    = [405, 503];
$plugin->maturity     = MATURITY_STABLE;
$plugin->release      = '2.1.0';

// No external plugin dependencies. Optional integrations (AI subsystem, OAuth 2
// services, file converters, ffmpeg) are detected at runtime and are never required.
$plugin->dependencies = [];
