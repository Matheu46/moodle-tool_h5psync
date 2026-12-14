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
 * Main management dashboard for tool_h5psync.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use core\output\notification;
use tool_h5psync\local\installer\installer_registry;
use tool_h5psync\local\sync_manager;

admin_externalpage_setup('tool_h5psync_manage');

$context = context_system::instance();
require_capability('tool/h5psync:manage', $context);

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$baseurl = new moodle_url('/admin/tool/h5psync/index.php');
$manager = new sync_manager();

if ($action === 'sync' && $id > 0) {
    require_sesskey();
    $repo = $manager->get_repository($id);
    $result = $manager->sync_repository($repo, 'manual', false);
    $type = $result['status'] === 'error'
        ? notification::NOTIFY_ERROR
        : ($result['status'] === 'success' ? notification::NOTIFY_SUCCESS : notification::NOTIFY_INFO);
    redirect($baseurl, format_string($repo->name) . ': ' . $result['message'], null, $type);
}

if ($action === 'forcesync' && $id > 0) {
    require_sesskey();
    $repo = $manager->get_repository($id);
    $result = $manager->sync_repository($repo, 'manual', true);
    $type = $result['status'] === 'error' ? notification::NOTIFY_ERROR : notification::NOTIFY_SUCCESS;
    redirect($baseurl, format_string($repo->name) . ': ' . $result['message'], null, $type);
}

if ($action === 'syncall') {
    require_sesskey();
    $results = $manager->sync_all_enabled('manual', false);
    $updated = 0;
    $uptodate = 0;
    $errors = 0;
    foreach ($results as $res) {
        if ($res['status'] === 'success') {
            $updated++;
        } else if ($res['status'] === 'uptodate') {
            $uptodate++;
        } else {
            $errors++;
        }
    }
    $summary = get_string('syncall_summary', 'tool_h5psync', (object) [
        'updated' => $updated,
        'uptodate' => $uptodate,
        'errors' => $errors,
    ]);
    $type = $errors > 0 ? notification::NOTIFY_WARNING : notification::NOTIFY_SUCCESS;
    redirect($baseurl, $summary, null, $type);
}

if ($action === 'toggle' && $id > 0) {
    require_sesskey();
    $repo = $manager->get_repository($id);
    $DB->set_field('tool_h5psync_repos', 'enabled', $repo->enabled ? 0 : 1, ['id' => $repo->id]);
    $DB->set_field('tool_h5psync_repos', 'timemodified', time(), ['id' => $repo->id]);
    redirect($baseurl);
}

if ($action === 'delete' && $id > 0) {
    $repo = $manager->get_repository($id);
    if ($confirm) {
        require_sesskey();
        $manager->delete_repository($id);
        redirect(
            $baseurl,
            get_string('repo_deleted', 'tool_h5psync', format_string($repo->name)),
            null,
            notification::NOTIFY_SUCCESS
        );
    }

    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('delete_repo_title', 'tool_h5psync'));
    echo $OUTPUT->confirm(
        get_string('delete_repo_confirm', 'tool_h5psync', format_string($repo->name)),
        new moodle_url($baseurl, ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
        $baseurl
    );
    echo $OUTPUT->footer();
    exit;
}

$targets = installer_registry::get_target_options();
$repos = $manager->get_repositories();
$logs = $manager->get_recent_logs(null, 20);

$statusbadges = [
    'success' => 'text-bg-success',
    'uptodate' => 'text-bg-info',
    'error' => 'text-bg-danger',
    'never' => 'text-bg-secondary',
];

$repocontext = [];
foreach ($repos as $repo) {
    $statuskey = $repo->laststatus ?: 'never';
    $modekey = $repo->packagemode ?: sync_manager::MODE_AUTO;
    $repocontext[] = [
        'id' => (int) $repo->id,
        'name' => format_string($repo->name),
        'repository' => $repo->repository,
        'repourl' => 'https://github.com/' . $repo->repository,
        'targetname' => $targets[$repo->target] ?? $repo->target,
        'packagemode' => get_string('packagemode_short_' . $modekey, 'tool_h5psync'),
        'enabled' => !empty($repo->enabled),
        'statuslabel' => get_string('status_' . $statuskey, 'tool_h5psync'),
        'statusbadge' => $statusbadges[$statuskey] ?? 'text-bg-secondary',
        'lasttag' => $repo->lasttag ?: '-',
        'lastlibrary' => !empty($repo->lastlibrary)
            ? $repo->lastlibrary . (!empty($repo->lastversion) ? ' ' . $repo->lastversion : '')
            : '-',
        'lastsync' => !empty($repo->lastsync) ? userdate($repo->lastsync) : get_string('never', 'tool_h5psync'),
        'lasterror' => !empty($repo->lasterror) ? $repo->lasterror : '',
        'haserror' => !empty($repo->lasterror),
        'syncurl' => (new moodle_url($baseurl, ['action' => 'sync', 'id' => $repo->id, 'sesskey' => sesskey()]))->out(false),
        'forcesyncurl' => (new moodle_url($baseurl, [
            'action' => 'forcesync',
            'id' => $repo->id,
            'sesskey' => sesskey(),
        ]))->out(false),
        'toggleurl' => (new moodle_url($baseurl, ['action' => 'toggle', 'id' => $repo->id, 'sesskey' => sesskey()]))->out(false),
        'editurl' => (new moodle_url('/admin/tool/h5psync/edit.php', ['id' => $repo->id]))->out(false),
        'deleteurl' => (new moodle_url($baseurl, ['action' => 'delete', 'id' => $repo->id]))->out(false),
    ];
}

$logcontext = [];
foreach ($logs as $log) {
    $statuskey = $log->status ?: 'error';
    $logcontext[] = [
        'time' => userdate($log->timecreated),
        'reponame' => format_string($log->reponame),
        'repository' => $log->repository,
        'tag' => $log->tag ?: '-',
        'source' => get_string('source_' . $log->source, 'tool_h5psync'),
        'statuslabel' => get_string('status_' . $statuskey, 'tool_h5psync'),
        'statusbadge' => $statusbadges[$statuskey] ?? 'text-bg-secondary',
        'message' => $log->message,
    ];
}

$templatecontext = [
    'addurl' => (new moodle_url('/admin/tool/h5psync/edit.php'))->out(false),
    'syncallurl' => (new moodle_url($baseurl, ['action' => 'syncall', 'sesskey' => sesskey()]))->out(false),
    'settingsurl' => (new moodle_url('/admin/settings.php', ['section' => 'tool_h5psync_settings']))->out(false),
    'h5plibrariesurl' => (new moodle_url('/h5p/libraries.php'))->out(false),
    'hasrepos' => !empty($repocontext),
    'repos' => $repocontext,
    'haslogs' => !empty($logcontext),
    'logs' => $logcontext,
    'webhookenabled' => !empty(get_config('tool_h5psync', 'enablewebhook')),
    'webhookurl' => (new moodle_url('/admin/tool/h5psync/webhook.php'))->out(false),
];

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managerepositories', 'tool_h5psync'));
echo $OUTPUT->render_from_template('tool_h5psync/dashboard', $templatecontext);
echo $OUTPUT->footer();
