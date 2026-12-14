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
 * Moodle Core H5P (core_h5p) library installer.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_h5psync\local\installer;

use context_system;
use core_h5p\factory;
use core_h5p\helper;
use stdClass;

/**
 * Installs H5P library packages into Moodle's native core_h5p subsystem.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class core_h5p_installer implements installer_interface {
    /**
     * {@inheritdoc}
     */
    public function get_key(): string {
        return 'core_h5p';
    }

    /**
     * {@inheritdoc}
     */
    public function get_name(): string {
        return get_string('target_core_h5p', 'tool_h5psync');
    }

    /**
     * {@inheritdoc}
     */
    public function is_available(): bool {
        return class_exists('\core_h5p\factory') && class_exists('\core_h5p\helper');
    }

    /**
     * {@inheritdoc}
     */
    public function install_package(string $filepath, string $filename): install_result {
        if (!is_readable($filepath)) {
            return new install_result(false, get_string('error_filenotreadable', 'tool_h5psync', $filepath));
        }

        // Ensure the filename ends with .h5p because H5PValidator enforces the extension.
        $cleanname = clean_param($filename, PARAM_FILE);
        if (empty($cleanname) || strtolower(substr($cleanname, -4)) !== '.h5p') {
            $cleanname = 'library.h5p';
        }

        $context = context_system::instance();
        $fs = get_file_storage();
        $itemid = random_int(1, 2147483647);

        // Omitting userid makes the stored_file system-owned so core_h5p\helper::can_update_library()
        // permits scheduled tasks, CLI, and webhooks to update H5P libraries safely.
        $filerecord = [
            'contextid' => $context->id,
            'component' => 'tool_h5psync',
            'filearea' => 'tempimport',
            'itemid' => $itemid,
            'filepath' => '/',
            'filename' => $cleanname,
        ];

        $storedfile = null;
        try {
            $storedfile = $fs->create_file_from_pathname($filerecord, $filepath);

            $h5pfactory = new factory();
            $saved = helper::save_h5p($h5pfactory, $storedfile, new stdClass(), false, true);

            $messages = helper::get_messages(new stdClass(), $h5pfactory);
            $errors = $this->normalize_messages($messages->error ?? false);
            $infos = $this->normalize_messages($messages->info ?? false);

            if ($saved === false) {
                $summary = !empty($errors)
                    ? implode(' | ', $errors)
                    : get_string('invalidpackage', 'core_h5p');
                return new install_result(false, $summary, $errors, $infos);
            }

            $summary = !empty($infos)
                ? implode(' | ', $infos)
                : get_string('sync_installed', 'tool_h5psync');

            return new install_result(true, $summary, $errors, $infos);
        } catch (\Throwable $e) {
            return new install_result(false, $e->getMessage(), [$e->getMessage()]);
        } finally {
            if ($storedfile !== null) {
                $storedfile->delete();
            }
        }
    }

    /**
     * Normalize H5P framework messages into a plain list of strings.
     *
     * @param mixed $rawmessages Raw message structure from core_h5p\helper::get_messages().
     * @return string[]
     */
    private function normalize_messages($rawmessages): array {
        if (empty($rawmessages) || !is_array($rawmessages)) {
            return [];
        }

        $result = [];
        foreach ($rawmessages as $msg) {
            if (is_object($msg) && isset($msg->message)) {
                $result[] = (string) $msg->message;
            } else if (is_string($msg)) {
                $result[] = $msg;
            }
        }
        return $result;
    }
}
