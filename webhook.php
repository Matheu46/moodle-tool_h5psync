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
 * GitHub Webhook receiver for tool_h5psync.
 *
 * Validates the X-Hub-Signature-256 HMAC header and queues an adhoc sync task
 * whenever a tracked GitHub repository publishes a release.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);

require_once(__DIR__ . '/../../../config.php');

use core\task\manager as task_manager;
use tool_h5psync\local\sync_manager;
use tool_h5psync\task\sync_repo_adhoc_task;

header('Content-Type: application/json; charset=utf-8');

if (empty(get_config('tool_h5psync', 'enablewebhook'))) {
    http_response_code(403);
    echo json_encode(['status' => 'disabled']);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'method_not_allowed']);
    exit;
}

$secret = trim((string) get_config('tool_h5psync', 'webhooksecret'));
if ($secret === '') {
    http_response_code(503);
    echo json_encode(['status' => 'webhook_secret_not_configured']);
    exit;
}

$payload = (string) file_get_contents('php://input');
$signature = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
$expected = 'sha256=' . hash_hmac('sha256', $payload, $secret);

if ($signature === '' || !hash_equals($expected, $signature)) {
    http_response_code(401);
    echo json_encode(['status' => 'invalid_signature']);
    exit;
}

$event = strtolower((string) ($_SERVER['HTTP_X_GITHUB_EVENT'] ?? ''));
if ($event === 'ping') {
    http_response_code(200);
    echo json_encode(['status' => 'pong']);
    exit;
}

if ($event !== 'release') {
    http_response_code(200);
    echo json_encode(['status' => 'ignored_event', 'event' => $event]);
    exit;
}

$data = json_decode($payload, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['status' => 'invalid_json']);
    exit;
}

$action = (string) ($data['action'] ?? '');
if (!in_array($action, ['published', 'released'], true)) {
    http_response_code(200);
    echo json_encode(['status' => 'ignored_action', 'action' => $action]);
    exit;
}

$fullname = (string) ($data['repository']['full_name'] ?? '');
if ($fullname === '') {
    http_response_code(400);
    echo json_encode(['status' => 'missing_repository']);
    exit;
}

$manager = new sync_manager();
try {
    $matched = $manager->find_enabled_by_repository($fullname);
} catch (\Throwable $e) {
    http_response_code(400);
    echo json_encode(['status' => 'invalid_repository']);
    exit;
}

$queued = 0;
foreach ($matched as $repo) {
    $task = new sync_repo_adhoc_task();
    $task->set_custom_data([
        'repoid' => (int) $repo->id,
        'source' => 'webhook',
        'force' => false,
    ]);
    task_manager::queue_adhoc_task($task, true);
    $queued++;
}

http_response_code(202);
echo json_encode([
    'status' => 'queued',
    'repository' => $fullname,
    'queued' => $queued,
]);
