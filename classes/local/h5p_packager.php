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
 * Packages a GitHub source zipball into a Moodle-compatible .h5p library archive.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_h5psync\local;

use moodle_exception;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Converts raw GitHub library archives into valid .h5p library packages and inspects .h5p metadata.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class h5p_packager {
    /** @var string[] Directory names excluded when packaging source repositories. */
    private const EXCLUDED_DIRS = [
        'node_modules',
        'vendor',
        'tests',
        'test',
        '__tests__',
        'docs',
        'coverage',
    ];

    /** @var string[] Root-level development files excluded when packaging source repositories. */
    private const EXCLUDED_ROOT_FILES = [
        'package.json',
        'package-lock.json',
        'yarn.lock',
        'pnpm-lock.yaml',
        'composer.json',
        'composer.lock',
        'webpack.config.js',
        'webpack.config.cjs',
        'webpack.config.mjs',
        'vite.config.js',
        'vite.config.ts',
        'rollup.config.js',
        'babel.config.js',
        'eslint.config.js',
        'gruntfile.js',
        'gulpfile.js',
        'tsconfig.json',
        'jest.config.js',
        'makefile',
        'dockerfile',
    ];

    /** @var string Default H5P library file extension whitelist fallback. */
    private const DEFAULT_WHITELIST = 'json png jpg jpeg gif bmp tif tiff svg eot ttf woff woff2 otf webm mp4 ogg mp3 m4a wav '
        . 'txt pdf rtf doc docx xls xlsx ppt pptx odt ods odp xml csv diff patch swf md textile vtt webvtt gltf glb '
        . 'js css';

    /**
     * Build a valid .h5p library package from a GitHub source zipball.
     *
     * @param string $zipballpath Absolute path to the downloaded GitHub source zipball.
     * @param string $workdir Temporary working directory.
     * @param string|null $subpath Optional relative subdirectory containing library.json.
     * @return array{filepath: string, filename: string, libraryname: string, libraryversion: string}
     * @throws moodle_exception If the zipball cannot be unpacked or library.json is invalid.
     */
    public function pack_from_zipball(string $zipballpath, string $workdir, ?string $subpath = null): array {
        $extractdir = $workdir . '/extracted';
        if (!mkdir($extractdir, 0777, true) && !is_dir($extractdir)) {
            throw new moodle_exception('error_packfailed', 'tool_h5psync', '', 'Could not create extraction directory');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipballpath) !== true) {
            throw new moodle_exception('error_packfailed', 'tool_h5psync', '', 'Unable to open source zip archive');
        }
        $zip->extractTo($extractdir);
        $zip->close();

        $libraryroot = $this->resolve_library_root($extractdir, $subpath);
        $libraryjsonpath = $libraryroot . '/library.json';
        if (!is_readable($libraryjsonpath)) {
            throw new moodle_exception('error_missinglibraryjson', 'tool_h5psync');
        }

        $metadata = $this->parse_library_json($libraryjsonpath);
        $foldername = $metadata['machinename'] . '-' . $metadata['major'] . '.' . $metadata['minor'];
        $filename = $foldername . '.' . $metadata['patch'] . '.h5p';
        $outputpath = $workdir . '/' . $filename;

        $allowedexts = $this->get_allowed_library_extensions();

        $outzip = new ZipArchive();
        if ($outzip->open($outputpath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new moodle_exception('error_packfailed', 'tool_h5psync', '', 'Unable to create output .h5p archive');
        }

        $rootlen = strlen(rtrim($libraryroot, '/')) + 1;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($libraryroot, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        $filecount = 0;
        foreach ($iterator as $fileinfo) {
            if (!$fileinfo->isFile()) {
                continue;
            }
            $fullpath = $fileinfo->getPathname();
            $relativepath = str_replace('\\', '/', substr($fullpath, $rootlen));

            if (!$this->should_include_file($relativepath, $allowedexts)) {
                continue;
            }

            $outzip->addFile($fullpath, $foldername . '/' . $relativepath);
            $filecount++;
        }

        $outzip->close();

        if ($filecount === 0 || !is_readable($outputpath)) {
            throw new moodle_exception('error_packfailed', 'tool_h5psync', '', 'No valid H5P library files found');
        }

        return [
            'filepath' => $outputpath,
            'filename' => $filename,
            'libraryname' => $metadata['machinename'],
            'libraryversion' => $metadata['version'],
        ];
    }

    /**
     * Inspect an existing .h5p package to detect its primary library machineName and version.
     *
     * @param string $h5ppath Absolute path to the .h5p file.
     * @return array{libraryname: ?string, libraryversion: ?string}
     */
    public function inspect_h5p_package(string $h5ppath): array {
        $result = [
            'libraryname' => null,
            'libraryversion' => null,
        ];

        $zip = new ZipArchive();
        if ($zip->open($h5ppath) !== true) {
            return $result;
        }

        try {
            $mainlibrary = null;
            $h5pjsonraw = $zip->getFromName('h5p.json');
            if ($h5pjsonraw !== false) {
                $h5pjson = json_decode($h5pjsonraw, true);
                if (is_array($h5pjson) && !empty($h5pjson['mainLibrary'])) {
                    $mainlibrary = (string) $h5pjson['mainLibrary'];
                }
            }

            $fallback = null;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (!preg_match('#^[^/]+/library\.json$#', $name)) {
                    continue;
                }
                $raw = $zip->getFromIndex($i);
                if ($raw === false) {
                    continue;
                }
                $data = json_decode($raw, true);
                if (!is_array($data) || empty($data['machineName'])) {
                    continue;
                }
                $version = sprintf(
                    '%d.%d.%d',
                    (int) ($data['majorVersion'] ?? 0),
                    (int) ($data['minorVersion'] ?? 0),
                    (int) ($data['patchVersion'] ?? 0)
                );
                if ($mainlibrary !== null && $data['machineName'] === $mainlibrary) {
                    return [
                        'libraryname' => (string) $data['machineName'],
                        'libraryversion' => $version,
                    ];
                }
                if ($fallback === null) {
                    $fallback = [
                        'libraryname' => (string) $data['machineName'],
                        'libraryversion' => $version,
                    ];
                }
            }

            return $fallback ?? $result;
        } finally {
            $zip->close();
        }
    }

    /**
     * Resolve the directory containing library.json inside an extracted GitHub zipball.
     *
     * @param string $extractdir Extraction directory.
     * @param string|null $subpath Optional relative subdirectory.
     * @return string Absolute path to the library root directory.
     * @throws moodle_exception If subpath escapes the extracted directory.
     */
    private function resolve_library_root(string $extractdir, ?string $subpath): string {
        $base = $extractdir;

        // GitHub zipballs wrap contents in a single top-level directory (<owner>-<repo>-<sha>).
        if (!is_readable($base . '/library.json')) {
            $entries = array_values(array_filter(scandir($base), function (string $entry) use ($base): bool {
                return $entry !== '.' && $entry !== '..' && is_dir($base . '/' . $entry);
            }));
            if (count($entries) === 1) {
                $base = $base . '/' . $entries[0];
            }
        }

        $cleansubpath = trim((string) $subpath, " \t\n\r\0\x0B/");
        if ($cleansubpath !== '') {
            if (strpos($cleansubpath, '..') !== false) {
                throw new moodle_exception('error_invalidsubpath', 'tool_h5psync');
            }
            $candidate = realpath($base . '/' . $cleansubpath);
            $realbase = realpath($base);
            if ($candidate === false || $realbase === false || strpos($candidate, $realbase) !== 0) {
                throw new moodle_exception('error_invalidsubpath', 'tool_h5psync');
            }
            return $candidate;
        }

        return $base;
    }

    /**
     * Parse and validate required fields from library.json.
     *
     * @param string $path Absolute path to library.json.
     * @return array{machinename: string, major: int, minor: int, patch: int, version: string}
     * @throws moodle_exception If library.json is invalid.
     */
    private function parse_library_json(string $path): array {
        $raw = file_get_contents($path);
        $data = json_decode((string) $raw, true);

        if (
            !is_array($data) ||
            empty($data['machineName']) ||
            !isset($data['majorVersion']) ||
            !isset($data['minorVersion']) ||
            !isset($data['patchVersion'])
        ) {
            throw new moodle_exception('error_invalidlibraryjson', 'tool_h5psync');
        }

        $machinename = (string) $data['machineName'];
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $machinename)) {
            throw new moodle_exception('error_invalidlibraryjson', 'tool_h5psync');
        }

        $major = (int) $data['majorVersion'];
        $minor = (int) $data['minorVersion'];
        $patch = (int) $data['patchVersion'];

        return [
            'machinename' => $machinename,
            'major' => $major,
            'minor' => $minor,
            'patch' => $patch,
            'version' => $major . '.' . $minor . '.' . $patch,
        ];
    }

    /**
     * Determine whether a file relative to library root should be included in the .h5p archive.
     *
     * @param string $relativepath Forward-slash relative path inside the library root.
     * @param array<string, true> $allowedexts Map of lowercase allowed file extensions.
     * @return bool
     */
    private function should_include_file(string $relativepath, array $allowedexts): bool {
        $parts = explode('/', $relativepath);

        // Skip any hidden or underscore-prefixed directory/file (H5PValidator ignores or rejects them).
        foreach ($parts as $index => $part) {
            if ($part === '' || $part[0] === '.' || $part[0] === '_') {
                return false;
            }
            if ($index < count($parts) - 1 && in_array(strtolower($part), self::EXCLUDED_DIRS, true)) {
                return false;
            }
        }

        $filename = strtolower(end($parts));
        if (count($parts) === 1 && in_array($filename, self::EXCLUDED_ROOT_FILES, true)) {
            return false;
        }

        // Exclude common repository documentation files at root level.
        if (count($parts) === 1 && preg_match('/^(readme|license|changelog|contributing)(\..+)?$/', $filename)) {
            return false;
        }

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($ext === '' || !isset($allowedexts[$ext])) {
            return false;
        }

        return true;
    }

    /**
     * Get the lowercase set of file extensions permitted in H5P libraries.
     *
     * @return array<string, true>
     */
    private function get_allowed_library_extensions(): array {
        $whitelist = self::DEFAULT_WHITELIST;

        if (class_exists('\core_h5p\factory')) {
            try {
                $factory = new \core_h5p\factory();
                $framework = $factory->get_framework();
                $core = $factory->get_core();
                if ($framework && $core) {
                    $vars = get_class_vars(get_class($core));
                    $defaultcontent = $vars['defaultContentWhitelist'] ?? '';
                    $defaultlib = $vars['defaultLibraryWhitelistExtras'] ?? '';
                    $configured = $framework->getWhitelist(true, $defaultcontent, $defaultlib);
                    if (!empty($configured)) {
                        $whitelist = $configured;
                    }
                }
            } catch (\Throwable $e) {
                // Fall back to default whitelist safely.
                $whitelist = self::DEFAULT_WHITELIST;
            }
        }

        $exts = [];
        foreach (preg_split('/\s+/', strtolower(trim($whitelist))) as $ext) {
            if ($ext !== '') {
                $exts[$ext] = true;
            }
        }
        return $exts;
    }
}
