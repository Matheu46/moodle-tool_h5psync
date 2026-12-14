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
 * Interface for H5P library target installers.
 *
 * Designed to allow plugging in additional H5P targets (such as mod_hvp) in the future.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_h5psync\local\installer;

/**
 * Contract for installing an H5P library package into a Moodle H5P subsystem.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface installer_interface {
    /**
     * Unique machine key for this installer target (e.g. 'core_h5p', 'mod_hvp').
     *
     * @return string
     */
    public function get_key(): string;

    /**
     * Human-readable name for this installer target.
     *
     * @return string
     */
    public function get_name(): string;

    /**
     * Whether this H5P target subsystem is available on the current Moodle installation.
     *
     * @return bool
     */
    public function is_available(): bool;

    /**
     * Install or update H5P libraries from a local .h5p package file.
     *
     * @param string $filepath Absolute path to the local .h5p file.
     * @param string $filename Original filename ending in .h5p.
     * @return install_result
     */
    public function install_package(string $filepath, string $filename): install_result;
}
