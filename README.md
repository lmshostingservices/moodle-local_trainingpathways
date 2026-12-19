# Training Pathways

Training Pathways lets authorised managers define staged training programs,
assign them to learners and review progress from verified course evidence and
required sign-offs.

## Features

- Organise a program into ordered stages and tasks.
- Assign programs to learners and preserve historical progress.
- Evaluate required tasks independently of optional tasks.
- Use verified Moodle course completion rather than learner self-certification
  for course tasks.
- Integrate program evidence with Course Recertification and Certificate Pro.

## Requirements

- Moodle 4.4 or later within the supported range declared in version.php.
- Course completion configured for course tasks that require that evidence.
- Appropriate management capabilities for program creation and allocation.
- Certification-cycle awards require the optional compatible Recertification
  and Certificate Pro plugins.

## Installation

1. Back up the Moodle database and plugin directory.
2. Install local_trainingpathways in local/trainingpathways.
3. Complete Moodle's administrator upgrade screen.
4. Review management permissions and create a program.
5. Optionally add the free Training Pathways block to learner dashboards.

## Usage

Create stages and tasks in the program editor, mark required work and sign-offs,
and allocate the program to the intended learners. Learners can review their
assigned programs and managers can review the evidence supporting completion.
Allocated definitions are protected so later edits cannot silently change
existing obligations; use a new program definition for a changed program.

Course progression is optional and independent for each learner. Choose
unrestricted access, completion of preceding required courses, or submission
of their configured course-completion activities without waiting for marking.
Final assignment submissions and finished non-preview quiz attempts count;
drafts, abandoned attempts and mere page views do not. Moodle's configured
activity ALL/ANY aggregation is respected. Other activities need actual Moodle
completion evidence. Progression never awards grades or course completion.

Each stage can also require a fixed release date and an elapsed-day delay from
allocation, target-course start, active enrolment, or preceding required course
completion. All enabled conditions must hold. Missing start events keep access
locked. Existing completed courses remain usable. Browser course access and
Moodle external requests that validate course context enforce the same rules.
Moodle enrolment and other access controls still apply. Do not interpret a
program task checkbox as verified course completion.

## Clients and line managers

- With the Client portal installed, a pathway is either *Shared* or belongs to one client. A client's own pathway can only be assigned to that client's learners. Administrators pick a client on the Manage, Assign and Team Dashboard pages.
- With AI Training Matrix 1.1.0 installed, line managers (a staff member's direct manager, or a department manager) get the Team Dashboard for their own team and can sign off their team's tasks if they hold the sign-off capability.

## Pricing

Training Pathways is a paid plugin, bought once: US$5 on Moodle Marketplace or
50 LMS Labs credits on lms-labs.com. Buying it is the whole licence. The plugin
has no licence check, unlock step or credit charge in its code, and every
feature works as soon as it is installed. Its learner companion block is free.
This plugin does not generate AI content and does not call any external service.

## Licence

GNU GPL v3 or later.
