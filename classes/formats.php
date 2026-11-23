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

/**
 * The conversions this converter offers, by file extension.
 *
 * A fixed subset of the Converter Studio catalogue (https://converter.studio/developers): documents,
 * spreadsheets, presentations and e-books between each other and to PDF, and images and drawings to
 * PDF. Every pair listed here is a conversion the Converter Studio API performs.
 *
 * JPEG to PDF is left out on purpose: the assignment's "Annotate PDF" feedback turns JPEG photos into
 * PDF pages by itself when no converter offers it, which costs no credits.
 *
 * @package    fileconverter_converterstudio
 * @copyright  2026 Converter Studio {@link https://converter.studio}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class formats {
    /** @var string[] Text documents. */
    private const DOCUMENTS = ['docx', 'doc', 'odt', 'rtf', 'txt', 'md', 'html'];

    /** @var string[] Spreadsheets. */
    private const SPREADSHEETS = ['xlsx', 'xls', 'ods', 'csv'];

    /** @var string[] Presentations. */
    private const PRESENTATIONS = ['pptx', 'ppt', 'odp'];

    /** @var string[] E-books. */
    private const EBOOKS = ['epub', 'mobi', 'azw3', 'fb2'];

    /** @var string[] Photos, scans and drawings that become PDF (JPEG aside, see above). */
    private const IMAGES = ['png', 'webp', 'heic', 'avif', 'gif', 'bmp', 'tiff', 'ico', 'cr2', 'nef', 'arw', 'dng',
        'svg', 'eps', 'ai'];

    /** @var string[] Conversions the catalogue does not have although their groups suggest them. */
    private const MISSING = ['azw3>fb2'];

    /** @var array<string, string> Format by file extension, where the two differ. */
    private const ALIASES = [
        'heif' => 'heic',
        'htm' => 'html',
        'jfif' => 'jpg',
        'jpe' => 'jpg',
        'jpeg' => 'jpg',
        'markdown' => 'md',
        'text' => 'txt',
        'tif' => 'tiff',
    ];

    /** @var array<string, string[]>|null Target formats by source format, once built. */
    private static ?array $targets = null;

    /**
     * The format of a file extension, as the API names it.
     *
     * @param string $extension A file extension, with or without its dot, in any case.
     * @return string The format (an empty string for no extension).
     */
    public static function format_of(string $extension): string {
        $extension = \core_text::strtolower(ltrim(trim($extension), '.'));
        return self::ALIASES[$extension] ?? $extension;
    }

    /**
     * Whether a file of one format can be converted to another.
     *
     * @param string $from The source file's extension.
     * @param string $to The target file's extension.
     * @return bool
     */
    public static function supports(string $from, string $to): bool {
        $targets = self::all();
        $from = self::format_of($from);
        return isset($targets[$from]) && in_array(self::format_of($to), $targets[$from], true);
    }

    /**
     * Every conversion offered.
     *
     * @return array<string, string[]> Target formats by source format.
     */
    public static function all(): array {
        if (self::$targets !== null) {
            return self::$targets;
        }
        $targets = [];
        $add = function (array $sources, array $to) use (&$targets): void {
            foreach ($sources as $from) {
                foreach ($to as $format) {
                    if ($format !== $from && !in_array("{$from}>{$format}", self::MISSING, true)) {
                        $targets[$from][] = $format;
                    }
                }
            }
        };
        $add(self::DOCUMENTS, array_merge(self::DOCUMENTS, ['pdf', 'epub']));
        $add(['pdf'], ['docx', 'txt', 'epub']);
        $add(self::SPREADSHEETS, array_merge(self::SPREADSHEETS, ['pdf']));
        $add(self::PRESENTATIONS, array_merge(self::PRESENTATIONS, ['pdf']));
        $add(self::EBOOKS, array_merge(self::EBOOKS, ['pdf', 'docx', 'txt']));
        $add(self::IMAGES, ['pdf']);
        self::$targets = $targets;
        return $targets;
    }

    /**
     * The conversions offered, for administrators: each target with its sources.
     *
     * @return string
     */
    public static function describe(): string {
        $sources = [];
        foreach (self::all() as $from => $targets) {
            foreach ($targets as $to) {
                $sources[$to][] = $from;
            }
        }
        // PDF first, the rest by name.
        uksort($sources, fn(string $a, string $b): int => [$a !== 'pdf', $a] <=> [$b !== 'pdf', $b]);
        $lines = [];
        foreach ($sources as $to => $from) {
            sort($from);
            $lines[] = get_string('conversionsto', 'fileconverter_converterstudio', (object) [
                'to' => \core_text::strtoupper($to),
                'from' => implode(', ', $from),
            ]);
        }
        return implode('; ', $lines);
    }
}
