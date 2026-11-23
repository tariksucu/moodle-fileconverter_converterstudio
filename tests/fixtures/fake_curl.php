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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');

/**
 * Moodle's HTTP client with the network replaced: answers come from a queue, requests are recorded.
 *
 * @package    fileconverter_converterstudio
 * @copyright  2026 Converter Studio {@link https://converter.studio}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_curl extends \curl {
    /** @var array[] Answers to give, in order: status, body, and errno for a request that got none. */
    public static array $answers = [];

    /** @var array[] Requests sent: method, url, headers and body. */
    public static array $requests = [];

    /**
     * Forgets the answers and requests.
     */
    public static function reset(): void {
        self::$answers = [];
        self::$requests = [];
    }

    /**
     * Adds an answer.
     *
     * @param int $status The HTTP status; 0 with $errno for no answer, 0 alone for a blocked address.
     * @param array|string $body A JSON object, or a raw body.
     * @param int $errno A curl error number.
     */
    public static function answer(int $status, array|string $body = [], int $errno = 0): void {
        self::$answers[] = [$status, is_array($body) ? json_encode($body) : $body, $errno];
    }

    /**
     * Records a request and gives the next answer instead of sending it.
     *
     * @param string $url The address.
     * @param array $options The request's options.
     * @return bool|string
     */
    protected function request($url, $options = []) {
        if (isset($options['CURLOPT_CUSTOMREQUEST'])) {
            $method = $options['CURLOPT_CUSTOMREQUEST'];
        } else {
            $method = !empty($options['CURLOPT_POST']) ? 'POST' : 'GET';
        }
        self::$requests[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $this->header,
            'body' => $options['CURLOPT_POSTFIELDS'] ?? null,
            'options' => array_diff_key($options, ['CURLOPT_POSTFIELDS' => 1, 'file' => 1]),
        ];
        if (!self::$answers) {
            throw new \coding_exception('No answer is queued for ' . $method . ' ' . $url);
        }
        [$status, $body, $errno] = array_shift(self::$answers);
        $this->info = $status ? ['http_code' => $status] : [];
        $this->errno = $errno;
        $this->error = $errno ? 'Connection refused' : ($status ? '' : 'The URL is blocked.');
        if (!$status) {
            return $this->error;
        }
        if (isset($options['file'])) {
            fwrite($options['file'], $body);
            return true;
        }
        return $body;
    }
}
