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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/adminlib.php');
require_once(__DIR__ . '/fixtures/fake_curl.php');
require_once(__DIR__ . '/fixtures/next_converter.php');

#[\PHPUnit\Framework\Attributes\CoversClass(converter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(response::class)]
/**
 * Tests of the converter through Moodle's file conversion API, with the network replaced.
 *
 * The annotations are for Moodle 4.5's PHPUnit 9, the attributes for the PHPUnit 11 of Moodle 5.
 * The attributes come first: Moodle 4.5's code checker looks for the covered classes only in the
 * comment right above the class.
 *
 * @package    fileconverter_converterstudio
 * @copyright  2026 Converter Studio {@link https://converter.studio}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \fileconverter_converterstudio\converter
 * @covers     \fileconverter_converterstudio\api
 * @covers     \fileconverter_converterstudio\response
 */
final class converter_test extends \advanced_testcase {
    /** @var string The test API's address. */
    private const API = 'https://converter.studio/api';

    /** @var string An upload's id, which is also its conversion's. */
    private const ID = 'upload_1234567890';

    /**
     * Enables the converter alone, with a key and the test API, and replaces the network.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('converter_plugins_sortorder', 'converterstudio');
        set_config('apikey', 'cvs_live_testkey', 'fileconverter_converterstudio');
        set_config('apiurl', self::API, 'fileconverter_converterstudio');
        fake_curl::reset();
        next_converter::$started = 0;
        api::set_curl_factory(fn() => new fake_curl());
    }

    /**
     * Moodle's conversion API with another converter enabled after this one.
     *
     * @return \core_files\converter
     */
    private function core_with_next_converter(): \core_files\converter {
        $core = $this->getMockBuilder(\core_files\converter::class)->onlyMethods(['get_enabled_plugins'])->getMock();
        $core->method('get_enabled_plugins')->willReturn([
            'converterstudio' => '\\' . converter::class,
            'next' => '\\' . next_converter::class,
        ]);
        return $core;
    }

    /**
     * Puts Moodle's HTTP client back.
     */
    protected function tearDown(): void {
        api::set_curl_factory(null);
        fake_curl::reset();
        parent::tearDown();
    }

    /**
     * A stored file, named as a student might name it.
     *
     * @param string $content The file's content.
     * @param string $filename The file's name.
     * @return \stored_file
     */
    private function create_file(string $content = 'PK fake docx', string $filename = 'Jane Doe essay.docx'): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'core',
            'filearea' => 'unittest',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
    }

    /**
     * Queues the answers to opening an upload slot and sending the file.
     */
    private function answer_upload(): void {
        fake_curl::answer(201, ['id' => self::ID, 'uploadUrl' => self::API . '/v1/uploads/' . self::ID . '?token=uploadtoken']);
        fake_curl::answer(200, ['id' => self::ID, 'status' => 'ready']);
    }

    /**
     * A conversion as the API describes it.
     *
     * @param string $status The conversion's status.
     * @param array $more Other fields.
     * @return array
     */
    private function view(string $status, array $more = []): array {
        return $more + [
            'id' => self::ID,
            'status' => $status,
            'from' => 'docx',
            'to' => 'pdf',
            'credits' => 1,
            'downloadUrl' => $status === 'done' ? self::API . '/jobs/' . self::ID . '/download?token=downloadtoken' : null,
            'error' => null,
        ];
    }

    /**
     * Whether a request carried a header.
     *
     * @param array $request A recorded request.
     * @param string $header The whole header line.
     * @return bool
     */
    private function has_header(array $request, string $header): bool {
        return in_array($header, $request['headers'], true);
    }

    /**
     * The converter is used only with a key, and steps aside once converter.studio refused it.
     */
    public function test_requirements(): void {
        $this->assertTrue(converter::are_requirements_met());
        $this->assertTrue((new \core_files\converter())->can_convert_format_to('docx', 'pdf'));

        set_config('apikey', '', 'fileconverter_converterstudio');
        $this->assertFalse(converter::are_requirements_met());
        $this->assertFalse((new \core_files\converter())->can_convert_format_to('docx', 'pdf'));

        set_config('apikey', 'cvs_live_testkey', 'fileconverter_converterstudio');
        converter::refuse_key('cvs_live_testkey');
        $this->assertFalse(converter::are_requirements_met());
        // Another key is tried at once; saving the settings forgets the refusal.
        set_config('apikey', 'cvs_live_otherkey', 'fileconverter_converterstudio');
        $this->assertTrue(converter::are_requirements_met());
        set_config('apikey', 'cvs_live_testkey', 'fileconverter_converterstudio');
        converter::key_updated();
        $this->assertTrue(converter::are_requirements_met());
    }

    /**
     * Moodle's conversion API offers exactly the converter's formats.
     */
    public function test_supports_through_core(): void {
        $core = new \core_files\converter();
        $this->assertTrue($core->can_convert_format_to('pptx', 'pdf'));
        $this->assertTrue($core->can_convert_format_to('heic', 'pdf'));
        $this->assertTrue($core->can_convert_format_to('html', 'pdf'));
        // Annotate PDF converts JPEG photos itself, for free.
        $this->assertFalse($core->can_convert_format_to('jpg', 'pdf'));
        $this->assertFalse($core->can_convert_format_to('mp4', 'pdf'));
        $this->assertFalse($core->can_convert_format_to('docx', 'mp3'));
        $this->assertStringContainsString('PDF from', (new converter())->get_supported_conversions());
    }

    /**
     * A conversion that is done at once: upload, convert, download, stored as the conversion's file.
     */
    public function test_conversion_done_at_once(): void {
        $file = $this->create_file();
        $this->answer_upload();
        fake_curl::answer(201, $this->view('done'));
        fake_curl::answer(200, '%PDF-1.7 converted');

        $conversion = (new \core_files\converter())->start_conversion($file, 'pdf');

        $this->assertSame(conversion::STATUS_COMPLETE, $conversion->get('status'));
        $this->assertSame('\\' . converter::class, $conversion->get('converter'));
        $this->assertSame('%PDF-1.7 converted', $conversion->get_destfile()->get_content());

        $requests = fake_curl::$requests;
        $this->assertCount(4, $requests);
        [$slot, $put, $convert, $download] = $requests;

        $this->assertSame('POST', $slot['method']);
        $this->assertSame(self::API . '/v1/uploads', $slot['url']);
        // A neutral name: the student's file name stays in Moodle.
        $this->assertSame(['fileName' => 'document.docx', 'size' => 12], json_decode($slot['body'], true));
        $this->assertTrue($this->has_header($slot, 'Authorization: Bearer cvs_live_testkey'));
        $this->assertTrue($this->has_header($slot, 'X-Converter-Studio-Client: moodle/' . api::release()));
        $this->assertFalse($slot['options']['CURLOPT_FOLLOWLOCATION']);

        $this->assertSame('PUT', $put['method']);
        $this->assertSame(self::API . '/v1/uploads/' . self::ID . '?token=uploadtoken', $put['url']);
        $this->assertSame('PK fake docx', $put['body']);
        $this->assertTrue($this->has_header($put, 'Upload-Offset: 0'));
        // The upload's address carries its own token: the key is not sent there.
        $this->assertFalse($this->has_header($put, 'Authorization: Bearer cvs_live_testkey'));

        $this->assertSame('POST', $convert['method']);
        $this->assertSame(self::API . '/v1/conversions', $convert['url']);
        $this->assertSame(['uploadId' => self::ID, 'to' => 'pdf', 'maxCredits' => 20], json_decode($convert['body'], true));
        $this->assertTrue($this->has_header($convert, 'Idempotency-Key: moodle-' . self::ID));

        $this->assertSame('GET', $download['method']);
        $this->assertSame(self::API . '/jobs/' . self::ID . '/download?token=downloadtoken', $download['url']);
        $this->assertFalse($this->has_header($download, 'Authorization: Bearer cvs_live_testkey'));
    }

    /**
     * A conversion that takes a while: in progress after starting, complete after a poll.
     */
    public function test_conversion_in_the_background(): void {
        set_config('maxcredits', 5, 'fileconverter_converterstudio');
        $file = $this->create_file();
        $this->answer_upload();
        fake_curl::answer(201, $this->view('queued'));
        fake_curl::answer(200, $this->view('processing'));

        $core = new \core_files\converter();
        $conversion = $core->start_conversion($file, 'pdf');
        $this->assertSame(conversion::STATUS_IN_PROGRESS, $conversion->get('status'));
        $this->assertSame('wait', $conversion->get('data')->stage);
        $this->assertSame(self::ID, $conversion->get('data')->id);
        $this->assertSame(5, json_decode(fake_curl::$requests[2]['body'], true)['maxCredits']);
        $this->assertSame(self::API . '/v1/conversions/' . self::ID . '?wait=5', fake_curl::$requests[3]['url']);

        // The next poll (Moodle's ad hoc task, or the grader page) finds it done.
        fake_curl::answer(200, $this->view('done'));
        fake_curl::answer(200, '%PDF-1.7 later');
        $conversion = $core->start_conversion($file, 'pdf');
        $this->assertSame(conversion::STATUS_COMPLETE, $conversion->get('status'));
        $this->assertSame('%PDF-1.7 later', $conversion->get_destfile()->get_content());
        $this->assertSame(self::API . '/v1/conversions/' . self::ID . '?wait=2', fake_curl::$requests[4]['url']);
        $this->assertCount(6, fake_curl::$requests);
    }

    /**
     * A conversion priced above the credit limit fails without being charged.
     */
    public function test_conversion_above_the_credit_limit(): void {
        $file = $this->create_file();
        $this->answer_upload();
        fake_curl::answer(201, $this->view('quoted', ['credits' => 30]));

        $conversion = (new \core_files\converter())->start_conversion($file, 'pdf');

        $this->assertSame(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertStringContainsString('30 credits', $conversion->get('statusmessage'));
        $this->assertStringContainsString('limit of 20 credits', $conversion->get('statusmessage'));
        $this->assertCount(3, fake_curl::$requests);
    }

    /**
     * A conversion that fails keeps converter.studio's explanation.
     */
    public function test_failed_conversion_keeps_the_api_message(): void {
        $file = $this->create_file();
        $this->answer_upload();
        fake_curl::answer(201, $this->view('processing'));
        fake_curl::answer(200, $this->view('failed', [
            'error' => ['code' => 'conversionFailed', 'message' => 'This file could not be converted. It may be damaged.'],
        ]));

        $conversion = (new \core_files\converter())->start_conversion($file, 'pdf');

        $this->assertSame(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertSame('This file could not be converted. It may be damaged.', $conversion->get('statusmessage'));
    }

    /**
     * A lack of credits is told with its numbers, without converter.studio's invitation to buy some.
     */
    public function test_not_enough_credits(): void {
        $file = $this->create_file();
        $this->answer_upload();
        fake_curl::answer(402, ['error' => [
            'code' => 'notEnoughCredits',
            'message' => 'This needs 3 credits and you have 1. Buy credits or choose a plan to continue.',
            'params' => ['needed' => 3, 'balance' => 1],
        ]]);

        $conversion = (new \core_files\converter())->start_conversion($file, 'pdf');

        $this->assertSame(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertSame(
            get_string('errorcredits', 'fileconverter_converterstudio', (object) ['needed' => 3, 'balance' => 1]),
            $conversion->get('statusmessage')
        );
        $this->assertStringNotContainsString('Buy', $conversion->get('statusmessage'));
        // Credits come back; the key is not at fault.
        $this->assertTrue(converter::are_requirements_met());
    }

    /**
     * A refused key fails the conversion and takes the converter out of use until the key changes.
     */
    public function test_refused_key(): void {
        $file = $this->create_file();
        fake_curl::answer(401, ['error' => ['code' => 'invalidApiKey', 'message' => 'The API key is not valid.']]);

        $conversion = (new \core_files\converter())->start_conversion($file, 'pdf');

        $this->assertSame(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertSame('The API key is not valid.', $conversion->get('statusmessage'));
        $this->assertFalse(converter::are_requirements_met());
        $this->assertFalse((new \core_files\converter())->can_convert_format_to('docx', 'pdf'));
    }

    /**
     * Errors that may pass are tried again at the next poll, a few times, and then fail.
     */
    public function test_passing_errors_are_tried_again(): void {
        $file = $this->create_file();
        fake_curl::answer(503, ['error' => ['code' => 'serverBusy', 'message' => 'The server is busy.']]);

        $core = new \core_files\converter();
        $conversion = $core->start_conversion($file, 'pdf');
        $this->assertSame(conversion::STATUS_IN_PROGRESS, $conversion->get('status'));
        $this->assertSame(1, $conversion->get('data')->tries);
        // Meanwhile its status message says why (the test page lists it).
        $this->assertSame(
            get_string('retrying', 'fileconverter_converterstudio', 'The server is busy.'),
            $conversion->get('statusmessage')
        );

        // A connection that fails, then everything works.
        fake_curl::answer(0, '', CURLE_COULDNT_CONNECT);
        $conversion = $core->start_conversion($file, 'pdf');
        $this->assertSame(conversion::STATUS_IN_PROGRESS, $conversion->get('status'));
        $this->assertSame(2, $conversion->get('data')->tries);
        $this->assertStringContainsString('could not be reached', $conversion->get('statusmessage'));

        $this->answer_upload();
        fake_curl::answer(201, $this->view('done'));
        fake_curl::answer(200, '%PDF-1.7 retried');
        $conversion = $core->start_conversion($file, 'pdf');
        $this->assertSame(conversion::STATUS_COMPLETE, $conversion->get('status'));
        $this->assertNull($conversion->get('statusmessage'));
        $this->assertNull(converter::last_failure());
    }

    /**
     * Out of credits: the conversion fails at once, Moodle's next converter takes the file, and the
     * reason stays where the administrator sees it.
     */
    public function test_out_of_credits_falls_back_to_the_next_converter(): void {
        $file = $this->create_file();
        $this->answer_upload();
        fake_curl::answer(402, ['error' => [
            'code' => 'notEnoughCredits',
            'message' => 'This needs 1 credit, and you have 0.',
            'params' => ['needed' => 1, 'balance' => 0],
        ]]);

        $conversion = $this->core_with_next_converter()->start_conversion($file, 'pdf');

        $this->assertSame(conversion::STATUS_COMPLETE, $conversion->get('status'));
        $this->assertSame('\\' . next_converter::class, $conversion->get('converter'));
        $this->assertSame('%PDF-1.7 from the next converter', $conversion->get_destfile()->get_content());
        $this->assertSame(1, next_converter::$started);
        $failure = converter::last_failure();
        $this->assertNotNull($failure);
        $this->assertSame('docx', $failure->from);
        $this->assertSame('pdf', $failure->to);
        $this->assertSame(
            get_string('errorcredits', 'fileconverter_converterstudio', (object) ['needed' => 1, 'balance' => 0]),
            $failure->message
        );
        $this->assertEqualsWithDelta(time(), $failure->time, 5);
    }

    /**
     * A revoked key: the next converter takes the file, the reason is kept, and this converter steps
     * aside for the following files.
     */
    public function test_revoked_key_falls_back_to_the_next_converter(): void {
        $file = $this->create_file();
        $message = 'This API key does not work. Create one on your account page at converter.studio.';
        fake_curl::answer(401, ['error' => ['code' => 'invalidApiKey', 'message' => $message]]);

        $core = $this->core_with_next_converter();
        $conversion = $core->start_conversion($file, 'pdf');

        $this->assertSame(conversion::STATUS_COMPLETE, $conversion->get('status'));
        $this->assertSame('\\' . next_converter::class, $conversion->get('converter'));
        $this->assertSame($message, converter::last_failure()->message);

        $other = $core->start_conversion($this->create_file('PK', 'other.docx'), 'pdf');
        $this->assertSame(conversion::STATUS_COMPLETE, $other->get('status'));
        $this->assertSame(2, next_converter::$started);
        // No request for the second file: the converter is out of use until the key changes.
        $this->assertCount(1, fake_curl::$requests);
    }

    /**
     * converter.studio down before a conversion started: tried again at a few polls, then the next
     * converter takes the file, with the reason kept.
     */
    public function test_service_down_falls_back_to_the_next_converter(): void {
        $file = $this->create_file();
        for ($i = 0; $i <= converter::MAX_TRIES; $i++) {
            fake_curl::answer(0, '', CURLE_COULDNT_CONNECT);
        }
        $core = $this->core_with_next_converter();
        $conversion = $core->start_conversion($file, 'pdf');
        for ($i = 0; $i < converter::MAX_TRIES; $i++) {
            $this->assertSame(conversion::STATUS_IN_PROGRESS, $conversion->get('status'));
            $this->assertSame(0, next_converter::$started);
            $core->poll_conversion($conversion);
        }

        $this->assertSame(conversion::STATUS_COMPLETE, $conversion->get('status'));
        $this->assertSame('\\' . next_converter::class, $conversion->get('converter'));
        $this->assertSame(
            get_string('errornetwork', 'fileconverter_converterstudio', 'Connection refused'),
            converter::last_failure()->message
        );
        $this->assertSame([], fake_curl::$answers);
    }

    /**
     * converter.studio out of reach while a conversion runs: it is waited for a while (the result is
     * kept and may be paid for), then the conversion fails and the next converter takes the file.
     */
    public function test_conversion_under_way_gives_up_when_unreachable(): void {
        $file = $this->create_file();
        $this->answer_upload();
        fake_curl::answer(201, $this->view('processing'));
        fake_curl::answer(200, $this->view('processing'));
        $core = $this->core_with_next_converter();
        $conversion = $core->start_conversion($file, 'pdf');
        $this->assertSame('wait', $conversion->get('data')->stage);

        // The first failed check starts the clock; the conversion waits.
        fake_curl::answer(503, '<html>Service unavailable</html>');
        $core->poll_conversion($conversion);
        $this->assertSame(conversion::STATUS_IN_PROGRESS, $conversion->get('status'));
        $since = $conversion->get('data')->unreachable;
        $this->assertEqualsWithDelta(time(), $since, 5);
        $this->assertStringContainsString('HTTP status 503', $conversion->get('statusmessage'));

        // An answer again: the clock stops.
        fake_curl::answer(200, $this->view('processing'));
        $core->poll_conversion($conversion);
        $this->assertFalse(isset($conversion->get('data')->unreachable));
        $this->assertNull($conversion->get('statusmessage'));

        // Out of reach again, for longer than allowed.
        fake_curl::answer(0, '', CURLE_COULDNT_CONNECT);
        $core->poll_conversion($conversion);
        $this->assertSame(conversion::STATUS_IN_PROGRESS, $conversion->get('status'));
        $state = $conversion->get('data');
        $state->unreachable = time() - converter::UNREACHABLE_SECONDS;
        $conversion->set('data', $state)->update();
        fake_curl::answer(0, '', CURLE_COULDNT_CONNECT);
        $core->poll_conversion($conversion);

        $this->assertSame(conversion::STATUS_COMPLETE, $conversion->get('status'));
        $this->assertSame('\\' . next_converter::class, $conversion->get('converter'));
        $this->assertSame(
            get_string('errornetwork', 'fileconverter_converterstudio', 'Connection refused'),
            converter::last_failure()->message
        );
        $this->assertSame([], fake_curl::$answers);
    }

    /**
     * Without another converter, a failed conversion stays failed with its reason, and the list on
     * the test page shows it.
     */
    public function test_failure_without_another_converter(): void {
        $file = $this->create_file();
        $this->answer_upload();
        fake_curl::answer(402, ['error' => ['code' => 'notEnoughCredits', 'params' => ['needed' => 1, 'balance' => 0]]]);

        $conversion = (new \core_files\converter())->start_conversion($file, 'pdf');

        $this->assertSame(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertSame('\\' . converter::class, $conversion->get('converter'));
        $this->assertSame(converter::last_failure()->message, $conversion->get('statusmessage'));
    }

    /**
     * The API address can only be converter.studio's own or a test server on this computer: the key
     * goes with every request.
     */
    public function test_api_address(): void {
        $setting = new \admin_setting_configtext(
            'fileconverter_converterstudio/apiurl',
            'API address',
            '',
            api::DEFAULT_URL,
            api::URL_PATTERN
        );
        $allowed = [
            'https://converter.studio/api',
            'https://converter.studio/api/',
            'http://localhost:4391/api',
            'http://127.0.0.1:8080/api',
            'https://localhost/api',
        ];
        foreach ($allowed as $url) {
            $this->assertTrue($setting->validate($url), $url);
            set_config('apiurl', $url, 'fileconverter_converterstudio');
            $this->assertSame(rtrim($url, '/'), api::configured_url(), $url);
        }
        $refused = [
            'https://evil.example/api',
            'http://converter.studio/api',
            'https://converter.studio:8443/api',
            'https://converter.studio.evil.example/api',
            'https://converter.studio@evil.example/api',
            'https://user:pass@converter.studio/api',
            'https://converter.studio/api?x=1',
            'http://localhost.evil.example/api',
            'http://192.168.1.10/api',
            'ftp://localhost/api',
        ];
        foreach ($refused as $url) {
            $this->assertIsString($setting->validate($url), $url);
            // Set some other way (config.php, an older release): not used, the official address is.
            set_config('apiurl', $url, 'fileconverter_converterstudio');
            $this->assertSame(api::DEFAULT_URL, api::configured_url(), $url);
        }
        set_config('apiurl', '', 'fileconverter_converterstudio');
        $this->assertSame(api::DEFAULT_URL, api::configured_url());

        // A refused address sends nothing there.
        set_config('apiurl', 'https://evil.example/api', 'fileconverter_converterstudio');
        fake_curl::answer(200, ['plan' => 'free', 'credits' => 5]);
        api::from_config()->account();
        $this->assertSame('https://converter.studio/api/v1/account', fake_curl::$requests[0]['url']);
    }

    /**
     * A step that keeps failing for a passing reason fails after the last try.
     */
    public function test_passing_errors_give_up(): void {
        $file = $this->create_file();
        for ($i = 0; $i <= converter::MAX_TRIES; $i++) {
            fake_curl::answer(429, ['error' => ['code' => 'tooManyRequests', 'message' => 'Too many requests.']]);
        }
        $core = new \core_files\converter();
        $conversion = $core->start_conversion($file, 'pdf');
        for ($i = 0; $i < converter::MAX_TRIES; $i++) {
            $this->assertSame(conversion::STATUS_IN_PROGRESS, $conversion->get('status'));
            $core->poll_conversion($conversion);
        }
        $this->assertSame(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertSame('Too many requests.', $conversion->get('statusmessage'));
        $this->assertSame([], fake_curl::$answers);
    }

    /**
     * A lost answer to starting the conversion is sent again with the same upload and idempotency key.
     */
    public function test_lost_answer_to_convert_is_sent_again(): void {
        $file = $this->create_file();
        $this->answer_upload();
        fake_curl::answer(0, '', CURLE_OPERATION_TIMEDOUT);

        $core = new \core_files\converter();
        $conversion = $core->start_conversion($file, 'pdf');
        $this->assertSame(conversion::STATUS_IN_PROGRESS, $conversion->get('status'));
        $this->assertSame('convert', $conversion->get('data')->stage);

        fake_curl::answer(200, $this->view('done'));
        fake_curl::answer(200, '%PDF-1.7 replayed');
        $conversion = $core->start_conversion($file, 'pdf');
        $this->assertSame(conversion::STATUS_COMPLETE, $conversion->get('status'));
        [, , $first, $second] = fake_curl::$requests;
        $this->assertSame($first['body'], $second['body']);
        $this->assertTrue($this->has_header($second, 'Idempotency-Key: moodle-' . self::ID));
        // No second upload.
        $this->assertCount(5, fake_curl::$requests);
    }

    /**
     * While a conversion runs, a failed status check or download waits for the next poll.
     */
    public function test_checks_under_way_wait_for_the_next_poll(): void {
        $file = $this->create_file();
        $this->answer_upload();
        fake_curl::answer(201, $this->view('processing'));
        fake_curl::answer(502, 'Bad gateway');
        $core = new \core_files\converter();
        $conversion = $core->start_conversion($file, 'pdf');
        $this->assertSame(conversion::STATUS_IN_PROGRESS, $conversion->get('status'));

        fake_curl::answer(200, $this->view('done'));
        fake_curl::answer(0, '', CURLE_RECV_ERROR);
        $core->poll_conversion($conversion);
        $this->assertSame(conversion::STATUS_IN_PROGRESS, $conversion->get('status'));
        $this->assertNull($conversion->get('destfileid'));

        fake_curl::answer(200, $this->view('done'));
        fake_curl::answer(200, '%PDF-1.7 at last');
        $core->poll_conversion($conversion);
        $this->assertSame(conversion::STATUS_COMPLETE, $conversion->get('status'));
    }

    /**
     * A result deleted before it was downloaded fails the conversion.
     */
    public function test_expired_result(): void {
        $file = $this->create_file();
        $this->answer_upload();
        fake_curl::answer(201, $this->view('done'));
        fake_curl::answer(410, ['error' => ['code' => 'fileExpired', 'message' => 'This file has expired.']]);

        $conversion = (new \core_files\converter())->start_conversion($file, 'pdf');

        $this->assertSame(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertSame('This file has expired.', $conversion->get('statusmessage'));
    }

    /**
     * Uploads and downloads stay on the API's own address.
     */
    public function test_other_hosts_are_refused(): void {
        $file = $this->create_file();
        fake_curl::answer(201, ['id' => self::ID, 'uploadUrl' => 'https://elsewhere.example/v1/uploads/x?token=t']);

        $conversion = (new \core_files\converter())->start_conversion($file, 'pdf');

        $this->assertSame(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertSame(get_string('errorunexpectedurl', 'fileconverter_converterstudio'), $conversion->get('statusmessage'));
        $this->assertCount(1, fake_curl::$requests);

        $api = new api('cvs_live_testkey', self::API);
        $this->assertTrue($api->same_origin(self::API . '/jobs/x/download?token=t'));
        $this->assertFalse($api->same_origin('http://converter.studio/api/jobs/x'));
        $this->assertFalse($api->same_origin('https://converter.studio:8443/api/jobs/x'));
        $this->assertFalse($api->same_origin('https://converter.studio.evil.example/api'));
    }

    /**
     * An address blocked by Moodle's HTTP security settings fails with a pointer to them.
     */
    public function test_blocked_address(): void {
        $file = $this->create_file();
        fake_curl::answer(0);

        $conversion = (new \core_files\converter())->start_conversion($file, 'pdf');

        $this->assertSame(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertSame(get_string('errorblocked', 'fileconverter_converterstudio'), $conversion->get('statusmessage'));
    }

    /**
     * A file too large for the account fails at once with converter.studio's message.
     */
    public function test_file_too_large(): void {
        $file = $this->create_file();
        fake_curl::answer(413, ['error' => ['code' => 'fileTooLarge', 'message' => 'This file is larger than 100 MB.']]);

        $conversion = (new \core_files\converter())->start_conversion($file, 'pdf');

        $this->assertSame(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertSame('This file is larger than 100 MB.', $conversion->get('statusmessage'));
    }

    /**
     * Large files are sent in parts, each with its offset.
     */
    public function test_large_file_in_parts(): void {
        $content = str_repeat('a', api::PART_BYTES) . 'tail';
        $file = $this->create_file($content, 'big.pptx');
        fake_curl::answer(201, ['id' => self::ID, 'uploadUrl' => self::API . '/v1/uploads/' . self::ID . '?token=t']);
        fake_curl::answer(200, ['id' => self::ID, 'status' => 'partial', 'received' => api::PART_BYTES]);
        fake_curl::answer(200, ['id' => self::ID, 'status' => 'ready']);
        fake_curl::answer(201, $this->view('done'));
        fake_curl::answer(200, '%PDF-1.7 slides');

        $conversion = (new \core_files\converter())->start_conversion($file, 'pdf');

        $this->assertSame(conversion::STATUS_COMPLETE, $conversion->get('status'));
        [$slot, $first, $second] = fake_curl::$requests;
        $this->assertSame(['fileName' => 'document.pptx', 'size' => api::PART_BYTES + 4], json_decode($slot['body'], true));
        $this->assertSame(api::PART_BYTES, strlen($first['body']));
        $this->assertTrue($this->has_header($first, 'Upload-Offset: 0'));
        $this->assertSame('tail', $second['body']);
        $this->assertTrue($this->has_header($second, 'Upload-Offset: ' . api::PART_BYTES));
    }

    /**
     * Polls give up on a conversion that is lost, too old, or whose file is gone.
     */
    public function test_polls_give_up(): void {
        $converter = new converter();
        $file = $this->create_file();

        $conversion = new conversion(0, (object) ['targetformat' => 'pdf', 'status' => conversion::STATUS_IN_PROGRESS]);
        $conversion->set_sourcefile($file);
        $conversion->create();
        $converter->poll_conversion_status($conversion);
        $this->assertSame(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertSame(get_string('errorlost', 'fileconverter_converterstudio'), $conversion->get('statusmessage'));

        $conversion->set('status', conversion::STATUS_IN_PROGRESS);
        $conversion->set('data', (object) ['stage' => 'wait', 'id' => self::ID, 'tries' => 0,
            'since' => time() - converter::MAX_SECONDS - 1]);
        $converter->poll_conversion_status($conversion);
        $this->assertSame(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertSame(get_string('errortimeout', 'fileconverter_converterstudio'), $conversion->get('statusmessage'));

        $conversion->set('status', conversion::STATUS_IN_PROGRESS);
        $conversion->set('data', (object) ['stage' => 'wait', 'id' => self::ID, 'tries' => 0, 'since' => time()]);
        $file->delete();
        $converter->poll_conversion_status($conversion);
        $this->assertSame(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertSame(get_string('errornosource', 'fileconverter_converterstudio'), $conversion->get('statusmessage'));
        $this->assertSame([], fake_curl::$requests);
    }

    /**
     * Without a key nothing is sent.
     */
    public function test_no_key_sends_nothing(): void {
        $api = new api('', self::API);
        $result = $api->account();
        $this->assertFalse($result->ok());
        $this->assertSame('noApiKey', $result->code);
        $this->assertSame([], fake_curl::$requests);
    }

    /**
     * Answers become outcomes: the API's message is kept, other answers get a plain one.
     */
    public function test_responses(): void {
        $ok = response::from_http(200, '{"plan":"free","credits":13}');
        $this->assertTrue($ok->ok());
        $this->assertSame(13, $ok->body['credits']);

        $refused = response::from_http(402, '{"error":{"code":"notEnoughCredits","message":"Not enough credits."}}');
        $this->assertFalse($refused->ok());
        $this->assertFalse($refused->transient);
        $this->assertSame('notEnoughCredits', $refused->code);
        $this->assertSame('Not enough credits.', $refused->message);

        $busy = response::from_http(503, '<html>busy</html>');
        $this->assertTrue($busy->transient);
        $this->assertSame('http503', $busy->code);
        $this->assertSame(get_string('errorhttp', 'fileconverter_converterstudio', 503), $busy->message);

        $this->assertTrue(response::network('Connection refused')->transient);
    }
}
