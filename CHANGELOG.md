# Changelog

## [1.2.0] - 2026-12-19

Changes asked for by the Moodle Plugins directory review. Nothing to do after upgrading; features, settings and data are unchanged.

### Changed
- Every page (My Pathway, Team Dashboard, Manage Pathways, Assign and the pathway editor) is now built from Mustache templates, and all page text, including the help boxes, comes from the language pack so it can be translated.
- Page scripts are now AMD modules (no inline JavaScript): the employee picker, the filters, the pathway editor, confirmations and marking tasks on My Pathway.
- Marking a task on My Pathway now saves straight away through Moodle web services (`local_trainingpathways_mark_task`, `local_trainingpathways_get_progress`) instead of the old `ajax.php`, which is removed. Without JavaScript the buttons still work as normal form posts.
- Pathway colours, tabs and layout now come from the plugin stylesheet instead of inline styles. The stylesheet is no longer added a second time by each page.
- Confirmations (archive, delete, revoke, remove stage or task) use Moodle's own dialog.
- The README's Pricing section now says plainly that the plugin has no licence check or unlock code.

## [1.1.2] - 2026-12-09

### Fixed
- Choosing Edit on a pathway that already has learner history now goes back to Manage Pathways with a short
  explanation, instead of showing an error page. Such pathways stay locked so learners' obligations don't change;
  archive the pathway and create a new one to change it.
- The "Archived" badge on Manage Pathways now uses the language pack, so it can be translated.

## [1.1.1] - 2026-12-07

Code-quality release: passes Moodle's plugin checks (coding style, documentation comments, stylesheet, JavaScript).
No changes to features or settings.

### Changed
- The plugin's database tables are renamed from `local_tp_*` to `local_trainingpathways_*`, as Moodle requires for
  plugin tables. The upgrade renames them in place; all pathways, allocations and progress are kept. If you run your
  own reports or SQL against these tables, use the new names.
- Pages are now plain PHP rather than mixed PHP and HTML. They look and work the same.

## [1.1.0] - 2026-11-12

Client and line-manager scoping. Tested on Moodle 4.5 (PostgreSQL 16, PHP 8.3), upgrading from 1.0.14.

### Added
- **Client pathways.** With the Client portal installed, a pathway can be shared or belong to one client. A client's own pathway can only be assigned to that client's learners. Existing pathways become shared.
- **Client selector** on Manage, Assign and Team Dashboard for administrators, shared with AI Training Matrix.
- **Line managers.** New capability `local/trainingpathways:viewteam`, given to every authenticated user. With AI Training Matrix 1.1.0 installed, managers get the Team Dashboard for the staff whose manager they are and for everyone in the departments they manage.

### Changed
- Assigning, revoking and viewing other people's pathways is limited to the people in your scope: everyone for `viewall`, otherwise your own team. Someone with `assign` but neither `viewall` nor a team can no longer assign pathways to arbitrary users.
- Sign-off tasks can only be signed off for people in the signer's scope, as well as needing `local/trainingpathways:signoff`.

## [1.0.14] - 2026-11-02

Release pipeline fixes (no behaviour change).

- Blocker: no direct superglobal access. Task fields are now posted as name[stage_task] and read with optional_param_array(); POST detection uses data_submitted() instead of $_SERVER.
- Closure declaration spacing (`function (`) in the privacy provider.
- One statement per line: single-line `if` blocks expanded with braces.
- Multi-line function calls reformatted so the opening parenthesis ends the line, one argument per line.
- File docblocks have real, capitalised descriptions.

## [1.0.13] - 2026-11-02

Tested on Moodle 4.5, 5.0, 5.1, 5.2 and 5.3 (PostgreSQL 16/17, PHP 8.3).

### Fixed
- Saving any pathway with tasks threw "clean() can not process arrays". Task fields are posted as name[stage][task] and are now read and cleaned per level.
- On fresh installs the stages table was created with releaseat as its first column, so every stage was keyed by 0 ("Did you remember to make the first column something unique"): the editor, dashboard and learner view all broke as soon as a pathway had two stages. The install order is fixed and queries name their columns, so sites already installed with the old order also work.
- Editor rows were indexed by database id while the JavaScript counted from zero, so "Add stage" could overwrite an existing stage; sort order was saved as database ids.
- Managers viewing their own pathway were treated as viewing someone else (banner, missing help, a sign-off button that then failed).
- Learner view stage numbers and the last-stage connector used database ids.
- Courses completed before a pathway was allocated could never tick off; allocation now back-fills existing completions.
- Dashboard pathway filter did nothing; the assign page filter built a broken URL.
- ajax.php could never match an action (PARAM_ALPHA stripped the underscore); failed changes now roll back their transaction.
- Missing language strings (accessdenied, invalidparam, lock timeout) showed as [[...]].
- Deleted predecessor courses locked learners out of the next course.
- The privacy provider claimed no personal data was stored; allocations, progress, sign-offs and authorship are now declared, exported and deleted.
- Dashboard user pictures caused a debugging notice and one query per row; "Complete ✓" showed an escaped entity.
- The assign page listed suspended users, and its help text said revoking deletes progress (it keeps it).
- Confirmation dialogs broke on translations containing quotes.
- Removed the "notify overdue" setting, which no task ever used.
- New regression tests cover the fixes above; tests use PHPUnit attributes.

## [1.0.12] - 2026-10-12

- Enforce independent learner course progression using previous required courses.
- Recognise configured final assignment submissions and finished quizzes without waiting for manual marking.
- Read Moodle's configured course-completion activity requirements and ALL/ANY aggregation.
- Add stage release dates and elapsed-day delays from allocation, course start, enrolment or previous course completion.
- Explain unmet conditions consistently without changing grades, completions or enrolments.
- Validate release-date settings before atomically saving program definitions.

## [1.0.10] - 2026-10-12

- Evaluate program completion from verified course evidence and required sign-offs.
- Keep allocated program definitions immutable and preserve historical progress.
- Integrate program evidence with additive certification-cycle awards.
- Add manager selection and read-only allocation previews.
- Align the declared compatibility target with the training suite.
