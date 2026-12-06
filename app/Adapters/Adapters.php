<?php

declare(strict_types=1);

namespace App\Adapters;

use App\Adapters\Brevo\BrevoMailAdapter;
use App\Adapters\Contracts\CaptchaAdapter;
use App\Adapters\Contracts\CalendarAdapter;
use App\Adapters\Contracts\HolidayAdapter;
use App\Adapters\Contracts\MailAdapter;
use App\Adapters\Contracts\SheetsAdapter;
use App\Adapters\Fake\FakeCalendarAdapter;
use App\Adapters\Fake\FakeCaptchaAdapter;
use App\Adapters\Fake\FakeHolidayAdapter;
use App\Adapters\Fake\FakeMailAdapter;
use App\Adapters\Fake\FakeSheetsAdapter;
use App\Adapters\Google\GoogleCalendarAdapter;
use App\Adapters\Google\GoogleRecaptchaAdapter;
use App\Adapters\Google\GoogleSheetsAdapter;
use App\Adapters\Nager\NagerHolidayAdapter;
use App\Core\Env;

/**
 * Picks each outside service by its .env driver (CLAUDE.md §20-B):
 *   MAIL_DRIVER=fake|brevo  CALENDAR_DRIVER=fake|google  SHEETS_DRIVER=fake|google
 *   HOLIDAY_DRIVER=fake|nager  RECAPTCHA_DRIVER=fake|google
 * Members keep everything on "fake" (works offline, logs to storage/logs/).
 * The rest of the app only ever sees the interfaces in Contracts/ (Adapter pattern).
 */
final class Adapters
{
    private static array $made = [];

    public static function mail(): MailAdapter
    {
        return self::$made['mail'] ??= self::driver('MAIL_DRIVER') === 'brevo' ? new BrevoMailAdapter() : new FakeMailAdapter();
    }

    public static function calendar(): CalendarAdapter
    {
        return self::$made['calendar'] ??= self::driver('CALENDAR_DRIVER') === 'google' ? new GoogleCalendarAdapter() : new FakeCalendarAdapter();
    }

    public static function sheets(): SheetsAdapter
    {
        return self::$made['sheets'] ??= self::driver('SHEETS_DRIVER') === 'google' ? new GoogleSheetsAdapter() : new FakeSheetsAdapter();
    }

    public static function holidays(): HolidayAdapter
    {
        return self::$made['holidays'] ??= self::driver('HOLIDAY_DRIVER') === 'nager' ? new NagerHolidayAdapter() : new FakeHolidayAdapter();
    }

    public static function captcha(): CaptchaAdapter
    {
        return self::$made['captcha'] ??= self::driver('RECAPTCHA_DRIVER') === 'google' ? new GoogleRecaptchaAdapter() : new FakeCaptchaAdapter();
    }

    /** Which driver each service uses (admin integrations page). */
    public static function drivers(): array
    {
        return [
            'auth'      => self::driver('AUTH_DRIVER', 'dev'),
            'mail'      => self::driver('MAIL_DRIVER'),
            'calendar'  => self::driver('CALENDAR_DRIVER'),
            'sheets'    => self::driver('SHEETS_DRIVER'),
            'holidays'  => self::driver('HOLIDAY_DRIVER'),
            'recaptcha' => self::driver('RECAPTCHA_DRIVER'),
        ];
    }

    private static function driver(string $key, string $default = 'fake'): string
    {
        return strtolower((string) (Env::get($key, $default) ?: $default));
    }
}
