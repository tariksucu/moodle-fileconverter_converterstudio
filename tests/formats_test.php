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

#[\PHPUnit\Framework\Attributes\CoversClass(formats::class)]
/**
 * Tests of the list of conversions offered.
 *
 * @package    fileconverter_converterstudio
 * @copyright  2026 Converter Studio {@link https://converter.studio}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \fileconverter_converterstudio\formats
 */
final class formats_test extends \basic_testcase {
    /**
     * Conversions and whether they are offered.
     *
     * @return array[]
     */
    public static function conversions_provider(): array {
        return [
            'Word to PDF' => ['docx', 'pdf', true],
            'old Word to PDF' => ['doc', 'pdf', true],
            'OpenDocument text to PDF' => ['odt', 'pdf', true],
            'online text (HTML) to PDF' => ['html', 'pdf', true],
            'HTML under its short extension' => ['htm', 'pdf', true],
            'Markdown to PDF' => ['markdown', 'pdf', true],
            'plain text to PDF' => ['txt', 'pdf', true],
            'Excel to PDF' => ['xlsx', 'pdf', true],
            'CSV to PDF' => ['csv', 'pdf', true],
            'PowerPoint to PDF' => ['pptx', 'pdf', true],
            'old PowerPoint to PDF' => ['ppt', 'pdf', true],
            'EPUB to PDF' => ['epub', 'pdf', true],
            'iPhone photo to PDF' => ['heic', 'pdf', true],
            'iPhone photo under its other extension' => ['HEIF', 'pdf', true],
            'PNG to PDF' => ['png', 'pdf', true],
            'TIFF scan to PDF' => ['tif', 'pdf', true],
            'SVG to PDF' => ['svg', 'pdf', true],
            'camera RAW to PDF' => ['dng', 'pdf', true],
            'upper case' => ['DOCX', 'PDF', true],
            'with a dot' => ['.docx', '.pdf', true],
            'Word to OpenDocument' => ['docx', 'odt', true],
            'PDF to Word' => ['pdf', 'docx', true],
            'spreadsheet to spreadsheet' => ['ods', 'xlsx', true],
            'JPEG to PDF: Annotate PDF does it for free' => ['jpg', 'pdf', false],
            'JPEG under its long extension' => ['jpeg', 'pdf', false],
            'PDF to PDF' => ['pdf', 'pdf', false],
            'same format' => ['docx', 'docx', false],
            'video to PDF' => ['mp4', 'pdf', false],
            'audio to PDF' => ['mp3', 'pdf', false],
            'archive to PDF' => ['zip', 'pdf', false],
            'not in the catalogue' => ['azw3', 'fb2', false],
            'unknown' => ['xyz', 'pdf', false],
            'no extension' => ['', 'pdf', false],
        ];
    }

    /**
     * Each conversion is offered or not, whatever the extension's case.
     *
     * @param string $from The source extension.
     * @param string $to The target extension.
     * @param bool $expected Whether it is offered.
     * @dataProvider conversions_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('conversions_provider')]
    public function test_supports(string $from, string $to, bool $expected): void {
        $this->assertSame($expected, formats::supports($from, $to));
        $this->assertSame($expected, converter::supports($from, $to));
    }

    /**
     * Extensions become the API's format names.
     */
    public function test_format_of(): void {
        $this->assertSame('jpg', formats::format_of('JPEG'));
        $this->assertSame('heic', formats::format_of('heif'));
        $this->assertSame('tiff', formats::format_of('.tif'));
        $this->assertSame('docx', formats::format_of('docx'));
        $this->assertSame('', formats::format_of(''));
    }

    /**
     * Every source has targets, every target is a format, and PDF leads the description.
     */
    public function test_all_and_describe(): void {
        $all = formats::all();
        $this->assertArrayNotHasKey('jpg', $all);
        foreach ($all as $from => $targets) {
            $this->assertNotEmpty($targets, $from);
            $this->assertNotContains($from, $targets, $from);
            $this->assertSame(array_unique($targets), $targets, $from);
        }
        $description = formats::describe();
        $this->assertStringStartsWith('PDF from ', $description);
        $this->assertStringContainsString('heic', $description);
    }
}
