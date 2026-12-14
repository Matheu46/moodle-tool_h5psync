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
 * Form for adding or editing a tracked GitHub H5P repository.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_h5psync\form;

use tool_h5psync\local\github_client;
use tool_h5psync\local\installer\installer_registry;
use tool_h5psync\local\sync_manager;
use moodleform;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Moodle form for configuring a GitHub repository to sync H5P libraries from.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class repo_form extends moodleform {
    /**
     * Define form fields.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;
        $hastoken = !empty($this->_customdata['hastoken']);

        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);

        $mform->addElement('text', 'name', get_string('field_name', 'tool_h5psync'), ['size' => 50]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', get_string('required'), 'required', null, 'client');
        $mform->addHelpButton('name', 'field_name', 'tool_h5psync');

        $mform->addElement('text', 'repository', get_string('field_repository', 'tool_h5psync'), ['size' => 50]);
        $mform->setType('repository', PARAM_RAW_TRIMMED);
        $mform->addRule('repository', get_string('required'), 'required', null, 'client');
        $mform->addHelpButton('repository', 'field_repository', 'tool_h5psync');

        $targets = installer_registry::get_target_options();
        $mform->addElement('select', 'target', get_string('field_target', 'tool_h5psync'), $targets);
        $mform->setDefault('target', 'core_h5p');
        $mform->addHelpButton('target', 'field_target', 'tool_h5psync');

        $modes = [
            sync_manager::MODE_AUTO => get_string('packagemode_auto', 'tool_h5psync'),
            sync_manager::MODE_ASSET => get_string('packagemode_asset', 'tool_h5psync'),
            sync_manager::MODE_SOURCE => get_string('packagemode_source', 'tool_h5psync'),
        ];
        $mform->addElement('select', 'packagemode', get_string('field_packagemode', 'tool_h5psync'), $modes);
        $mform->setDefault('packagemode', sync_manager::MODE_AUTO);
        $mform->addHelpButton('packagemode', 'field_packagemode', 'tool_h5psync');

        $mform->addElement('text', 'assetpattern', get_string('field_assetpattern', 'tool_h5psync'), ['size' => 40]);
        $mform->setType('assetpattern', PARAM_RAW_TRIMMED);
        $mform->setDefault('assetpattern', '*.h5p');
        $mform->addHelpButton('assetpattern', 'field_assetpattern', 'tool_h5psync');
        $mform->hideIf('assetpattern', 'packagemode', 'eq', sync_manager::MODE_SOURCE);

        $mform->addElement('text', 'subpath', get_string('field_subpath', 'tool_h5psync'), ['size' => 40]);
        $mform->setType('subpath', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('subpath', 'field_subpath', 'tool_h5psync');
        $mform->hideIf('subpath', 'packagemode', 'eq', sync_manager::MODE_ASSET);

        $mform->addElement('passwordunmask', 'token', get_string('field_token', 'tool_h5psync'), ['size' => 50]);
        $mform->setType('token', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('token', 'field_token', 'tool_h5psync');

        if ($hastoken) {
            $mform->addElement('advcheckbox', 'cleartoken', get_string('field_cleartoken', 'tool_h5psync'));
            $mform->setDefault('cleartoken', 0);
        }

        $mform->addElement('advcheckbox', 'enabled', get_string('field_enabled', 'tool_h5psync'));
        $mform->setDefault('enabled', 1);

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Validate submitted repository data.
     *
     * @param array $data Submitted values.
     * @param array $files Uploaded files.
     * @return array Validation errors keyed by field name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        try {
            github_client::normalize_repository((string) ($data['repository'] ?? ''));
        } catch (\Throwable $e) {
            $errors['repository'] = $e->getMessage();
        }

        $subpath = trim((string) ($data['subpath'] ?? ''));
        if ($subpath !== '' && strpos($subpath, '..') !== false) {
            $errors['subpath'] = get_string('error_invalidsubpath', 'tool_h5psync');
        }

        return $errors;
    }
}
