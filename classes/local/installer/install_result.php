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
 * Result value object for H5P library installation.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_h5psync\local\installer;

/**
 * Encapsulates the outcome of an H5P library package installation.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class install_result {
    /** @var bool Whether the installation succeeded. */
    public bool $success;

    /** @var string Summary message. */
    public string $message;

    /** @var string[] Error messages returned by the H5P subsystem. */
    public array $errors;

    /** @var string[] Info messages returned by the H5P subsystem. */
    public array $infos;

    /** @var string|null Installed library machine name, if detected. */
    public ?string $libraryname;

    /** @var string|null Installed library version (major.minor.patch), if detected. */
    public ?string $libraryversion;

    /**
     * Constructor.
     *
     * @param bool $success Whether installation succeeded.
     * @param string $message Summary message.
     * @param string[] $errors Detailed error messages.
     * @param string[] $infos Detailed info messages.
     * @param string|null $libraryname Library machine name.
     * @param string|null $libraryversion Library version string.
     */
    public function __construct(
        bool $success,
        string $message = '',
        array $errors = [],
        array $infos = [],
        ?string $libraryname = null,
        ?string $libraryversion = null
    ) {
        $this->success = $success;
        $this->message = $message;
        $this->errors = $errors;
        $this->infos = $infos;
        $this->libraryname = $libraryname;
        $this->libraryversion = $libraryversion;
    }
}
