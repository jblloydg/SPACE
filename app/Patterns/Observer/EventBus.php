<?php

declare(strict_types=1);

namespace App\Patterns\Observer;

use App\Patterns\Observer\Observers\CalendarSyncObserver;
use App\Patterns\Observer\Observers\EmailNotificationObserver;
use App\Patterns\Observer\Observers\InAppNotificationObserver;
use Throwable;

/**
 * OBSERVER pattern — the Subject (CLAUDE.md §9: status changes -> email, in-app
 * notification, calendar sync; the audit log is written directly by AuditLogger).
 *
 *   EventBus::publish('notification', [...])        -> InAppNotificationObserver (bell row)
 *                                                    -> EmailNotificationObserver (Brevo / fake)
 *   EventBus::publish('reservation.changed', [ids])  -> CalendarSyncObserver (shared Google Calendar / fake)
 *   EventBus::publish('petition.changed', [id])      -> CalendarSyncObserver
 *
 * Code that changes something only publishes; it does not know who listens.
 */
final class EventBus
{
    /** @var array<string, list<Observer>> */
    private static array $observers = [];
    private static bool $booted = false;

    public static function attach(string $event, Observer $observer): void
    {
        self::$observers[$event][] = $observer;
    }

    public static function publish(string $event, array $data): void
    {
        self::boot();
        foreach (self::$observers[$event] ?? [] as $observer) {
            if ($observer instanceof BestEffort) {
                try {
                    $observer->update($event, $data);
                } catch (Throwable $e) {
                    self::logFailure($observer, $event, $e);
                }
                continue;
            }
            $observer->update($event, $data); // e.g. the in-app row: a failure here is a real error
        }
    }

    /** The default listeners (registered once, on first use). */
    private static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;
        $calendar = new CalendarSyncObserver();
        self::attach('notification', new InAppNotificationObserver());
        self::attach('notification', new EmailNotificationObserver());
        self::attach('reservation.changed', $calendar);
        self::attach('petition.changed', $calendar);
    }

    public static function logFailure(object $observer, string $event, Throwable $e): void
    {
        $dir = __DIR__ . '/../../../storage/logs';
        @mkdir($dir, 0777, true);
        @file_put_contents("$dir/integrations.log",
            date('Y-m-d H:i:s') . ' ' . (new \ReflectionClass($observer))->getShortName() . " on $event: " . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
    }
}
