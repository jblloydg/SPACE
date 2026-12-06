<?php

declare(strict_types=1);

namespace App\Services;

use App\Adapters\AdapterException;
use App\Adapters\Adapters;
use App\Core\Env;
use App\Core\HttpException;

/**
 * Reports as tables (CLAUDE.md §8: "export reports and petition demand"):
 * to a tab of the Google Sheet (SheetsAdapter) or as a CSV download.
 *
 *   daily            ?date=          classes of the day: who teaches, status, room used
 *   teaching-load    ?term_id=       subjects and students per teacher
 *   faculty-activity ?month=YYYY-MM  days taught / online / no class per teacher
 *   room-usage       ?date_from&date_to
 *   petition-demand  ?term_id=       petitioners vs needed + best time slot
 */
final class ExportService
{
    public const REPORTS = ['daily', 'teaching-load', 'faculty-activity', 'room-usage', 'petition-demand'];

    /** @return array{title: string, rows: list<list<scalar|null>>} header row first */
    public static function table(string $report, array $q): array
    {
        $name = static fn ($p) => is_array($p) ? ($p['name'] ?? $p['code'] ?? '') : (string) $p;
        switch ($report) {
            case 'daily':
                $date = $q['date'] ?? date('Y-m-d');
                $r = ReportService::daily($date);
                $rows = [['Date', 'Start', 'End', 'Subject', 'Section', 'Type', 'Teacher', 'Room', 'Status', 'Enrolled', 'Attendance taken', 'Room used']];
                foreach ($r['classes'] as $c) {
                    $rows[] = [$date, $c['start_time'], $c['end_time'], $c['subject_code'], $c['section_code'], $c['slot_type'], $name($c['teacher']),
                        $name($c['room'] ?? ''), $c['status_label'], $c['enrolled_count'], $c['attendance_taken'] ? 'yes' : 'no', $name($c['room_used'] ?? '')];
                }
                return ['title' => "Daily $date", 'rows' => $rows];
            case 'teaching-load':
                $r = ReportService::teachingLoad(isset($q['term_id']) ? (int) $q['term_id'] : null);
                $rows = [['Teacher', 'Subjects', 'Students', 'Units', 'Subject list']];
                foreach ($r['faculty'] as $f) {
                    $rows[] = [$name($f['teacher']), $f['subject_count'], $f['student_count'], $f['units'],
                        implode('; ', array_map(static fn ($s) => "{$s['subject_code']} {$s['section_code']} ({$s['enrolled_count']})", $f['subjects']))];
                }
                return ['title' => 'Teaching load', 'rows' => $rows];
            case 'faculty-activity':
                $month = $q['month'] ?? date('Y-m');
                $r = ReportService::facultyActivity($month);
                $rows = [['Teacher', 'Days teaching', 'Classes held', 'Online', 'No class']];
                foreach ($r['faculty'] as $f) {
                    $rows[] = [$name($f['teacher']), $f['days_teaching'], $f['held'], $f['online'], $f['no_class']];
                }
                return ['title' => "Faculty activity $month", 'rows' => $rows];
            case 'room-usage':
                $from = $q['date_from'] ?? date('Y-m-01');
                $to = $q['date_to'] ?? date('Y-m-t');
                $r = ReportService::roomUsage($from, $to);
                $rows = [['Room', 'Name', 'Type', 'Scheduled hours', 'Booked hours', 'Sessions held', 'Hours used', 'Held elsewhere']];
                foreach ($r['rooms'] as $x) {
                    $rows[] = [$x['room']['code'], $x['room']['name'], $x['room']['room_type'], $x['scheduled_hours'], $x['booked_hours'], $x['used_sessions'], $x['used_hours'], $x['mismatches']];
                }
                $rows[] = ['Others (outside the room list)', '', '', '', '', $r['others_sessions'], '', ''];
                return ['title' => "Room usage $from to $to", 'rows' => $rows];
            case 'petition-demand':
                $r = PetitionService::demandBySubject(isset($q['term_id']) ? (int) $q['term_id'] : null);
                $rows = [['Subject', 'Status', 'Petitioners', 'Needed', 'Best slot']];
                foreach ($r['rows'] as $p) {
                    $best = PetitionService::demand((int) $p['id'])['best_slots'][0] ?? null;
                    $rows[] = [$p['subject_code'], $p['status'], (int) $p['signatures'], (int) $p['min_required'],
                        $best ? "{$best['day_name']} {$best['start_time']}-{$best['end_time']} ({$best['label']})" : ''];
                }
                return ['title' => 'Petition demand', 'rows' => $rows];
        }
        throw new HttpException(404, 'Unknown report. Use one of: ' . implode(', ', self::REPORTS));
    }

    /** Write the table to its own tab of the Google Sheet. */
    public static function toSheets(string $report, array $q): array
    {
        $t = self::table($report, $q);
        try {
            $where = Adapters::sheets()->writeRows((string) Env::get('GOOGLE_SHEETS_SCHEDULE_ID', ''), mb_substr($t['title'], 0, 90), $t['rows']);
        } catch (AdapterException $e) {
            throw new HttpException(502, 'Google Sheets could not be written: ' . $e->getMessage(), [], 'SHEETS_SERVICE_DOWN');
        }
        return ['report' => $report, 'tab' => $t['title'], 'rows' => count($t['rows']) - 1, 'link' => $where];
    }

    /** CSV text (UTF-8 with BOM so Excel shows names correctly). */
    public static function toCsv(string $report, array $q): array
    {
        $t = self::table($report, $q);
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        foreach ($t['rows'] as $r) {
            fputcsv($fh, array_map(static fn ($v) => $v === null ? '' : (string) $v, $r), escape: '');
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);
        return ['filename' => preg_replace('/[^A-Za-z0-9 _.-]+/', '', $t['title']) . '.csv', 'csv' => $csv];
    }
}
