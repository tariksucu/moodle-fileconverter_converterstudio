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
 * Test page: checks the API key, converts a test document, and lists recent conversions.
 *
 * @package    fileconverter_converterstudio
 * @copyright  2026 Converter Studio {@link https://converter.studio}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/filelib.php');

use core_files\conversion;
use fileconverter_converterstudio\api;
use fileconverter_converterstudio\converter;

$action = optional_param('action', '', PARAM_ALPHA);
$conversionid = optional_param('conversion', 0, PARAM_INT);

$context = context_system::instance();
$PAGE->set_url(new moodle_url('/files/converter/converterstudio/test.php'));
$PAGE->set_context($context);
require_login();
require_capability('moodle/site:config', $context);

$settingsurl = new moodle_url('/admin/settings.php', ['section' => 'fileconverterconverterstudio']);
$heading = get_string('testtitle', 'fileconverter_converterstudio');
$PAGE->set_pagelayout('admin');
$PAGE->navbar->add(get_string('administrationsite'));
$PAGE->navbar->add(get_string('pluginname', 'fileconverter_converterstudio'), $settingsurl);
$PAGE->navbar->add($heading);
$PAGE->set_title($heading);
$PAGE->set_heading($heading);

$classname = '\\' . converter::class;

if ($action === 'download') {
    // The result of a test conversion made on this page.
    require_sesskey();
    $conversion = new conversion($conversionid);
    $source = $conversion->get_sourcefile();
    $result = $conversion->get_destfile();
    if (!$source || $source->get_component() !== 'fileconverter_converterstudio' || !$result) {
        throw new moodle_exception('filenotfound', 'error');
    }
    send_stored_file($result, 0, 0, true, ['filename' => 'converter-studio-test.' . $conversion->get('targetformat')]);
}

$messages = [];
if ($action === 'convert' && confirm_sesskey()) {
    // A small HTML document becomes a PDF: the same way online text submissions go to "Annotate PDF".
    $fs = get_file_storage();
    $record = [
        'contextid' => $context->id,
        'component' => 'fileconverter_converterstudio',
        'filearea' => 'test',
        'itemid' => 0,
        'filepath' => '/',
        'filename' => 'converter-studio-test.html',
    ];
    $source = $fs->get_file(
        $record['contextid'],
        $record['component'],
        $record['filearea'],
        $record['itemid'],
        $record['filepath'],
        $record['filename']
    );
    if (!$source) {
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Converter Studio</title></head><body>'
            . '<h1>' . s(get_string('testdocumenttitle', 'fileconverter_converterstudio')) . '</h1>'
            . '<p>' . s(get_string('testdocumenttext', 'fileconverter_converterstudio')) . '</p></body></html>';
        $source = $fs->create_file_from_string($record, $html);
    }
    $conversion = new conversion(0, (object) ['targetformat' => 'pdf', 'converter' => $classname]);
    $conversion->set_sourcefile($source);
    $conversion->create();

    $converter = new converter();
    $converter->start_document_conversion($conversion);
    $deadline = time() + 60;
    while ((int) $conversion->get('status') === conversion::STATUS_IN_PROGRESS && time() < $deadline) {
        $converter->poll_conversion_status($conversion);
        $conversion->update();
    }

    $status = (int) $conversion->get('status');
    if ($status === conversion::STATUS_COMPLETE) {
        $link = html_writer::link(
            new moodle_url($PAGE->url, ['action' => 'download', 'conversion' => $conversion->get('id'), 'sesskey' => sesskey()]),
            get_string('testdownload', 'fileconverter_converterstudio')
        );
        $messages[] = $OUTPUT->notification(
            get_string('testconverted', 'fileconverter_converterstudio') . ' ' . $link,
            'success',
            false
        );
    } else if ($status === conversion::STATUS_IN_PROGRESS) {
        $messages[] = $OUTPUT->notification(get_string('testslow', 'fileconverter_converterstudio'), 'info');
    } else {
        $messages[] = $OUTPUT->notification(get_string(
            'testfailed',
            'fileconverter_converterstudio',
            (string) $conversion->get('statusmessage')
        ), 'error');
    }
}

// The key: one request to the account it belongs to.
$key = api::configured_key();
$ready = false;
if ($key === '') {
    $messages[] = $OUTPUT->notification(get_string('testnokey', 'fileconverter_converterstudio'), 'warning');
} else if (!function_exists('curl_init')) {
    $messages[] = $OUTPUT->notification(get_string('testnocurl', 'fileconverter_converterstudio'), 'error');
} else {
    $account = api::from_config()->account();
    if ($account->ok()) {
        converter::key_updated();
        $ready = true;
        $messages[] = $OUTPUT->notification(get_string('testaccount', 'fileconverter_converterstudio', (object) [
            'plan' => s((string) ($account->body['plan'] ?? '')),
            'credits' => (int) ($account->body['credits'] ?? 0),
        ]), 'success');
    } else {
        if ($account->status === 401) {
            converter::refuse_key($key);
        }
        $messages[] = $OUTPUT->notification(get_string(
            'testaccountfailed',
            'fileconverter_converterstudio',
            $account->message
        ), 'error');
    }
}
$enabled = array_key_exists('converterstudio', \core\plugininfo\fileconverter::get_enabled_plugins());
if (!$enabled) {
    $manageurl = new moodle_url('/admin/settings.php', ['section' => 'managefileconverterplugins']);
    $messages[] = $OUTPUT->notification(
        get_string('testdisabled', 'fileconverter_converterstudio', $manageurl->out()),
        'info',
        false
    );
}

echo $OUTPUT->header();
foreach ($messages as $message) {
    echo $message;
}

if ($ready) {
    echo html_writer::tag('p', get_string('testconvertinfo', 'fileconverter_converterstudio'));
    echo $OUTPUT->single_button(
        new moodle_url($PAGE->url, ['action' => 'convert']),
        get_string('testconvert', 'fileconverter_converterstudio'),
        'post',
        ['type' => single_button::BUTTON_PRIMARY]
    );
}

// What this converter did lately, with converter.studio's reason when a conversion failed.
$records = $DB->get_records(
    'file_conversion',
    ['converter' => $classname],
    'timemodified DESC, id DESC',
    'id, sourcefileid, targetformat, status, statusmessage, timemodified',
    0,
    20
);
echo $OUTPUT->heading(get_string('recent', 'fileconverter_converterstudio'), 3, 'mt-4');
// Kept apart from the list: a failed conversion that Moodle handed to the next converter leaves it.
$failure = converter::last_failure();
if ($failure) {
    echo html_writer::tag('p', s(get_string('lastfailure', 'fileconverter_converterstudio', (object) [
        'time' => userdate((int) $failure->time, get_string('strftimedatetimeshort', 'langconfig')),
        'from' => (string) ($failure->from ?? ''),
        'to' => (string) ($failure->to ?? ''),
        'message' => (string) $failure->message,
    ])), ['class' => 'converterstudio-lastfailure']);
}
if (!$records) {
    echo html_writer::tag('p', get_string('recentnone', 'fileconverter_converterstudio'));
} else {
    $statuses = [
        conversion::STATUS_PENDING => get_string('statuspending', 'fileconverter_converterstudio'),
        conversion::STATUS_IN_PROGRESS => get_string('statusinprogress', 'fileconverter_converterstudio'),
        conversion::STATUS_COMPLETE => get_string('statuscomplete', 'fileconverter_converterstudio'),
        conversion::STATUS_FAILED => get_string('statusfailed', 'fileconverter_converterstudio'),
    ];
    $fs = get_file_storage();
    $table = new html_table();
    $table->head = [
        get_string('recenttime', 'fileconverter_converterstudio'),
        get_string('recentfrom', 'fileconverter_converterstudio'),
        get_string('recentto', 'fileconverter_converterstudio'),
        get_string('recentstatus', 'fileconverter_converterstudio'),
        get_string('recentmessage', 'fileconverter_converterstudio'),
    ];
    foreach ($records as $record) {
        $source = $fs->get_file_by_id($record->sourcefileid);
        $from = $source ? core_text::strtolower(pathinfo($source->get_filename(), PATHINFO_EXTENSION)) : '-';
        $table->data[] = [
            userdate($record->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
            s($from),
            s($record->targetformat),
            $statuses[(int) $record->status] ?? s($record->status),
            s((string) $record->statusmessage),
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->continue_button($settingsurl);
echo $OUTPUT->footer();
