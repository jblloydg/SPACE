<?php

declare(strict_types=1);

/**
 * The REAL outside-service drivers (Brevo, Google token + Calendar + Sheets,
 * Nager.Date, reCAPTCHA) run against local mock servers (tests/tools/mock_services.php),
 * so they are tested without internet or accounts. Also proves that a Google
 * outage never blocks a booking, and that the sync catches up afterwards.
 *
 * Usage:  php database/migrate.php --fresh --seed
 *         php tests/real_drivers_test.php
 */

require __DIR__ . '/../app/bootstrap.php';

use App\Adapters\AdapterException;
use App\Adapters\Adapters;
use App\Core\Database;
use App\Core\Env;
use App\Domain\UserFactory;
use App\Services\BlockedDateService;
use App\Services\CalendarSyncService;
use App\Services\ImportService;
use App\Services\NotificationService;
use App\Services\ReservationService;

$passed = 0;
$failed = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $label . ($ok || $detail === '' ? '' : "  -> $detail") . "\n";
}
/** Test-only: point the app at other settings (Env has no setter on purpose). */
function env(array $values): void
{
    $p = new ReflectionProperty(Env::class, 'values');
    $p->setValue(null, array_merge($p->getValue(), $values));
    (new ReflectionProperty(Adapters::class, 'made'))->setValue(null, []); // rebuild adapters with the new drivers
}
function mockRequests(?string $pathPart = null): array
{
    $file = sys_get_temp_dir() . '/space-mock.jsonl';
    $all = is_file($file) ? array_map(static fn ($l) => json_decode($l, true), file($file, FILE_IGNORE_NEW_LINES)) : [];
    return $pathPart === null ? $all : array_values(array_filter($all, static fn ($r) => str_contains($r['path'], $pathPart)));
}

// ---- start the mock server and make a throw-away service-account key
$tmp = sys_get_temp_dir();
foreach (['space-mock.jsonl', 'space-mock-calendar.json'] as $f) {
    @unlink("$tmp/$f");
}
array_map('unlink', glob(__DIR__ . '/../storage/cache/google-token-*.json') ?: []);
$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
openssl_pkey_export($key, $privatePem);
file_put_contents("$tmp/space-mock-pub.pem", openssl_pkey_get_details($key)['key']);
$base = 'http://127.0.0.1:8099';
file_put_contents("$tmp/space-mock-sa.json", json_encode([
    'type' => 'service_account', 'client_email' => 'space-test@mock.iam.gserviceaccount.com',
    'private_key' => $privatePem, 'token_uri' => "$base/google/token",
]));
$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:8099', __DIR__ . '/tools/mock_services.php'], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', 8099) === false; $i++) {
    usleep(100000);
}
register_shutdown_function(static function () use ($server) { proc_terminate($server); });

env([
    'MAIL_DRIVER' => 'brevo', 'BREVO_API_KEY' => 'test-brevo-key', 'BREVO_API_BASE' => "$base/brevo/v3",
    'MAIL_FROM_ADDRESS' => 'it-program@school.edu.ph', 'MAIL_FROM_NAME' => 'SPACE',
    'CALENDAR_DRIVER' => 'google', 'GOOGLE_SERVICE_ACCOUNT_JSON_PATH' => "$tmp/space-mock-sa.json",
    'GOOGLE_SHARED_CALENDAR_ID' => 'it-calendar@group.calendar.google.com', 'GOOGLE_CALENDAR_API_BASE' => "$base/google/calendar/v3",
    'SHEETS_DRIVER' => 'google', 'GOOGLE_SHEETS_API_BASE' => "$base/google/sheets/v4", 'GOOGLE_SHEETS_SCHEDULE_ID' => 'sheet123',
    'HOLIDAY_DRIVER' => 'nager', 'HOLIDAY_API_BASE' => "$base/nager/api/v3", 'HOLIDAY_COUNTRY' => 'PH',
    'RECAPTCHA_DRIVER' => 'google', 'RECAPTCHA_SITE_KEY' => 'test-site', 'RECAPTCHA_SECRET_KEY' => 'test-secret',
    'RECAPTCHA_VERIFY_URL' => "$base/recaptcha/siteverify",
]);

echo "SPACE real-driver test (mock services on $base)\n\n[Brevo email]\n";
Adapters::mail()->send('student1@school.edu.ph', 'One Student', 'Hello', "Line 1\nLine 2");
$r = mockRequests('/smtp/email')[0] ?? [];
check('POST /v3/smtp/email with the api-key header', ($r['headers']['api-key'] ?? '') === 'test-brevo-key');
check('verified sender, recipient, subject, text and HTML body', ($r['body']['sender']['email'] ?? '') === 'it-program@school.edu.ph'
    && ($r['body']['to'][0]['email'] ?? '') === 'student1@school.edu.ph' && ($r['body']['subject'] ?? '') === 'Hello'
    && str_contains($r['body']['htmlContent'] ?? '', '<br'), json_encode($r['body'] ?? null));
env(['BREVO_API_KEY' => 'wrong']);
try { Adapters::mail()->send('x@school.edu.ph', 'X', 'S', 'T'); $ok = false; } catch (AdapterException $e) { $ok = str_contains($e->getMessage(), '401'); }
check('a wrong Brevo key -> AdapterException (401)', $ok);
env(['BREVO_API_KEY' => 'test-brevo-key']);

echo "\n[Google service account + Calendar]\n";
$event = ['summary' => 'RM-101 · Make-up', 'description' => 'd', 'location' => 'RM-101', 'start' => '2026-12-14 08:00', 'end' => '2026-12-14 09:00'];
Adapters::calendar()->upsertEvent('spacetest1', $event);
$cal = mockRequests('/calendar/v3/');
check('signed JWT accepted by the token endpoint (RS256)', count(mockRequests('/google/token')) === 1);
check('new event: PUT answers 404, then POST creates it with our id', ($cal[0]['method'] ?? '') === 'PUT' && ($cal[1]['method'] ?? '') === 'POST' && ($cal[1]['body']['id'] ?? '') === 'spacetest1');
check('times sent with the app time zone', ($cal[1]['body']['start']['dateTime'] ?? '') === '2026-12-14T08:00:00' && ($cal[1]['body']['start']['timeZone'] ?? '') === 'Asia/Manila');
Adapters::calendar()->upsertEvent('spacetest1', ['summary' => 'changed'] + $event);
$cal = mockRequests('/calendar/v3/');
check('existing event: one PUT updates it', count($cal) === 3 && $cal[2]['method'] === 'PUT' && ($cal[2]['body']['summary'] ?? '') === 'changed');
check('token reused from the cache (no second token request)', count(mockRequests('/google/token')) === 1);
Adapters::calendar()->deleteEvent('spacetest1');
Adapters::calendar()->deleteEvent('spacetest1');
$deletes = array_values(array_filter(mockRequests('/calendar/v3/'), static fn ($r) => $r['method'] === 'DELETE'));
check('delete works, and deleting it again (404) is fine', count($deletes) === 2); // no exception thrown above
check('only the shared calendar is used', array_filter(mockRequests('/calendar/v3/'), static fn ($r) => !str_contains($r['path'], 'it-calendar%40group')) === []);

echo "\n[Google Sheets]\n";
$rows = Adapters::sheets()->readRows('sheet123', 'rooms');
check('read the "rooms" tab (header + 1 row)', ($rows[1][0] ?? '') === 'RM-901');
$link = Adapters::sheets()->writeRows('sheet123', 'Teaching load', [['Teacher', 'Subjects'], ['One S. Faculty', 2]]);
$sheetCalls = array_map(static fn ($r) => $r['method'] . ' ' . preg_replace('#^.*/sheet123#', '', $r['path']), mockRequests('/sheets/v4/'));
check('write = add tab (exists is fine), clear, then PUT the values', count($sheetCalls) === 4 && str_contains($sheetCalls[1], ':batchUpdate')
    && str_contains($sheetCalls[2], ':clear') && str_starts_with($sheetCalls[3], 'PUT'), json_encode($sheetCalls));
check('returns the sheet link', $link === 'https://docs.google.com/spreadsheets/d/sheet123');
$res = ImportService::import('rooms', ImportService::rowsFromSheet('rooms'));
check('ImportService imports rooms from the sheet', $res['imported'] === 1 && Database::getInstance()->fetchValue("SELECT name FROM rooms WHERE code = 'RM-901'") === 'Mock Room 901');

echo "\n[Nager.Date holidays]\n";
$h = Adapters::holidays()->holidays(2027);
check('3 holidays with English names', count($h) === 3 && $h[1] === ['date' => '2027-06-12', 'name' => 'Independence Day'], json_encode($h));
$admin = UserFactory::fromId(1);
$sync = BlockedDateService::syncHolidays($admin, 2027);
$again = BlockedDateService::syncHolidays($admin, 2027);
check('sync adds them once (second run: already there)', $sync['added'] === 3 && $again['added'] === 0 && $again['already_there'] === 3);

echo "\n[reCAPTCHA]\n";
$c = Adapters::captcha();
check('enabled with the site key', $c->enabled() && $c->siteKey() === 'test-site');
check('good token passes, bad token fails, missing token fails', $c->verify('good-token', '127.0.0.1') && !$c->verify('bad', '127.0.0.1') && !$c->verify(null, '127.0.0.1'));

echo "\n[Observer end to end: notification -> Brevo, booking -> Calendar]\n";
$before = count(mockRequests('/smtp/email'));
NotificationService::notify(7, 'TEST', 'Observer test', 'Body', '/me/schedule');
$mails = mockRequests('/smtp/email');
check('a notification is also emailed through Brevo', count($mails) === $before + 1
    && ($mails[$before]['body']['subject'] ?? '') === 'SPACE: Observer test' && ($mails[$before]['body']['to'][0]['email'] ?? '') === 'student1@school.edu.ph',
    json_encode($mails[$before]['body'] ?? null));
check('...and the bell row is written', (int) Database::getInstance()->fetchValue("SELECT COUNT(*) FROM notifications WHERE user_id = 7 AND type = 'TEST'") === 1);
$faculty = UserFactory::fromId(4);
$b = ReservationService::create($faculty, ['room_id' => 5, 'type' => 'MAKEUP', 'date' => '2026-12-15', 'start_time' => '09:00', 'end_time' => '10:00', 'purpose' => 'Make-up', 'offering_id' => 1]);
$store = json_decode((string) @file_get_contents("$tmp/space-mock-calendar.json"), true) ?: [];
check("approved booking -> event spaceres{$b['id']} on the shared calendar", isset($store["spaceres{$b['id']}"]), implode(',', array_keys($store)));
ReservationService::cancel($faculty, (int) $b['id'], 'test');
$store = json_decode((string) @file_get_contents("$tmp/space-mock-calendar.json"), true) ?: [];
check('cancelled -> event removed', !isset($store["spaceres{$b['id']}"]));

echo "\n[Google down: booking still works, sync catches up]\n";
env(['GOOGLE_CALENDAR_API_BASE' => 'http://127.0.0.1:9/calendar/v3']); // nothing listens there
$b2 = ReservationService::create($faculty, ['room_id' => 5, 'type' => 'MAKEUP', 'date' => '2026-12-15', 'start_time' => '10:00', 'end_time' => '11:00', 'purpose' => 'During outage', 'offering_id' => 1]);
check('booking saved while the calendar is unreachable', ($b2['status'] ?? '') === 'APPROVED');
$err = Database::getInstance()->fetchValue("SELECT last_error FROM calendar_events WHERE source_type = 'RESERVATION' AND source_id = ?", [$b2['id']]);
check('the failure is recorded for retry', is_string($err) && str_contains($err, 'Could not reach'), (string) $err);
env(['GOOGLE_CALENDAR_API_BASE' => "$base/google/calendar/v3"]);
$counts = CalendarSyncService::reconcile();
$store = json_decode((string) @file_get_contents("$tmp/space-mock-calendar.json"), true) ?: [];
check('once Google is back, the sync adds it', isset($store["spaceres{$b2['id']}"]) && $counts['FAILED'] === 0, json_encode($counts));
check('and clears the error', Database::getInstance()->fetchValue("SELECT last_error FROM calendar_events WHERE source_type = 'RESERVATION' AND source_id = ?", [$b2['id']]) === null);
env(['BREVO_API_BASE' => 'http://127.0.0.1:9/v3']);
NotificationService::notify(7, 'TEST', 'Mail down', null, null);
check('Brevo down: the bell row is still written', (int) Database::getInstance()->fetchValue("SELECT COUNT(*) FROM notifications WHERE user_id = 7 AND title = 'Mail down'") === 1);
check('...and the failure is logged in storage/logs/integrations.log', str_contains((string) @file_get_contents(__DIR__ . '/../storage/logs/integrations.log'), 'Could not reach'));

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
