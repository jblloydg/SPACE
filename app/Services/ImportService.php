<?php

declare(strict_types=1);

namespace App\Services;

use App\Adapters\Adapters;
use App\Adapters\AdapterException;
use App\Core\Database;
use App\Core\Env;
use App\Core\HttpException;

/**
 * Imports the data-gathering sheets (database/import/templates/README.md):
 *   rooms    -> rooms (+ photo file names)
 *   schedule -> terms must exist; sections, subjects, offerings, weekly classes
 *
 * Sources: a CSV file (php database/import.php …), CSV text, or the Google Sheet
 * in GOOGLE_SHEETS_SCHEDULE_ID (tab "rooms" / "schedule"; SheetsAdapter, fake =
 * storage/fake-sheets/<tab>.csv or the template).
 *
 * All-or-nothing: one transaction; a bad row stops everything with its row
 * number. New weekly classes get the API's clash check (MeetingSlotService::
 * assertWeeklyFree): a WARNING with the row number, or a stop with $strict.
 */
final class ImportService
{
    public const TYPES = ['rooms', 'schedule'];

    /** @return array{type: string, imported: int, warnings: list<string>} */
    public static function import(string $type, array $rows, bool $strict = false): array
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new HttpException(404, 'Unknown import type.');
        }
        $warnings = [];
        $count = Database::getInstance()->transaction(function (Database $db) use ($type, $rows, $strict, &$warnings): int {
            foreach ($rows as $i => $r) {
                $n = $i + 2; // +1 header, +1 human counting
                if ($type === 'rooms') {
                    if ($r['code'] === '' || $r['name'] === '') {
                        self::fail($n, 'code and name are required');
                    }
                    // Old template words (LECTURE/LAB) are still accepted.
                    $roomType = ['LECTURE' => 'CLASSROOM', 'LAB' => 'LABORATORY'][strtoupper($r['room_type'] ?: 'CLASSROOM')] ?? strtoupper($r['room_type'] ?: 'CLASSROOM');
                    if (!in_array($roomType, ['CLASSROOM', 'LABORATORY'], true)) {
                        self::fail($n, 'room_type must be CLASSROOM or LABORATORY');
                    }
                    $db->execute(
                        'INSERT INTO rooms (code, name, building, floor, capacity, room_type, notes) VALUES (?, ?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE name = VALUES(name), building = VALUES(building), floor = VALUES(floor),
                             capacity = VALUES(capacity), room_type = VALUES(room_type), notes = VALUES(notes)',
                        [strtoupper($r['code']), $r['name'], $r['building'] ?: null, $r['floor'] === '' ? null : (int) $r['floor'],
                         $r['capacity'] === '' ? null : (int) $r['capacity'], $roomType, $r['notes'] ?: null]
                    );
                    $roomId = (int) $db->fetchValue('SELECT id FROM rooms WHERE code = ?', [strtoupper($r['code'])]);
                    foreach (array_filter(array_map('trim', explode(';', $r['photo_files'] ?? ''))) as $k => $photo) {
                        if (!$db->fetchValue('SELECT 1 FROM room_photos WHERE room_id = ? AND file_path = ?', [$roomId, $photo])) {
                            $db->insert('INSERT INTO room_photos (room_id, file_path, sort_order) VALUES (?, ?, ?)', [$roomId, $photo, $k]);
                        }
                    }
                    continue;
                }

                // ---- schedule ----
                $term = $db->fetch('SELECT id FROM terms WHERE school_year = ? AND semester = ?', [$r['school_year'], strtoupper($r['semester'])])
                    ?? self::fail($n, "term {$r['school_year']} {$r['semester']} does not exist — create it first");
                $year = (int) $r['year_level'];
                $peId = $r['pre_elective'] === '' ? null
                    : ($db->fetchValue('SELECT id FROM pre_electives WHERE code = ?', [strtoupper($r['pre_elective'])]) ?: self::fail($n, "unknown pre-elective {$r['pre_elective']}"));
                SectionCodeGenerator::assertValidCombination($year, $peId === null ? null : (int) $peId);
                $code = strtoupper($r['section_code'] ?: SectionCodeGenerator::generate($year, $r['pre_elective'], $r['letter']));

                $sectionId = $db->fetchValue('SELECT id FROM sections WHERE term_id = ? AND code = ?', [$term['id'], $code])
                    ?: $db->insert('INSERT INTO sections (term_id, year_level, pre_elective_id, letter, code) VALUES (?, ?, ?, ?, ?)',
                        [$term['id'], $year, $peId, strtoupper($r['letter'] ?: substr($code, -1)), $code]);

                $subjectCode = strtoupper(preg_replace('/\s+/', ' ', $r['subject_code']));
                $db->execute(
                    'INSERT INTO subjects (code, title, units, year_level) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE title = VALUES(title), units = VALUES(units)',
                    [$subjectCode, $r['subject_title'] ?: $subjectCode, $r['units'] === '' ? 3 : (float) $r['units'], $year]
                );
                $subjectId = $db->fetchValue('SELECT id FROM subjects WHERE code = ?', [$subjectCode]);

                $offeringId = $db->fetchValue('SELECT id FROM offerings WHERE section_id = ? AND subject_id = ?', [$sectionId, $subjectId])
                    ?: $db->insert('INSERT INTO offerings (section_id, subject_id) VALUES (?, ?)', [$sectionId, $subjectId]);
                if ($r['teacher_email'] ?? '') {
                    $tid = $db->fetchValue('SELECT id FROM users WHERE email = ?', [strtolower($r['teacher_email'])]) ?: self::fail($n, "unknown teacher {$r['teacher_email']}");
                    $db->execute('UPDATE offerings SET teacher_id = ?, claimed_at = NOW() WHERE id = ? AND teacher_id IS NULL', [$tid, $offeringId]);
                }

                $days = ['MON' => 1, 'M' => 1, 'MONDAY' => 1, 'TUE' => 2, 'T' => 2, 'TUESDAY' => 2, 'WED' => 3, 'W' => 3, 'WEDNESDAY' => 3,
                         'THU' => 4, 'TH' => 4, 'THURSDAY' => 4, 'FRI' => 5, 'F' => 5, 'FRIDAY' => 5, 'SAT' => 6, 'SA' => 6, 'SATURDAY' => 6,
                         'SUN' => 7, 'SU' => 7, 'SUNDAY' => 7];
                $day = $days[strtoupper($r['day'])] ?? self::fail($n, "unknown day '{$r['day']}' (use Mon..Sun)");
                foreach (['start_time', 'end_time'] as $t) {
                    if (!preg_match('/^\d{1,2}:\d{2}$/', $r[$t])) {
                        self::fail($n, "$t must look like 08:00");
                    }
                }
                $roomId = $r['room_code'] === '' ? null
                    : ($db->fetchValue('SELECT id FROM rooms WHERE code = ?', [strtoupper($r['room_code'])]) ?: self::fail($n, "unknown room {$r['room_code']} — import rooms first"));
                $exists = $db->fetchValue('SELECT 1 FROM meeting_slots WHERE offering_id = ? AND day_of_week = ? AND start_time = ?', [$offeringId, $day, $r['start_time']]);
                if (!$exists) {
                    try {
                        MeetingSlotService::assertWeeklyFree(
                            ['offering_id' => $offeringId, 'day_of_week' => $day, 'start_time' => $r['start_time'], 'end_time' => $r['end_time'], 'room_id' => $roomId],
                            (int) $term['id'], null
                        );
                    } catch (HttpException $e) {
                        $strict ? self::fail($n, 'clash: ' . $e->getMessage()) : $warnings[] = "Row $n: WARNING " . $e->getMessage();
                    }
                    $db->insert('INSERT INTO meeting_slots (offering_id, day_of_week, start_time, end_time, room_id, slot_type) VALUES (?, ?, ?, ?, ?, ?)',
                        [$offeringId, $day, $r['start_time'], $r['end_time'], $roomId, strtoupper($r['slot_type'] ?: 'LEC')]);
                }
            }
            // Tracing numbers for new rooms/subjects (RM-0001, SUBJ-0001).
            $db->execute("UPDATE rooms SET room_no = CONCAT('RM-', LPAD(id, 4, '0')) WHERE room_no IS NULL");
            $db->execute("UPDATE subjects SET subject_no = CONCAT('SUBJ-', LPAD(id, 4, '0')) WHERE subject_no IS NULL");
            return count($rows);
        });
        return ['type' => $type, 'imported' => $count, 'warnings' => $warnings];
    }

    /** Stops the whole import: 422 with the row number. */
    private static function fail(int $row, string $msg): never
    {
        throw new HttpException(422, "Row $row: $msg", [], 'IMPORT_ROW_INVALID');
    }

    /** Rows from the Google Sheet (tab = type unless $range given). */
    public static function rowsFromSheet(string $type, ?string $range = null): array
    {
        $sheetId = (string) Env::get('GOOGLE_SHEETS_SCHEDULE_ID', '');
        try {
            $raw = Adapters::sheets()->readRows($sheetId, $range ?: $type);
        } catch (AdapterException $e) {
            throw new HttpException(502, 'Google Sheets could not be read: ' . $e->getMessage(), [], 'SHEETS_SERVICE_DOWN');
        }
        return self::assoc($raw);
    }

    /** Rows from CSV text (first line = header). */
    public static function rowsFromCsv(string $csv): array
    {
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, preg_replace('/^\xEF\xBB\xBF/', '', $csv));
        rewind($fh);
        $raw = [];
        while (($line = fgetcsv($fh, escape: '')) !== false) {
            if ($line !== [null]) {
                $raw[] = $line;
            }
        }
        fclose($fh);
        return self::assoc($raw);
    }

    /** list<list<string>> with a header row -> list<array<header, value>> (blank lines skipped). */
    private static function assoc(array $raw): array
    {
        if ($raw === []) {
            return [];
        }
        $header = array_map(static fn ($h) => strtolower(trim((string) $h)), array_shift($raw));
        $rows = [];
        foreach ($raw as $line) {
            if (implode('', array_map('strval', $line)) === '') {
                continue;
            }
            $rows[] = array_combine($header, array_map(static fn ($v) => trim((string) $v), array_slice(array_pad($line, count($header), ''), 0, count($header))));
        }
        return $rows;
    }
}
