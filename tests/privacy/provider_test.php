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

namespace fileconverter_converterstudio\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\types\external_location;
use core_privacy\local\request\userlist;
use core_privacy\tests\provider_testcase;

/**
 * Tests of the privacy provider.
 *
 * @package    fileconverter_converterstudio
 * @copyright  2026 Converter Studio {@link https://converter.studio}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \fileconverter_converterstudio\privacy\provider
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /**
     * The file sent to converter.studio is declared as an external location, with what is sent.
     */
    public function test_get_metadata(): void {
        $collection = provider::get_metadata(new collection('fileconverter_converterstudio'));
        $items = $collection->get_collection();
        $this->assertCount(1, $items);
        $item = reset($items);
        $this->assertInstanceOf(external_location::class, $item);
        $this->assertSame('converterstudio', $item->get_name());
        $this->assertSame('privacy:metadata:converterstudio', $item->get_summary());
        $this->assertSame(['filecontent', 'fileextension', 'filesize'], array_keys($item->get_privacy_fields()));
        foreach ($item->get_privacy_fields() as $identifier) {
            $this->assertTrue(get_string_manager()->string_exists($identifier, 'fileconverter_converterstudio'));
        }
        $this->assertTrue(get_string_manager()->string_exists($item->get_summary(), 'fileconverter_converterstudio'));
    }

    /**
     * Nothing is stored about anyone, so there is nothing to find, export or delete.
     */
    public function test_no_user_data(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->assertEmpty(provider::get_contexts_for_userid($user->id)->get_contextids());

        $userlist = new userlist(\context_system::instance(), 'fileconverter_converterstudio');
        provider::get_users_in_context($userlist);
        $this->assertEmpty($userlist->get_userids());
    }
}
