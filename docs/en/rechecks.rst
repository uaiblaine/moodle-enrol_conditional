Re-checks and actions
=====================

When the conditions are checked
-------------------------------

*Check the conditions*, in each instance:

When the user enrols (always)
   Self enrolment and the web service always check the conditions.

When the user logs in
   The enrolments of the user in instances with this mode are checked at each login.

Periodically, in the scheduled task
   The task *Re-check the conditions of existing enrolments*, of ``local_enrolconditions``, checks the enrolments in batches (*Enrolments per periodic check*) and resumes where the previous run stopped.

When something the conditions depend on changes
   The enrolments are checked when an event observed by the conditions happens: profile updated (profile), cohort member added or removed (cohort), course completed (course completed). Conditions that depend only on time or on lists (date, usernames, queries) have no event: combine them with the login or periodic check.

   .. figure:: ../img/course-rechecks.png
      :alt: When the conditions are checked and what happens when they are no longer met.
      :width: 100%

      When the conditions are checked and what happens when they are no longer met.

What happens when the conditions are no longer met
--------------------------------------------------

*When the conditions are no longer met*:

Nothing (only record it)
   The plugin records the moment and fires the event *Enrolment conditions no longer met* once, when the user stops meeting the conditions, not on every check.

Suspend the enrolment (default)
   The enrolment is suspended and the event *User enrolment suspended by conditions* is fired.

Remove the enrolment
   The event *Enrolment conditions no longer met* is fired and the user is unenrolled. Course data of the user follows the site rules for unenrolment.

*Reactivate when the conditions are met again*: enrolments that this plugin suspended are reactivated when the user meets the conditions again, with the event *User enrolment reactivated by conditions*. Removing all the conditions counts as meeting them.

.. figure:: ../img/course-participants.png
   :alt: A participant suspended by the conditions.
   :width: 100%

   A participant suspended by the conditions.

Which suspensions are reactivated
---------------------------------

The plugin only reactivates an enrolment that **it** suspended and that **nobody changed since**. The re-checks are done by ``local_enrolconditions``, which keeps a record of each suspension (table ``local_enrolconditions_state``). If a teacher, an administrator or another plugin suspends or edits the enrolment, the record is closed and the plugin never reactivates that enrolment. A manual suspension is never undone by the conditions.

Reactivating the enrolment by hand is not an exception to the conditions: the record is closed as well, but the enrolment is active again and the next check that finds the conditions not met suspends or removes it, as it does with any other. For an exception, add a condition that the user meets, or also enrol the user with another method, such as manual enrolment.

Unknown results (a condition that cannot be checked) never suspend, remove or reactivate.
