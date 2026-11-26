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

/**
 * Another document converter, placed after this one: it converts anything at once.
 *
 * @package    fileconverter_converterstudio
 * @copyright  2026 Converter Studio {@link https://converter.studio}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class next_converter implements \core_files\converter_interface {
    /** @var int Conversions it was given. */
    public static int $started = 0;

    /**
     * Always ready.
     *
     * @return bool
     */
    public static function are_requirements_met() {
        return true;
    }

    /**
     * Converts at once.
     *
     * @param conversion $conversion The conversion.
     * @return $this
     */
    public function start_document_conversion(conversion $conversion) {
        self::$started++;
        $conversion->store_destfile_from_string('%PDF-1.7 from the next converter');
        $conversion->set('status', conversion::STATUS_COMPLETE);
        $conversion->set('statusmessage', null);
        return $this;
    }

    /**
     * Nothing to poll.
     *
     * @param conversion $conversion The conversion.
     * @return $this
     */
    public function poll_conversion_status(conversion $conversion) {
        return $this;
    }

    /**
     * Any conversion.
     *
     * @param string $from The source file's extension.
     * @param string $to The target file's extension.
     * @return bool
     */
    public static function supports($from, $to) {
        return true;
    }

    /**
     * Any conversion.
     *
     * @return string
     */
    public function get_supported_conversions() {
        return '';
    }
}
