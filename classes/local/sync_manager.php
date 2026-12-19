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
 * Orchestrates synchronization of H5P libraries from GitHub releases into Moodle.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_h5psync\local;

use core\encryption;
use tool_h5psync\local\installer\installer_registry;
use moodle_exception;
use stdClass;

/**
 * Manages repository records, sync execution, and sync audit logs.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_manager {
    /** @var string Package mode: prefer .h5p release asset, fallback to source zipball packing. */
    public const MODE_AUTO = 'auto';

    /** @var string Package mode: require a .h5p release asset. */
    public const MODE_ASSET = 'asset';

    /** @var string Package mode: always pack from release source zipball. */
    public const MODE_SOURCE = 'source';

    /** @var github_client GitHub API client. */
    private github_client $github;

    /** @var h5p_packager H5P archive packager. */
    private h5p_packager $packager;

    /**
     * Constructor.
     *
     * @param github_client|null $github Optional GitHub client override (for testing).
     * @param h5p_packager|null $packager Optional packager override (for testing).
     */
    public function __construct(?github_client $github = null, ?h5p_packager $packager = null) {
        $this->github = $github ?? new github_client();
        $this->packager = $packager ?? new h5p_packager();
    }

    /**
     * Fetch all configured repositories ordered by name.
     *
     * @return stdClass[]
     */
    public function get_repositories(): array {
        global $DB;
        return $DB->get_records('tool_h5psync_repos', null, 'name ASC, id ASC');
    }

    /**
     * Fetch a single repository record by ID.
     *
     * @param int $id Repository ID.
     * @return stdClass
     */
    public function get_repository(int $id): stdClass {
        global $DB;
        return $DB->get_record('tool_h5psync_repos', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Save (create or update) a repository record.
     *
     * @param stdClass $data Form or API data.
     * @return int Saved repository ID.
     */
    public function save_repository(stdClass $data): int {
        global $DB;

        $now = time();
        $repo = new stdClass();
        $repo->name = trim((string) $data->name);
        $repo->repository = github_client::normalize_repository((string) $data->repository);
        $repo->target = !empty($data->target) ? (string) $data->target : 'core_h5p';
        $repo->packagemode = in_array($data->packagemode ?? '', [self::MODE_AUTO, self::MODE_ASSET, self::MODE_SOURCE], true)
            ? (string) $data->packagemode
            : self::MODE_AUTO;
        $repo->assetpattern = trim((string) ($data->assetpattern ?? ''));
        $repo->subpath = trim((string) ($data->subpath ?? ''), " \t\n\r\0\x0B/");
        $repo->enabled = !empty($data->enabled) ? 1 : 0;
        $repo->timemodified = $now;

        if (!empty($data->id)) {
            $existing = $this->get_repository((int) $data->id);
            $repo->id = $existing->id;

            if (!empty($data->cleartoken)) {
                $repo->token = null;
            } else if (!empty($data->token)) {
                $repo->token = $this->encrypt_token(trim((string) $data->token));
            } else {
                $repo->token = $existing->token;
            }

            $DB->update_record('tool_h5psync_repos', $repo);
            return (int) $repo->id;
        }

        $repo->token = !empty($data->token) ? $this->encrypt_token(trim((string) $data->token)) : null;
        $repo->lastsync = 0;
        $repo->laststatus = 'never';
        $repo->timecreated = $now;

        return (int) $DB->insert_record('tool_h5psync_repos', $repo);
    }

    /**
     * Delete a repository and its associated sync logs.
     *
     * @param int $id Repository ID.
     * @return void
     */
    public function delete_repository(int $id): void {
        global $DB;
        $DB->delete_records('tool_h5psync_logs', ['repoid' => $id]);
        $DB->delete_records('tool_h5psync_repos', ['id' => $id]);
    }

    /**
     * Fetch recent sync logs across all repositories or for a specific repository.
     *
     * @param int|null $repoid Optional repository ID filter.
     * @param int $limit Maximum number of log entries.
     * @return stdClass[]
     */
    public function get_recent_logs(?int $repoid = null, int $limit = 30): array {
        global $DB;

        $params = [];
        $where = '';
        if ($repoid !== null) {
            $where = 'WHERE l.repoid = :repoid';
            $params['repoid'] = $repoid;
        }

        $sql = "SELECT l.*, r.name AS reponame, r.repository
                  FROM {tool_h5psync_logs} l
                  JOIN {tool_h5psync_repos} r ON r.id = l.repoid
                $where
              ORDER BY l.timecreated DESC, l.id DESC";

        return $DB->get_records_sql($sql, $params, 0, $limit);
    }

    /**
     * Synchronize all enabled repositories with layered dependency retry passes.
     *
     * When a repository fails after downloading/packing (for example due to a missing H5P
     * library dependency that is installed later in the same batch), its local .h5p package
     * is reused on the next pass without re-querying GitHub. All temporary directories are
     * guaranteed to be deleted as soon as a repository succeeds or when the batch finishes.
     *
     * @param string $source Trigger source (scheduled, manual, cli, webhook).
     * @param bool $force Force re-installation even if the tag matches lasttag.
     * @return array<int, array{repo: stdClass, status: string, message: string, tag: ?string}>
     */
    public function sync_all_enabled(string $source = 'scheduled', bool $force = false): array {
        global $DB;

        $pending = $DB->get_records('tool_h5psync_repos', ['enabled' => 1], 'name ASC, id ASC');
        $results = [];
        $cachedpackages = [];

        try {
            while (!empty($pending)) {
                $installedinpass = 0;
                $failedinpass = [];

                foreach ($pending as $repo) {
                    $repoid = (int) $repo->id;
                    $cached = $cachedpackages[$repoid] ?? null;
                    $res = $this->sync_repository($repo, $source, $force, false, $cached);

                    if ($res['status'] === 'error') {
                        if (!empty($res['cached'])) {
                            $cachedpackages[$repoid] = $res['cached'];
                        }
                        unset($res['cached']);
                        $failedinpass[$repoid] = $res;
                    } else {
                        if (isset($cachedpackages[$repoid])) {
                            $this->cleanup_workdir($cachedpackages[$repoid]['workdir']);
                            unset($cachedpackages[$repoid]);
                        }
                        unset($res['cached']);
                        $results[$repoid] = $res;
                        if ($res['status'] === 'success') {
                            $installedinpass++;
                        }
                    }
                }

                if (empty($failedinpass)) {
                    break;
                }

                // Stop retrying if no new library was installed during this pass.
                if ($installedinpass === 0) {
                    $now = time();
                    foreach ($failedinpass as $repoid => $res) {
                        $this->record_sync_outcome(
                            $res['repo'],
                            'error',
                            $res['message'],
                            $res['tag'],
                            null,
                            null,
                            $source,
                            $now
                        );
                        $results[$repoid] = $res;
                    }
                    break;
                }

                // Prepare next pass with only the repositories that failed.
                $pending = [];
                foreach ($failedinpass as $repoid => $res) {
                    $pending[$repoid] = $res['repo'];
                }
            }
        } finally {
            foreach ($cachedpackages as $entry) {
                $this->cleanup_workdir($entry['workdir']);
            }
        }

        $this->prune_old_logs();
        return $results;
    }

    /**
     * Synchronize a single configured repository.
     *
     * @param stdClass $repo Repository DB record.
     * @param string $source Trigger source (scheduled, manual, cli, webhook).
     * @param bool $force Force installation even when tag has not changed.
     * @param bool $recorderror Whether to persist error status/logs immediately on failure.
     * @param array|null $cachedpackage Optional pre-acquired package data from an earlier pass.
     * @return array{repo: stdClass, status: string, message: string, tag: ?string, cached?: array}
     */
    public function sync_repository(
        stdClass $repo,
        string $source = 'manual',
        bool $force = false,
        bool $recorderror = true,
        ?array $cachedpackage = null
    ): array {
        $now = time();
        $tag = null;
        $workdir = null;
        $package = null;
        $keepworkdir = false;

        try {
            $installer = installer_registry::get_installer((string) $repo->target);
            if ($installer === null) {
                throw new moodle_exception('error_targetunavailable', 'tool_h5psync', '', $repo->target);
            }

            if (
                $cachedpackage !== null
                && !empty($cachedpackage['package']['filepath'])
                && is_readable($cachedpackage['package']['filepath'])
            ) {
                $tag = (string) $cachedpackage['tag'];
                $workdir = (string) $cachedpackage['workdir'];
                $package = $cachedpackage['package'];
            } else {
                $token = $this->resolve_token($repo);
                $release = $this->github->get_latest_release((string) $repo->repository, $token);
                $tag = (string) $release['tag_name'];

                if (!$force && !empty($repo->lasttag) && $repo->lasttag === $tag && $repo->laststatus === 'success') {
                    $message = get_string('sync_uptodate', 'tool_h5psync', $tag);
                    $this->record_sync_outcome($repo, 'uptodate', $message, $tag, null, null, $source, $now);
                    return [
                        'repo' => $repo,
                        'status' => 'uptodate',
                        'message' => $message,
                        'tag' => $tag,
                    ];
                }

                $workdir = make_request_directory();
                $package = $this->acquire_h5p_package($repo, $release, $token, $workdir);
            }

            $installresult = $installer->install_package($package['filepath'], $package['filename']);
            if (!$installresult->success) {
                throw new moodle_exception('error_installfailed', 'tool_h5psync', '', $installresult->message);
            }

            $libname = $installresult->libraryname ?? $package['libraryname'];
            $libversion = $installresult->libraryversion ?? $package['libraryversion'];
            $message = get_string('sync_success_detail', 'tool_h5psync', (object) [
                'tag' => $tag,
                'source' => $package['packsource'],
                'details' => $installresult->message,
            ]);

            $this->record_sync_outcome($repo, 'success', $message, $tag, $libname, $libversion, $source, $now);

            return [
                'repo' => $repo,
                'status' => 'success',
                'message' => $message,
                'tag' => $tag,
            ];
        } catch (\Throwable $e) {
            $message = $e->getMessage();
            if ($recorderror) {
                $this->record_sync_outcome($repo, 'error', $message, $tag, null, null, $source, $now);
            }

            $result = [
                'repo' => $repo,
                'status' => 'error',
                'message' => $message,
                'tag' => $tag,
            ];

            // Retain the acquired package only when the caller intends to retry in a batch pass.
            if (!$recorderror && $workdir !== null && $package !== null && is_readable($package['filepath'])) {
                $keepworkdir = true;
                $result['cached'] = [
                    'workdir' => $workdir,
                    'tag' => $tag,
                    'package' => $package,
                ];
            }

            return $result;
        } finally {
            if (!$keepworkdir && $workdir !== null) {
                $this->cleanup_workdir($workdir);
            }
        }
    }

    /**
     * Safely remove a temporary working directory if it exists.
     *
     * @param string $workdir Path to the temporary directory.
     * @return void
     */
    private function cleanup_workdir(string $workdir): void {
        if ($workdir !== '' && is_dir($workdir)) {
            remove_dir($workdir);
        }
    }

    /**
     * Find enabled repository records matching a GitHub repository full name (for webhooks).
     *
     * @param string $fullname GitHub owner/repo string.
     * @return stdClass[]
     */
    public function find_enabled_by_repository(string $fullname): array {
        global $DB;

        $normalized = strtolower(github_client::normalize_repository($fullname));
        $repos = $DB->get_records('tool_h5psync_repos', ['enabled' => 1]);
        $matched = [];
        foreach ($repos as $repo) {
            if (strtolower((string) $repo->repository) === $normalized) {
                $matched[] = $repo;
            }
        }
        return $matched;
    }

    /**
     * Download or pack the .h5p package according to the repository's package mode.
     *
     * @param stdClass $repo Repository record.
     * @param array $release GitHub release payload.
     * @param string|null $token Resolved GitHub token.
     * @param string $workdir Temporary working directory.
     * @return array{filepath: string, filename: string, libraryname: ?string, libraryversion: ?string, packsource: string}
     * @throws moodle_exception If no suitable package can be acquired.
     */
    private function acquire_h5p_package(stdClass $repo, array $release, ?string $token, string $workdir): array {
        $mode = (string) ($repo->packagemode ?: self::MODE_AUTO);
        $asset = null;

        if ($mode === self::MODE_AUTO || $mode === self::MODE_ASSET) {
            $asset = $this->github->find_h5p_asset($release, $repo->assetpattern ?? null);
        }

        if ($asset !== null) {
            $assetname = clean_param((string) $asset['name'], PARAM_FILE);
            if (empty($assetname) || strtolower(substr($assetname, -4)) !== '.h5p') {
                $assetname = 'release.h5p';
            }
            $assetpath = $workdir . '/' . $assetname;
            $this->github->download_asset($asset, $assetpath, $token);
            $inspected = $this->packager->inspect_h5p_package($assetpath);

            return [
                'filepath' => $assetpath,
                'filename' => $assetname,
                'libraryname' => $inspected['libraryname'],
                'libraryversion' => $inspected['libraryversion'],
                'packsource' => get_string('packsource_asset', 'tool_h5psync', $assetname),
            ];
        }

        if ($mode === self::MODE_ASSET) {
            throw new moodle_exception('error_noassetfound', 'tool_h5psync', '', $release['tag_name'] ?? '');
        }

        $zipballpath = $workdir . '/source.zip';
        $this->github->download_zipball($release, $zipballpath, $token);
        $packed = $this->packager->pack_from_zipball($zipballpath, $workdir, $repo->subpath ?? null);

        return [
            'filepath' => $packed['filepath'],
            'filename' => $packed['filename'],
            'libraryname' => $packed['libraryname'],
            'libraryversion' => $packed['libraryversion'],
            'packsource' => get_string('packsource_source', 'tool_h5psync'),
        ];
    }

    /**
     * Persist sync status on the repository record and insert a log entry.
     *
     * @param stdClass $repo Repository record.
     * @param string $status Outcome status: success, uptodate, or error.
     * @param string $message Outcome summary message.
     * @param string|null $tag Release tag.
     * @param string|null $libname Installed library machine name.
     * @param string|null $libversion Installed library version.
     * @param string $source Trigger source.
     * @param int $timestamp Unix timestamp.
     * @return void
     */
    private function record_sync_outcome(
        stdClass $repo,
        string $status,
        string $message,
        ?string $tag,
        ?string $libname,
        ?string $libversion,
        string $source,
        int $timestamp
    ): void {
        global $DB;

        $update = new stdClass();
        $update->id = $repo->id;
        $update->lastsync = $timestamp;
        $update->laststatus = $status;
        $update->timemodified = $timestamp;

        if ($status === 'success') {
            $update->lasttag = $tag;
            if ($libname !== null) {
                $update->lastlibrary = $libname;
            }
            if ($libversion !== null) {
                $update->lastversion = $libversion;
            }
            $update->lasterror = null;
        } else if ($status === 'uptodate') {
            $update->lasterror = null;
        } else {
            $update->lasterror = $message;
        }

        $DB->update_record('tool_h5psync_repos', $update);

        $log = new stdClass();
        $log->repoid = $repo->id;
        $log->tag = $tag;
        $log->target = $repo->target;
        $log->source = $source;
        $log->status = $status;
        $log->message = $message;
        $log->timecreated = $timestamp;
        $DB->insert_record('tool_h5psync_logs', $log);
    }

    /**
     * Resolve the GitHub token for a repository (per-repo token takes precedence over global).
     *
     * @param stdClass $repo Repository record.
     * @return string|null
     */
    private function resolve_token(stdClass $repo): ?string {
        if (!empty($repo->token)) {
            $decrypted = $this->decrypt_token((string) $repo->token);
            if ($decrypted !== '') {
                return $decrypted;
            }
        }

        $globaltoken = trim((string) get_config('tool_h5psync', 'githubtoken'));
        return $globaltoken !== '' ? $globaltoken : null;
    }

    /**
     * Encrypt a token using Moodle's encryption API.
     *
     * @param string $token Plain-text token.
     * @return string Encrypted token.
     */
    private function encrypt_token(string $token): string {
        try {
            return encryption::encrypt($token);
        } catch (\Throwable $e) {
            return $token;
        }
    }

    /**
     * Decrypt a stored token using Moodle's encryption API.
     *
     * @param string $stored Stored token value.
     * @return string Plain-text token.
     */
    private function decrypt_token(string $stored): string {
        try {
            return encryption::decrypt($stored);
        } catch (\Throwable $e) {
            return $stored;
        }
    }

    /**
     * Delete sync log entries older than the configured retention period.
     *
     * @return void
     */
    public function prune_old_logs(): void {
        global $DB;

        $days = (int) get_config('tool_h5psync', 'logretentiondays');
        if ($days <= 0) {
            $days = 30;
        }
        $cutoff = time() - ($days * DAYSECS);
        $DB->delete_records_select('tool_h5psync_logs', 'timecreated < :cutoff', ['cutoff' => $cutoff]);
    }
}
