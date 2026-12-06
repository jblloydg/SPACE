<?php

declare(strict_types=1);

namespace App\Services;

use App\Patterns\Observer\EventBus;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Domain\User;
use App\Patterns\State\Reservation\ReservationState;
use App\Patterns\Strategy\ReservationType\ReservationType;
use App\Patterns\Strategy\ReservationType\ReservationTypes;
use DateTimeImmutable;

/**
 * ReservationService — FACADE PATTERN (CLAUDE.md §9)
 * -----------------------------------------------------------------
 * One simple entry point hides the many steps of booking a room:
 *   validate (type Strategy + booking rules + 15-min grid)
 *   -> lock (SELECT … FOR UPDATE on the room, slot_locks)
 *   -> conflict checks (Strategy: room / teacher / section, blocked dates)
 *   -> save (status from the type: APPROVED or PENDING)
 *   -> notify -> audit log
 * Status changes go through the State classes; freed slots go to the queue.
 */
final class ReservationService
{
    private static function db(): Database
    {
        return Database::getInstance();
    }

    /**
     * Dry run for the booking form: conflicts + suggestions, nothing saved.
     * Returns {ok_to_book, needs_approval, conflicts[], suggestions[], can_queue, can_overwrite}.
     */
    public static function check(User $user, array $data): array
    {
        [$type, $req] = self::prepare($user, $data);
        $conflicts = self::conflicts($type, $user, $req);
        return self::verdict($type, $user, $req, $conflicts);
    }

    /** Book a room. 409 CONFLICT (with suggestions) when it is taken. */
    public static function create(User $user, array $data): array
    {
        if (!empty($data['on_overwrite_id'])) {
            return self::requestOnOverwrite($user, $data);
        }
        [$type, $req] = self::prepare($user, $data);

        $id = self::db()->transaction(function (Database $db) use ($user, $data, $type, $req) {
            // First come, first served: whoever locks the room row first wins;
            // anyone else waits here until this transaction ends (§4.10).
            $db->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$req['room_id']]);
            LockService::assertNotHeldByOther(LockService::roomKey($req['room_id'], $req['date']), $user);

            $conflicts = self::conflicts($type, $user, $req);
            if ($conflicts !== []) {
                $v = self::verdict($type, $user, $req, $conflicts);
                throw HttpException::conflict('The room, teacher or section is not free at that time.', 'BOOKING_CONFLICT', [
                    'conflicts' => $v['conflicts'], 'suggestions' => $v['suggestions'],
                    'can_queue' => $v['can_queue'], 'can_overwrite' => $v['can_overwrite'],
                ]);
            }

            $status = $type->needsApproval($user) ? 'PENDING' : 'APPROVED';
            $id = $db->insert(
                "INSERT INTO reservations (room_id, type, reservation_date, start_time, end_time, requested_by, purpose,
                                           offering_id, section_id, source, status, decided_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'DIRECT', ?, ?)",
                [$req['room_id'], $type->code(), $req['date'], $req['start_time'], $req['end_time'], $user->id,
                 $data['purpose'], $req['offering_id'], $req['section_id'], $status, $status === 'APPROVED' ? date('Y-m-d H:i:s') : null]
            );
            EventBus::publish('reservation.changed', ['ids' => [$id]]); // approved straight away -> shared calendar
            LockService::release(LockService::roomKey($req['room_id'], $req['date']), $user);

            if ($status === 'PENDING') {
                NotificationService::notifyMany(self::approverIds(), 'RESERVATION_PENDING', 'Room request waiting for approval',
                    "{$type->label()} · {$req['date']} {$req['start_time']}–{$req['end_time']}: {$data['purpose']}", "/reservations/$id");
            }
            AuditLogger::log(AuditLogger::RESERVATION, 'reservation', $id, ['type' => $type->code(), 'status' => $status, 'room_id' => $req['room_id'], 'date' => $req['date']]);
            return $id;
        });
        return self::show($user, $id);
    }

    /** Program Head (or admin) approves; on an overwritten slot, the Scheduled person accepts. */
    public static function approve(User $user, int $id, ?string $note): array
    {
        self::db()->transaction(function (Database $db) use ($user, $id, $note) {
            $res = self::lockedRow($id);
            if ($res['on_overwrite_id'] !== null) {
                $previous = $db->fetch('SELECT * FROM overwrites WHERE id = ?', [$res['on_overwrite_id']]);
                if ($previous === null || (int) $previous['scheduled_by'] !== $user->id) {
                    throw HttpException::forbidden('Only the person who now holds this slot (Scheduled) can accept a request on it.');
                }
                if ($previous['status'] !== 'ACTIVE') {
                    throw HttpException::conflict('That overwrite is no longer active.', 'NOT_ACTIVE');
                }
                ReservationState::for($res['status'])->approve(); // must still be PENDING
                self::assertNotStarted($res, 'accepted');
                OverwriteService::acceptRequest($res, $previous);
                return;
            }
            self::assertApprover($user);
            $new = ReservationState::for($res['status'])->approve();
            self::assertNotStarted($res, 'approved');
            // The room must still be free when it is approved.
            $type = ReservationTypes::for($res['type']);
            $requester = \App\Domain\UserFactory::fromId((int) $res['requested_by']);
            $req = self::reqFromRow($res);
            if ($requester !== null && ($conflicts = self::conflicts($type, $requester, $req)) !== []) {
                throw HttpException::conflict('The slot is no longer free; reject this request instead.', 'BOOKING_CONFLICT', ['conflicts' => $conflicts]);
            }
            $db->execute('UPDATE reservations SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?', [$new, $user->id, $note, $id]);
            NotificationService::notify((int) $res['requested_by'], 'RESERVATION_APPROVED', 'Room request approved',
                "{$res['purpose']} · {$res['reservation_date']} " . substr($res['start_time'], 0, 5), "/reservations/$id");
            AuditLogger::log(AuditLogger::APPROVAL, 'reservation', $id, ['decision' => 'APPROVED', 'note' => $note]);
            // Observer: the approved booking goes on the shared IT calendar (after commit).
            EventBus::publish('reservation.changed', ['ids' => [$id]]);
        });
        return self::show($user, $id);
    }

    public static function reject(User $user, int $id, ?string $note): array
    {
        self::db()->transaction(function (Database $db) use ($user, $id, $note) {
            $res = self::lockedRow($id);
            if ($res['on_overwrite_id'] !== null) {
                $holder = (int) $db->fetchValue('SELECT scheduled_by FROM overwrites WHERE id = ?', [$res['on_overwrite_id']]);
                if ($holder !== $user->id) {
                    throw HttpException::forbidden('Only the person who now holds this slot (Scheduled) can decline a request on it.');
                }
            } else {
                self::assertApprover($user);
            }
            $new = ReservationState::for($res['status'])->reject();
            $db->execute('UPDATE reservations SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?', [$new, $user->id, $note, $id]);
            NotificationService::notify((int) $res['requested_by'], 'RESERVATION_REJECTED', 'Room request declined',
                "{$res['purpose']}" . ($note ? " — $note" : ''), "/reservations/$id");
            AuditLogger::log(AuditLogger::APPROVAL, 'reservation', $id, ['decision' => 'REJECTED', 'note' => $note]);
            EventBus::publish('reservation.changed', ['ids' => [$id]]);
            // A PENDING request keeps the room busy (OccupancyService), so declining
            // it frees the slot: the first person waiting in the queue gets it.
            if ($res['on_overwrite_id'] === null) {
                QueueService::promote((int) $res['room_id'], $res['reservation_date']);
            }
        });
        return self::show($user, $id);
    }

    /** The requester (or admin) cancels. The freed slot goes to the first person in the queue. */
    public static function cancel(User $user, int $id, ?string $reason): array
    {
        self::db()->transaction(function (Database $db) use ($user, $id, $reason) {
            $res = self::lockedRow($id);
            if ((int) $res['requested_by'] !== $user->id && !$user->isAdmin()) {
                throw HttpException::forbidden('Only the person who booked can cancel this.');
            }
            if (OverwriteService::activeOverwriteHolding($id) !== null) {
                throw HttpException::conflict('This slot came from an overwrite. Undo the overwrite instead, so it goes back to Reserved.', 'USE_UNDO');
            }
            $new = ReservationState::for($res['status'])->cancel();
            $db->execute('UPDATE reservations SET status = ?, cancelled_by = ?, cancel_reason = ? WHERE id = ?', [$new, $user->id, $reason, $id]);
            AuditLogger::log(AuditLogger::RESERVATION_STATE, 'reservation', $id, ['status' => $new, 'reason' => $reason]);
            EventBus::publish('reservation.changed', ['ids' => [$id]]); // off the shared calendar
            QueueService::promote((int) $res['room_id'], $res['reservation_date']);
        });
        return self::show($user, $id);
    }

    /** Only the purpose can change; times/rooms = cancel and book again (keeps the queue fair). */
    public static function update(User $user, int $id, array $data): array
    {
        $res = self::db()->fetch('SELECT * FROM reservations WHERE id = ?', [$id]) ?? throw HttpException::notFound('Reservation');
        if ((int) $res['requested_by'] !== $user->id && !$user->isAdmin()) {
            throw HttpException::forbidden('Only the person who booked can edit this.');
        }
        if (!ReservationState::for($res['status'])->isActive()) {
            throw HttpException::conflict('Only an active booking can be edited.', 'NOT_ACTIVE');
        }
        if (isset($data['purpose'])) {
            self::db()->execute('UPDATE reservations SET purpose = ? WHERE id = ?', [$data['purpose'], $id]);
            EventBus::publish('reservation.changed', ['ids' => [$id]]); // the calendar shows the purpose
        }
        return self::show($user, $id);
    }

    /**
     * Past approved bookings become COMPLETED. The target status comes from the
     * State classes (APPROVED -> complete() -> COMPLETED), done as one UPDATE.
     * Called by lists/show and by HousekeepingService once a minute.
     */
    public static function completePast(): int
    {
        $completed = ReservationState::for('APPROVED')->complete();
        return self::db()->execute(
            "UPDATE reservations SET status = ?
              WHERE status = 'APPROVED' AND (reservation_date < CURDATE() OR (reservation_date = CURDATE() AND end_time <= CURTIME()))",
            [$completed]
        );
    }

    /** One booking with names, labels and the overwrite chain when it has one. */
    public static function show(User $user, int $id): array
    {
        self::completePast();
        $row = self::db()->fetch(self::selectSql() . ' WHERE r.id = ?', [$id]) ?? throw HttpException::notFound('Reservation');
        $row = self::present($row);
        $overwrite = self::db()->fetch('SELECT id FROM overwrites WHERE reservation_id = ? OR new_reservation_id = ? ORDER BY id DESC LIMIT 1', [$id, $id]);
        $row['overwrite_chain'] = $overwrite === null ? null : OverwriteService::chain((int) $overwrite['id']);
        $row['can'] = [
            'approve'   => $row['status'] === 'PENDING' && ($row['on_overwrite_id'] === null ? $user->can('reservations.approve') : self::scheduledOf((int) $row['on_overwrite_id']) === $user->id),
            'cancel'    => in_array($row['status'], ['PENDING', 'APPROVED'], true) && ((int) $row['requested_by'] === $user->id || $user->isAdmin()),
            'overwrite' => in_array($row['status'], ['PENDING', 'APPROVED'], true) && $user->can('reservations.overwrite') && (int) $row['requested_by'] !== $user->id && $row['source'] !== 'OVERWRITE',
            'request'   => $row['source'] === 'OVERWRITE' && $row['status'] === 'APPROVED' && (int) $row['requested_by'] !== $user->id,
        ];
        return $row;
    }

    /** List with scope: own bookings; approvers also see pending ones; admin sees all. */
    public static function list(User $user, array $q): array
    {
        self::completePast();
        $where = [];
        $params = [];
        if (($q['mine'] ?? '') === '1' || (!$user->isAdmin() && !$user->can('reservations.approve') && !$user->can('rooms.view'))) {
            $where[] = 'r.requested_by = ?';
            $params[] = $user->id;
        } elseif (($q['pending_approval'] ?? '') === '1') {
            $where[] = "r.status = 'PENDING'";
            // Too late to decide once the booking has started (approve() refuses it).
            $where[] = '(r.reservation_date > CURDATE() OR (r.reservation_date = CURDATE() AND r.start_time > CURTIME()))';
            if (!$user->can('reservations.approve')) {
                $where[] = 'r.on_overwrite_id IN (SELECT id FROM overwrites WHERE scheduled_by = ?)';
                $params[] = $user->id;
            } else {
                $where[] = '(r.on_overwrite_id IS NULL OR r.on_overwrite_id IN (SELECT id FROM overwrites WHERE scheduled_by = ?))';
                $params[] = $user->id;
            }
        }
        foreach (['status' => 'r.status', 'type' => 'r.type', 'room_id' => 'r.room_id', 'date' => 'r.reservation_date', 'section_id' => 'r.section_id'] as $param => $col) {
            if (!empty($q[$param])) {
                $where[] = "$col = ?";
                $params[] = $q[$param];
            }
        }
        if (!empty($q['date_from'])) {
            $where[] = 'r.reservation_date >= ?';
            $params[] = $q['date_from'];
        }
        if (!empty($q['date_to'])) {
            $where[] = 'r.reservation_date <= ?';
            $params[] = $q['date_to'];
        }
        $perPage = min(100, max(1, (int) ($q['per_page'] ?? 25)));
        $page = max(1, (int) ($q['page'] ?? 1));
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int) self::db()->fetchValue('SELECT COUNT(*) FROM reservations r' . $whereSql, $params);
        $rows = self::db()->fetchAll(self::selectSql() . $whereSql . ' ORDER BY r.reservation_date DESC, r.start_time DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage), $params);
        return [array_map([self::class, 'present'], $rows), ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'total_pages' => (int) ceil($total / $perPage)]];
    }

    // ------------------------------------------------------------------
    // Building blocks (also used by QueueService)
    // ------------------------------------------------------------------

    /**
     * Validates a booking request and returns [typeStrategy, normalized request].
     * Request keys: room_id, date, start_time, end_time, teacher_id, section_id, offering_id.
     */
    public static function prepare(User $user, array $data, bool $forQueue = false): array
    {
        $type = ReservationTypes::for((string) ($data['type'] ?? ''));
        if (!$user->can('reservations.create') || !$type->allowedFor($user)) {
            throw HttpException::forbidden("Your role cannot book a {$type->label()}.");
        }
        $type->validate($user, $data);

        $room = self::db()->fetch('SELECT * FROM rooms WHERE id = ?', [$data['room_id']]);
        if ($room === null || $room['deleted_at'] !== null || !(int) $room['is_active']) {
            throw new ValidationException(['room_id' => ['This room is not available for booking.']]);
        }
        TimeGrid::assertRange($data['start_time'], $data['end_time']);
        self::assertBookingRules($data['date'], $data['start_time'], $data['end_time'], $forQueue);

        $offering = empty($data['offering_id']) ? null
            : self::db()->fetch('SELECT id, section_id, teacher_id FROM offerings WHERE id = ?', [$data['offering_id']]);
        $req = [
            'room_id'     => (int) $room['id'],
            'date'        => $data['date'],
            'start_time'  => substr($data['start_time'], 0, 5),
            'end_time'    => substr($data['end_time'], 0, 5),
            'offering_id' => $offering === null ? null : (int) $offering['id'],
            'section_id'  => !empty($data['section_id']) ? (int) $data['section_id'] : ($offering === null ? null : (int) $offering['section_id']),
            'teacher_id'  => $user->hasRole('FACULTY') ? $user->id : null,
            'ignore_reservation_ids' => $data['ignore_reservation_ids'] ?? [],
        ];
        return [$type, $req];
    }

    /** Runs the type's conflict strategies + the blocked-date rule. */
    public static function conflicts(ReservationType $type, User $user, array $req): array
    {
        $found = [];
        $block = OccupancyService::blockFor(OccupancyService::blocksOn($req['date']), $req['room_id'], $req['end_time']);
        if ($block !== null) {
            $found[] = ['check' => 'BLOCKED_DATE', 'kind' => 'BLOCKED', 'label' => $block['name'], 'type' => $block['type'], 'start_time' => $block['start_time'], 'end_time' => null];
        }
        foreach ($type->checks($user) as $check) {
            array_push($found, ...$check->check($req));
        }
        return $found;
    }

    /** Booking rules from the admin settings: lead time, longest booking, not in the past. */
    private static function assertBookingRules(string $date, string $start, string $end, bool $forQueue): void
    {
        $startAt = strtotime("$date $start");
        $lead = SettingsService::int('booking_min_lead_minutes', 30);
        if (!$forQueue && $startAt < time() + $lead * 60) {
            throw new ValidationException(['start_time' => ["Book at least $lead minutes ahead."]]);
        }
        $max = SettingsService::int('booking_max_minutes', 300);
        if (TimeGrid::toMinutes($end) - TimeGrid::toMinutes($start) > $max) {
            throw new ValidationException(['end_time' => ["A booking can be at most $max minutes long."]]);
        }
    }

    /** Conflicts + smart alternatives (§4.6 should-have): other free rooms, later free times. */
    private static function verdict(ReservationType $type, User $user, array $req, array $conflicts): array
    {
        $blocked = array_filter($conflicts, static fn ($c) => $c['kind'] === 'BLOCKED');
        $roomOnly = array_filter($conflicts, static fn ($c) => $c['check'] === 'ROOM');
        // Anything except a slot held through an active overwrite can be overwritten
        // (that one needs a new request on it instead, §4.9).
        $overwritable = array_values(array_filter($roomOnly, static fn ($c) => !empty($c['overwritable'])));
        return [
            'ok_to_book'     => $conflicts === [],
            'needs_approval' => $type->needsApproval($user),
            'conflicts'      => $conflicts,
            'suggestions'    => $conflicts === [] ? [] : self::suggestions($type, $user, $req),
            'can_queue'      => $blocked === [] && $roomOnly !== [] && count($roomOnly) === count($conflicts),
            'can_overwrite'  => $blocked === [] && $user->can('reservations.overwrite') && $overwritable !== [] && count($overwritable) === count($roomOnly),
        ];
    }

    private static function suggestions(ReservationType $type, User $user, array $req): array
    {
        $out = [];
        // 1) Other rooms free at the same time.
        $rooms = self::db()->fetchAll('SELECT id, code, name, capacity FROM rooms WHERE is_active = 1 AND deleted_at IS NULL AND id <> ? ORDER BY code', [$req['room_id']]);
        foreach ($rooms as $room) {
            $try = ['room_id' => (int) $room['id']] + $req;
            if (self::conflicts($type, $user, $try) === []) {
                $out[] = ['room_id' => (int) $room['id'], 'room_code' => $room['code'], 'date' => $req['date'], 'start_time' => $req['start_time'], 'end_time' => $req['end_time'], 'why' => 'Other free room, same time'];
                if (count($out) >= 3) {
                    break;
                }
            }
        }
        // 2) Same room, next free start on the grid (same length, same day).
        $length = TimeGrid::toMinutes($req['end_time']) - TimeGrid::toMinutes($req['start_time']);
        for ($m = TimeGrid::toMinutes($req['start_time']) + TimeGrid::STEP_MINUTES; $m + $length <= TimeGrid::toMinutes(TimeGrid::dayEnd()); $m += TimeGrid::STEP_MINUTES) {
            $try = ['start_time' => TimeGrid::fromMinutes($m), 'end_time' => TimeGrid::fromMinutes($m + $length)] + $req;
            if (self::conflicts($type, $user, $try) === []) {
                $code = self::db()->fetchValue('SELECT code FROM rooms WHERE id = ?', [$req['room_id']]);
                $out[] = ['room_id' => (int) $req['room_id'], 'room_code' => $code, 'date' => $req['date'], 'start_time' => $try['start_time'], 'end_time' => $try['end_time'], 'why' => 'Same room, later time'];
                break;
            }
        }
        return $out;
    }

    /**
     * A new request on an overwritten slot (§4.9): the slot is copied from the
     * overwrite; it waits (PENDING) until the Scheduled person accepts it.
     */
    private static function requestOnOverwrite(User $user, array $data): array
    {
        if (!$user->can('reservations.overwrite')) {
            throw HttpException::forbidden('Only teachers can request an overwritten slot.');
        }
        $id = self::db()->transaction(function (Database $db) use ($user, $data) {
            $o = $db->fetch('SELECT * FROM overwrites WHERE id = ?', [$data['on_overwrite_id']]) ?? throw HttpException::notFound('Overwrite');
            if ($o['status'] !== 'ACTIVE' || $o['new_reservation_id'] === null) {
                throw HttpException::conflict('That overwrite is not active, so the slot can be booked or overwritten normally.', 'NOT_ACTIVE');
            }
            if ((int) $o['scheduled_by'] === $user->id) {
                throw HttpException::conflict('You already hold this slot.', 'OWN_SLOT');
            }
            self::assertNotStarted(['reservation_date' => $o['overwrite_date'], 'start_time' => $o['start_time']], 'requested');
            $db->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$o['room_id']]);
            if ($db->fetchValue("SELECT 1 FROM reservations WHERE on_overwrite_id = ? AND requested_by = ? AND status = 'PENDING'", [$o['id'], $user->id])) {
                throw HttpException::conflict('You already sent a request on this slot.', 'DUPLICATE_REQUEST');
            }
            $type = ReservationTypes::for((string) ($data['type'] ?? 'SPECIAL'));
            if (!$type->allowedFor($user)) {
                throw HttpException::forbidden("Your role cannot book a {$type->label()}.");
            }
            $id = $db->insert(
                "INSERT INTO reservations (room_id, type, reservation_date, start_time, end_time, requested_by, purpose, offering_id, on_overwrite_id, source, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'DIRECT', 'PENDING')",
                [$o['room_id'], $type->code(), $o['overwrite_date'], $o['start_time'], $o['end_time'], $user->id, $data['purpose'], $data['offering_id'] ?? null, $o['id']]
            );
            NotificationService::notify((int) $o['scheduled_by'], 'OVERWRITE_REQUEST', 'Someone asks for your overwritten slot',
                "{$data['purpose']} — accept or decline it in your requests.", "/reservations/$id");
            AuditLogger::log(AuditLogger::RESERVATION, 'reservation', $id, ['on_overwrite_id' => (int) $o['id']]);
            return $id;
        });
        return self::show($user, $id);
    }

    private static function lockedRow(int $id): array
    {
        $roomId = self::db()->fetchValue('SELECT room_id FROM reservations WHERE id = ?', [$id]) ?? throw HttpException::notFound('Reservation');
        self::db()->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$roomId]);
        return self::db()->fetch('SELECT * FROM reservations WHERE id = ? FOR UPDATE', [$id]);
    }

    private static function reqFromRow(array $r): array
    {
        return [
            'room_id' => (int) $r['room_id'], 'date' => $r['reservation_date'],
            'start_time' => substr($r['start_time'], 0, 5), 'end_time' => substr($r['end_time'], 0, 5),
            'offering_id' => $r['offering_id'] === null ? null : (int) $r['offering_id'],
            'section_id' => $r['section_id'] === null ? null : (int) $r['section_id'],
            'teacher_id' => (int) $r['requested_by'], 'ignore_reservation_ids' => [(int) $r['id']],
        ];
    }

    /** 409 TOO_LATE once the booking's start time has passed. */
    public static function assertNotStarted(array $res, string $verb): void
    {
        if (strtotime($res['reservation_date'] . ' ' . substr((string) $res['start_time'], 0, 5)) <= time()) {
            throw HttpException::conflict("This slot has already started, so it can no longer be $verb.", 'TOO_LATE');
        }
    }

    private static function assertApprover(User $user): void
    {
        if (!$user->can('reservations.approve')) {
            throw HttpException::forbidden('Only the Program Head (or admin) approves room requests.');
        }
    }

    /** Everyone who can approve room requests (Program Heads). */
    private static function approverIds(): array
    {
        return array_map('intval', array_column(self::db()->fetchAll(
            "SELECT DISTINCT ur.user_id FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE r.code = 'PROGRAM_HEAD'"
        ), 'user_id'));
    }

    private static function scheduledOf(int $overwriteId): int
    {
        return (int) self::db()->fetchValue('SELECT scheduled_by FROM overwrites WHERE id = ?', [$overwriteId]);
    }

    private static function selectSql(): string
    {
        return 'SELECT r.*, rm.room_no, rm.code AS room_code, rm.name AS room_name,
                       u.first_name, u.middle_name, u.last_name, u.suffix,
                       s.code AS section_code, sub.code AS subject_code
                  FROM reservations r
                  JOIN rooms rm ON rm.id = r.room_id
                  JOIN users u ON u.id = r.requested_by
                  LEFT JOIN sections s ON s.id = r.section_id
                  LEFT JOIN offerings o ON o.id = r.offering_id
                  LEFT JOIN subjects sub ON sub.id = o.subject_id';
    }

    public static function present(array $r): array
    {
        $name = NameFormatter::firstLast($r);
        return [
            'id'               => (int) $r['id'],
            'type'             => $r['type'],
            'type_label'       => ReservationTypes::for($r['type'])->label(),
            'room'             => ['id' => (int) $r['room_id'], 'room_no' => $r['room_no'], 'code' => $r['room_code'], 'name' => $r['room_name']],
            'date'             => $r['reservation_date'],
            'start_time'       => substr($r['start_time'], 0, 5),
            'end_time'         => substr($r['end_time'], 0, 5),
            'purpose'          => $r['purpose'],
            'offering_id'      => $r['offering_id'] === null ? null : (int) $r['offering_id'],
            'subject_code'     => $r['subject_code'],
            'section_id'       => $r['section_id'] === null ? null : (int) $r['section_id'],
            'section_code'     => $r['section_code'],
            'requested_by'     => (int) $r['requested_by'],
            'holder'           => ['id' => (int) $r['requested_by'], 'name' => $name],
            'source'           => $r['source'],
            'holder_label'     => ($r['source'] === 'DIRECT' ? 'Reserved' : 'Scheduled') . ' · ' . $name,
            'on_overwrite_id'  => $r['on_overwrite_id'] === null ? null : (int) $r['on_overwrite_id'],
            'status'           => $r['status'],
            'decided_by'       => $r['decided_by'] === null ? null : (int) $r['decided_by'],
            'decided_at'       => $r['decided_at'],
            'decision_note'    => $r['decision_note'],
            'cancel_reason'    => $r['cancel_reason'],
            'created_at'       => $r['created_at'],
        ];
    }

    /** Monday of the week that contains $date. */
    public static function monday(string $date): string
    {
        $d = new DateTimeImmutable($date);
        return $d->modify('-' . ((int) $d->format('N') - 1) . ' days')->format('Y-m-d');
    }
}
