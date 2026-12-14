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
 * GitHub API client for fetching H5P library releases and assets.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_h5psync\local;

use curl;
use moodle_exception;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/filelib.php');

/**
 * Communicates with the GitHub Releases API using Moodle's curl wrapper.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class github_client {
    /** @var string GitHub API base URL. */
    private const API_BASE = 'https://api.github.com';

    /** @var string User-Agent header required by GitHub API. */
    private const USER_AGENT = 'Moodle-tool_h5psync/0.1';

    /**
     * Validate and normalize a repository string into owner/repo format.
     *
     * @param string $repository Raw repository string (owner/repo or GitHub URL).
     * @return string Normalized owner/repo string.
     * @throws moodle_exception If format is invalid.
     */
    public static function normalize_repository(string $repository): string {
        $repo = trim($repository);
        $repo = preg_replace('#^https?://github\.com/#i', '', $repo);
        $repo = preg_replace('#\.git$#i', '', $repo);
        $repo = trim($repo, '/');

        if (!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
            throw new moodle_exception('error_invalidrepo', 'tool_h5psync', '', $repository);
        }

        return $repo;
    }

    /**
     * Fetch the latest published GitHub release for a repository.
     *
     * @param string $repository Repository in owner/repo format.
     * @param string|null $token Optional GitHub Personal Access Token.
     * @return array Decoded release JSON payload.
     * @throws moodle_exception On HTTP or API errors.
     */
    public function get_latest_release(string $repository, ?string $token = null): array {
        $repo = self::normalize_repository($repository);
        $url = self::API_BASE . '/repos/' . $repo . '/releases/latest';

        $curl = $this->create_curl($token, 'application/vnd.github+json');
        $response = $curl->get($url);
        $info = $curl->get_info();
        $httpcode = (int) ($info['http_code'] ?? 0);

        if ($curl->get_errno()) {
            throw new moodle_exception('error_githubrequest', 'tool_h5psync', '', $curl->error);
        }

        if ($httpcode === 404) {
            throw new moodle_exception('error_norelease', 'tool_h5psync', '', $repo);
        }

        if ($httpcode < 200 || $httpcode >= 300) {
            $decoded = json_decode($response, true);
            $detail = is_array($decoded) && !empty($decoded['message'])
                ? $decoded['message']
                : 'HTTP ' . $httpcode;
            throw new moodle_exception('error_githubapi', 'tool_h5psync', '', $detail);
        }

        $data = json_decode($response, true);
        if (!is_array($data) || empty($data['tag_name'])) {
            throw new moodle_exception('error_githubinvalidjson', 'tool_h5psync');
        }

        return $data;
    }

    /**
     * Find a matching .h5p release asset from a GitHub release payload.
     *
     * @param array $release Decoded release payload.
     * @param string|null $pattern Optional glob pattern (defaults to *.h5p).
     * @return array|null Matching asset metadata array or null if none found.
     */
    public function find_h5p_asset(array $release, ?string $pattern = null): ?array {
        if (empty($release['assets']) || !is_array($release['assets'])) {
            return null;
        }

        $cleanpattern = trim((string) $pattern);
        if ($cleanpattern === '') {
            $cleanpattern = '*.h5p';
        }

        foreach ($release['assets'] as $asset) {
            if (empty($asset['name'])) {
                continue;
            }
            $name = (string) $asset['name'];
            if (strtolower(substr($name, -4)) !== '.h5p') {
                continue;
            }
            if (fnmatch($cleanpattern, $name, FNM_CASEFOLD)) {
                return $asset;
            }
        }

        return null;
    }

    /**
     * Download a release asset to a local path.
     *
     * Uses the GitHub API asset endpoint with Accept: application/octet-stream so private
     * repository assets work seamlessly when a token is configured.
     *
     * @param array $asset Asset metadata from GitHub release JSON.
     * @param string $destination Absolute destination file path.
     * @param string|null $token Optional GitHub Personal Access Token.
     * @return void
     * @throws moodle_exception If download fails.
     */
    public function download_asset(array $asset, string $destination, ?string $token = null): void {
        if (!empty($token) && !empty($asset['url'])) {
            $downloadurl = (string) $asset['url'];
            $accept = 'application/octet-stream';
        } else if (!empty($asset['browser_download_url'])) {
            $downloadurl = (string) $asset['browser_download_url'];
            $accept = '*/*';
        } else {
            throw new moodle_exception('error_asseturlmissing', 'tool_h5psync');
        }

        $this->download_to_file($downloadurl, $destination, $token, $accept);
    }

    /**
     * Download the source zipball for a GitHub release.
     *
     * @param array $release Decoded release payload.
     * @param string $destination Absolute destination file path.
     * @param string|null $token Optional GitHub Personal Access Token.
     * @return void
     * @throws moodle_exception If download fails.
     */
    public function download_zipball(array $release, string $destination, ?string $token = null): void {
        if (empty($release['zipball_url'])) {
            throw new moodle_exception('error_zipballmissing', 'tool_h5psync');
        }

        $this->download_to_file((string) $release['zipball_url'], $destination, $token, 'application/vnd.github+json');
    }

    /**
     * Download a remote URL directly to a local file using Moodle curl.
     *
     * @param string $url Source URL.
     * @param string $destination Local file path.
     * @param string|null $token Optional GitHub Personal Access Token.
     * @param string $accept Accept header value.
     * @return void
     * @throws moodle_exception On download error.
     */
    private function download_to_file(string $url, string $destination, ?string $token, string $accept): void {
        $curl = $this->create_curl($token, $accept);

        $fp = fopen($destination, 'wb');
        if ($fp === false) {
            throw new moodle_exception('error_downloadfailed', 'tool_h5psync', '', $destination);
        }

        try {
            $result = $curl->download_one($url, null, [
                'file' => $fp,
                'CURLOPT_FOLLOWLOCATION' => true,
                'CURLOPT_MAXREDIRS' => 5,
                'CURLOPT_TIMEOUT' => 120,
            ]);
        } finally {
            fclose($fp);
        }

        $info = $curl->get_info();
        $httpcode = (int) ($info['http_code'] ?? 0);

        if ($result !== true || $curl->get_errno() || $httpcode < 200 || $httpcode >= 300 || !filesize($destination)) {
            @unlink($destination);
            $detail = $curl->error ?: ('HTTP ' . $httpcode);
            throw new moodle_exception('error_downloadfailed', 'tool_h5psync', '', $detail);
        }
    }

    /**
     * Instantiate a configured Moodle curl object with GitHub headers.
     *
     * @param string|null $token Optional GitHub Personal Access Token.
     * @param string $accept Accept header.
     * @return curl
     */
    private function create_curl(?string $token, string $accept): curl {
        $curl = new curl(['ignoresecurity' => false]);
        $headers = [
            'User-Agent: ' . self::USER_AGENT,
            'Accept: ' . $accept,
            'X-GitHub-Api-Version: 2022-11-28',
        ];
        if (!empty($token)) {
            $headers[] = 'Authorization: Bearer ' . trim($token);
        }
        $curl->setHeader($headers);
        $curl->setopt([
            'CURLOPT_TIMEOUT' => 30,
            'CURLOPT_CONNECTTIMEOUT' => 15,
        ]);
        return $curl;
    }
}
