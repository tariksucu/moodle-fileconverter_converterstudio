# Changes

## 1.1.0 (2026-11-26)

- Supports Moodle 4.5 LTS, 5.0 and 5.1 as well as 5.2 and 5.3 (`requires` 4.5.0, `supported` 4.5 to 5.3). The
  plugin's code needed no change for them; the tests now carry PHPUnit 9 annotations for Moodle 4.5 next to the
  PHPUnit 11 attributes.
- The API address setting accepts only Converter Studio's own address (`https://converter.studio/api`) or a test
  server on the same computer (`localhost` or `127.0.0.1`, any port), because the API key is sent there with every
  request. Any other address, set before or in `config.php`, is no longer used: the official one is.
- Failure reasons stay visible: the test page shows the latest failure (out of credits, a refused key, the service
  unreachable…) even after Moodle handed that file to the next document converter, and the background task's log
  (Site administration > Server > Tasks > Task logs) has a line for each failure and retry. While a file is being
  tried again, its status message on the test page says why.
- A conversion already started no longer waits up to six hours when Converter Studio cannot be reached: after 15
  minutes without an answer it fails, so Moodle tries the next converter and the submission is not left waiting.

## 1.0.0 (2026-11-23)

- First release: converts documents, spreadsheets, presentations, e-books, online text and images (including
  iPhone HEIC photos) to PDF through Converter Studio, for Annotate PDF and any other use of Moodle's document
  conversion API; conversions between document formats.
- Settings for the API key, a credit limit per file and the API address; a test page that checks the key,
  converts a test document and lists recent conversions with their failure reasons.
- Background conversions, retries after passing errors, and fallback to the next converter on failure.
- Privacy API: declares the files sent to Converter Studio.
- Supports Moodle 5.2 and 5.3.
