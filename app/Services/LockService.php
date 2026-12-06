<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Domain\User;

/**
 * Slot locks: "[Name] is claiming this room…" (CLAUDE.md §4.10).
 *
 * Opening a claim / overwrite / booking form calls take(): the first person
 * gets the lock for a few seconds (setting slot_lock_seconds, default 90).
 * Everyone else sees who holds it (status()) and is refused (423 LOCKED) until
 * it is released or expires — an abandoned attempt can never block a slot.
 *
 * Keys: "room:{roomId}:{date}" for rooms, "offering:{id}" for claims.
 * The real "first come, first served" guarantee is the row lock taken inside
 * ReservationService's transaction (SELECT … FOR UPDATE on the room).
 */
final class LockService
{
    public static function roomKey(int $roomId, string $date): string
    {
        return "room:$roomId:$date";
    }

    public static function offeringKey(int $offeringId): string
    {
        return "offering:$offeringId";
    }

    /** Takes (or renews) the lock; 423 if someone else holds it. */
    public static function take(string $key, string $action, User $user): array
    {
        $db = Database::getInstance();
        $seconds = SettingsService::int('slot_lock_seconds', 90);
        return $db->transaction(function (Database $db) use ($key, $action, $user, $seconds) {
            $row = $db->fetch('SELECT * FROM slot_locks WHERE lock_key = ? FOR UPDATE', [$key]);
            if ($row !== null && (int) $row['locked_by'] !== $user->id && strtotime($row['expires_at']) > time()) {
                throw HttpException::locked(self::holderName((int) $row['locked_by']) . ' is ' . self::verb($row['action']) . ' this right now. Please wait.', ['lock' => self::describe($row)]);
            }
            $db->execute(
                'INSERT INTO slot_locks (lock_key, action, locked_by, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))
                 ON DUPLICATE KEY UPDATE action = VALUES(action), locked_by = VALUES(locked_by), expires_at = VALUES(expires_at), created_at = NOW()',
                [$key, $action, $user->id, $seconds]
            );
            return self::status($key, $user);
        });
    }

    /** Releases the lock if this user holds it. */
    public static function release(string $key, User $user): void
    {
        Database::getInstance()->execute('DELETE FROM slot_locks WHERE lock_key = ? AND locked_by = ?', [$key, $user->id]);
    }

    /** Refuses (423) when someone else holds an unexpired lock on the key. */
    public static function assertNotHeldByOther(string $key, User $user): void
    {
        $row = Database::getInstance()->fetch('SELECT * FROM slot_locks WHERE lock_key = ? AND expires_at > NOW()', [$key]);
        if ($row !== null && (int) $row['locked_by'] !== $user->id) {
            throw HttpException::locked(self::holderName((int) $row['locked_by']) . ' is ' . self::verb($row['action']) . ' this right now. Please wait.', ['lock' => self::describe($row)]);
        }
    }

    /** {locked, mine, holder:{id,name}, action, expires_at, seconds_left} — polled by the front end. */
    public static function status(string $key, ?User $viewer = null): array
    {
        $row = Database::getInstance()->fetch('SELECT * FROM slot_locks WHERE lock_key = ? AND expires_at > NOW()', [$key]);
        if ($row === null) {
            return ['key' => $key, 'locked' => false, 'mine' => false, 'holder' => null, 'action' => null, 'expires_at' => null, 'seconds_left' => 0];
        }
        return ['key' => $key, 'locked' => true, 'mine' => $viewer !== null && (int) $row['locked_by'] === $viewer->id] + self::describe($row);
    }

    private static function describe(array $row): array
    {
        return [
            'holder'       => ['id' => (int) $row['locked_by'], 'name' => self::holderName((int) $row['locked_by'])],
            'action'       => $row['action'],
            'expires_at'   => $row['expires_at'],
            'seconds_left' => max(0, strtotime($row['expires_at']) - time()),
            'message'      => self::holderName((int) $row['locked_by']) . ' is ' . self::verb($row['action']) . ' this ' . (str_starts_with($row['lock_key'], 'offering:') ? 'subject' : 'room') . '…',
        ];
    }

    private static function verb(string $action): string
    {
        return ['RESERVE' => 'reserving', 'OVERWRITE' => 'overwriting', 'QUEUE' => 'queueing for', 'CLAIM' => 'claiming'][$action] ?? 'claiming';
    }

    private static function holderName(int $userId): string
    {
        $u = Database::getInstance()->fetch('SELECT first_name, middle_name, last_name, suffix FROM users WHERE id = ?', [$userId]);
        return $u === null ? 'Someone' : NameFormatter::firstLast($u);
    }
}
