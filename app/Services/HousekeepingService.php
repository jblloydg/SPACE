<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Small clean-up jobs that keep statuses true without a cron job (XAMPP has
 * none). HousekeepingMiddleware calls run() on API requests; it really works
 * at most once a minute (a timestamp file in storage/cache).
 *
 *   - past APPROVED bookings -> COMPLETED          (ReservationService::completePast)
 *   - queue entries whose time has passed -> EXPIRED
 *   - expired "[Name] is reserving…" locks are deleted
 *   - old rate-limit counters are deleted
 *   - expired remember-me tokens are deleted       (RememberMeService::purgeExpired)
 *   - the shared calendar is brought in line         (CalendarSyncService::reconcile)
 */
final class HousekeepingService
{
    public const EVERY_SECONDS = 60;

    /** Runs the jobs if the last run was more than a minute ago. Returns true when it ran. */
    public static function run(bool $force = false): bool
    {
        $stamp = __DIR__ . '/../../storage/cache/housekeeping.last';
        $last = is_file($stamp) ? (int) @file_get_contents($stamp) : 0;
        if (!$force && time() - $last < self::EVERY_SECONDS) {
            return false;
        }
        @file_put_contents($stamp, (string) time(), LOCK_EX);

        $db = Database::getInstance();
        ReservationService::completePast();
        $db->execute(
            "UPDATE reservation_queue SET status = 'EXPIRED'
              WHERE status = 'WAITING' AND (queue_date < CURDATE() OR (queue_date = CURDATE() AND end_time <= CURTIME()))"
        );
        $db->execute('DELETE FROM slot_locks WHERE expires_at <= NOW()');
        $db->execute('DELETE FROM rate_limits WHERE window_start < NOW() - INTERVAL 10 MINUTE');
        RememberMeService::purgeExpired();
        // Shared calendar: add what is missing, remove what no longer belongs, retry failures.
        try {
            CalendarSyncService::reconcile();
        } catch (\Throwable $e) {
            error_log('Calendar sync failed: ' . $e->getMessage()); // never blocks the request
        }
        return true;
    }
}
