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

/**
 * English strings for the Converter Studio document converter.
 *
 * @package    fileconverter_converterstudio
 * @copyright  2026 Converter Studio {@link https://converter.studio}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['apikey'] = 'API key';
$string['apikey_desc'] = 'The API key of your converter.studio account. Create one on your <a href="https://converter.studio/account#api-keys" target="_blank">converter.studio account page</a>; free accounts get credits every day. Conversions use the credits of this account.';
$string['apiurl'] = 'API address';
$string['apiurl_desc'] = 'Leave this as it is. The API key is sent with every request to this address, so only Converter Studio\'s own address (https://converter.studio/api) is accepted, or a test server on this computer (http://localhost or http://127.0.0.1, with any port) for development.';
$string['conversionsto'] = '{$a->to} from {$a->from}';
$string['errorbadanswer'] = 'converter.studio sent an answer that could not be used.';
$string['errorblocked'] = 'Moodle\'s HTTP security settings (Site administration > General > Security > HTTP security) block the converter.studio address.';
$string['errorcredits'] = 'The Converter Studio account does not have enough credits for this file: it needs {$a->needed} and the account has {$a->balance}. Nothing was charged.';
$string['errorempty'] = 'The file is empty.';
$string['errorhttp'] = 'converter.studio answered with HTTP status {$a}.';
$string['errorlost'] = 'The conversion\'s progress was not recorded; it has to start again.';
$string['errornetwork'] = 'converter.studio could not be reached: {$a}';
$string['errornokey'] = 'No API key is set in the Converter Studio settings.';
$string['errornoresult'] = 'converter.studio did not return a converted file.';
$string['errornosource'] = 'The file to convert no longer exists.';
$string['errorquoted'] = 'This conversion would cost {$a->credits} credits, more than the limit of {$a->max} credits per file in the Converter Studio settings. Nothing was charged.';
$string['errorstatuscanceled'] = 'The conversion was canceled; nothing was charged.';
$string['errorstatusexpired'] = 'The converted file was deleted by converter.studio before it could be downloaded.';
$string['errorstatusfailed'] = 'The conversion failed; nothing was charged.';
$string['errortimeout'] = 'The conversion took too long and was given up.';
$string['errorunexpectedurl'] = 'converter.studio named an address on another server; nothing was sent there.';
$string['errorunreadable'] = 'The file could not be read from Moodle\'s file storage.';
$string['errorunsupported'] = 'Converter Studio does not convert this type of file to this format.';
$string['keyrefused'] = 'converter.studio refused the API key, so this converter is not used. Check the key, or create a new one, and save the settings.';
$string['lastfailure'] = 'Last failure ({$a->time}, {$a->from} to {$a->to}): {$a->message}';
$string['maxcredits'] = 'Credit limit per file';
$string['maxcredits_desc'] = 'A file that would cost more credits than this is not converted (nothing is charged). Most documents and images cost 1 credit.';
$string['pluginname'] = 'Converter Studio';
$string['privacy:metadata:converterstudio'] = 'To convert a file, its content is sent to converter.studio, a file conversion service, with a neutral name that keeps only its extension, and the converted file is downloaded back. converter.studio deletes the uploaded file once it is converted and the result after six hours. No information about the person who uploaded the file is sent.';
$string['privacy:metadata:converterstudio:filecontent'] = 'The content of the file to convert.';
$string['privacy:metadata:converterstudio:fileextension'] = 'The file\'s extension, which tells its type.';
$string['privacy:metadata:converterstudio:filesize'] = 'The file\'s size.';
$string['recent'] = 'Recent conversions';
$string['recentfrom'] = 'From';
$string['recentmessage'] = 'Message';
$string['recentnone'] = 'This converter has not converted any file yet.';
$string['recentstatus'] = 'Status';
$string['recenttime'] = 'Last change';
$string['recentto'] = 'To';
$string['retrying'] = 'Trying again later: {$a}';
$string['settingsintro'] = 'Converts documents, spreadsheets, presentations, e-books and images to PDF through <a href="https://converter.studio/developers" target="_blank">Converter Studio</a>, for example for "Annotate PDF" in assignments: nothing has to be installed on the server. The files are sent to converter.studio, which deletes them after converting them; see its <a href="https://converter.studio/privacy" target="_blank">privacy policy</a>. Enable this converter under Manage document converters once the API key is set.';
$string['statuscomplete'] = 'Converted';
$string['statusfailed'] = 'Failed';
$string['statusinprogress'] = 'In progress';
$string['statuspending'] = 'Waiting';
$string['testaccount'] = 'The API key works: plan {$a->plan}, {$a->credits} credits left.';
$string['testaccountfailed'] = 'The API key could not be checked: {$a}';
$string['testconvert'] = 'Convert a test document';
$string['testconverted'] = 'The test document was converted to PDF.';
$string['testconvertinfo'] = 'Converting the test document (a short HTML page) to PDF uses 1 credit.';
$string['testdisabled'] = 'This converter is not enabled yet: enable it on the <a href="{$a}">Manage document converters</a> page.';
$string['testdocumenttext'] = 'If you can read this in a PDF, Moodle converts documents through converter.studio.';
$string['testdocumenttitle'] = 'Converter Studio test document';
$string['testdownload'] = 'Download the PDF';
$string['testfailed'] = 'The test document could not be converted: {$a}';
$string['testlink'] = 'Check the API key and convert a test document';
$string['testnocurl'] = 'PHP\'s curl extension is missing; Moodle needs it to reach converter.studio.';
$string['testnokey'] = 'Enter an API key in the settings first.';
$string['testslow'] = 'The test document is still being converted; reload this page in a minute to see the result under Recent conversions.';
$string['testtitle'] = 'Test the Converter Studio document converter';
$string['tracefailed'] = 'could not convert {$a->from} to {$a->to}: {$a->message}';
