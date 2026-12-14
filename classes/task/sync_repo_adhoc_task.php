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
 * Adhoc task triggered by GitHub webhooks to sync a specific repository.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_h5psync\task;

use core\task\adhoc_task;
use tool_h5psync\local\sync_manager;

/**
 * Asynchronously synchronizes a single repository queued by a webhook event.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_repo_adhoc_task extends adhoc_task {
    /**
     * Execute the adhoc sync for the target repository.
     *
     * @return void
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        if (empty($data->repoid)) {
            mtrace('tool_h5psync: adhoc task missing repoid.');
            return;
        }

        $manager = new sync_manager();
        try {
            $repo = $manager->get_repository((int) $data->repoid);
        } catch (\Throwable $e) {
            mtrace('tool_h5psync: repository ID ' . (int) $data->repoid . ' no longer exists.');
            return;
        }

        $source = !empty($data->source) ? (string) $data->source : 'webhook';
        $force = !empty($data->force);
        $result = $manager->sync_repository($repo, $source, $force);

        mtrace(sprintf(
            'tool_h5psync (%s): [%s] %s -> %s (%s)',
            $source,
            $result['status'],
            $repo->repository,
            $result['tag'] ?? '-',
            $result['message']
        ));
    }
}
