<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Settings: the API key, the credit limit, the API's address and a link to the test page.
 *
 * @package    fileconverter_converterstudio
 * @copyright  2026 Converter Studio {@link https://converter.studio}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use fileconverter_converterstudio\api;
use fileconverter_converterstudio\converter;

if ($hassiteconfig) {
    $settings->add(new admin_setting_heading(
        'fileconverter_converterstudio/intro',
        '',
        new lang_string('settingsintro', 'fileconverter_converterstudio')
    ));

    if (converter::is_key_refused(api::configured_key())) {
        $settings->add(new admin_setting_heading(
            'fileconverter_converterstudio/refused',
            '',
            $OUTPUT->notification(get_string('keyrefused', 'fileconverter_converterstudio'), 'warning', false)
        ));
    }

    $setting = new admin_setting_configpasswordunmask(
        'fileconverter_converterstudio/apikey',
        new lang_string('apikey', 'fileconverter_converterstudio'),
        new lang_string('apikey_desc', 'fileconverter_converterstudio'),
        ''
    );
    $setting->set_updatedcallback([converter::class, 'key_updated']);
    $settings->add($setting);

    $settings->add(new admin_setting_configselect(
        'fileconverter_converterstudio/maxcredits',
        new lang_string('maxcredits', 'fileconverter_converterstudio'),
        new lang_string('maxcredits_desc', 'fileconverter_converterstudio'),
        converter::DEFAULT_MAX_CREDITS,
        converter::max_credit_choices()
    ));

    // The API key goes to this address: converter.studio's own, or a test server on this computer.
    $setting = new admin_setting_configtext(
        'fileconverter_converterstudio/apiurl',
        new lang_string('apiurl', 'fileconverter_converterstudio'),
        new lang_string('apiurl_desc', 'fileconverter_converterstudio'),
        api::DEFAULT_URL,
        api::URL_PATTERN
    );
    $setting->set_updatedcallback([converter::class, 'key_updated']);
    $settings->add($setting);

    $url = new moodle_url('/files/converter/converterstudio/test.php');
    $settings->add(new admin_setting_heading(
        'fileconverter_converterstudio/test',
        '',
        html_writer::link($url, get_string('testlink', 'fileconverter_converterstudio'))
    ));
}
