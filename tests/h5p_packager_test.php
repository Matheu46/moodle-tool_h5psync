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
 * Unit tests for tool_h5psync packager, GitHub client helpers, and core_h5p installer.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_h5psync;

use advanced_testcase;
use tool_h5psync\local\github_client;
use tool_h5psync\local\h5p_packager;
use tool_h5psync\local\installer\core_h5p_installer;
use tool_h5psync\local\sync_manager;
use ZipArchive;

/**
 * Tests for H5P library packaging and core_h5p installation.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_h5psync\local\h5p_packager
 * @covers     \tool_h5psync\local\github_client
 * @covers     \tool_h5psync\local\installer\core_h5p_installer
 * @covers     \tool_h5psync\local\sync_manager
 */
final class h5p_packager_test extends advanced_testcase {
    /**
     * Test normalizing GitHub repository identifiers.
     */
    public function test_normalize_repository(): void {
        $this->assertSame('owner/h5p-sample', github_client::normalize_repository('owner/h5p-sample'));
        $this->assertSame('owner/h5p-sample', github_client::normalize_repository('https://github.com/owner/h5p-sample.git'));
        $this->assertSame('owner/h5p-sample', github_client::normalize_repository('https://github.com/owner/h5p-sample/'));
    }

    /**
     * Test selecting a matching .h5p release asset.
     */
    public function test_find_h5p_asset(): void {
        $client = new github_client();
        $release = [
            'assets' => [
                ['name' => 'checksums.txt', 'browser_download_url' => 'https://example.com/checksums.txt'],
                ['name' => 'H5P.Demo-1.0.2.h5p', 'browser_download_url' => 'https://example.com/demo.h5p'],
            ],
        ];

        $asset = $client->find_h5p_asset($release, '*.h5p');
        $this->assertNotNull($asset);
        $this->assertSame('H5P.Demo-1.0.2.h5p', $asset['name']);

        $none = $client->find_h5p_asset($release, 'Other*.h5p');
        $this->assertNull($none);
    }

    /**
     * Test packing a mock GitHub source zipball filters dev files and installs cleanly into core_h5p.
     */
    public function test_pack_from_zipball_and_install_core_h5p(): void {
        global $DB;

        $this->resetAfterTest(true);

        $workdir = make_request_directory();
        $zipball = $workdir . '/github-source.zip';

        $libraryjson = json_encode([
            'title' => 'Sync Test Library',
            'machineName' => 'H5P.SyncTestLib',
            'majorVersion' => 1,
            'minorVersion' => 2,
            'patchVersion' => 3,
            'runnable' => 1,
            'author' => 'Test',
            'coreApi' => [
                'majorVersion' => 1,
                'minorVersion' => 19,
            ],
            'preloadedJs' => [
                ['path' => 'scripts/main.js'],
            ],
            'preloadedCss' => [
                ['path' => 'styles/main.css'],
            ],
        ]);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipball, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $prefix = 'owner-h5p-synctestlib-abc123/';
        $zip->addFromString($prefix . 'library.json', $libraryjson);
        $zip->addFromString($prefix . 'semantics.json', '[]');
        $zip->addFromString($prefix . 'scripts/main.js', 'var H5P = H5P || {};');
        $zip->addFromString($prefix . 'styles/main.css', '.h5p-synctest { color: #000; }');
        // Development files that must be excluded.
        $zip->addFromString($prefix . '.gitignore', "node_modules/\n");
        $zip->addFromString($prefix . '.github/workflows/ci.yml', "name: CI\n");
        $zip->addFromString($prefix . 'package.json', '{"name":"test"}');
        $zip->addFromString($prefix . 'README.md', '# Test');
        $zip->addFromString($prefix . 'node_modules/pkg/index.js', 'module.exports = {};');
        $zip->close();

        $packager = new h5p_packager();
        $packed = $packager->pack_from_zipball($zipball, $workdir);

        $this->assertSame('H5P.SyncTestLib', $packed['libraryname']);
        $this->assertSame('1.2.3', $packed['libraryversion']);
        $this->assertFileExists($packed['filepath']);

        // Verify archive contents exclude dev files and include valid library files.
        $checkzip = new ZipArchive();
        $this->assertTrue($checkzip->open($packed['filepath']));
        $entries = [];
        for ($i = 0; $i < $checkzip->numFiles; $i++) {
            $entries[] = $checkzip->getNameIndex($i);
        }
        $checkzip->close();

        $this->assertContains('H5P.SyncTestLib-1.2/library.json', $entries);
        $this->assertContains('H5P.SyncTestLib-1.2/scripts/main.js', $entries);
        $this->assertContains('H5P.SyncTestLib-1.2/styles/main.css', $entries);
        $this->assertNotContains('H5P.SyncTestLib-1.2/.gitignore', $entries);
        $this->assertNotContains('H5P.SyncTestLib-1.2/package.json', $entries);
        $this->assertNotContains('H5P.SyncTestLib-1.2/README.md', $entries);
        $this->assertNotContains('H5P.SyncTestLib-1.2/node_modules/pkg/index.js', $entries);

        // Verify inspect_h5p_package detects the library metadata.
        $inspected = $packager->inspect_h5p_package($packed['filepath']);
        $this->assertSame('H5P.SyncTestLib', $inspected['libraryname']);
        $this->assertSame('1.2.3', $inspected['libraryversion']);

        // Verify end-to-end installation into Moodle core_h5p.
        $installer = new core_h5p_installer();
        $this->assertTrue($installer->is_available());
        $result = $installer->install_package($packed['filepath'], $packed['filename']);
        $this->assertTrue($result->success, $result->message);

        $record = $DB->get_record('h5p_libraries', [
            'machinename' => 'H5P.SyncTestLib',
            'majorversion' => 1,
            'minorversion' => 2,
            'patchversion' => 3,
        ]);
        $this->assertNotFalse($record);
    }

    /**
     * Test that sync_all_enabled retries failed repositories when a dependency is installed later in the batch.
     */
    public function test_sync_all_enabled_retries_dependencies(): void {
        global $DB;

        $this->resetAfterTest(true);

        $workdir = make_request_directory();
        $basezip = $workdir . '/base.zip';
        $depzip = $workdir . '/dep.zip';

        $this->create_mock_library_zip($basezip, 'owner-h5p-base-111', [
            'title' => 'Base Library',
            'machineName' => 'H5P.SyncBase',
            'majorVersion' => 1,
            'minorVersion' => 0,
            'patchVersion' => 0,
            'runnable' => 0,
            'author' => 'Test',
            'coreApi' => ['majorVersion' => 1, 'minorVersion' => 19],
            'preloadedJs' => [['path' => 'base.js']],
        ], ['base.js' => 'var H5P = H5P || {};']);

        $this->create_mock_library_zip($depzip, 'owner-h5p-dep-222', [
            'title' => 'Dependent Library',
            'machineName' => 'H5P.SyncDependent',
            'majorVersion' => 1,
            'minorVersion' => 0,
            'patchVersion' => 0,
            'runnable' => 1,
            'author' => 'Test',
            'coreApi' => ['majorVersion' => 1, 'minorVersion' => 19],
            'preloadedJs' => [['path' => 'dep.js']],
            'preloadedDependencies' => [
                [
                    'machineName' => 'H5P.SyncBase',
                    'majorVersion' => 1,
                    'minorVersion' => 0,
                ],
            ],
        ], ['dep.js' => 'var H5P = H5P || {};']);

        $releasecalls = [];
        $downloadcalls = [];
        $downloadedpaths = [];
        $stubgithub = $this->createMock(github_client::class);
        $stubgithub->method('get_latest_release')->willReturnCallback(function (string $repo) use (&$releasecalls): array {
            $releasecalls[$repo] = ($releasecalls[$repo] ?? 0) + 1;
            return [
                'tag_name' => 'v1.0.0',
                'assets' => [],
                'zipball_url' => 'mock://' . $repo,
            ];
        });
        $stubgithub->method('find_h5p_asset')->willReturn(null);
        $stubgithub->method('download_zipball')->willReturnCallback(
            function (array $release, string $dest) use ($basezip, $depzip, &$downloadcalls, &$downloadedpaths): void {
                $url = $release['zipball_url'];
                $downloadcalls[$url] = ($downloadcalls[$url] ?? 0) + 1;
                $downloadedpaths[] = $dest;
                $src = ($url === 'mock://owner/h5p-base') ? $basezip : $depzip;
                copy($src, $dest);
            }
        );

        $manager = new sync_manager($stubgithub);

        // Register dependent repo alphabetically BEFORE its dependency.
        $depid = $manager->save_repository((object) [
            'name' => 'AAA Dependent',
            'repository' => 'owner/h5p-dependent',
            'target' => 'core_h5p',
            'packagemode' => sync_manager::MODE_SOURCE,
            'enabled' => 1,
        ]);
        $baseid = $manager->save_repository((object) [
            'name' => 'ZZZ Base',
            'repository' => 'owner/h5p-base',
            'target' => 'core_h5p',
            'packagemode' => sync_manager::MODE_SOURCE,
            'enabled' => 1,
        ]);

        $results = $manager->sync_all_enabled('scheduled', false);

        $this->assertSame('success', $results[$baseid]['status']);
        $this->assertSame('success', $results[$depid]['status'], $results[$depid]['message']);

        // Pass 2 must reuse the cached package without re-fetching from GitHub.
        $this->assertSame(1, $releasecalls['owner/h5p-dependent']);
        $this->assertSame(1, $downloadcalls['mock://owner/h5p-dependent']);
        $this->assertSame(1, $releasecalls['owner/h5p-base']);
        $this->assertSame(1, $downloadcalls['mock://owner/h5p-base']);

        // All temporary workdirs must be cleaned up after sync finishes.
        foreach ($downloadedpaths as $path) {
            $this->assertFileDoesNotExist($path);
            $this->assertDirectoryDoesNotExist(dirname($path));
        }

        // Both libraries must be installed in Moodle core_h5p.
        $this->assertTrue($DB->record_exists('h5p_libraries', ['machinename' => 'H5P.SyncBase']));
        $this->assertTrue($DB->record_exists('h5p_libraries', ['machinename' => 'H5P.SyncDependent']));

        // Deferred error should NOT have created a spurious error log entry.
        $this->assertSame(0, $DB->count_records('tool_h5psync_logs', ['status' => 'error']));
        $this->assertSame(2, $DB->count_records('tool_h5psync_logs', ['status' => 'success']));
    }

    /**
     * Test that temporary package files are discarded when a required dependency is never found.
     */
    public function test_sync_all_enabled_cleans_up_when_dependency_missing(): void {
        global $DB;

        $this->resetAfterTest(true);

        $workdir = make_request_directory();
        $orphanzip = $workdir . '/orphan.zip';

        $this->create_mock_library_zip($orphanzip, 'owner-h5p-orphan-333', [
            'title' => 'Orphan Library',
            'machineName' => 'H5P.SyncOrphan',
            'majorVersion' => 1,
            'minorVersion' => 0,
            'patchVersion' => 0,
            'runnable' => 1,
            'author' => 'Test',
            'coreApi' => ['majorVersion' => 1, 'minorVersion' => 19],
            'preloadedJs' => [['path' => 'orphan.js']],
            'preloadedDependencies' => [
                [
                    'machineName' => 'H5P.NonExistentDependency',
                    'majorVersion' => 1,
                    'minorVersion' => 0,
                ],
            ],
        ], ['orphan.js' => 'var H5P = H5P || {};']);

        $capturedpath = null;
        $stubgithub = $this->createMock(github_client::class);
        $stubgithub->method('get_latest_release')->willReturn([
            'tag_name' => 'v1.0.0',
            'assets' => [],
            'zipball_url' => 'mock://owner/h5p-orphan',
        ]);
        $stubgithub->method('find_h5p_asset')->willReturn(null);
        $stubgithub->method('download_zipball')->willReturnCallback(
            function (array $release, string $dest) use ($orphanzip, &$capturedpath): void {
                $capturedpath = $dest;
                copy($orphanzip, $dest);
            }
        );

        $manager = new sync_manager($stubgithub);
        $repoid = $manager->save_repository((object) [
            'name' => 'Orphan Lib',
            'repository' => 'owner/h5p-orphan',
            'target' => 'core_h5p',
            'packagemode' => sync_manager::MODE_SOURCE,
            'enabled' => 1,
        ]);

        $results = $manager->sync_all_enabled('scheduled', false);

        $this->assertSame('error', $results[$repoid]['status']);
        $this->assertNotNull($capturedpath);
        $this->assertFileDoesNotExist($capturedpath);
        $this->assertDirectoryDoesNotExist(dirname($capturedpath));
        $this->assertSame(1, $DB->count_records('tool_h5psync_logs', ['status' => 'error']));
    }

    /**
     * Helper to build a mock GitHub source zipball for an H5P library.
     *
     * @param string $zippath Output zip path.
     * @param string $topfolder Top-level folder inside the zip.
     * @param array $libraryjson Decoded library.json structure.
     * @param array<string, string> $files Extra relative files to include.
     * @return void
     */
    private function create_mock_library_zip(string $zippath, string $topfolder, array $libraryjson, array $files): void {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zippath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString($topfolder . '/library.json', json_encode($libraryjson));
        $zip->addFromString($topfolder . '/semantics.json', '[]');
        foreach ($files as $relpath => $content) {
            $zip->addFromString($topfolder . '/' . $relpath, $content);
        }
        $zip->close();
    }
}
