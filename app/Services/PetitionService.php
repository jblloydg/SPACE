<?php

declare(strict_types=1);

namespace App\Services;

use App\Patterns\Observer\EventBus;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Domain\User;
use App\Models\Term;
use App\Patterns\State\Petition\PetitionState;
use App\Patterns\Strategy\BestSlot\BestSlotStrategy;
use App\Patterns\Strategy\BestSlot\MostPetitionersFit;

/**
 * PetitionService — FACADE for petition / summer classes (CLAUDE.md §4.12).
 *
 *  student:       create (with the days/times they can attend) or sign; unsign
 *  automatically: OPEN -> THRESHOLD_REACHED at min_required signatures (Program Head notified)
 *  Program Head:  demand dashboard (count + best slot), open the class
 *  teacher:       claim the opened class (first claim wins)
 *  Program Head:  confirm the claim -> FACULTY_ASSIGNED
 *  Program Head:  schedule it (section + offering + weekly slot, room clash
 *                 checked) -> SCHEDULED, petitioners notified; later CLOSED
 *  Program Head or creator: cancel ("low demand")
 * It measures demand only — signing is NOT enrollment.
 */
final class PetitionService
{
    private static function db(): Database
    {
        return Database::getInstance();
    }

    public static function create(User $user, array $data): array
    {
        self::assertStudent($user);
        $termId = (int) ($data['term_id'] ?? (Term::active()['id'] ?? 0));
        if ($termId === 0) {
            throw new ValidationException(['term_id' => ['There is no active term; give term_id.']]);
        }
        $kind = $data['kind'] ?? 'SUMMER';
        $existing = self::db()->fetchValue(
            "SELECT id FROM petitions WHERE term_id = ? AND subject_id = ? AND kind = ? AND status IN ('OPEN','THRESHOLD_REACHED')",
            [$termId, $data['subject_id'], $kind]
        );
        if ($existing) {
            throw HttpException::conflict('A petition for this subject is already open. Sign it instead.', 'PETITION_EXISTS', ['petition_id' => (int) $existing]);
        }
        $id = self::db()->transaction(function (Database $db) use ($user, $data, $termId, $kind) {
            $id = $db->insert(
                'INSERT INTO petitions (term_id, subject_id, kind, min_required, created_by) VALUES (?, ?, ?, ?, ?)',
                [$termId, $data['subject_id'], $kind, SettingsService::int('petition_min_default', 15), $user->id]
            );
            self::addSignature($db, $id, $user->id, $data);
            AuditLogger::log(AuditLogger::PETITION, 'petition', $id, ['action' => 'create', 'subject_id' => (int) $data['subject_id']]);
            self::checkThreshold($db, $id);
            return $id;
        });
        return self::show($user, $id);
    }

    public static function sign(User $user, int $id, array $data): array
    {
        self::assertStudent($user);
        self::db()->transaction(function (Database $db) use ($user, $id, $data) {
            $p = self::lockedPetition($id);
            if (!PetitionState::for($p['status'])->acceptsSignatures()) {
                throw HttpException::conflict('This petition no longer takes signatures.', 'CLOSED_FOR_SIGNING');
            }
            if ($db->fetchValue('SELECT 1 FROM petition_signatures WHERE petition_id = ? AND student_id = ?', [$id, $user->id])) {
                throw HttpException::conflict('You already signed this petition.', 'ALREADY_SIGNED');
            }
            self::addSignature($db, $id, $user->id, $data);
            AuditLogger::log(AuditLogger::PETITION, 'petition', $id, ['action' => 'sign']);
            self::checkThreshold($db, $id);
        });
        return self::show($user, $id);
    }

    public static function unsign(User $user, int $id): array
    {
        self::db()->transaction(function (Database $db) use ($user, $id) {
            $p = self::lockedPetition($id);
            $state = PetitionState::for($p['status']);
            if (!$state->acceptsSignatures()) {
                throw HttpException::conflict('Signatures cannot be withdrawn any more.', 'CLOSED_FOR_SIGNING');
            }
            if ($db->execute('DELETE FROM petition_signatures WHERE petition_id = ? AND student_id = ?', [$id, $user->id]) === 0) {
                throw HttpException::notFound('Your signature');
            }
            if (self::count($id) < (int) $p['min_required']) {
                $db->execute('UPDATE petitions SET status = ? WHERE id = ?', [$state->dropBelowThreshold(), $id]);
            }
            AuditLogger::log(AuditLogger::PETITION, 'petition', $id, ['action' => 'unsign']);
        });
        return self::show($user, $id);
    }

    /** Program Head opens the class -> teachers are told they can claim it. */
    public static function open(User $user, int $id): array
    {
        self::assertManager($user);
        self::move($user, $id, 'open', function (array $p) {
            $faculty = array_column(self::db()->fetchAll("SELECT ur.user_id FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE r.code = 'FACULTY'"), 'user_id');
            NotificationService::notifyMany($faculty, 'PETITION_OPENED', "Petition class open to claim: {$p['subject_code']}", self::count((int) $p['id']) . ' petitioners.', "/petitions/{$p['id']}");
            // The class reaches the shared calendar once it is scheduled (schedule() below).
        });
        return self::show($user, $id);
    }

    /** A teacher claims the opened class (first claim wins; the Program Head confirms). */
    public static function claim(User $user, int $id): array
    {
        if (!$user->can('petitions.claim')) {
            throw HttpException::forbidden('Only teachers can claim petition classes.');
        }
        self::db()->transaction(function (Database $db) use ($user, $id) {
            $p = self::lockedPetition($id);
            PetitionState::for($p['status'])->claim();
            if ($p['claimed_by'] !== null) {
                throw HttpException::conflict('Already claimed by another teacher.', 'ALREADY_CLAIMED');
            }
            $db->execute('UPDATE petitions SET claimed_by = ? WHERE id = ?', [$user->id, $id]);
            NotificationService::notifyMany(self::managerIds(), 'PETITION_CLAIMED', "Petition class {$p['subject_code']} was claimed", 'Confirm the teacher in the petitions page.', "/petitions/$id");
            AuditLogger::log(AuditLogger::PETITION, 'petition', $id, ['action' => 'claim']);
        });
        return self::show($user, $id);
    }

    /** Program Head confirms (or rejects) the claiming teacher. */
    public static function confirmClaim(User $user, int $id, bool $accept): array
    {
        self::assertManager($user);
        self::db()->transaction(function (Database $db) use ($user, $id, $accept) {
            $p = self::lockedPetition($id);
            if ($p['claimed_by'] === null) {
                throw HttpException::conflict('No teacher has claimed this class yet.', 'NOT_CLAIMED');
            }
            if (!$accept) {
                $db->execute('UPDATE petitions SET claimed_by = NULL WHERE id = ?', [$id]);
                NotificationService::notify((int) $p['claimed_by'], 'PETITION_CLAIM_REJECTED', "Your claim for {$p['subject_code']} was not confirmed");
                AuditLogger::log(AuditLogger::PETITION, 'petition', $id, ['action' => 'claim_rejected']);
                return;
            }
            $new = PetitionState::for($p['status'])->confirmClaim();
            $db->execute('UPDATE petitions SET status = ?, claim_confirmed_by = ? WHERE id = ?', [$new, $user->id, $id]);
            NotificationService::notify((int) $p['claimed_by'], 'PETITION_CLAIM_CONFIRMED', "You will teach the petition class {$p['subject_code']}");
            AuditLogger::log(AuditLogger::PETITION, 'petition', $id, ['action' => 'claim_confirmed']);
        });
        return self::show($user, $id);
    }

    /**
     * Put the class in the schedule: a section (given, or a new petition section),
     * an offering taught by the confirmed teacher, and its weekly meeting slot.
     * $data: room_id, day_of_week, start_time, end_time, section_id?
     */
    public static function schedule(User $user, int $id, array $data): array
    {
        self::assertManager($user);
        TimeGrid::assertRange($data['start_time'], $data['end_time']);
        self::db()->transaction(function (Database $db) use ($user, $id, $data) {
            $p = self::lockedPetition($id);
            $new = PetitionState::for($p['status'])->schedule();
            $db->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$data['room_id']]);
            $sectionId = !empty($data['section_id']) ? (int) $data['section_id'] : self::petitionSection($db, $p);
            $offeringId = (int) ($db->fetchValue('SELECT id FROM offerings WHERE section_id = ? AND subject_id = ?', [$sectionId, $p['subject_id']]) ?: $db->insert(
                'INSERT INTO offerings (section_id, subject_id, teacher_id, claimed_at, assigned_by) VALUES (?, ?, ?, NOW(), ?)',
                [$sectionId, $p['subject_id'], $p['claimed_by'], $user->id]
            ));
            // Same weekly check as any class: room, teacher and section must be free (§4.6).
            $slot = ['offering_id' => $offeringId, 'day_of_week' => $data['day_of_week'], 'start_time' => $data['start_time'], 'end_time' => $data['end_time'], 'room_id' => $data['room_id']];
            MeetingSlotService::assertWeeklyFree($slot, (int) $p['term_id'], null);
            $slotId = $db->insert(
                "INSERT INTO meeting_slots (offering_id, day_of_week, start_time, end_time, room_id, slot_type) VALUES (?, ?, ?, ?, ?, 'LEC')",
                [$offeringId, $data['day_of_week'], $data['start_time'], $data['end_time'], $data['room_id']]
            );
            MeetingSlotService::afterSave($user, null, $slotId); // dates already booked in that room -> queue
            $db->execute('UPDATE petitions SET status = ?, offering_id = ? WHERE id = ?', [$new, $offeringId, $id]);
            $signers = array_column($db->fetchAll('SELECT student_id FROM petition_signatures WHERE petition_id = ?', [$id]), 'student_id');
            $room = $db->fetchValue('SELECT code FROM rooms WHERE id = ?', [$data['room_id']]);
            NotificationService::notifyMany($signers, 'PETITION_SCHEDULED', "Petition class {$p['subject_code']} is scheduled",
                ScheduleBuilder::dayName((int) $data['day_of_week']) . " {$data['start_time']}–{$data['end_time']}, $room. Send a join request to be enrolled.", "/petitions/$id");
            AuditLogger::log(AuditLogger::PETITION, 'petition', $id, ['action' => 'schedule', 'offering_id' => $offeringId]);
            EventBus::publish('petition.changed', ['id' => $id]); // Observer: weekly event on the shared calendar
        });
        return self::show($user, $id);
    }

    public static function close(User $user, int $id): array
    {
        self::assertManager($user);
        self::move($user, $id, 'close');
        return self::show($user, $id);
    }

    /** Cancel ("low demand"): Program Head, or the creator while nobody else signed. */
    public static function cancel(User $user, int $id, ?string $note): array
    {
        self::db()->transaction(function (Database $db) use ($user, $id, $note) {
            $p = self::lockedPetition($id);
            $creatorAlone = (int) $p['created_by'] === $user->id && self::count($id) <= 1;
            if (!$user->can('petitions.manage') && !$creatorAlone) {
                throw HttpException::forbidden('Only the Program Head can cancel a petition others have signed.');
            }
            $new = PetitionState::for($p['status'])->cancel();
            $db->execute('UPDATE petitions SET status = ?, status_note = ? WHERE id = ?', [$new, $note ?? 'Cancelled – low demand', $id]);
            $signers = array_column($db->fetchAll('SELECT student_id FROM petition_signatures WHERE petition_id = ?', [$id]), 'student_id');
            $tell = array_diff(array_merge($signers, $p['claimed_by'] === null ? [] : [(int) $p['claimed_by']]), [$user->id]);
            NotificationService::notifyMany($tell, 'PETITION_CANCELLED', "Petition {$p['subject_code']} was cancelled", $note ?? 'Low demand.');
            AuditLogger::log(AuditLogger::PETITION, 'petition', $id, ['action' => 'cancel', 'note' => $note]);
        });
        return self::show($user, $id);
    }

    /**
     * Demand dashboard data for one petition: signatures, best slots (Strategy),
     * and an availability heat map (day x hour).
     */
    public static function demand(int $id, int $minutes = 90, ?BestSlotStrategy $strategy = null): array
    {
        $p = self::find($id);
        $rows = self::db()->fetchAll(
            'SELECT s.id AS signature_id, a.day_of_week, a.start_time, a.end_time
               FROM petition_signatures s LEFT JOIN petition_availability a ON a.signature_id = s.id
              WHERE s.petition_id = ?',
            [$id]
        );
        $bySigner = [];
        foreach ($rows as $r) {
            $bySigner[$r['signature_id']] ??= [];
            if ($r['day_of_week'] !== null) {
                $bySigner[$r['signature_id']][] = [(int) $r['day_of_week'], substr($r['start_time'], 0, 5), substr($r['end_time'], 0, 5)];
            }
        }
        $total = count($bySigner);
        $best = ($strategy ?? new MostPetitionersFit())->rank(array_values($bySigner), $minutes);
        foreach ($best as &$b) {
            $b['day_name'] = ScheduleBuilder::dayName($b['day_of_week']);
            $b['label'] = "best slot fits {$b['fits']} of $total";
        }
        unset($b);

        $heat = [];
        foreach ($bySigner as $windows) {
            foreach ($windows as [$d, $from, $to]) {
                for ($h = intdiv(TimeGrid::toMinutes($from), 60); $h * 60 < TimeGrid::toMinutes($to); $h++) {
                    $heat[$d][$h] = ($heat[$d][$h] ?? 0) + 1;
                }
            }
        }
        return [
            'petition_id'  => $id,
            'subject_code' => $p['subject_code'],
            'signatures'   => $total,
            'min_required' => (int) $p['min_required'],
            'class_minutes'=> $minutes,
            'best_slots'   => $best,
            'heat_map'     => $heat,
        ];
    }

    /** Demand per subject across a term (dashboard chart). */
    public static function demandBySubject(?int $termId): array
    {
        $termId ??= (int) (Term::active()['id'] ?? 0);
        $rows = self::db()->fetchAll(
            "SELECT p.id, sub.code AS subject_code, p.status, p.min_required, COUNT(ps.id) AS signatures
               FROM petitions p JOIN subjects sub ON sub.id = p.subject_id
               LEFT JOIN petition_signatures ps ON ps.petition_id = p.id
              WHERE p.term_id = ? AND p.status <> 'CANCELLED'
              GROUP BY p.id ORDER BY signatures DESC",
            [$termId]
        );
        return [
            'term_id'  => $termId,
            'rows'     => $rows,
            'charts'   => ['demand' => ['labels' => array_column($rows, 'subject_code'), 'series' => [
                ['name' => 'Petitioners', 'values' => array_map('intval', array_column($rows, 'signatures'))],
                ['name' => 'Needed', 'values' => array_map('intval', array_column($rows, 'min_required'))],
            ]]],
        ];
    }

    public static function list(User $user, array $q): array
    {
        $where = ['1 = 1'];
        $params = [$user->id];
        foreach (['term_id' => 'p.term_id', 'status' => 'p.status', 'subject_id' => 'p.subject_id', 'kind' => 'p.kind'] as $param => $col) {
            if (!empty($q[$param])) {
                $where[] = "$col = ?";
                $params[] = $q[$param];
            }
        }
        if (($q['mine'] ?? '') === '1') {
            $where[] = 'EXISTS (SELECT 1 FROM petition_signatures x WHERE x.petition_id = p.id AND x.student_id = ?)';
            $params[] = $user->id;
        }
        $rows = self::db()->fetchAll(self::selectSql() . ' WHERE ' . implode(' AND ', $where) . ' GROUP BY p.id ORDER BY p.created_at DESC LIMIT 200', $params);
        return array_map([self::class, 'present'], $rows);
    }

    public static function show(User $user, int $id): array
    {
        $row = self::db()->fetch(self::selectSql() . ' WHERE p.id = ? GROUP BY p.id', [$user->id, $id]) ?? throw HttpException::notFound('Petition');
        $out = self::present($row);
        $out['my_availability'] = self::db()->fetchAll(
            'SELECT a.day_of_week, a.start_time, a.end_time FROM petition_signatures s JOIN petition_availability a ON a.signature_id = s.id WHERE s.petition_id = ? AND s.student_id = ?',
            [$id, $user->id]
        );
        if ($user->can('petitions.manage')) {
            $out['demand'] = self::demand($id);
        }
        return $out;
    }

    // ------------------------------------------------------------------

    private static function addSignature(Database $db, int $petitionId, int $studentId, array $data): void
    {
        $windows = $data['availability'] ?? [];
        if (!is_array($windows) || $windows === []) {
            throw new ValidationException(['availability' => ['Add at least one day and time you can attend.']]);
        }
        $signatureId = $db->insert('INSERT INTO petition_signatures (petition_id, student_id, note) VALUES (?, ?, ?)', [$petitionId, $studentId, $data['note'] ?? null]);
        foreach ($windows as $i => $w) {
            $day = (int) ($w['day_of_week'] ?? 0);
            $from = substr((string) ($w['start_time'] ?? ''), 0, 5);
            $to = substr((string) ($w['end_time'] ?? ''), 0, 5);
            if ($day < 1 || $day > 7) {
                throw new ValidationException(["availability.$i.day_of_week" => ['Use 1 (Monday) to 7 (Sunday).']]);
            }
            TimeGrid::assertRange($from, $to, "availability.$i.start_time", "availability.$i.end_time");
            $db->insert('INSERT INTO petition_availability (signature_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)', [$signatureId, $day, $from, $to]);
        }
    }

    /** Enough students signed -> the current State moves on (OPEN -> THRESHOLD_REACHED; Program Head notified once). */
    private static function checkThreshold(Database $db, int $id): void
    {
        $p = self::find($id);
        if (self::count($id) < (int) $p['min_required']) {
            return;
        }
        // Ask the current State (OPEN -> THRESHOLD_REACHED; already THRESHOLD_REACHED -> stays).
        $new = PetitionState::for($p['status'])->reachThreshold();
        if ($new === $p['status']) {
            return; // already there: no second notification
        }
        $db->execute('UPDATE petitions SET status = ? WHERE id = ?', [$new, $id]);
        NotificationService::notifyMany(self::managerIds(), 'PETITION_THRESHOLD', "Petition {$p['subject_code']} reached {$p['min_required']} petitioners", 'You can open the class now.', "/petitions/$id");
    }

    /** Runs a simple state move ($method on the State object) and stores the result. */
    private static function move(User $user, int $id, string $method, ?callable $after = null): void
    {
        self::db()->transaction(function (Database $db) use ($id, $method, $after) {
            $p = self::lockedPetition($id);
            $new = PetitionState::for($p['status'])->$method();
            $db->execute('UPDATE petitions SET status = ? WHERE id = ?', [$new, $id]);
            AuditLogger::log(AuditLogger::PETITION, 'petition', $id, ['action' => $method, 'status' => $new]);
            if ($after !== null) {
                $after($p);
            }
        });
    }

    /** A dedicated section for a petition class in the petition's term, e.g. PET-IT103-P. */
    private static function petitionSection(Database $db, array $p): int
    {
        $subject = $db->fetch('SELECT code, year_level, pre_elective_id FROM subjects WHERE id = ?', [$p['subject_id']]);
        $year = max(1, min(4, (int) ($subject['year_level'] ?? 1)));
        $pe = $year >= 3 ? $subject['pre_elective_id'] : null;
        if ($year >= 3 && $pe === null) {
            throw new ValidationException(['section_id' => ['This 3rd/4th-year subject has no pre-elective; pick the section to place the class in.']]);
        }
        foreach (range('P', 'Z') as $letter) {
            $code = substr('PET-' . preg_replace('/[^A-Z0-9]/', '', strtoupper($subject['code'])) . '-' . $letter, 0, 20);
            if (!$db->fetchValue('SELECT 1 FROM sections WHERE term_id = ? AND code = ?', [$p['term_id'], $code])) {
                return $db->insert(
                    'INSERT INTO sections (term_id, year_level, pre_elective_id, letter, code) VALUES (?, ?, ?, ?, ?)',
                    [$p['term_id'], $year, $pe, $letter, $code]
                );
            }
        }
        throw HttpException::conflict('No free petition section code left for this subject.', 'NO_SECTION_CODE');
    }

    private static function lockedPetition(int $id): array
    {
        self::db()->fetch('SELECT id FROM petitions WHERE id = ? FOR UPDATE', [$id]) ?? throw HttpException::notFound('Petition');
        return self::find($id);
    }

    private static function find(int $id): array
    {
        return self::db()->fetch(
            'SELECT p.*, sub.code AS subject_code, sub.title AS subject_title FROM petitions p JOIN subjects sub ON sub.id = p.subject_id WHERE p.id = ?',
            [$id]
        ) ?? throw HttpException::notFound('Petition');
    }

    private static function count(int $id): int
    {
        return (int) self::db()->fetchValue('SELECT COUNT(*) FROM petition_signatures WHERE petition_id = ?', [$id]);
    }

    private static function assertStudent(User $user): void
    {
        if (!$user->can('petitions.sign')) {
            throw HttpException::forbidden('Only students can file or sign petitions.');
        }
    }

    private static function assertManager(User $user): void
    {
        if (!$user->can('petitions.manage')) {
            throw HttpException::forbidden('Only the Program Head (or admin) manages petition classes.');
        }
    }

    private static function managerIds(): array
    {
        return array_map('intval', array_column(self::db()->fetchAll("SELECT DISTINCT ur.user_id FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE r.code = 'PROGRAM_HEAD'"), 'user_id'));
    }

    /** The first ? is the viewer's id (for i_signed). */
    private static function selectSql(): string
    {
        return 'SELECT p.*, sub.code AS subject_code, sub.title AS subject_title, t.label AS term_label,
                       COUNT(ps.id) AS signature_count, MAX(ps.student_id = ?) AS i_signed,
                       cu.first_name AS c_first, cu.middle_name AS c_middle, cu.last_name AS c_last, cu.suffix AS c_suffix
                  FROM petitions p
                  JOIN subjects sub ON sub.id = p.subject_id
                  JOIN terms t ON t.id = p.term_id
                  LEFT JOIN petition_signatures ps ON ps.petition_id = p.id
                  LEFT JOIN users cu ON cu.id = p.claimed_by';
    }

    private static function present(array $p): array
    {
        return [
            'id'              => (int) $p['id'],
            'term'            => ['id' => (int) $p['term_id'], 'label' => $p['term_label']],
            'subject'         => ['id' => (int) $p['subject_id'], 'code' => $p['subject_code'], 'title' => $p['subject_title']],
            'kind'            => $p['kind'],
            'status'          => $p['status'],
            'status_note'     => $p['status_note'],
            'signature_count' => (int) $p['signature_count'],
            'min_required'    => (int) $p['min_required'],
            'progress'        => min(100, (int) round(100 * (int) $p['signature_count'] / max(1, (int) $p['min_required']))),
            'i_signed'        => (bool) $p['i_signed'],
            'claimed_by'      => $p['claimed_by'] === null ? null : ['id' => (int) $p['claimed_by'], 'name' => NameFormatter::firstLast(['first_name' => $p['c_first'], 'middle_name' => $p['c_middle'], 'last_name' => $p['c_last'], 'suffix' => $p['c_suffix']])],
            'claim_confirmed' => $p['claim_confirmed_by'] !== null,
            'offering_id'     => $p['offering_id'] === null ? null : (int) $p['offering_id'],
            'created_at'      => $p['created_at'],
        ];
    }
}
