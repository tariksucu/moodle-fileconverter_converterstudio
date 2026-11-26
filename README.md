# Converter Studio document converter for Moodle

A document converter (`fileconverter_converterstudio`) that converts files to PDF through
[Converter Studio](https://converter.studio), a file conversion service. Moodle uses document converters to show
students' submissions in **Annotate PDF**, the assignment feedback where teachers comment on the work itself; with
this converter, Moodle needs no LibreOffice, unoconv or Google account on the server.

What it converts to PDF:

- **Documents:** Word (DOCX, DOC), OpenDocument text (ODT), RTF, plain text, Markdown and HTML, which includes
  **online text submissions**.
- **Spreadsheets and presentations:** Excel (XLSX, XLS), ODS, CSV, PowerPoint (PPTX, PPT) and ODP.
- **E-books:** EPUB, MOBI, AZW3 and FB2.
- **Photos and scans:** **iPhone photos (HEIC, HEIF)**, PNG, WebP, AVIF, GIF, BMP, TIFF, camera RAW (CR2, NEF,
  ARW, DNG) and drawings (SVG, EPS, AI).

It also converts between document formats (DOCX to ODT, PDF to DOCX, XLSX to CSV…) for plugins that ask Moodle for
them; **Site administration > Plugins > Document converters > Manage document converters** lists every conversion.
JPEG photos are left to Annotate PDF, which turns them into PDF pages by itself at no cost.

## Requirements

- Moodle 4.5 LTS, 5.0, 5.1, 5.2 or 5.3, with PHP's curl extension (Moodle requires it anyway).
- A Converter Studio account and API key. Free accounts get credits every day; most documents and images cost 1
  credit each.
- For Annotate PDF: Ghostscript, as with any document converter (its path is set in **Site administration >
  Server > System paths**; the Annotate PDF settings page can test it).

## Installation

1. Download the ZIP from [Moodle Marketplace](https://marketplace.moodle.com) and install it in **Site
   administration > Plugins > Install plugins**, or
   copy this folder to `files/converter/converterstudio` in your Moodle code (`public/files/converter/converterstudio`
   from Moodle 5.1) and visit **Site administration > Notifications**.
2. Create an API key on your [Converter Studio account page](https://converter.studio/account#api-keys).
3. In **Site administration > Plugins > Document converters > Converter Studio**, paste the key and save.
4. In **Manage document converters**, enable **Converter Studio** and move it to the place you want: Moodle tries
   the enabled converters in that order and falls back to the next one when a conversion fails.
5. Follow **Check the API key and convert a test document** on the settings page: it shows your plan and credits,
   converts a short test document (1 credit) and lists recent conversions with the reason of any failure.

The key can also be kept out of the database, in `config.php`:

```php
$CFG->forced_plugin_settings['fileconverter_converterstudio'] = ['apikey' => 'cvs_live_…'];
```

## Settings

| Setting               | Default                        | What it does                                                          |
| --------------------- | ------------------------------ | --------------------------------------------------------------------- |
| API key               | none                           | The key of the Converter Studio account whose credits are used.       |
| Credit limit per file | 20                             | A file that would cost more is not converted, and nothing is charged. |
| API address           | `https://converter.studio/api` | Leave it as it is (see below).                                        |

The API key is sent with every request to the API address, so the setting accepts only Converter Studio's own
address or a test server on the same computer (`http://localhost` or `http://127.0.0.1`, any port), for
development. Any other value, even one forced in `config.php`, is ignored and the official address is used.

## How it works

1. When Moodle needs a PDF (usually in the background, in the ad hoc task that prepares a submission for Annotate
   PDF), the converter uploads the file to Converter Studio and starts the conversion.
2. Moodle checks back on the conversion; once it is done, the PDF is downloaded and stored by Moodle. Most
   documents are converted within seconds, during the same task.
3. If converting fails (a damaged file, not enough credits, a price above the limit, a key that does not work),
   the conversion is marked as failed with Converter Studio's explanation, and Moodle tries the next enabled
   converter. A key that Converter Studio refuses takes this converter out of use until the key is changed.
4. Passing problems (no connection, a busy server) are tried again at the next few checks before the conversion
   fails. A conversion already under way is waited for while Converter Studio cannot be reached, for up to 15
   minutes; then it fails too. Either way the submission is not left waiting: Moodle moves on to the next
   converter, or Annotate PDF shows the files that could be converted, and the submission can be graded.
5. The test page lists recent conversions with the reason of each failure, and shows the latest failure even when
   the next converter has since converted that file. Each failure and retry is also written to the log of the
   background task that met it (**Site administration > Server > Tasks > Task logs**).

## Limits

- Files are limited in size by your Converter Studio plan.
- Results are kept by Converter Studio for six hours; Moodle downloads them as soon as they are ready.
- Converting needs the site to reach `converter.studio` over HTTPS. If **Site administration > General > Security >
  HTTP security** blocks it, conversions fail and say so.

## Privacy

To convert a file, this plugin sends it to Converter Studio, a third-party service: **its content, its type
(extension) and its size**. It is sent under a neutral name ("document" with the file's extension), so the
original file name, which often contains a student's name, stays in Moodle, as does everything else about the site,
the course and the person who uploaded the file. Converter Studio deletes the uploaded file once converted and the
result after six hours. The plugin stores no personal data of its own; it declares this data flow through Moodle's
Privacy API. See the [Converter Studio privacy policy](https://converter.studio/privacy) and
[terms](https://converter.studio/terms). Tell your users, for example in your site policy, that submissions may be
converted by Converter Studio.

Nothing is sent until an API key is set and the converter is enabled.

## Support

- Documentation and API: [converter.studio/developers](https://converter.studio/developers)
- Issues: [github.com/tariksucu/moodle-fileconverter_converterstudio/issues](https://github.com/tariksucu/moodle-fileconverter_converterstudio/issues)

## Development

The tests use Moodle's PHPUnit with the network replaced; `tests/live_test.php` converts real files when
`CONVERTERSTUDIO_TEST_API_URL`, `CONVERTERSTUDIO_TEST_API_KEY_FILE` and `CONVERTERSTUDIO_TEST_FIXTURES` point at a
test server (it uses a few credits).

```sh
php admin/tool/phpunit/cli/util.php --buildcomponentconfigs
vendor/bin/phpunit --testsuite fileconverter_converterstudio_testsuite
```

## License

Copyright 2026 Converter Studio. Licensed under the GNU General Public License, version 3 or later (see
[LICENSE](LICENSE)).
