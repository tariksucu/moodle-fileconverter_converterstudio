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

#[\PHPUnit\Framework\Attributes\CoversClass(converter::class)]
/**
 * Real conversions through Moodle's file conversion API and a Converter Studio server.
 *
 * Skipped unless these are set (each run uses a few credits of the key's account):
 * CONVERTERSTUDIO_TEST_API_URL (such as a test server's https://…/api),
 * CONVERTERSTUDIO_TEST_API_KEY_FILE (a file holding the key) and
 * CONVERTERSTUDIO_TEST_FIXTURES (a folder with sample.docx, sample.pptx, sample.heic and sample.html).
 *
 * @package    fileconverter_converterstudio
 * @copyright  2026 Converter Studio {@link https://converter.studio}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \fileconverter_converterstudio\converter
 */
final class live_test extends \advanced_testcase {
    /** @var string The folder of sample files. */
    private string $fixtures = '';

    /**
     * Points the converter at the test server, or skips.
     */
    protected function setUp(): void {
        parent::setUp();
        $url = (string) getenv('CONVERTERSTUDIO_TEST_API_URL');
        $keyfile = (string) getenv('CONVERTERSTUDIO_TEST_API_KEY_FILE');
        $this->fixtures = (string) getenv('CONVERTERSTUDIO_TEST_FIXTURES');
        if ($url === '' || $keyfile === '' || !is_readable($keyfile) || !is_dir($this->fixtures)) {
            $this->markTestSkipped('No Converter Studio test server is configured.');
        }
        $this->resetAfterTest();
        set_config('converter_plugins_sortorder', 'converterstudio');
        set_config('apiurl', $url, 'fileconverter_converterstudio');
        set_config('apikey', trim((string) file_get_contents($keyfile)), 'fileconverter_converterstudio');
        // A test server on this machine.
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');
    }

    /**
     * Converts a file as Moodle does: start, then poll until it settles.
     *
     * @param \stored_file $file The file.
     * @param string $format The target format.
     * @return conversion
     */
    private function convert(\stored_file $file, string $format = 'pdf'): conversion {
        $core = new \core_files\converter();
        $conversion = $core->start_conversion($file, $format);
        $deadline = time() + 120;
        while ((int) $conversion->get('status') === conversion::STATUS_IN_PROGRESS && time() < $deadline) {
            $core->poll_conversion($conversion);
        }
        return $conversion;
    }

    /**
     * A stored file from a sample, or from content.
     *
     * @param string $filename The stored file's name.
     * @param string|null $content Its content; the sample of the same extension when null.
     * @return \stored_file
     */
    private function create_file(string $filename, ?string $content = null): \stored_file {
        $record = [
            'contextid' => \context_system::instance()->id,
            'component' => 'core',
            'filearea' => 'unittest',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ];
        if ($content !== null) {
            return get_file_storage()->create_file_from_string($record, $content);
        }
        $sample = $this->fixtures . '/sample.' . \core_text::strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return get_file_storage()->create_file_from_pathname($record, $sample);
    }

    /**
     * Documents, slides, iPhone photos and online text become PDF.
     *
     * @param string $filename The file's name.
     * @testWith ["Essay by a student.docx"]
     *           ["Slides.pptx"]
     *           ["IMG_0042.HEIC"]
     *           ["onlinetext-submission.html"]
     */
    #[\PHPUnit\Framework\Attributes\TestWith(['Essay by a student.docx'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['Slides.pptx'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['IMG_0042.HEIC'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['onlinetext-submission.html'])]
    public function test_real_conversion_to_pdf(string $filename): void {
        $conversion = $this->convert($this->create_file($filename));
        $message = (string) $conversion->get('statusmessage');
        $this->assertSame(conversion::STATUS_COMPLETE, (int) $conversion->get('status'), $message);
        $result = $conversion->get_destfile();
        $this->assertSame('%PDF-', substr($result->get_content(), 0, 5));
        $this->assertSame('/pdf/', $result->get_filepath());
    }

    /**
     * A wrong key fails with the server's message and takes the converter out of use.
     */
    public function test_wrong_key(): void {
        set_config('apikey', 'cvs_live_' . str_repeat('0', 40), 'fileconverter_converterstudio');
        $conversion = $this->convert($this->create_file('essay.docx'));
        $this->assertSame(conversion::STATUS_FAILED, (int) $conversion->get('status'));
        $this->assertNotEmpty($conversion->get('statusmessage'));
        $this->assertFalse(converter::are_requirements_met());
    }

    /**
     * A file that cannot be converted fails with the server's message; the key stays in use.
     */
    public function test_failed_conversion(): void {
        // A PNG cut short: it is a PNG, but no converter can read it.
        $broken = substr((string) file_get_contents($this->fixtures . '/sample.png'), 0, 300);
        $conversion = $this->convert($this->create_file('broken scan.png', $broken));
        $this->assertSame(conversion::STATUS_FAILED, (int) $conversion->get('status'));
        // The server's own explanation, not this plugin's fallback.
        $message = (string) $conversion->get('statusmessage');
        $this->assertNotEmpty($message);
        $this->assertNotSame(get_string('errorstatusfailed', 'fileconverter_converterstudio'), $message);
        $this->assertTrue(converter::are_requirements_met());
    }
}
