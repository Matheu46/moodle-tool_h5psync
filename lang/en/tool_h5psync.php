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
 * English language strings for tool_h5psync.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['addrepository'] = 'Add GitHub repository';
$string['col_lastsync'] = 'Last sync';
$string['col_message'] = 'Message';
$string['col_repository'] = 'Repository';
$string['col_source'] = 'Trigger';
$string['col_status'] = 'Status';
$string['col_tag'] = 'Release tag';
$string['col_target_mode'] = 'Target / Mode';
$string['col_time'] = 'Time';
$string['col_version'] = 'Last tag / Library';
$string['delete_repo_confirm'] = 'Are you sure you want to remove "{$a}" from H5P synchronization? Installed H5P libraries in Moodle will not be deleted.';
$string['delete_repo_title'] = 'Delete H5P repository';
$string['disabled'] = 'Disabled';
$string['editrepository'] = 'Edit GitHub repository';
$string['error_asseturlmissing'] = 'The matching GitHub release asset has no download URL.';
$string['error_downloadfailed'] = 'Failed to download package from GitHub: {$a}';
$string['error_filenotreadable'] = 'Package file is not readable: {$a}';
$string['error_githubapi'] = 'GitHub API returned an error: {$a}';
$string['error_githubinvalidjson'] = 'GitHub API returned an invalid JSON release payload.';
$string['error_githubrequest'] = 'HTTP request to GitHub failed: {$a}';
$string['error_installfailed'] = 'Failed to install H5P library package: {$a}';
$string['error_invalidlibraryjson'] = 'The repository library.json is missing required fields (machineName, majorVersion, minorVersion, patchVersion).';
$string['error_invalidrepo'] = 'Invalid GitHub repository format "{$a}". Expected "owner/repo".';
$string['error_invalidsubpath'] = 'Invalid repository subfolder path.';
$string['error_missinglibraryjson'] = 'No library.json file was found in the GitHub release source archive.';
$string['error_noassetfound'] = 'No matching .h5p asset was found in GitHub release "{$a}".';
$string['error_norelease'] = 'No published GitHub release was found for repository "{$a}".';
$string['error_packfailed'] = 'Failed to build .h5p package from source archive: {$a}';
$string['error_targetunavailable'] = 'The H5P target installer "{$a}" is not available on this Moodle site.';
$string['error_zipballmissing'] = 'GitHub release does not provide a source zipball URL.';
$string['field_assetpattern'] = 'Release asset pattern';
$string['field_assetpattern_help'] = 'Optional wildcard pattern (e.g. *.h5p or mylib-*.h5p) used to select the .h5p file attached to a GitHub Release.';
$string['field_cleartoken'] = 'Remove stored repository token';
$string['field_enabled'] = 'Enable automatic sync';
$string['field_name'] = 'Display name';
$string['field_name_help'] = 'Friendly label shown in the H5P Library Sync dashboard.';
$string['field_packagemode'] = 'Package source mode';
$string['field_packagemode_help'] = 'Choose how the .h5p package is obtained from a GitHub Release. "Auto" uses an attached .h5p asset if present (ideal for libraries with a build step) and falls back to automatically packaging the release source zipball (ideal for pure JS/CSS libraries without build).';
$string['field_repository'] = 'GitHub repository';
$string['field_repository_help'] = 'GitHub repository in "owner/repo" format (or full https://github.com/owner/repo URL).';
$string['field_subpath'] = 'Library subfolder (optional)';
$string['field_subpath_help'] = 'Relative path inside the repository where library.json is located, useful for monorepos. Leave blank if library.json is in the repository root.';
$string['field_target'] = 'H5P target';
$string['field_target_help'] = 'Which Moodle H5P subsystem should receive the synchronized library.';
$string['field_token'] = 'Repository GitHub token (optional)';
$string['field_token_help'] = 'Optional Personal Access Token for private repositories or higher GitHub API rate limits. Overrides the global token configured in plugin settings. Leave blank to keep the existing token or use the global token.';
$string['forcesync'] = 'Force sync';
$string['h5psync:manage'] = 'Manage GitHub H5P library synchronization';
$string['managerepositories'] = 'Manage H5P repositories';
$string['never'] = 'Never';
$string['nologs'] = 'No synchronization runs recorded yet.';
$string['norepositories'] = 'No GitHub repositories configured yet. Click "Add GitHub repository" to start syncing H5P libraries.';
$string['packagemode_asset'] = 'Release .h5p asset only (for libraries with build/CI)';
$string['packagemode_auto'] = 'Auto (prefer .h5p release asset, fallback to source zip)';
$string['packagemode_short_asset'] = 'Asset only';
$string['packagemode_short_auto'] = 'Auto (asset / source)';
$string['packagemode_short_source'] = 'Source zip';
$string['packagemode_source'] = 'Pack from source zipball (for libraries without build)';
$string['packsource_asset'] = 'release asset "{$a}"';
$string['packsource_source'] = 'auto-packed source archive';
$string['pluginname'] = 'H5P GitHub Sync';
$string['privacy:metadata'] = 'The H5P GitHub Sync plugin does not store any personal user data.';
$string['recentsynclogs'] = 'Recent synchronization logs';
$string['repo_deleted'] = 'Repository "{$a}" has been removed.';
$string['repo_saved'] = 'Repository settings saved.';
$string['setting_enablewebhook'] = 'Enable GitHub webhook endpoint';
$string['setting_enablewebhook_desc'] = 'Allow GitHub release webhooks to trigger immediate adhoc library syncs at: <code>{$a}</code>';
$string['setting_githubtoken'] = 'Global GitHub token';
$string['setting_githubtoken_desc'] = 'Optional default Personal Access Token (PAT) used for GitHub API requests. Recommended for private repositories and to avoid anonymous API rate limits (60 req/hour).';
$string['setting_logretentiondays'] = 'Log retention (days)';
$string['setting_logretentiondays_desc'] = 'Number of days to keep synchronization log entries before pruning them automatically.';
$string['setting_webhooksecret'] = 'Webhook secret';
$string['setting_webhooksecret_desc'] = 'Shared secret configured in GitHub Webhooks to validate the X-Hub-Signature-256 HMAC header.';
$string['settings'] = 'Sync settings';
$string['source_cli'] = 'CLI';
$string['source_manual'] = 'Manual';
$string['source_scheduled'] = 'Scheduled task';
$string['source_webhook'] = 'Webhook';
$string['status_error'] = 'Error';
$string['status_never'] = 'Never synced';
$string['status_success'] = 'Synced';
$string['status_uptodate'] = 'Up to date';
$string['sync_installed'] = 'H5P library package installed.';
$string['sync_success_detail'] = 'Installed release {$a->tag} ({$a->source}). {$a->details}';
$string['sync_uptodate'] = 'Already up to date at release {$a}.';
$string['syncall_summary'] = 'Sync finished: {$a->updated} updated, {$a->uptodate} already up to date, {$a->errors} errors.';
$string['syncallnow'] = 'Sync all enabled now';
$string['syncnow'] = 'Sync';
$string['target_core_h5p'] = 'Moodle Core H5P (core_h5p)';
$string['task_synclibraries'] = 'Synchronize H5P libraries from GitHub releases';
$string['viewh5plibraries'] = 'View H5P libraries';
$string['webhook_active_label'] = 'GitHub Webhook URL (release events):';
