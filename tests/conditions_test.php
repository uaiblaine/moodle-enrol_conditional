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

namespace enrol_conditional;

use enrol_conditional_plugin;
use local_enrolconditions\condition\manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');
require_once($CFG->dirroot . '/enrol/conditional/lib.php');
require_once($CFG->dirroot . '/local/enrolconditions/tests/fixtures/fake_condition.php');

/**
 * Tests of how the instance stores and validates its condition tree.
 *
 * @package    enrol_conditional
 * @copyright  2026 Kelson Medeiros <kelsoncm@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(enrol_conditional_plugin::class)]
final class conditions_test extends \advanced_testcase {
    /** @var enrol_conditional_plugin */
    protected enrol_conditional_plugin $plugin;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        \core\plugininfo\enrol::enable_plugin('conditional', true);
        manager::reset_caches();
        manager::register_for_testing('fake', new \enrolcond_fake\condition());
        $this->plugin = enrol_get_plugin('conditional');
    }

    #[\Override]
    protected function tearDown(): void {
        manager::reset_caches();
        parent::tearDown();
    }

    /**
     * JSON of a tree with one fake condition.
     *
     * @param int[] $userids
     * @return string
     */
    protected static function tree(array $userids): string {
        return json_encode(['op' => 'and', 'children' => [['type' => 'fake', 'config' => ['userids' => $userids]]]]);
    }

    public function test_add_instance_normalises_tree(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $id = $this->plugin->add_instance($course, ['customtext2' => self::tree([3])]);

        $stored = $DB->get_field('enrol', 'customtext2', ['id' => $id]);
        $this->assertSame(
            [
                'op' => 'and',
                'negate' => false,
                'children' => [['type' => 'fake', 'negate' => false, 'config' => ['userids' => [3]]]],
            ],
            json_decode($stored, true)
        );

        // An empty tree is stored as null.
        $id = $this->plugin->add_instance($course, ['customtext2' => '{"op":"and","children":[]}']);
        $this->assertNull($DB->get_field('enrol', 'customtext2', ['id' => $id]));
    }

    public function test_add_instance_rejects_invalid_structure(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->expectException(\local_enrolconditions\invalid_tree_exception::class);
        $this->plugin->add_instance($course, ['customtext2' => '{"op":"xor"}']);
    }

    public function test_add_instance_rejects_invalid_configuration(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        try {
            $this->plugin->add_instance($course, ['customtext2' => self::tree([])]);
            $this->fail('An invalid configuration must be refused.');
        } catch (\local_enrolconditions\invalid_tree_exception $e) {
            $this->assertSame('treeinvalid', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('enrol', ['courseid' => $course->id, 'enrol' => 'conditional']));

        // Control: a valid configuration is stored.
        $this->plugin->add_instance($course, ['customtext2' => self::tree([3])]);
        $this->assertSame(1, $DB->count_records('enrol', ['courseid' => $course->id, 'enrol' => 'conditional']));
    }

    public function test_update_instance_validates_a_changed_tree(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $id = $this->plugin->add_instance($course, ['customtext2' => self::tree([3])]);
        $instance = $DB->get_record('enrol', ['id' => $id]);
        $stored = $instance->customtext2;

        $data = (object) ['expirynotify' => 0, 'customtext2' => self::tree([])];
        try {
            $this->plugin->update_instance($instance, $data);
            $this->fail('An invalid configuration must be refused.');
        } catch (\local_enrolconditions\invalid_tree_exception $e) {
            $this->assertSame('treeinvalid', $e->errorcode);
        }
        $this->assertSame($stored, $DB->get_field('enrol', 'customtext2', ['id' => $id]));

        // Control: a valid change is stored.
        $data = (object) ['expirynotify' => 0, 'customtext2' => self::tree([4])];
        $this->plugin->update_instance($instance, $data);
        $this->assertNotSame($stored, $DB->get_field('enrol', 'customtext2', ['id' => $id]));
    }

    public function test_update_instance_keeps_a_stored_invalid_tree(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $id = $this->plugin->add_instance($course, ['customtext2' => self::tree([3])]);
        // A tree that no longer validates, for example after its condition type was disabled.
        $DB->set_field('enrol', 'customtext2', self::tree([]), ['id' => $id]);
        $instance = $DB->get_record('enrol', ['id' => $id]);

        // The course upload sends every stored field back; the other fields still save.
        $data = clone $instance;
        $data->name = 'Renamed';
        $this->plugin->update_instance($instance, $data);
        $this->assertSame('Renamed', $DB->get_field('enrol', 'name', ['id' => $id]));
        $tree = json_decode($DB->get_field('enrol', 'customtext2', ['id' => $id]), true);
        $this->assertSame(['userids' => []], $tree['children'][0]['config']);
    }

    /**
     * Stored values that cannot be read as a tree, as a restore keeps them, and what the form posts back.
     *
     * @return array
     */
    public static function unreadable_provider(): array {
        return [
            'unknown operator' => ['{"op":"xor","children":[]}', '{"op":"xor","children":[]}'],
            'markup and line ends' => ["{\"op\":\"<b>\",\n\"children\":[]}", "{\"op\":\"\",\r\n\"children\":[]}"],
        ];
    }

    /**
     * An instance whose tree cannot be read is renamed without touching the tree.
     *
     * @param string $stored
     * @param string $posted
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unreadable_provider')]
    public function test_an_unreadable_tree_survives_a_change_of_another_field(string $stored, string $posted): void {
        global $DB;
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $id = $this->plugin->add_instance($course, []);
        $DB->set_field('enrol', 'customtext2', $stored, ['id' => $id]);
        $instance = $DB->get_record('enrol', ['id' => $id], '*', MUST_EXIST);
        $context = \context_course::instance($course->id);
        $errors = function (string $json) use ($instance, $context): array {
            $data = ['customtext2' => $json, 'expirynotify' => 0, 'password' => ''] + (array) $instance;
            return $this->plugin->edit_instance_validation($data, [], $instance, $context);
        };

        // The tree as it came back is no reason to refuse the form.
        $this->assertArrayNotHasKey('customtext2_editor', $errors($posted));
        $data = clone $instance;
        $data->customtext2 = $posted;
        $data->name = 'Renamed';
        $this->plugin->update_instance($instance, $data);
        $this->assertSame('Renamed', $DB->get_field('enrol', 'name', ['id' => $id]));
        $this->assertSame($stored, $DB->get_field('enrol', 'customtext2', ['id' => $id]));

        // Controls: another tree that cannot be read is refused, and one that replaces it on purpose is stored.
        $this->assertArrayHasKey('customtext2_editor', $errors('{"op":"nor","children":[]}'));
        $this->assertArrayNotHasKey('customtext2_editor', $errors(self::tree([4])));
        $data->customtext2 = self::tree([4]);
        $this->plugin->update_instance($instance, $data);
        $this->assertStringContainsString('fake', $DB->get_field('enrol', 'customtext2', ['id' => $id]));
    }

    public function test_an_empty_group_is_refused_unless_it_is_stored(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $fake = '{"type":"fake","negate":false,"config":{"userids":[%d]}}';
        $tree = fn(int $userid): string => '{"op":"or","negate":false,"children":[' . sprintf($fake, $userid)
            . ',{"op":"and","negate":false,"children":[]}]}';
        try {
            $this->plugin->add_instance($course, ['customtext2' => $tree(3)]);
            $this->fail('An empty group must be refused.');
        } catch (\local_enrolconditions\invalid_tree_exception $e) {
            $this->assertStringContainsString(get_string('treeemptygroup', 'local_enrolconditions'), $e->getMessage());
        }

        // One stored before the rule admits only who meets the condition beside it, and does not block the form.
        $id = $this->plugin->add_instance($course, ['customtext2' => self::tree([3])]);
        $DB->set_field('enrol', 'customtext2', $tree(3), ['id' => $id]);
        $instance = $DB->get_record('enrol', ['id' => $id], '*', MUST_EXIST);
        $this->assertFalse($this->plugin->evaluate_conditions($instance, 4)->is_met());
        $this->assertTrue($this->plugin->evaluate_conditions($instance, 3)->is_met());
        $this->assertNull($this->plugin->validate_conditions($tree(3), $instance));
        // Control: once the tree changes, the group has to go.
        $this->assertNotNull($this->plugin->validate_conditions($tree(5), $instance));
    }

    public function test_update_instance_keeps_tree_when_not_sent(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $id = $this->plugin->add_instance($course, ['customtext2' => self::tree([3])]);
        $instance = $DB->get_record('enrol', ['id' => $id]);

        $data = (object) ['expirynotify' => 0, 'customint6' => 1, 'status' => ENROL_INSTANCE_ENABLED];
        $this->plugin->update_instance($instance, $data);
        $this->assertSame($instance->customtext2, $DB->get_field('enrol', 'customtext2', ['id' => $id]));

        $instance = $DB->get_record('enrol', ['id' => $id]);
        $data->customtext2 = '';
        $this->plugin->update_instance($instance, $data);
        $this->assertEmpty($DB->get_field('enrol', 'customtext2', ['id' => $id]));
    }

    public function test_validate_conditions(): void {
        global $DB;
        $this->assertNull($this->plugin->validate_conditions(''));
        $this->assertNull($this->plugin->validate_conditions(self::tree([1])));
        $this->assertNotNull($this->plugin->validate_conditions('{'));
        $this->assertNotNull($this->plugin->validate_conditions(self::tree([])));

        // A type that is not available is refused, unless the saved tree already uses it.
        $missing = '{"op":"and","children":[{"type":"missing","config":{}}]}';
        $this->assertNotNull($this->plugin->validate_conditions($missing));
        $course = $this->getDataGenerator()->create_course();
        $id = $this->plugin->add_instance($course, []);
        $DB->set_field('enrol', 'customtext2', $missing, ['id' => $id]);
        $instance = $DB->get_record('enrol', ['id' => $id]);
        $this->assertNull($this->plugin->validate_conditions($missing, $instance));
    }

    public function test_edit_form_has_editor(): void {
        global $DB, $PAGE;
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $id = $this->plugin->add_instance($course, ['customtext2' => self::tree([3])]);
        $instance = $DB->get_record('enrol', ['id' => $id]);
        $context = \context_course::instance($course->id);
        $PAGE->set_url('/enrol/editinstance.php', ['courseid' => $course->id, 'id' => $id, 'type' => 'conditional']);
        $PAGE->set_context($context);

        $mform = new \MoodleQuickForm('test', 'post', '');
        $this->plugin->edit_instance_form($instance, $mform, $context);

        $this->assertTrue($mform->elementExists('customtext2'));
        $this->assertTrue($mform->elementExists('customtext2_editor'));
    }
}
