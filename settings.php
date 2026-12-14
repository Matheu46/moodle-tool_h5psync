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
 * Admin settings and navigation entries for tool_h5psync.
 *
 * @package    tool_h5psync
 * @copyright  2026 Matheus Mathias
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $category = new admin_category('tool_h5psync_cat', get_string('pluginname', 'tool_h5psync'));
    $ADMIN->add('h5p', $category);

    $ADMIN->add('tool_h5psync_cat', new admin_externalpage(
        'tool_h5psync_manage',
        get_string('managerepositories', 'tool_h5psync'),
        new moodle_url('/admin/tool/h5psync/index.php'),
        'tool/h5psync:manage'
    ));

    $settings = new admin_settingpage(
        'tool_h5psync_settings',
        get_string('settings', 'tool_h5psync'),
        'tool/h5psync:manage'
    );

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_configpasswordunmask(
            'tool_h5psync/githubtoken',
            get_string('setting_githubtoken', 'tool_h5psync'),
            get_string('setting_githubtoken_desc', 'tool_h5psync'),
            ''
        ));

        $webhookurl = (new moodle_url('/admin/tool/h5psync/webhook.php'))->out(false);
        $settings->add(new admin_setting_configcheckbox(
            'tool_h5psync/enablewebhook',
            get_string('setting_enablewebhook', 'tool_h5psync'),
            get_string('setting_enablewebhook_desc', 'tool_h5psync', $webhookurl),
            0
        ));

        $settings->add(new admin_setting_configpasswordunmask(
            'tool_h5psync/webhooksecret',
            get_string('setting_webhooksecret', 'tool_h5psync'),
            get_string('setting_webhooksecret_desc', 'tool_h5psync'),
            ''
        ));

        $settings->add(new admin_setting_configtext(
            'tool_h5psync/logretentiondays',
            get_string('setting_logretentiondays', 'tool_h5psync'),
            get_string('setting_logretentiondays_desc', 'tool_h5psync'),
            30,
            PARAM_INT
        ));
    }

    $ADMIN->add('tool_h5psync_cat', $settings);
}
