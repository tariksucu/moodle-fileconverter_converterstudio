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
 * The Converter Studio REST API (v1), as this converter uses it.
 *
 * Requests go through Moodle's own HTTP client, so the site's proxy and its HTTP security settings
 * apply. Calls carry the account's API key; the upload and download addresses carry their own
 * short-lived tokens instead. Only the file being converted, a neutral name with its extension and its
 * size are sent: nothing about the site, the course or the person who uploaded it. Redirects are not
 * followed, and uploads and downloads must stay on the API's own address.
 *
 * @see        https://converter.studio/developers
 * @package    fileconverter_converterstudio
 * @copyright  2026 Converter Studio {@link https://converter.studio}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api {
    /** @var string The API's address unless the settings name another one. */
    public const DEFAULT_URL = 'https://converter.studio/api';

    /**
     * @var string The addresses the settings may name (the key goes with every request): converter.studio's
     * own, or a test server on this computer (localhost or 127.0.0.1, any port). Also the settings page's check.
     */
    public const URL_PATTERN = '/^(https:\/\/converter\.studio|https?:\/\/(localhost|127\.0\.0\.1)(:[0-9]{1,5})?)(\/[^\s?#]*)?$/';

    /** @var string How this converter names itself to the API (with its release). */
    public const CLIENT = 'moodle';

    /** @var int Bytes sent in one upload request (the API takes parts of up to 95 MB, in order). */
    public const PART_BYTES = 16 * 1024 * 1024;

    /** @var int Seconds an ordinary request may take. */
    private const TIMEOUT = 30;

    /** @var int Seconds to wait for a connection. */
    private const CONNECT_TIMEOUT = 10;

    /** @var \Closure|null Makes the HTTP client, for tests; Moodle's own client otherwise. */
    private static ?\Closure $curlfactory = null;

    /** @var string|null This plugin's release, once read. */
    private static ?string $release = null;

    /**
     * Constructor.
     *
     * @param string $key The account's API key.
     * @param string $baseurl The API's address, without a trailing slash.
     */
    public function __construct(
        /** @var string The account's API key. */
        private readonly string $key,
        /** @var string The API's address, without a trailing slash. */
        private readonly string $baseurl,
    ) {
    }

    /**
     * The API as the site's settings describe it.
     *
     * @return self
     */
    public static function from_config(): self {
        return new self(self::configured_key(), self::configured_url());
    }

    /**
     * The API key in the settings, or an empty string.
     *
     * @return string
     */
    public static function configured_key(): string {
        return trim((string) get_config('fileconverter_converterstudio', 'apikey'));
    }

    /**
     * The API's address in the settings, without a trailing slash.
     *
     * An address the settings page would refuse (set in config.php, for example) is not used: the
     * official one is.
     *
     * @return string
     */
    public static function configured_url(): string {
        $url = rtrim(trim((string) get_config('fileconverter_converterstudio', 'apiurl')), '/');
        return $url !== '' && preg_match(self::URL_PATTERN, $url) ? $url : self::DEFAULT_URL;
    }

    /**
     * Replaces Moodle's HTTP client, in unit tests only.
     *
     * @param \Closure|null $factory Returns a new \curl for each request; null puts Moodle's back.
     */
    public static function set_curl_factory(?\Closure $factory): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('The HTTP client can only be replaced in unit tests.');
        }
        self::$curlfactory = $factory;
    }

    /**
     * The account behind the key: its plan, credits and limits.
     *
     * @return response
     */
    public function account(): response {
        return $this->call('GET', '/v1/account');
    }

    /**
     * Opens an upload slot for a file.
     *
     * @param string $filename The name the file is sent under.
     * @param int $size The file's size in bytes.
     * @return response With `id` and `uploadUrl`.
     */
    public function create_upload(string $filename, int $size): response {
        return $this->call('POST', '/v1/uploads', ['fileName' => $filename, 'size' => $size]);
    }

    /**
     * Sends a stored file to its upload slot, in parts.
     *
     * @param string $uploadurl The slot's address (it carries its own token).
     * @param \stored_file $file The file.
     * @return response The answer to the last part.
     */
    public function send_file(string $uploadurl, \stored_file $file): response {
        if (!$this->same_origin($uploadurl)) {
            return response::failure('unexpectedUrl', get_string('errorunexpectedurl', 'fileconverter_converterstudio'));
        }
        $size = (int) $file->get_filesize();
        $handle = $file->get_content_file_handle();
        if (!$handle) {
            return response::failure('unreadable', get_string('errorunreadable', 'fileconverter_converterstudio'));
        }
        try {
            $offset = 0;
            $result = response::failure('unreadable', get_string('errorunreadable', 'fileconverter_converterstudio'));
            while ($offset < $size) {
                $length = min(self::PART_BYTES, $size - $offset);
                $part = self::read($handle, $length);
                if ($part === null) {
                    return response::failure('unreadable', get_string('errorunreadable', 'fileconverter_converterstudio'));
                }
                $result = $this->request('PUT', $uploadurl, $part, [
                    'Content-Type: application/octet-stream',
                    'Upload-Offset: ' . $offset,
                ], max(self::TIMEOUT, (int) ceil($length / 1000000) * 10));
                if (!$result->ok()) {
                    return $result;
                }
                $offset += $length;
            }
            return $result;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Starts converting an uploaded file.
     *
     * The upload's id names the request (`Idempotency-Key`), so a request that is sent again after a
     * lost answer gets the same conversion back, never a second one.
     *
     * @param string $uploadid The upload's id.
     * @param string $to The target format.
     * @param int $maxcredits The most credits the conversion may cost without asking.
     * @return response A conversion.
     */
    public function convert(string $uploadid, string $to, int $maxcredits): response {
        return $this->call('POST', '/v1/conversions', [
            'uploadId' => $uploadid,
            'to' => $to,
            'maxCredits' => $maxcredits,
        ], ['Idempotency-Key: moodle-' . $uploadid]);
    }

    /**
     * A conversion's state.
     *
     * @param string $id The conversion's id.
     * @param int $wait Seconds the API may wait for it to settle (0 to 60).
     * @return response A conversion.
     */
    public function conversion(string $id, int $wait = 0): response {
        $wait = max(0, min(60, $wait));
        return $this->call(
            'GET',
            '/v1/conversions/' . rawurlencode($id) . ($wait ? '?wait=' . $wait : ''),
            null,
            [],
            self::TIMEOUT + $wait
        );
    }

    /**
     * Downloads a result to a local file.
     *
     * @param string $url The result's address (it carries its own token).
     * @param string $path Where to write it.
     * @return response
     */
    public function download(string $url, string $path): response {
        if (!$this->same_origin($url)) {
            return response::failure('unexpectedUrl', get_string('errorunexpectedurl', 'fileconverter_converterstudio'));
        }
        $curl = $this->curl([]);
        $outcome = $curl->download_one($url, null, [
            'filepath' => $path,
            'CURLOPT_TIMEOUT' => 15 * MINSECS,
            'CURLOPT_CONNECTTIMEOUT' => self::CONNECT_TIMEOUT,
            'CURLOPT_FOLLOWLOCATION' => false,
        ]);
        $status = (int) ($curl->get_info()['http_code'] ?? 0);
        if ($status >= 200 && $status < 300 && $outcome === true) {
            return new response($status);
        }
        // An error's body went to the file.
        $raw = is_readable($path) ? (string) file_get_contents($path, false, null, 0, 65536) : '';
        @unlink($path);
        return $this->outcome($curl, $status, $raw);
    }

    /**
     * Whether an address is on the API's own scheme, host and port.
     *
     * @param string $url The address.
     * @return bool
     */
    public function same_origin(string $url): bool {
        $api = parse_url($this->baseurl);
        $got = parse_url($url);
        if (!is_array($api) || !is_array($got)) {
            return false;
        }
        foreach (['scheme', 'host', 'port'] as $part) {
            if (\core_text::strtolower((string) ($api[$part] ?? '')) !== \core_text::strtolower((string) ($got[$part] ?? ''))) {
                return false;
            }
        }
        return true;
    }

    /**
     * A JSON request with the API key.
     *
     * @param string $method GET or POST.
     * @param string $path The path after the API's address, with its query.
     * @param array|null $json The JSON body.
     * @param string[] $headers More headers.
     * @param int $timeout Seconds the request may take.
     * @return response
     */
    private function call(
        string $method,
        string $path,
        ?array $json = null,
        array $headers = [],
        int $timeout = self::TIMEOUT
    ): response {
        if ($this->key === '') {
            return response::failure('noApiKey', get_string('errornokey', 'fileconverter_converterstudio'));
        }
        $headers[] = 'Authorization: Bearer ' . $this->key;
        $body = null;
        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            $body = json_encode($json, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }
        return $this->request($method, $this->baseurl . $path, $body, $headers, $timeout);
    }

    /**
     * Sends a request.
     *
     * Nothing is logged: request addresses and headers carry keys and tokens.
     *
     * @param string $method GET, POST or PUT.
     * @param string $url The address.
     * @param string|null $body The body.
     * @param string[] $headers The headers.
     * @param int $timeout Seconds the request may take.
     * @return response
     */
    private function request(string $method, string $url, ?string $body, array $headers, int $timeout): response {
        $curl = $this->curl($headers);
        $options = [
            'CURLOPT_TIMEOUT' => $timeout,
            'CURLOPT_CONNECTTIMEOUT' => self::CONNECT_TIMEOUT,
            'CURLOPT_FOLLOWLOCATION' => false,
        ];
        if ($method === 'GET') {
            $raw = $curl->get($url, [], $options);
        } else if ($method === 'PUT') {
            $raw = $curl->put($url, (string) $body, $options);
        } else {
            $raw = $curl->post($url, (string) $body, $options);
        }
        return $this->outcome($curl, (int) ($curl->get_info()['http_code'] ?? 0), is_string($raw) ? $raw : '');
    }

    /**
     * What a finished request amounts to.
     *
     * @param \curl $curl The client that sent it.
     * @param int $status The HTTP status (0 without an answer).
     * @param string $raw The answer's body.
     * @return response
     */
    private function outcome(\curl $curl, int $status, string $raw): response {
        if ($curl->get_errno()) {
            return response::network((string) $curl->error);
        }
        if ($status === 0) {
            // Moodle refused to send it: its HTTP security settings block the address or its port.
            return response::failure('blocked', get_string('errorblocked', 'fileconverter_converterstudio'));
        }
        return response::from_http($status, $raw);
    }

    /**
     * A new HTTP client with the headers of every request.
     *
     * @param string[] $headers More headers.
     * @return \curl
     */
    private function curl(array $headers): \curl {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = self::$curlfactory ? (self::$curlfactory)() : new \curl();
        $curl->setHeader(array_merge([
            'Accept: application/json',
            // Names this converter to converter.studio's statistics of its connectors.
            'X-Converter-Studio-Client: ' . self::CLIENT . '/' . self::release(),
        ], $headers));
        return $curl;
    }

    /**
     * This plugin's release, such as 1.0.0.
     *
     * @return string
     */
    public static function release(): string {
        if (self::$release === null) {
            $info = \core_plugin_manager::instance()->get_plugin_info('fileconverter_converterstudio');
            self::$release = $info && $info->release ? (string) $info->release : '';
        }
        return self::$release;
    }

    /**
     * Reads exactly so many bytes from a stream.
     *
     * @param resource $handle The stream.
     * @param int $length How many bytes.
     * @return string|null The bytes; null when the stream ended or failed first.
     */
    private static function read($handle, int $length): ?string {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($handle, $length - strlen($data));
            if ($chunk === false || $chunk === '') {
                return null;
            }
            $data .= $chunk;
        }
        return $data;
    }
}
