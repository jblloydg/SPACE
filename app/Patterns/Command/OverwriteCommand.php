<?php

declare(strict_types=1);

namespace App\Patterns\Command;

use App\Patterns\Observer\EventBus;
use App\Core\Database;
use App\Core\HttpException;
use App\Domain\User;
use App\Services\AuditLogger;
use App\Services\NotificationService;

/**
 * OverwriteCommand — COMMAND PATTERN (CLAUDE.md §4.9)
 * -----------------------------------------------------------------
 * A teacher takes a slot someone else holds. The whole action is one object:
 *   execute(): mark the old booking OVERWRITTEN (or the class occurrence, by
 *              storing the row), give the slot to the new person, store the
 *              overwrite row, notify Reserved, write the audit log.
 *   undo():    give the slot back to Reserved and cancel what execute() created.
 *
 * Because the command is stored (table `overwrites`), it can be undone later —
 * but ONLY by the person who overwrote (Scheduled) or the original holder
 * (Reserved); never the Program Head (leader's decision, Dec 5 2026).
 *
 * Callers run it inside a transaction that already locked the room row.
 */
final class OverwriteCommand implements Command
{
    private Database $db;

    /**
     * $spec keys:
     *   target_type 'RESERVATION'|'CLASS', source 'MANUAL'|'ATTENDANCE',
     *   reservation_id?, meeting_slot_id?, date, room_id, start_time, end_time,
     *   reserved_by (int|null), scheduled_by (int), reason,
     *   previous_overwrite_id?, attendance_session_id?,
     *   new_reservation? {type, purpose, offering_id?, section_id?}  -> booking made for scheduled_by
     *   use_reservation_id?                                          -> an existing request becomes the holder
     */
    public function __construct(private array $spec, private ?int $id = null)
    {
        $this->db = Database::getInstance();
    }

    /** Re-creates the command from its stored row (to undo it). */
    public static function load(int $overwriteId): self
    {
        $row = Database::getInstance()->fetch('SELECT * FROM overwrites WHERE id = ?', [$overwriteId])
            ?? throw HttpException::notFound('Overwrite');
        return new self($row, (int) $row['id']);
    }

    public function execute(): array
    {
        $s = $this->spec;

        // 1. The booking that held the slot is now OVERWRITTEN (history keeps it).
        if ($s['target_type'] === 'RESERVATION') {
            $this->db->execute(
                "UPDATE reservations SET status = 'OVERWRITTEN' WHERE id = ? AND status IN ('PENDING','APPROVED')",
                [$s['reservation_id']]
            );
        }

        // 2. The new person holds the slot ("Scheduled · name").
        $newReservationId = null;
        if (!empty($s['use_reservation_id'])) {
            $newReservationId = (int) $s['use_reservation_id'];
            $this->db->execute(
                "UPDATE reservations SET status = 'APPROVED', source = 'OVERWRITE', decided_by = ?, decided_at = NOW() WHERE id = ?",
                [$s['reserved_by'] ?? $s['scheduled_by'], $newReservationId]
            );
        } elseif (!empty($s['new_reservation'])) {
            $n = $s['new_reservation'];
            $newReservationId = $this->db->insert(
                "INSERT INTO reservations (room_id, type, reservation_date, start_time, end_time, requested_by, purpose,
                                           offering_id, section_id, source, status, decided_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'OVERWRITE', 'APPROVED', NOW())",
                [$s['room_id'], $n['type'], $s['date'], $s['start_time'], $s['end_time'], $s['scheduled_by'],
                 $n['purpose'], $n['offering_id'] ?? null, $n['section_id'] ?? null]
            );
        }

        // 3. Store the command itself.
        $this->id = $this->db->insert(
            'INSERT INTO overwrites (target_type, source, reservation_id, meeting_slot_id, overwrite_date, room_id,
                                     start_time, end_time, reserved_by, scheduled_by, new_reservation_id,
                                     attendance_session_id, previous_overwrite_id, reason)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$s['target_type'], $s['source'], $s['reservation_id'] ?? null, $s['meeting_slot_id'] ?? null, $s['date'],
             $s['room_id'], $s['start_time'], $s['end_time'], $s['reserved_by'] ?? null, $s['scheduled_by'],
             $newReservationId, $s['attendance_session_id'] ?? null, $s['previous_overwrite_id'] ?? null, $s['reason']]
        );

        // 4. Reserved is told (and the previous Scheduled person, in a chain).
        $who = $this->db->fetchValue("SELECT CONCAT(first_name, ' ', last_name) FROM users WHERE id = ?", [$s['scheduled_by']]);
        $room = $this->db->fetchValue('SELECT code FROM rooms WHERE id = ?', [$s['room_id']]);
        $when = "{$s['date']} " . substr((string) $s['start_time'], 0, 5) . '–' . substr((string) $s['end_time'], 0, 5);
        $notify = [$s['reserved_by'] ?? null];
        if (!empty($s['previous_overwrite_id'])) {
            $notify[] = (int) $this->db->fetchValue('SELECT scheduled_by FROM overwrites WHERE id = ?', [$s['previous_overwrite_id']]);
        }
        NotificationService::notifyMany(
            array_filter($notify, static fn ($id) => $id !== null && (int) $id !== (int) $s['scheduled_by']),
            'OVERWRITE',
            "Room $room was overwritten",
            "Scheduled · $who took $room on $when. Reason: {$s['reason']}. You can undo it from your overwrites.",
            "/overwrites/{$this->id}"
        );

        // 5. Audit trail (same transaction).
        AuditLogger::log(AuditLogger::SLOT_OVERWRITE, 'overwrite', $this->id, [
            'source' => $s['source'], 'target' => $s['target_type'], 'room_id' => $s['room_id'], 'date' => $s['date'],
            'reserved_by' => $s['reserved_by'] ?? null, 'previous' => $s['previous_overwrite_id'] ?? null,
        ], (int) $s['scheduled_by']);
        // 6. Observer: shared calendar follows (old booking off, new booking on) after commit.
        $o = $this->db->fetch('SELECT * FROM overwrites WHERE id = ?', [$this->id]);
        EventBus::publish('reservation.changed', ['ids' => array_filter([$o['reservation_id'], $o['new_reservation_id']])]);

        return $o;
    }

    public function undo(User $by, ?string $note = null): array
    {
        $o = $this->db->fetch('SELECT * FROM overwrites WHERE id = ? FOR UPDATE', [$this->id])
            ?? throw HttpException::notFound('Overwrite');
        if ($o['status'] !== 'ACTIVE') {
            throw HttpException::conflict('This overwrite was already undone.', 'ALREADY_UNDONE');
        }
        $allowed = [(int) $o['scheduled_by'], (int) ($o['reserved_by'] ?? 0)];
        if (!in_array($by->id, $allowed, true)) {
            throw HttpException::forbidden('Only the person who overwrote (Scheduled) or the original holder (Reserved) can undo this.');
        }
        // A later overwrite in the chain must be undone first.
        if ($this->db->fetchValue("SELECT 1 FROM overwrites WHERE previous_overwrite_id = ? AND status = 'ACTIVE'", [$o['id']])) {
            throw HttpException::conflict('A newer overwrite follows this one. Undo that one first.', 'CHAIN_NOT_LAST');
        }

        // Cancel what execute() created, then give the slot back.
        if ($o['new_reservation_id'] !== null) {
            $this->db->execute(
                "UPDATE reservations SET status = 'CANCELLED', cancelled_by = ?, cancel_reason = 'Overwrite undone'
                  WHERE id = ? AND status IN ('PENDING','APPROVED')",
                [$by->id, $o['new_reservation_id']]
            );
        }
        if ($o['target_type'] === 'RESERVATION' && $o['reservation_id'] !== null) {
            // Back to what it was: a request that was never decided (decided_at NULL)
            // returns as PENDING, so an undo never skips the Program Head's approval.
            $this->db->execute(
                "UPDATE reservations SET status = IF(decided_at IS NULL, 'PENDING', 'APPROVED') WHERE id = ? AND status = 'OVERWRITTEN'",
                [$o['reservation_id']]
            );
        }
        $this->db->execute(
            "UPDATE overwrites SET status = 'UNDONE', undone_by = ?, undone_at = NOW(), undo_note = ? WHERE id = ?",
            [$by->id, $note === null ? null : mb_substr($note, 0, 255), $o['id']]
        );

        // Who gets the slot back: the previous Scheduled person in a chain, else Reserved.
        $backTo = $o['previous_overwrite_id'] !== null
            ? (int) $this->db->fetchValue('SELECT scheduled_by FROM overwrites WHERE id = ?', [$o['previous_overwrite_id']])
            : ($o['reserved_by'] === null ? null : (int) $o['reserved_by']);
        $backLabel = $o['previous_overwrite_id'] !== null ? 'the previous Scheduled holder' : 'Reserved';
        $room = $this->db->fetchValue('SELECT code FROM rooms WHERE id = ?', [$o['room_id']]);
        $tell = array_unique(array_filter([
            $by->id === (int) $o['scheduled_by'] ? null : (int) $o['scheduled_by'],
            $o['reserved_by'] === null || $by->id === (int) $o['reserved_by'] ? null : (int) $o['reserved_by'],
            $backTo === $by->id ? null : $backTo,
        ]));
        NotificationService::notifyMany(
            $tell,
            'OVERWRITE_UNDONE',
            "Overwrite of $room was undone",
            "The slot on {$o['overwrite_date']} " . substr($o['start_time'], 0, 5) . " is back with $backLabel." . ($note ? " Note: $note" : ''),
            "/overwrites/{$o['id']}"
        );
        AuditLogger::log(AuditLogger::OVERWRITE_UNDO, 'overwrite', (int) $o['id'], ['note' => $note]);
        EventBus::publish('reservation.changed', ['ids' => array_filter([$o['reservation_id'], $o['new_reservation_id']])]);

        return $this->db->fetch('SELECT * FROM overwrites WHERE id = ?', [$o['id']]);
    }
}
