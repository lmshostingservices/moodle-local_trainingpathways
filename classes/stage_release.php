<?php
// This file is part of Moodle - http://moodle.org/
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

namespace local_trainingpathways;

/**
 * Read-only, per-learner stage release dates. All enabled conditions must hold.
 *
 * @package local_trainingpathways
 * @copyright 2026 LMS Labs
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class stage_release {
    /** Accepted relative-date anchors. */
    public const ANCHORS = ['allocation', 'coursestart', 'enrolment', 'previous'];

    /**
     * Return date restrictions without changing enrolments or completion.
     *
     * @param \stdClass $rule Stage and pathway fields.
     * @param int $userid Learner.
     * @param int $courseid Target course.
     * @param array $prior Required predecessor course IDs, in order.
     * @param int|null $now Clock for deterministic tests.
     * @return array Plain text explanations.
     */
    public static function blockers(
        \stdClass $rule,
        int $userid,
        int $courseid,
        array $prior,
        ?int $now = null
    ): array {
        global $DB;
        $now = $now ?? time();
        $reasons = [];
        $dates = [(int)($rule->releaseat ?? 0)];
        $days = (int)($rule->delaydays ?? 0);
        if ($days > 0) {
            $anchor = 0;
            switch ($rule->delayfrom) {
                case 'allocation':
                    $anchor = $DB->get_field_sql(
                        "SELECT MIN(timeassigned) FROM {local_trainingpathways_assignments}
                          WHERE pathwayid = ? AND userid = ? AND status = 'active'",
                        [$rule->pathwayid, $userid]
                    );
                    break;
                case 'coursestart':
                    $anchor = get_course($courseid)->startdate;
                    break;
                case 'enrolment':
                    $anchor = $DB->get_field_sql(
                        "SELECT MIN(CASE WHEN ue.timestart > 0 THEN ue.timestart ELSE ue.timecreated END)
                           FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                          WHERE e.courseid = ? AND ue.userid = ? AND e.status = 0 AND ue.status = 0
                            AND (ue.timeend = 0 OR ue.timeend > ?)",
                        [$courseid, $userid, $now]
                    );
                    break;
                case 'previous':
                    $prior = array_values(
                        array_filter(
                            $prior,
                            static function ($id) use ($courseid) {
                                return (int)$id !== $courseid;
                            }
                        )
                    );
                    if ($prior) {
                        $anchor = $DB->get_field(
                            'course_completions',
                            'timecompleted',
                            ['course' => end($prior), 'userid' => $userid]
                        );
                    }
                    break;
            }
            if (!$anchor) {
                $reasons[] = get_string('sequencemissinganchor', 'local_trainingpathways');
            } else {
                $dates[] = (int)$anchor + $days * DAYSECS;
            }
        }
        foreach (array_unique($dates) as $date) {
            if ($date > $now) {
                $reasons[] = get_string('sequenceavailablefrom', 'local_trainingpathways', userdate($date));
            }
        }
        return $reasons;
    }

    /**
     * Validate editor fields before any pathway mutation.
     *
     * @param string $date Local calendar date or empty.
     * @param int $days Elapsed 24-hour days.
     * @param string $anchor Relative-date origin.
     * @return array Normalised database values.
     */
    public static function validate(string $date, int $days, string $anchor): array {
        if ($days < 0 || $days > 36500 || !in_array($anchor, self::ANCHORS, true)) {
            throw new \invalid_parameter_exception('Invalid stage release rule');
        }
        $releaseat = 0;
        if ($date !== '') {
            $parsed = \DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                $date,
                \core_date::get_user_timezone_object()
            );
            if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                throw new \invalid_parameter_exception('Invalid stage release date');
            }
            $releaseat = $parsed->getTimestamp();
        }
        return ['releaseat' => $releaseat, 'delaydays' => $days, 'delayfrom' => $anchor];
    }

    /**
     * Accessible fields shared by existing and newly added editor stages.
     *
     * @param string $index Form stage index.
     * @param \stdClass|null $stage Existing stage.
     * @return string Form markup.
     */
    public static function fields(string $index, ?\stdClass $stage = null): string {
        $html = \html_writer::start_tag('fieldset', ['class' => 'border rounded p-3 mb-3']);
        $html .= \html_writer::tag(
            'legend',
            s(get_string('sequencestagedates', 'local_trainingpathways')),
            ['class' => 'h6']
        );
        $date = empty($stage->releaseat) ? '' :
            (new \DateTimeImmutable('@' . $stage->releaseat))->setTimezone(
                \core_date::get_user_timezone_object()
            )->format('Y-m-d');
        foreach (['releaseat' => ['date', $date], 'delaydays' => ['number', $stage->delaydays ?? 0]] as $key => $value) {
            $id = 'stage_' . $key . '_' . $index;
            $html .= \html_writer::tag(
                'label',
                s(get_string('sequence' . $key, 'local_trainingpathways')),
                ['for' => $id]
            );
            $attributes = ['type' => $value[0], 'id' => $id, 'name' => "stage_{$key}[{$index}]",
                'value' => $value[1], 'class' => 'form-control mb-2'];
            if ($key === 'delaydays') {
                $attributes += ['min' => 0, 'max' => 36500, 'step' => 1];
            }
            $html .= \html_writer::empty_tag('input', $attributes);
        }
        $options = [];
        foreach (self::ANCHORS as $anchor) {
            $options[$anchor] = get_string('sequenceanchor' . $anchor, 'local_trainingpathways');
        }
        $id = 'stage_delayfrom_' . $index;
        $html .= \html_writer::tag(
            'label',
            s(get_string('sequencedelayfrom', 'local_trainingpathways')),
            ['for' => $id]
        );
        $html .= \html_writer::select(
            $options,
            "stage_delayfrom[{$index}]",
            $stage->delayfrom ?? 'allocation',
            false,
            ['id' => $id, 'class' => 'form-control']
        );
        $html .= \html_writer::tag(
            'p',
            s(get_string('sequencedateshelp', 'local_trainingpathways')),
            ['class' => 'small mt-2']
        );
        return $html . \html_writer::end_tag('fieldset');
    }
}
