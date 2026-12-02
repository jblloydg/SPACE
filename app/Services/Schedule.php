<?php

declare(strict_types=1);

namespace App\Services;

/**
 * The PRODUCT made by ScheduleBuilder. Read-only once built.
 */
final class Schedule
{
    public function __construct(
        public readonly array $student,
        public readonly array $term,
        public readonly ?array $week,
        public readonly array $entries,
        public readonly array $offerings,
        public readonly array $warnings = [],
    ) {
    }

    public function totalUnits(): float
    {
        return array_sum(array_map(static fn ($o) => (float) $o['units'], $this->offerings));
    }

    /** Entries grouped Monday..Sunday, sorted by start time. */
    public function byDay(): array
    {
        $days = [];
        foreach ($this->entries as $entry) {
            $days[$entry['day_name']][] = $entry;
        }
        foreach ($days as &$list) {
            usort($list, static fn ($a, $b) => strcmp($a['start_time'], $b['start_time']));
        }
        unset($list);
        $order = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        return array_filter(array_merge(array_fill_keys($order, null), $days));
    }

    /**
     * For information only (joining is never blocked by conflicts):
     * pairs of entries on the same day whose times overlap.
     */
    public function overlaps(): array
    {
        $found = [];
        foreach ($this->byDay() as $day => $list) {
            $active = array_values(array_filter($list, static fn ($e) => $e['status'] !== 'RELEASED'));
            for ($i = 0; $i < count($active); $i++) {
                for ($j = $i + 1; $j < count($active); $j++) {
                    if ($active[$j]['start_time'] < $active[$i]['end_time'] && $active[$i]['start_time'] < $active[$j]['end_time']) {
                        $found[] = ['day' => $day, 'a' => $active[$i]['subject_code'], 'b' => $active[$j]['subject_code']];
                    }
                }
            }
        }
        return $found;
    }

    public function toArray(): array
    {
        return [
            'student' => [
                'id'             => (int) $this->student['id'],
                'name'           => NameFormatter::lastFirst($this->student),
                'student_number' => $this->student['student_number'],
                'year_level'     => $this->student['year_level'] === null ? null : (int) $this->student['year_level'],
                'student_type'   => $this->student['student_type'],
            ],
            'term'        => ['id' => (int) $this->term['id'], 'label' => $this->term['label'], 'start_date' => $this->term['start_date'], 'end_date' => $this->term['end_date']],
            'week'        => $this->week,
            'total_units' => $this->totalUnits(),
            'offerings'   => array_map(static fn ($o) => [
                'offering_id'   => (int) $o['offering_id'],
                'subject_code'  => $o['subject_code'],
                'subject_title' => $o['subject_title'],
                'section_code'  => $o['section_code'],
                'units'         => (float) $o['units'],
            ], $this->offerings),
            'days'        => $this->byDay(),
            'overlaps'    => $this->overlaps(),
            'warnings'    => $this->warnings,
        ];
    }
}
