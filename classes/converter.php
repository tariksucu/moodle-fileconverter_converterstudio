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

namespace fileconverter_converterstudio;

use core_files\conversion;
use stdClass;
use stored_file;

/**
 * Converts documents through the Converter Studio API (https://converter.studio).
 *
 * A conversion goes through three steps, each of which is kept in the conversion's data so that the
 * next poll goes on where the last one stopped: the file is uploaded, the conversion is started, and
 * its state is checked until the result can be downloaded. Errors that may pass (no connection, a busy
 * server) are tried again a few times; the others fail the conversion with converter.studio's own
 * explanation in its status message, and Moodle then tries the next document converter, if any.
 *
 * @package    fileconverter_converterstudio
 * @copyright  2026 Converter Studio {@link https://converter.studio}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class converter implements \core_files\converter_interface {
    /** @var int The credits a file may cost without asking, unless the settings say otherwise (the API's default). */
    public const DEFAULT_MAX_CREDITS = 20;

    /** @var int Seconds a conversion may take before it is given up (results are kept six hours). */
    public const MAX_SECONDS = 6 * 3600;

    /** @var int Times a step that failed for a passing reason is tried again. */
    public const MAX_TRIES = 5;

    /** @var int Seconds a conversion under way may go without a usable answer from converter.studio. */
    public const UNREACHABLE_SECONDS = 15 * 60;

    /**
     * Whether the converter has what it needs: an API key that has not been refused, and PHP's curl.
     *
     * No request is made here: Moodle asks often. A key that converter.studio refused is remembered
     * (as a hash) until the key in the settings changes, so that other converters take over meanwhile.
     *
     * @return bool
     */
    public static function are_requirements_met() {
        $key = api::configured_key();
        return $key !== '' && function_exists('curl_init') && !self::is_key_refused($key);
    }

    /**
     * Whether a conversion between two formats is offered.
     *
     * @param string $from The source file's extension.
     * @param string $to The target file's extension.
     * @return bool
     */
    public static function supports($from, $to) {
        return formats::supports((string) $from, (string) $to);
    }

    /**
     * The conversions offered, for administrators.
     *
     * @return string
     */
    public function get_supported_conversions() {
        return formats::describe();
    }

    /**
     * Starts a conversion: uploads the file, starts converting it, and waits a little for the result.
     *
     * @param conversion $conversion The conversion.
     * @return $this
     */
    public function start_document_conversion(conversion $conversion) {
        $file = $conversion->get_sourcefile();
        if (!$file) {
            return $this->fail($conversion, get_string('errornosource', 'fileconverter_converterstudio'));
        }
        if (!self::supports(self::extension_of($file), $conversion->get('targetformat'))) {
            return $this->fail($conversion, get_string('errorunsupported', 'fileconverter_converterstudio'));
        }
        $state = (object) ['stage' => 'upload', 'tries' => 0, 'since' => time()];
        return $this->advance($conversion, $file, $state, self::wait_seconds(true));
    }

    /**
     * Checks on a conversion in progress, and stores its result once there is one.
     *
     * @param conversion $conversion The conversion.
     * @return $this
     */
    public function poll_conversion_status(conversion $conversion) {
        $state = $conversion->get('data');
        if (!($state instanceof stdClass) || !in_array($state->stage ?? '', ['upload', 'convert', 'wait'], true)) {
            return $this->fail($conversion, get_string('errorlost', 'fileconverter_converterstudio'));
        }
        if (time() - (int) ($state->since ?? 0) > self::MAX_SECONDS) {
            return $this->fail($conversion, get_string('errortimeout', 'fileconverter_converterstudio'));
        }
        $file = $conversion->get_sourcefile();
        if (!$file) {
            return $this->fail($conversion, get_string('errornosource', 'fileconverter_converterstudio'));
        }
        return $this->advance($conversion, $file, $state, self::wait_seconds(false));
    }

    /**
     * Takes a conversion as far as it goes now.
     *
     * @param conversion $conversion The conversion.
     * @param stored_file $file Its source file.
     * @param stdClass $state Where it stands: stage, tries, since, and the upload's and conversion's ids.
     * @param int $wait Seconds the API may wait for the conversion to settle.
     * @return $this
     */
    protected function advance(conversion $conversion, stored_file $file, stdClass $state, int $wait) {
        $api = api::from_config();
        if ($state->stage === 'upload') {
            $result = $this->upload($api, $file);
            if (!$result->ok()) {
                return $this->retry_or_fail($conversion, $state, $result);
            }
            $state->upload = (string) $result->body['id'];
            $state->stage = 'convert';
            $state->tries = 0;
            $this->save($conversion, $state);
        }
        if ($state->stage === 'convert') {
            $to = formats::format_of($conversion->get('targetformat'));
            $result = $api->convert((string) $state->upload, $to, self::max_credits());
            if (!$result->ok() || !isset($result->body['id'], $result->body['status'])) {
                return $this->retry_or_fail($conversion, $state, $result);
            }
            $state->id = (string) $result->body['id'];
            $state->stage = 'wait';
            $state->tries = 0;
            $this->save($conversion, $state);
            $view = $result->body;
            if (!self::is_settled($view) && $wait > 0) {
                $result = $api->conversion($state->id, $wait);
                if ($result->ok()) {
                    $view = $result->body;
                } else if (!$result->transient) {
                    return $this->refuse($conversion, $result);
                }
            }
        } else {
            $result = $api->conversion((string) $state->id, $wait);
            if (!$result->ok()) {
                // A conversion under way is checked again at the next poll, unless converter.studio has
                // been out of reach for a while.
                return $result->transient ? $this->unreachable($conversion, $state, $result) : $this->refuse($conversion, $result);
            }
            $view = $result->body;
        }
        return $this->settle($conversion, $state, $view, $api);
    }

    /**
     * Acts on a conversion's state as the API describes it.
     *
     * @param conversion $conversion The conversion.
     * @param stdClass $state Where it stands.
     * @param array $view The API's conversion.
     * @param api $api The API.
     * @return $this
     */
    protected function settle(conversion $conversion, stdClass $state, array $view, api $api) {
        $status = (string) ($view['status'] ?? '');
        switch ($status) {
            case 'done':
                return $this->store_result($conversion, $state, $view, $api);
            case 'quoted':
                // It would cost more than the settings allow; nothing has been charged.
                return $this->fail($conversion, get_string('errorquoted', 'fileconverter_converterstudio', (object) [
                    'credits' => (int) ($view['credits'] ?? 0),
                    'max' => self::max_credits(),
                ]));
            case 'failed':
            case 'canceled':
            case 'expired':
                $error = is_array($view['error'] ?? null) ? $view['error'] : [];
                $message = self::explain($error);
                return $this->fail($conversion, $message !== '' ? $message
                    : get_string('errorstatus' . $status, 'fileconverter_converterstudio'));
            default:
                // Being measured, waiting for a converter or converting: converter.studio answers again.
                if (isset($state->unreachable)) {
                    unset($state->unreachable);
                    $this->save($conversion, $state);
                }
                $conversion->set('status', conversion::STATUS_IN_PROGRESS);
                return $this;
        }
    }

    /**
     * Downloads a finished conversion's result and stores it as the conversion's file.
     *
     * @param conversion $conversion The conversion.
     * @param stdClass $state Where it stands.
     * @param array $view The API's conversion, done.
     * @param api $api The API.
     * @return $this
     */
    protected function store_result(conversion $conversion, stdClass $state, array $view, api $api) {
        $url = is_string($view['downloadUrl'] ?? null) ? $view['downloadUrl'] : '';
        if ($url === '') {
            return $this->fail($conversion, get_string('errornoresult', 'fileconverter_converterstudio'));
        }
        $path = make_request_directory() . '/result.' . $conversion->get('targetformat');
        $result = $api->download($url, $path);
        if (!$result->ok()) {
            // A download that broke off is tried again at the next poll, while the result is kept.
            return $result->transient ? $this->unreachable($conversion, $state, $result) : $this->refuse($conversion, $result);
        }
        if (!is_file($path) || filesize($path) === 0) {
            @unlink($path);
            return $this->fail($conversion, get_string('errornoresult', 'fileconverter_converterstudio'));
        }
        $conversion->store_destfile_from_path($path);
        @unlink($path);
        $conversion->set('status', conversion::STATUS_COMPLETE);
        $conversion->set('statusmessage', null);
        $conversion->update();
        return $this;
    }

    /**
     * Opens an upload slot and sends the file to it.
     *
     * The file is sent as "document" with its own extension: its name, which often carries a person's
     * name, is not needed for converting it.
     *
     * @param api $api The API.
     * @param stored_file $file The file.
     * @return response The upload slot (its id) when the whole file arrived.
     */
    protected function upload(api $api, stored_file $file) {
        $size = (int) $file->get_filesize();
        if ($size <= 0) {
            return response::failure('emptyFile', get_string('errorempty', 'fileconverter_converterstudio'));
        }
        $slot = $api->create_upload('document.' . self::extension_of($file), $size);
        if (!$slot->ok()) {
            return $slot;
        }
        if (!is_string($slot->body['id'] ?? null) || !is_string($slot->body['uploadUrl'] ?? null)) {
            return response::failure('badAnswer', get_string('errorbadanswer', 'fileconverter_converterstudio'));
        }
        $sent = $api->send_file($slot->body['uploadUrl'], $file);
        if (!$sent->ok()) {
            return $sent;
        }
        return $slot;
    }

    /**
     * Keeps a conversion in progress after a passing failure, or fails it.
     *
     * @param conversion $conversion The conversion.
     * @param stdClass $state Where it stands.
     * @param response $result The failed request.
     * @return $this
     */
    protected function retry_or_fail(conversion $conversion, stdClass $state, response $result) {
        if ($result->transient && (int) $state->tries < self::MAX_TRIES) {
            $state->tries = (int) $state->tries + 1;
            $this->save($conversion, $state, self::retrying($result));
            return $this;
        }
        return $this->refuse($conversion, $result);
    }

    /**
     * Keeps a conversion under way while converter.studio cannot be reached, for a while.
     *
     * The conversion may already be paid for, and its result is kept six hours, so a short outage is
     * waited out. Once converter.studio has given no usable answer for UNREACHABLE_SECONDS, the
     * conversion fails: Moodle then tries the next converter and the submission is not left waiting.
     *
     * @param conversion $conversion The conversion.
     * @param stdClass $state Where it stands.
     * @param response $result The failed request.
     * @return $this
     */
    protected function unreachable(conversion $conversion, stdClass $state, response $result) {
        if (empty($state->unreachable)) {
            $state->unreachable = time();
            $this->save($conversion, $state, self::retrying($result));
            return $this;
        }
        if (time() - (int) $state->unreachable < self::UNREACHABLE_SECONDS) {
            return $this;
        }
        return $this->refuse($conversion, $result);
    }

    /**
     * Why a conversion is tried again, for its status message (and a background task's log).
     *
     * @param response $result The failed request.
     * @return string
     */
    protected static function retrying(response $result): string {
        $message = get_string('retrying', 'fileconverter_converterstudio', $result->message);
        self::trace($message);
        return $message;
    }

    /**
     * Fails a conversion with the reason a request failed.
     *
     * @param conversion $conversion The conversion.
     * @param response $result The failed request.
     * @return $this
     */
    protected function refuse(conversion $conversion, response $result) {
        if ($result->status === 401) {
            self::refuse_key(api::configured_key());
        }
        $error = is_array($result->body['error'] ?? null) ? $result->body['error'] : [];
        $message = self::explain(['code' => $result->code, 'message' => $result->message] + $error);
        return $this->fail($conversion, $message !== '' ? $message : get_string('errorbadanswer', 'fileconverter_converterstudio'));
    }

    /**
     * What an API error says, for the conversion's status message.
     *
     * converter.studio's own words, except where they would invite a purchase outside Moodle: a lack of
     * credits is told with the numbers alone.
     *
     * @param array $error The API's error: code, message and params.
     * @return string Empty when the error says nothing.
     */
    protected static function explain(array $error): string {
        $params = is_array($error['params'] ?? null) ? $error['params'] : [];
        if (($error['code'] ?? '') === 'notEnoughCredits') {
            return get_string('errorcredits', 'fileconverter_converterstudio', (object) [
                'needed' => (int) ($params['needed'] ?? 0),
                'balance' => (int) ($params['balance'] ?? 0),
            ]);
        }
        return is_string($error['message'] ?? null) ? trim($error['message']) : '';
    }

    /**
     * Fails a conversion.
     *
     * @param conversion $conversion The conversion.
     * @param string $message Why.
     * @return $this
     */
    protected function fail(conversion $conversion, string $message) {
        $message = \core_text::substr($message, 0, 1000);
        $conversion->set('status', conversion::STATUS_FAILED);
        $conversion->set('statusmessage', $message);
        if ($conversion->get('id')) {
            $conversion->update();
        }
        self::record_failure($conversion, $message);
        return $this;
    }

    /**
     * Keeps a failure where administrators see it.
     *
     * Once Moodle hands a failed conversion to the next converter, its record no longer shows this
     * converter's reason; so the latest failure is kept for the test page, and each one is written to
     * the log of the background task that met it (Site administration > Server > Tasks > Task logs).
     *
     * @param conversion $conversion The conversion.
     * @param string $message Why it failed.
     */
    protected static function record_failure(conversion $conversion, string $message): void {
        $file = $conversion->get_sourcefile();
        $failure = (object) [
            'time' => time(),
            'from' => $file ? self::extension_of($file) : '',
            'to' => (string) $conversion->get('targetformat'),
            'message' => $message,
        ];
        set_config('lastfailure', json_encode($failure), 'fileconverter_converterstudio');
        self::trace(get_string('tracefailed', 'fileconverter_converterstudio', $failure));
    }

    /**
     * The latest failure, as record_failure() kept it.
     *
     * @return stdClass|null With time, from, to and message; null when none was kept.
     */
    public static function last_failure(): ?stdClass {
        $failure = json_decode((string) get_config('fileconverter_converterstudio', 'lastfailure'));
        return $failure instanceof stdClass && isset($failure->time, $failure->message) ? $failure : null;
    }

    /**
     * Writes a line to the log of the background task that runs the converter; nothing on pages.
     *
     * @param string $line The line.
     */
    protected static function trace(string $line): void {
        if (CLI_SCRIPT && !(defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            mtrace(get_string('pluginname', 'fileconverter_converterstudio') . ': ' . $line);
        }
    }

    /**
     * Records where a conversion stands, at once (a lost id would be a lost result).
     *
     * @param conversion $conversion The conversion.
     * @param stdClass $state Where it stands.
     * @param string|null $note Why it is being tried again, if it is: its status message meanwhile.
     */
    protected function save(conversion $conversion, stdClass $state, ?string $note = null): void {
        $conversion->set('status', conversion::STATUS_IN_PROGRESS);
        $conversion->set('data', $state);
        $conversion->set('statusmessage', $note === null ? null : \core_text::substr($note, 0, 1000));
        if ($conversion->get('id')) {
            $conversion->update();
        }
    }

    /**
     * Whether a conversion has reached a state that will not change by waiting.
     *
     * @param array $view The API's conversion.
     * @return bool
     */
    protected static function is_settled(array $view): bool {
        return in_array($view['status'] ?? '', ['done', 'quoted', 'failed', 'canceled', 'expired'], true);
    }

    /**
     * Seconds the API may wait for a conversion to settle.
     *
     * Background tasks (cron) can wait; a page should not.
     *
     * @param bool $starting Whether the conversion is being started.
     * @return int
     */
    protected static function wait_seconds(bool $starting): int {
        if (CLI_SCRIPT && !(defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            return $starting ? 30 : 20;
        }
        return $starting ? 5 : 2;
    }

    /**
     * The credits a file may cost without asking.
     *
     * @return int
     */
    public static function max_credits(): int {
        $value = get_config('fileconverter_converterstudio', 'maxcredits');
        return is_numeric($value) && (int) $value > 0 ? (int) $value : self::DEFAULT_MAX_CREDITS;
    }

    /**
     * The choices for the credit limit.
     *
     * @return array<int, int>
     */
    public static function max_credit_choices(): array {
        $choices = [1, 2, 5, 10, 20, 50, 100, 200, 500];
        return array_combine($choices, $choices);
    }

    /**
     * Whether converter.studio refused this key (until the settings hold another one).
     *
     * @param string $key The key.
     * @return bool
     */
    public static function is_key_refused(string $key): bool {
        $refused = (string) get_config('fileconverter_converterstudio', 'refusedkey');
        return $refused !== '' && hash_equals($refused, hash('sha256', $key));
    }

    /**
     * Remembers that converter.studio refused a key.
     *
     * @param string $key The key.
     */
    public static function refuse_key(string $key): void {
        if ($key !== '') {
            set_config('refusedkey', hash('sha256', $key), 'fileconverter_converterstudio');
        }
    }

    /**
     * A stored file's extension, in lower case.
     *
     * @param stored_file $file The file.
     * @return string
     */
    protected static function extension_of(stored_file $file): string {
        return \core_text::strtolower((string) pathinfo($file->get_filename(), PATHINFO_EXTENSION));
    }

    /**
     * Forgets a refused key once the settings are saved (the administrator may have fixed it).
     *
     * @param string $name The setting's full name.
     */
    public static function key_updated(string $name = ''): void {
        unset_config('refusedkey', 'fileconverter_converterstudio');
    }
}
