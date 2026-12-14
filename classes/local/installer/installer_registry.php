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
 * Registry of available H5P target installers.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_h5psync\local\installer;

/**
 * Resolves H5P target installer implementations by key.
 *
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class installer_registry {
    /**
     * Return all available installer instances keyed by target key.
     *
     * @return array<string, installer_interface>
     */
    public static function get_available_installers(): array {
        $candidates = [
            new core_h5p_installer(),
        ];

        $available = [];
        foreach ($candidates as $installer) {
            if ($installer->is_available()) {
                $available[$installer->get_key()] = $installer;
            }
        }
        return $available;
    }

    /**
     * Return target options suitable for a Moodle select element.
     *
     * @return array<string, string>
     */
    public static function get_target_options(): array {
        $options = [];
        foreach (self::get_available_installers() as $key => $installer) {
            $options[$key] = $installer->get_name();
        }
        return $options;
    }

    /**
     * Get an installer by its target key.
     *
     * @param string $key Target key (e.g. 'core_h5p').
     * @return installer_interface|null
     */
    public static function get_installer(string $key): ?installer_interface {
        $installers = self::get_available_installers();
        return $installers[$key] ?? null;
    }
}
