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
 * CLI tool to synchronize configured GitHub H5P repositories into Moodle.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use tool_h5psync\local\sync_manager;

[$options, $unrecognized] = cli_get_params(
    [
        'help' => false,
        'list' => false,
        'repo' => null,
        'id' => null,
        'force' => false,
    ],
    [
        'h' => 'help',
        'l' => 'list',
        'r' => 'repo',
        'f' => 'force',
    ]
);

if ($unrecognized) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error(get_string('cliunknowoption', 'admin', $unrecognized));
}

if ($options['help']) {
    $help = "Synchronize H5P libraries from configured GitHub repositories.

Options:
  -h, --help          Print this help message.
  -l, --list          List configured repositories and exit.
  -r, --repo=REPO     Sync only repositories matching owner/repo.
      --id=ID         Sync only the repository with the given database ID.
  -f, --force         Force re-installation even if the latest tag matches lasttag.

Example:
  php admin/tool/h5psync/cli/sync.php
  php admin/tool/h5psync/cli/sync.php --repo=myuser/h5p-my-library --force
";
    cli_writeln($help);
    exit(0);
}

$manager = new sync_manager();

if ($options['list']) {
    $repos = $manager->get_repositories();
    if (empty($repos)) {
        cli_writeln('No repositories configured.');
        exit(0);
    }
    foreach ($repos as $repo) {
        cli_writeln(sprintf(
            '#%d [%s] %s (%s) target=%s mode=%s lasttag=%s status=%s',
            $repo->id,
            $repo->enabled ? 'enabled' : 'disabled',
            $repo->repository,
            $repo->name,
            $repo->target,
            $repo->packagemode,
            $repo->lasttag ?: '-',
            $repo->laststatus
        ));
    }
    exit(0);
}

$force = !empty($options['force']);
$results = [];

if (!empty($options['id'])) {
    $repo = $manager->get_repository((int) $options['id']);
    $results[] = $manager->sync_repository($repo, 'cli', $force);
} else if (!empty($options['repo'])) {
    $targetrepo = strtolower(trim((string) $options['repo']));
    $found = false;
    foreach ($manager->get_repositories() as $repo) {
        if (strtolower((string) $repo->repository) === $targetrepo) {
            $results[] = $manager->sync_repository($repo, 'cli', $force);
            $found = true;
        }
    }
    if (!$found) {
        cli_error('No configured repository found matching: ' . $options['repo']);
    }
} else {
    $results = $manager->sync_all_enabled('cli', $force);
}

if (empty($results)) {
    cli_writeln('No enabled repositories to synchronize.');
    exit(0);
}

$haserror = false;
foreach ($results as $res) {
    $line = sprintf(
        '[%s] %s (%s) -> %s',
        strtoupper($res['status']),
        $res['repo']->repository,
        $res['tag'] ?? '-',
        $res['message']
    );
    cli_writeln($line);
    if ($res['status'] === 'error') {
        $haserror = true;
    }
}

exit($haserror ? 1 : 0);
