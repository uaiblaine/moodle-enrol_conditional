# Changelog

All notable changes to the Conditional self enrolment plugin will be documented in this file.

## Unreleased

### Security
- `enrol_conditional()` refuses a session logged in as somebody else from a course, as core's enrol page does. Inside that course the key form could enrol the borrowed account.
- A restored tree that holds a number JSON cannot write back is kept as invalid, so nobody enrols, instead of being stored as "no conditions" (needs the engine's 2026122400). The cohort restriction of an old backup throws rather than store an empty tree.

### Fixed
- The enrol page told a learner who had not completed a course "You cannot enrol yourself in this course because: You have completed the course X", the opposite of the truth. The text above the list now says that the conditions below are not met or cannot be checked, which is true of every item, a group that must not be met and a condition whose type was disabled included, in English and in Portuguese, on the enrol page, in the key form and in the web services.
- The welcome message is sent after the lock that counts the places is released. Everybody else who enrolled at that moment waited for the delivery, and a rush for limited places ended in "busy" refusals with places still free. A message that cannot be sent no longer turns a written enrolment into an error.
- An instance whose stored conditions cannot be read can be edited: the form accepts them unchanged and keeps them, and the editor no longer replaces them by an empty tree.
- On a site with database read replicas, the count of the places and the "already enrolled" check read the primary database.
- The documentation said that an enrolment a teacher reactivates is no longer touched; the next re-check suspends or removes it again.

### Changed
- Requires `local_enrolconditions` 2026122401, which lists a group that must not be met by what it asks for, and an *All of these* group inside an *Any of these* group as one alternative instead of as conditions of which one is enough.
- Version 2026122401.
- Release zips and GitHub downloads now carry `lang/pt_br`, with every other language in the
  repository: many sites install straight from GitHub. The package for the Moodle plugins
  directory stays English-only and is built apart.

## 1.1.2+uai.2 - 2026-12-01

### Fixed
- `$plugin->requires` is 2026100500, Moodle 5.3.0, instead of 2026100200, a 5.3 pre-release build: the plugin claims only 5.3 (`$plugin->supported = [503, 503]`), so it now refuses a pre-release site it never claimed. Version 2026120100.

### Changed
- `tests/marketplace_readiness_test.php` follows the fleet template again, which adds three checks: every string the plugin names exists in `lang/en`, `lang/pt_br` has the same keys and placeholders, and `$plugin->requires` falls in the lowest supported branch.

## 1.1.2+uai.1 - 2026-11-27

Synced with upstream `main` at ecefdfa (1.1.2, upstream pull request #20, issue #19). The only change in this fork is the version: 1.1.2 moves the web services into `classes/external`, and this fork had already done that in 1.1.1+uai.1, under the same class names and with checks upstream's move does not carry.

- `\enrol_conditional\external\get_instance_info` and `\enrol_conditional\external\enrol_user` stay as they are here. Upstream's classes are `externallib.php` moved unchanged: they validate the system context, `get_instance_info` accepts the id of another method's instance, and `enrol_user` compares the key with `!==` instead of `\enrol_conditional\local\enrolment_key`. The `requiredparam` fix in upstream's 1.1.2 is covered here by the allowlisted result.
- Upstream's `tests/external/*_test.php` are its old `externallib_test.php` scenarios, which this fork already runs through the web service layer in `tests/external/upstream_scenarios_test.php`. The last assertion of upstream's `test_enrol_user` checks `$user3`, who was enrolled earlier, instead of `$user4`; the copy here checks `$user4`.
- Version 2026112700, above upstream's 2026112500; still requires `local_enrolconditions` 2026112301 (the engine's upstream has not moved).

## 1.1.2 - 2026-11-25

### Changed
- The web service functions `enrol_conditional_get_instance_info` and `enrol_conditional_enrol_user` moved from the legacy `externallib.php` to the classes `\enrol_conditional\external\get_instance_info` and `\enrol_conditional\external\enrol_user` (finding of the Marketplace review, issue #19). The function names, parameters and results do not change, so the Moodle App and other clients keep working. Code that called the class `enrol_conditional_external` directly must use the new classes.

### Fixed
- `enrol_conditional_get_instance_info` no longer keeps the internal `requiredparam` entry in its result.

## 1.1.1+uai.2 - 2026-11-23

### Security
- The method implements `\local_enrolconditions\tree_writer`, so a privacy request erases a username from the lists of its instances. It is the one writer of the tree that does not validate, because the caller is the privacy system; it refuses a row that is not an instance of this method.
- The course upload refuses an enrolment key longer than 50 characters.

### Changed
- One definition of "needs a key" (`enrolment_key::is_required()`): an instance whose key is `0` now shows the key form, the key icon and the key field in the app information.
- Requires `local_enrolconditions` 1.2.0+uai.2 (2026112301).

### Fixed
- Restoring an old backup whose stored tree does not parse keeps the cohort restriction: the tree becomes the cohort condition alone, `customint5` is cleared only once the restriction is in the tree, and the upgrade step 2026110902 now applies the same rule (`cohort_restriction::add_to_tree()`).
- A key of `0` is a key in the password policy and group-key collision checks of the instance form, when enabling an instance, and in the course upload (`enrolment_key::is_key()`).
- Without a limit, the enrolment is decided under a core lock of the instance and the user (`capacitybusy` when it is refused), so two simultaneous requests of one user cannot restart the enrolment period.
- Restoring a backup taken before the cohort restriction became a condition keeps the restriction: `customint5` becomes a cohort condition in the restored tree; restored from another site, it matches nobody.
- A second request of an already enrolled user no longer restarts the enrolment period: the check is repeated right before the write, under the capacity lock when there is a limit.
- When the group of a group key is deleted during the enrolment, the user stays enrolled and is told they were not added to a group.

### Added
- Tests for thirty guards that no test held, a test of the tree writer through the privacy provider of the engine, and a mutation spec (`mutations/`).

## 1.1.1+uai.1 - 2026-11-23

### Changed
- Course listings and the course navigation decide whether to show the method from the instance alone (status, dates, new enrolments, limit, existing enrolment); the conditions are evaluated on the enrol page, in the key form, in `get_enrol_info()`, in the web services and at the enrolment. A listing with a condition tree costs the same queries as one without. The "Enrol me" link and the listing icon can therefore appear for a user who does not meet the conditions; the enrol page says which are not met.
- `add_instance()` refuses a condition tree that the edit form would refuse, and `update_instance()` does the same when the tree changes; an unchanged stored tree is not validated again, so the course upload can still update the other fields of an instance whose tree stopped validating. Restore keeps storing the tree after a structure check only: an invalid tree evaluates to unknown and nobody enrols until it is fixed.
- Restore recreates a suspension record only for an enrolment the restore itself created, and only when the backup comes from the same site, so a merge into an existing course never hands an enrolment a teacher suspended by hand to the engine.
- With "Max enrolled users" set, the enrolment re-counts the places under a lock per instance; two web nodes can no longer both fill the last place. A lock that is not granted refuses the enrolment (`capacitybusy`).
- The enrolment itself checks the enrolment key and any group key, with `hash_equals()`, through one helper (`\enrol_conditional\local\enrolment_key`) shared with the key form and the web service; an empty key never matches.
- The web services moved to `\enrol_conditional\external\get_instance_info` and `\enrol_conditional\external\enrol_user` (same function names, still in the mobile service, now also available to AJAX). `enrol_conditional_get_instance_info` refuses an instance of another method, validates the context of the instance's course category and returns only the declared fields. `externallib.php` and `locallib.php` are removed.
- The bulk operations *Edit selected user enrolments* and *Delete selected user enrolments* act only on the enrolments of this method, even when a selected user is also enrolled by another one.
- A stored NULL in the check modes (`customint7`) means "at enrolment only" both in PHP and in the SQL the engine uses; `has_check_mode()` is removed.
- The holder of the enrolment key is shown through the `enrol_conditional/keyholder` template, which escapes the name.
- The admin settings *Enrolment expiry action*, *Unenrol inactive after*, *Max enrolled users* and *Send course welcome message* have descriptions of their own instead of their help text.
- The privacy provider explains which core subsystem and which part of `local_enrolconditions` cover each write.

- The instance form passes the method name and the instance id to the condition editor, and the tree validation passes the course context and the tree stored before it, so on the form, in `add_instance()` and in `update_instance()` a condition that names something the saving user may not reference (a course they cannot see) is refused; a condition already stored unchanged is not asked again.
- Requires `local_enrolconditions` 1.2.0+uai.1 (2026112300): the events check mode now queues a re-check task per user instead of acting in the request that fired the event.

### Added
- PHPUnit tests of the reach check on the three save paths (`conditions_reach_test`) and of the queued events re-check; the periodic check tests use `check_periodic()`.
- PHPUnit tests of the listing cost, the limit under a lock, restore ownership, the validation on every save path (with a test that lists the writers of the condition tree from the source), the bulk operations with users enrolled by several methods, the web services through the web service layer and the privacy provider's compliance.

## 1.1.1 - 2026-11-19

### Changed
- The bulk operation *Edit selected user enrolments* updates each enrolment with the enrolment API (`update_user_enrol()`) instead of `$DB->execute()`. The event `user_enrolment_updated` is now triggered only for enrolments that actually change.

### Added
- PHPUnit tests for the bulk operation.

## 1.1.0 - 2026-11-18

### Changed
- The re-checks (login, scheduled task and events), the suspension, removal and reactivation of enrolments and their records moved to `local_enrolconditions` 1.1.0, which any enrolment method can now use. The plugin implements `\local_enrolconditions\enforceable`; its behaviour and settings are unchanged.
- Requires `local_enrolconditions` 1.1.0. The upgrade moves the records of `enrol_conditional_state` to `local_enrolconditions_state`, removes the old table and moves the settings *Enrolments per periodic check* and the position of the periodic check to `local_enrolconditions`.
- The scheduled task *Re-check the conditions of existing enrolments* now belongs to `local_enrolconditions`.
- The events `user_enrolment_suspended`, `user_enrolment_reactivated` and `conditions_not_met` are now triggered by `local_enrolconditions`; the classes of `enrol_conditional` stay only to display the existing logs.
- The privacy provider of `enrol_conditional` declares no personal data: `local_enrolconditions` covers the records.

## 1.0.1 - 2026-11-18

### Changed
- README and documentation point to the repository renamed to `moodle-by-kelsoncm/moodle-enrol_conditional`; the CI installs `moodle-by-kelsoncm/moodle-local_enrolconditions`.
- Documentation with screenshots, the plugin icon as logo and favicon, and links to the `local_enrolconditions` documentation site.
- Screenshots of the documentation (`docs/img/`) stay out of the plugin ZIP.

## 1.0.0 - 2026-11-09

### Added
- Plugin skeleton copied from `enrol_self` of Moodle 5.3 (`MOODLE_503_STABLE`, version 2026100500), renamed to `enrol_conditional`.
- The deprecated `enrol_self_enrol_form` class was not copied; the dynamic form `enrol_conditional\form\enrol_form` is used.
- Depends on `local_enrolconditions`, which declares the `enrolcond` subplugin type: Moodle only accepts subplugins under `mod`, `editor`, `tool` and `local` plugins.
- New courses do not get an instance of this method by default (`defaultenrol` is off).
- Action when a re-check finds that the conditions are no longer met: nothing (logged once per episode), suspend (default) or remove, plus automatic reactivation. Stored in `customint8` (action, plus 16 to reactivate).
- Table `enrol_conditional_state`: the plugin only reactivates enrolments that it suspended itself and that nobody changed since. Unknown results never suspend nor reactivate.
- Events `user_enrolment_suspended`, `user_enrolment_reactivated` and `conditions_not_met`.
- The cohort restriction of `enrol_self` (`customint5`) was removed in favour of the `enrolcond_cohort` condition. The upgrade adds a cohort condition to the tree of instances that used it.
- Check modes per instance in `customint7` (bitmask): at enrolment (always), at login (`sync_user_enrolments`), periodically (scheduled task `check_conditions`, in batches of `checkbatchsize` that resume where the previous run stopped) and on the events observed by the conditions (catch-all observer with a cached map).
- Privacy API: records of `enrol_conditional_state` are exported and deleted with the course context.
- Backup and restore: open records of `enrol_conditional_state` go with the users, so restored suspensions can still be reactivated; condition trees from another site lose their cohort and course references. An invalid tree is kept and keeps blocking self enrolment.
- Behat: self enrolment allowed and blocked by the conditions (step `the course "..." has a conditional self enrolment method with conditions:`), and a Behat step in CI.
