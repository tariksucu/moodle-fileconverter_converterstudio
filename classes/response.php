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
 * The outcome of one request to the Converter Studio API.
 *
 * @package    fileconverter_converterstudio
 * @copyright  2026 Converter Studio {@link https://converter.studio}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class response {
    /**
     * Constructor.
     *
     * @param int $status The HTTP status; 0 when no answer came.
     * @param array $body The answer's JSON object; empty when there was none.
     * @param string $code The error code; empty when the request worked.
     * @param string $message What went wrong, in words for people; empty when the request worked.
     * @param bool $transient Whether the same request may work later (no answer, a busy server).
     */
    public function __construct(
        /** @var int The HTTP status; 0 when no answer came. */
        public readonly int $status,
        /** @var array The answer's JSON object; empty when there was none. */
        public readonly array $body = [],
        /** @var string The error code; empty when the request worked. */
        public readonly string $code = '',
        /** @var string What went wrong, in words for people; empty when the request worked. */
        public readonly string $message = '',
        /** @var bool Whether the same request may work later. */
        public readonly bool $transient = false,
    ) {
    }

    /**
     * Whether the request worked.
     *
     * @return bool
     */
    public function ok(): bool {
        return $this->code === '' && $this->status >= 200 && $this->status < 300;
    }

    /**
     * The outcome of an answered request.
     *
     * The API answers errors with `{"error": {"code": "...", "message": "..."}}`; its message is kept as
     * it is, so that administrators see what converter.studio says.
     *
     * @param int $status The HTTP status.
     * @param string $raw The answer's body.
     * @return self
     */
    public static function from_http(int $status, string $raw): self {
        $body = json_decode($raw, true);
        $body = is_array($body) ? $body : [];
        $transient = $status === 408 || $status === 429 || $status >= 500;
        if ($status >= 200 && $status < 300) {
            return new self($status, $body);
        }
        $error = isset($body['error']) && is_array($body['error']) ? $body['error'] : [];
        $code = isset($error['code']) && is_string($error['code']) && $error['code'] !== '' ? $error['code'] : 'http' . $status;
        $message = isset($error['message']) && is_string($error['message']) && trim($error['message']) !== ''
            ? trim($error['message'])
            : get_string('errorhttp', 'fileconverter_converterstudio', $status);
        return new self($status, $body, $code, $message, $transient);
    }

    /**
     * The outcome of a request that got no answer (no connection, a time-out).
     *
     * @param string $detail What the HTTP library said.
     * @return self
     */
    public static function network(string $detail): self {
        return new self(0, [], 'network', get_string('errornetwork', 'fileconverter_converterstudio', $detail), true);
    }

    /**
     * The outcome of a request that was not sent, or of an answer that could not be used.
     *
     * @param string $code The error code.
     * @param string $message What went wrong.
     * @return self
     */
    public static function failure(string $code, string $message): self {
        return new self(0, [], $code, $message);
    }
}
