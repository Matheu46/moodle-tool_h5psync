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
 * Add or edit a tracked GitHub H5P repository.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use core\output\notification;
use tool_h5psync\form\repo_form;
use tool_h5psync\local\sync_manager;

admin_externalpage_setup('tool_h5psync_manage');

$context = context_system::instance();
require_capability('tool/h5psync:manage', $context);

$id = optional_param('id', 0, PARAM_INT);
$returnurl = new moodle_url('/admin/tool/h5psync/index.php');
$manager = new sync_manager();

$repo = null;
if ($id > 0) {
    $repo = $manager->get_repository($id);
}

$PAGE->set_url(new moodle_url('/admin/tool/h5psync/edit.php', $id ? ['id' => $id] : []));
$title = $repo
    ? get_string('editrepository', 'tool_h5psync')
    : get_string('addrepository', 'tool_h5psync');
$PAGE->set_title($title);
$PAGE->navbar->add($title);

$mform = new repo_form(null, ['hastoken' => !empty($repo->token)]);

if ($mform->is_cancelled()) {
    redirect($returnurl);
} else if ($data = $mform->get_data()) {
    $manager->save_repository($data);
    redirect($returnurl, get_string('repo_saved', 'tool_h5psync'), null, notification::NOTIFY_SUCCESS);
}

if ($repo !== null) {
    $formdata = clone $repo;
    // Never prefill stored secrets into the form.
    $formdata->token = '';
    $mform->set_data($formdata);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
$mform->display();
echo $OUTPUT->footer();
