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
 * Scheduled task to synchronize H5P libraries from GitHub releases.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_h5psync\task;

use core\task\scheduled_task;
use tool_h5psync\local\sync_manager;

/**
 * Periodically checks configured GitHub repositories for new H5P library releases.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_libraries_task extends scheduled_task {
    /**
     * Get the localized name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_synclibraries', 'tool_h5psync');
    }

    /**
     * Execute the scheduled synchronization.
     *
     * @return void
     */
    public function execute(): void {
        $manager = new sync_manager();
        $results = $manager->sync_all_enabled('scheduled', false);

        if (empty($results)) {
            mtrace('tool_h5psync: no enabled repositories configured.');
            return;
        }

        foreach ($results as $result) {
            mtrace(sprintf(
                'tool_h5psync: [%s] %s -> %s (%s)',
                $result['status'],
                $result['repo']->repository,
                $result['tag'] ?? '-',
                $result['message']
            ));
        }
    }
}
