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
require_once($CFG->dirroot . '/enrol/conditional/lib.php');
require_once($CFG->dirroot . '/local/enrolconditions/tests/fixtures/fake_condition.php');

/**
 * Tests of the condition check when users enrol themselves.
 *
 * The fake condition is met when the user id is in config['userids'].
 *
 * @package    enrol_conditional
 * @copyright  2026 Kelson Medeiros <kelsoncm@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(enrol_conditional_plugin::class)]
final class enrol_check_test extends \advanced_testcase {
    /** @var enrol_conditional_plugin */
    protected enrol_conditional_plugin $plugin;

    /** @var \stdClass Course. */
    protected \stdClass $course;

    /** @var \stdClass User that meets the conditions. */
    protected \stdClass $allowed;

    /** @var \stdClass User that does not meet the conditions. */
    protected \stdClass $refused;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        \core\plugininfo\enrol::enable_plugin('conditional', true);
        manager::reset_caches();
        manager::register_for_testing('fake', new \enrolcond_fake\condition());
        $this->plugin = enrol_get_plugin('conditional');
        $this->course = $this->getDataGenerator()->create_course();
        $this->allowed = $this->getDataGenerator()->create_user();
        $this->refused = $this->getDataGenerator()->create_user();
    }

    #[\Override]
    protected function tearDown(): void {
        manager::reset_caches();
        parent::tearDown();
    }

    /**
     * Creates an enabled instance with the given tree.
     *
     * @param string|null $tree JSON of the tree.
     * @return \stdClass
     */
    protected function create_instance(?string $tree): \stdClass {
        global $DB;
        $id = $this->plugin->add_instance($this->course, [
            'status' => ENROL_INSTANCE_ENABLED,
            'customint6' => 1,
        ]);
        // Stored as given, as a tree saved while its condition types existed: add_instance() would refuse
        // the unknown types some tests need.
        $DB->set_field('enrol', 'customtext2', $tree, ['id' => $id]);
        return $DB->get_record('enrol', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Tree that only the allowed user meets.
     *
     * @return string
     */
    protected function allowed_tree(): string {
        return json_encode(['op' => 'and', 'children' => [
            ['type' => 'fake', 'config' => ['userids' => [(int) $this->allowed->id]]],
        ]]);
    }

    public function test_without_conditions(): void {
        $instance = $this->create_instance(null);
        $this->setUser($this->refused);
        $this->assertTrue($this->plugin->can_self_enrol($instance));
    }

    public function test_conditions_met(): void {
        $instance = $this->create_instance($this->allowed_tree());
        $this->setUser($this->allowed);
        $this->assertTrue($this->plugin->can_self_enrol($instance));
        $this->assertTrue($this->plugin->evaluate_conditions($instance, (int) $this->allowed->id)->is_met());

        $this->plugin->enrol_conditional($instance, (object) []);
        $this->assertTrue(is_enrolled(\context_course::instance($this->course->id), $this->allowed));
    }

    public function test_conditions_not_met(): void {
        $instance = $this->create_instance($this->allowed_tree());
        $this->setUser($this->refused);

        $status = $this->plugin->can_self_enrol($instance);
        $this->assertIsString($status);
        $this->assertStringContainsString(get_string('conditionsnotmet', 'enrol_conditional'), $status);
        $this->assertStringContainsString('Not a listed user', $status);
        // The navigation link is decided without the conditions; the page it leads to explains them.
        $this->assertTrue($this->plugin->show_enrolme_link($instance));

        // The page shows the reason instead of the enrol button.
        $html = $this->plugin->enrol_page_hook($instance);
        $this->assertStringContainsString('Not a listed user', $html);
        $this->assertStringNotContainsString(get_string('enrolme', 'enrol_conditional'), $html);
    }

    /**
     * What the enrol page tells the current user about the conditions: the sentence, then each item of the list.
     *
     * @param \stdClass $instance
     * @return string[]
     */
    protected function explanation(\stdClass $instance): array {
        global $PAGE;
        $PAGE->set_url(new \moodle_url('/enrol/index.php', ['id' => $this->course->id]));
        $dom = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8"?><body>' . $this->plugin->enrol_page_hook($instance) . '</body>', LIBXML_NOERROR);
        $xpath = new \DOMXPath($dom);
        $texts = [];
        // The class, since the notification that prints the text cleans data attributes away.
        $region = '//div[@class="local_enrolconditions-failures"]';
        foreach ($xpath->query("$region/p | $region//li") as $node) {
            // An item with a list of its own: only its own words.
            $texts[] = trim($node->firstChild->textContent);
        }
        return $texts;
    }

    /**
     * A condition describes what it asks for ("You have completed the course X"), so the sentence above the list
     * must say that it is not met. Presented as a reason it told the learner the opposite of the truth.
     */
    public function test_the_explanation_says_the_conditions_are_not_met(): void {
        global $DB;
        $intro = 'You cannot enrol yourself in this course because these conditions are not met or cannot be checked:';
        $first = $this->getDataGenerator()->create_course(['fullname' => 'First steps']);
        $completed = ['type' => 'coursecompleted', 'config' => ['courseid' => (int) $first->id]];
        $city = ['type' => 'profile', 'config' => ['field' => 'city', 'operator' => 'isequalto', 'value' => 'Natal']];
        $DB->set_field('user', 'city', 'Recife', ['id' => $this->refused->id]);
        $this->setUser($DB->get_record('user', ['id' => $this->refused->id]));
        $cityname = get_string('city');

        // One condition, and all of several.
        $one = $this->create_instance(json_encode(['op' => 'and', 'children' => [$completed]]));
        $this->assertSame([$intro, 'You have completed the course First steps'], $this->explanation($one));
        $all = $this->create_instance(json_encode(['op' => 'and', 'children' => [$completed, $city]]));
        $this->assertSame(
            [$intro, 'You have completed the course First steps', "Your $cityname is \"Natal\""],
            $this->explanation($all)
        );

        // Any of several: the list below says that one is enough.
        $any = $this->create_instance(json_encode(['op' => 'or', 'children' => [$completed, $city]]));
        $this->assertSame([
            $intro,
            'You must meet at least one of the following:',
            'You have completed the course First steps',
            "Your $cityname is \"Natal\"",
        ], $this->explanation($any));

        // A condition that must not be met says so itself: nothing is explained until the user meets it.
        $not = $this->create_instance(json_encode(['op' => 'and', 'children' => [$completed + ['negate' => true]]]));
        $this->assertSame([], $this->explanation($not));
        $DB->insert_record('course_completions', (object) [
            'userid' => $this->refused->id,
            'course' => $first->id,
            'timecompleted' => time(),
        ]);
        $this->assertSame(
            [$intro, 'You must not meet this condition: You have completed the course First steps'],
            $this->explanation($not)
        );

        // Control: the course is completed now, so the first instance explains nothing.
        $this->assertSame([], $this->explanation($one));
    }

    /**
     * A group that must not be met is listed by what it asks for, like every other item, and a condition nobody can
     * check is not said to be unmet. The whole text is compared: the items were right alone and wrong under the sentence.
     */
    public function test_the_explanation_is_true_of_negated_groups_and_unknown_conditions(): void {
        $intro = 'You cannot enrol yourself in this course because these conditions are not met or cannot be checked:';
        $group = 'You must not meet a group of conditions that this course excludes.';
        $unknown = 'A condition can no longer be checked. Contact the course teacher.';
        $met = ['type' => 'fake', 'config' => ['userids' => [(int) $this->refused->id]]];
        $unmet = ['type' => 'fake', 'config' => ['userids' => []]];
        $missing = ['type' => 'missing', 'config' => []];
        $cases = [
            'negated group' => [
                ['op' => 'and', 'children' => [['op' => 'or', 'negate' => true, 'children' => [$met, $unmet]]]],
                [$intro, $group],
            ],
            'negated root' => [['op' => 'and', 'negate' => true, 'children' => [$met]], [$intro, $group]],
            'negated group nobody can check' => [
                ['op' => 'and', 'children' => [['op' => 'and', 'negate' => true, 'children' => [$met, $missing]]]],
                [$intro, $unknown],
            ],
            'unknown' => [['op' => 'and', 'children' => [$missing]], [$intro, $unknown]],
            'unmet and unknown' => [['op' => 'and', 'children' => [$unmet, $missing]], [$intro, 'Not a listed user', $unknown]],
            // Control: the user does not meet the negated group, so nothing is explained.
            'negated group not met' => [
                ['op' => 'and', 'children' => [['op' => 'and', 'negate' => true, 'children' => [$met, $unmet]]]],
                [],
            ],
        ];
        $this->setUser($this->refused);
        $expected = array_map(fn(array $case): array => $case[1], $cases);
        $actual = array_map(fn(array $case): array => $this->explanation($this->create_instance(json_encode($case[0]))), $cases);
        $this->assertSame($expected, $actual);
    }

    /**
     * A group whose conditions are all needed, as one alternative among others, is not explained as if one of its
     * conditions were enough. Read as the plain text of the web services, whose indentation shows the groups.
     */
    public function test_the_explanation_is_true_of_a_group_inside_a_group(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $intro = 'You cannot enrol yourself in this course because these conditions are not met or cannot be checked:';
        $any = 'You must meet at least one of the following:';
        $first = $this->getDataGenerator()->create_course(['fullname' => 'First steps']);
        $second = $this->getDataGenerator()->create_course(['fullname' => 'Second steps']);
        $cohort = $this->getDataGenerator()->create_cohort(['name' => 'Tutors']);
        $both = ['op' => 'and', 'children' => [
            ['type' => 'coursecompleted', 'config' => ['courseid' => (int) $first->id]],
            ['type' => 'coursecompleted', 'config' => ['courseid' => (int) $second->id]],
        ]];
        $member = ['type' => 'cohort', 'config' => ['cohortid' => (int) $cohort->id]];
        $firstdone = 'You have completed the course First steps';
        $seconddone = 'You have completed the course Second steps';
        $tutor = 'You are a member of the cohort Tutors';
        $this->setUser($this->refused);

        $instance = $this->create_instance(json_encode(['op' => 'or', 'children' => [$both, $member]]));
        $this->assertSame(
            [$intro, $any, 'All of the following:', $firstdone, $seconddone, $tutor],
            $this->explanation($instance)
        );
        $result = $this->plugin->evaluate_conditions($instance, (int) $this->refused->id);
        $this->assertSame(
            "$intro\n- $any\n  - All of the following:\n    - $firstdone\n    - $seconddone\n  - $tutor",
            (new \local_enrolconditions\output\failures($result, $intro))->to_text()
        );

        // The group alone: both are needed, so no sentence says that one is enough.
        $only = $this->create_instance(json_encode(['op' => 'or', 'children' => [$both]]));
        $this->assertSame([$intro, $firstdone, $seconddone], $this->explanation($only));

        // Control: a member of the cohort meets the tree.
        cohort_add_member($cohort->id, $this->refused->id);
        $this->assertSame([], $this->explanation($instance));
    }

    public function test_the_explanation_says_not_met_in_portuguese_too(): void {
        $string = [];
        include(__DIR__ . '/../lang/pt_br/enrol_conditional.php');
        $this->assertSame(
            'Você não pode se inscrever neste curso porque estas condições não foram atendidas ou não podem ser verificadas:',
            $string['conditionsnotmet']
        );
    }

    public function test_enrol_method_checks_conditions_again(): void {
        $instance = $this->create_instance($this->allowed_tree());
        $this->setUser($this->refused);
        try {
            $this->plugin->enrol_conditional($instance, (object) []);
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertSame('conditionsnotmetshort', $e->errorcode);
        }
        $this->assertFalse(is_enrolled(\context_course::instance($this->course->id), $this->refused));
    }

    public function test_enrol_method_checks_the_key_itself(): void {
        global $DB;
        $instance = $this->create_instance(null);
        $DB->set_field('enrol', 'password', 'rightkey', ['id' => $instance->id]);
        $instance = $DB->get_record('enrol', ['id' => $instance->id], '*', MUST_EXIST);
        $this->setUser($this->allowed);

        foreach ([null, '', 'wrongkey'] as $key) {
            try {
                $this->plugin->enrol_conditional($instance, $key === null ? (object) [] : (object) ['enrolpassword' => $key]);
                $this->fail('A missing or wrong key must be refused.');
            } catch (\moodle_exception $e) {
                $this->assertSame('passwordinvalid', $e->errorcode);
            }
            $this->assertFalse(is_enrolled(\context_course::instance($this->course->id), $this->allowed));
        }

        $this->plugin->enrol_conditional($instance, (object) ['enrolpassword' => 'rightkey']);
        $this->assertTrue(is_enrolled(\context_course::instance($this->course->id), $this->allowed));
    }

    public function test_enrol_method_checks_the_instance_and_the_user(): void {
        global $DB;
        $instance = $this->create_instance(null);
        $context = \context_course::instance($this->course->id);

        $this->setGuestUser();
        try {
            $this->plugin->enrol_conditional($instance, (object) []);
            $this->fail('A guest must be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('noguestaccess', $e->errorcode);
        }

        $this->setUser($this->allowed);
        $DB->set_field('enrol', 'customint6', 0, ['id' => $instance->id]);
        $closed = $DB->get_record('enrol', ['id' => $instance->id], '*', MUST_EXIST);
        try {
            $this->plugin->enrol_conditional($closed, (object) []);
            $this->fail('An instance closed to new enrolments must refuse.');
        } catch (\moodle_exception $e) {
            $this->assertSame('cannotenrolreason', $e->errorcode);
        }
        $this->assertFalse(is_enrolled($context, $this->allowed));

        // Control: the same user on the open instance enrols.
        $this->plugin->enrol_conditional($instance, (object) []);
        $this->assertTrue(is_enrolled($context, $this->allowed));
    }

    public function test_unknown_type_refuses(): void {
        $instance = $this->create_instance('{"op":"and","children":[{"type":"missing","config":{}}]}');
        $this->setUser($this->allowed);
        $status = $this->plugin->can_self_enrol($instance);
        $this->assertIsString($status);
        $this->assertStringContainsString(get_string('failureunknown', 'local_enrolconditions'), $status);

        // The enrolment itself refuses with one sentence, which does not say that the user fails the condition.
        try {
            $this->plugin->enrol_conditional($instance, (object) []);
            $this->fail('A condition that cannot be checked must refuse.');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('its conditions are not met or cannot be checked.', $e->getMessage());
        }
    }

    public function test_unknown_type_or_met_branch_allows(): void {
        $tree = json_encode(['op' => 'or', 'children' => [
            ['type' => 'missing', 'config' => []],
            ['type' => 'fake', 'config' => ['userids' => [(int) $this->allowed->id]]],
        ]]);
        $instance = $this->create_instance($tree);
        $this->setUser($this->allowed);
        $this->assertTrue($this->plugin->can_self_enrol($instance));
    }

    public function test_invalid_stored_tree_refuses(): void {
        global $DB;
        $instance = $this->create_instance(null);
        $DB->set_field('enrol', 'customtext2', '{"op":"xor"}', ['id' => $instance->id]);
        $instance = $DB->get_record('enrol', ['id' => $instance->id]);
        $this->setUser($this->allowed);

        $status = $this->plugin->can_self_enrol($instance);
        $this->assertDebuggingCalled();
        $this->assertIsString($status);
        $this->assertStringContainsString(get_string('failureunknown', 'local_enrolconditions'), $status);
    }

    public function test_enrol_info_status(): void {
        $instance = $this->create_instance($this->allowed_tree());
        $this->setUser($this->refused);
        $this->assertIsString($this->plugin->get_enrol_info($instance)->status);
        $this->setUser($this->allowed);
        $this->assertTrue($this->plugin->get_enrol_info($instance)->status);
    }
}
