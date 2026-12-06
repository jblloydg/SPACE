<?php

declare(strict_types=1);

namespace App\Services;

use App\Adapters\AdapterException;
use App\Adapters\Adapters;
use App\Core\Database;
use App\Core\Env;
use App\Core\HttpException;
use App\Domain\User;

/** Admin view of the outside services: which driver, calendar sync health, test email, captcha check. */
final class IntegrationService
{
    public static function status(): array
    {
        $log = __DIR__ . '/../../storage/logs/integrations.log';
        $recent = is_file($log) ? array_slice(file($log, FILE_IGNORE_NEW_LINES) ?: [], -10) : [];
        return [
            'drivers'             => Adapters::drivers(),
            'email_notifications' => SettingsService::get('email_notifications', '1') === '1',
            'mail_from'           => Env::get('MAIL_FROM_ADDRESS') ?: null,
            'calendar_id_set'     => (string) Env::get('GOOGLE_SHARED_CALENDAR_ID', '') !== '',
            'sheet_id_set'        => (string) Env::get('GOOGLE_SHEETS_SCHEDULE_ID', '') !== '',
            'recaptcha'           => ['checks_tokens' => Adapters::captcha()->enabled(), 'widget' => Adapters::captcha()->siteKey() !== null],
            'calendar'            => CalendarSyncService::status(),
            'recent_failures'     => $recent,
        ];
    }

    /** Send a test email to the admin (or $to) right now, so a wrong Brevo key or unverified sender shows at once. */
    public static function testEmail(User $admin, ?string $to): array
    {
        $to = $to ?: $admin->email;
        try {
            Adapters::mail()->send($to, NameFormatter::firstLast($admin->row), 'SPACE test email', "If you can read this, SPACE can send email.\nDriver: " . Adapters::drivers()['mail']);
        } catch (AdapterException $e) {
            throw new HttpException(502, 'The email was not sent: ' . $e->getMessage(), [], 'MAIL_SERVICE_DOWN');
        }
        AuditLogger::log(AuditLogger::INTEGRATION, 'integration', null, ['action' => 'test_email', 'to' => $to]);
        return ['sent_to' => $to, 'driver' => Adapters::drivers()['mail']];
    }

    /**
     * Run the calendar sync now (it also runs once a minute). $full = send every
     * event again, e.g. after someone deleted events by hand in Google Calendar.
     */
    public static function syncCalendar(bool $full = false): array
    {
        if ($full) {
            Database::getInstance()->execute('UPDATE calendar_events SET payload_hash = NULL');
        }
        $total = ['ADDED' => 0, 'UPDATED' => 0, 'REMOVED' => 0, 'FAILED' => 0];
        for ($round = 0; $round < 20; $round++) { // 25 per round; stop when nothing is left to do
            $r = CalendarSyncService::reconcile();
            foreach ($r as $k => $v) {
                $total[$k] += $v;
            }
            if (array_sum($r) === 0 || $r['FAILED'] > 0 || !$full) {
                break;
            }
        }
        return ['full' => $full, 'result' => $total, 'calendar' => CalendarSyncService::status()];
    }

    /** Public settings the pages need before anyone signs in (GET /config). */
    public static function publicConfig(): array
    {
        $captcha = Adapters::captcha();
        return [
            'app_name'      => Env::get('APP_NAME', 'SPACE'),
            'school_domain' => Env::get('SCHOOL_EMAIL_DOMAIN') ?: null,
            'auth'          => Adapters::drivers()['auth'] === 'google' ? 'google' : 'dev',
            'recaptcha'     => ['enabled' => $captcha->siteKey() !== null, 'site_key' => $captcha->siteKey()], // enabled = show the widget
            'time_grid'     => ['step_minutes' => TimeGrid::STEP_MINUTES, 'from' => TimeGrid::dayStart(), 'to' => TimeGrid::dayEnd()],
            'timezone'      => date_default_timezone_get(),
        ];
    }
}
