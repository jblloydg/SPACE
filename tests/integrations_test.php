<?php

declare(strict_types=1);

/**
 * Outside-service features through the API, with the FAKE drivers (what members
 * run): public config, email + calendar via the Observer, holiday sync, imports
 * from the (fake) Google Sheet and CSV, report exports (CSV download + sheet),
 * the admin integrations page, and who may use each.
 *
 * Usage:  php -S 127.0.0.1:8000 -t public public/index.php   (all drivers = fake)
 *         php database/migrate.php --fresh --seed
 *         php tests/integrations_test.php [base-url]
 */

$base = rtrim($argv[1] ?? 'http://localhost:8000', '/');
$domain = 'school.edu.ph';
$envFile = __DIR__ . '/../.env';
if (is_file($envFile) && preg_match('/^SCHOOL_EMAIL_DOMAIN=(\S+)/m', file_get_contents($envFile), $m)) {
    $domain = $m[1];
}
$passed = 0;
$failed = 0;
$jarDir = sys_get_temp_dir() . '/space_int_' . getmypid();
@mkdir($jarDir);

final class Client
{
    public ?string $csrf = null;

    public function __construct(public string $base, public string $jar)
    {
    }

    public function call(string $method, string $path, ?array $body = null): array
    {
        $ch = $this->handle($method, $path, $body);
        $raw = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$status, json_decode((string) $raw, true), $raw];
    }

    public function handle(string $method, string $path, ?array $body = null): CurlHandle
    {
        $ch = curl_init($this->base . $path);
        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        if ($this->csrf !== null && $method !== 'GET') {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
        ]);
        return $ch;
    }

    public function login(string $email): self
    {
        $this->call('GET', '/dev/login?json=1&email=' . urlencode($email));
        [, $me] = $this->call('GET', '/api/v1/me');
        $this->csrf = $me['data']['csrf_token'] ?? null;
        return $this;
    }
}

function check(string $label, bool $ok, string $extra = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $label . ($ok ? '' : "  $extra") . "\n";
}

function expect(string $label, array $res, int $status): array
{
    check($label, $res[0] === $status, "(got {$res[0]}: " . substr((string) $res[2], 0, 400) . ')');
    return $res[1]['data'] ?? [];
}

function code(array $res): ?string
{
    return $res[1]['error']['code'] ?? null;
}

$as = static fn (string $who): Client => (new Client($base, "$jarDir/$who.txt"))->login("$who@$domain");
$admin = $as('admin');
$head = $as('programhead');
$adviser = $as('adviser1');   // Faculty + Batch Adviser
$f1 = $as('faculty1');        // Faculty One (id 4)
$f2 = $as('faculty2');        // Faculty Two Jr. (id 5)
$mayor = $as('mayor1');       // mayor of IT1X (id 6)
$s1 = $as('student1');        // IT1X (id 7)
$s3 = $as('student3');        // not in IT1X (id 9)


$logs = __DIR__ . '/../storage/logs';
$lines = static fn (string $name): array => is_file("$logs/$name.log") ? file("$logs/$name.log", FILE_IGNORE_NEW_LINES) : [];
$calendar = static fn (): array => json_decode((string) @file_get_contents(__DIR__ . '/../storage/fake-calendar.json'), true) ?: [];

echo "SPACE integrations test (fake drivers) against $base\n\n[Public config]\n";
$ch = curl_init("$base/api/v1/config");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Accept: application/json']]);
$raw = (string) curl_exec($ch); $st = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
$cfg = json_decode($raw, true)['data'] ?? [];
check('GET /config works without logging in', $st === 200 && ($cfg['auth'] ?? '') === 'dev');
check('it gives the time grid and reCAPTCHA state (off with the fake)', ($cfg['time_grid']['step_minutes'] ?? 0) === 15 && ($cfg['recaptcha']['enabled'] ?? null) === false);
check('no secrets in it', !preg_match('/secret|password|api_key|BREVO/i', $raw), $raw);

echo "\n[Observer: notifications are emailed too]\n";
$mailBefore = count($lines('mail'));
$jr = expect('student3 asks to join IT1Y', $s3->call('POST', '/api/v1/join-requests', ['request_type' => 'REGULAR', 'section_id' => 2]), 201);
expect('the adviser confirms', $adviser->call('POST', "/api/v1/join-requests/{$jr['id']}/confirm", []), 200);
$newMail = array_slice($lines('mail'), $mailBefore);
check('the student got an email as well as the bell notification', (bool) array_filter($newMail, static fn ($l) => str_contains($l, 'student3@')), implode("\n", $newMail));
expect('admin turns email off', $admin->call('PUT', '/api/v1/settings', ['email_notifications' => 'off']), 200);
$mailBefore = count($lines('mail'));
$jr2 = expect('student3 asks to join an IT 103 class', $s3->call('POST', '/api/v1/join-requests', ['request_type' => 'IRREGULAR', 'offering_id' => 3]), 201);
expect('Faculty Two confirms', $f2->call('POST', "/api/v1/join-requests/{$jr2['id']}/confirm", []), 200);
check('email off: no email, bell only', count($lines('mail')) === $mailBefore);
expect('email back on', $admin->call('PUT', '/api/v1/settings', ['email_notifications' => '1']), 200);
$res = $f1->call('PUT', '/api/v1/settings', ['email_notifications' => '0']);
check('only the admin can switch email (faculty -> 403)', $res[0] === 403);

echo "\n[Observer: shared calendar]\n";
$b = expect('Faculty One books RM-103 (approved at once)', $f1->call('POST', '/api/v1/reservations', ['room_id' => 5, 'type' => 'MAKEUP', 'date' => '2026-12-15', 'start_time' => '09:00', 'end_time' => '10:00', 'purpose' => 'Make-up', 'offering_id' => 1]), 201);
check("event spaceres{$b['id']} is on the shared calendar", isset($calendar()["spaceres{$b['id']}"]));
$p = expect('Faculty Two asks for a defense (PENDING)', $f2->call('POST', '/api/v1/reservations', ['room_id' => 2, 'type' => 'DEFENSE', 'date' => '2026-12-16', 'start_time' => '13:00', 'end_time' => '14:00', 'purpose' => 'Defense']), 201);
check('a pending request is not on the calendar', !isset($calendar()["spaceres{$p['id']}"]));
expect('Program Head approves it', $head->call('POST', "/api/v1/reservations/{$p['id']}/approve", []), 200);
check('approved -> on the calendar', isset($calendar()["spaceres{$p['id']}"]));
$ow = expect('Adviser overwrites the make-up booking', $adviser->call('POST', "/api/v1/reservations/{$b['id']}/overwrite", ['reason' => 'needed', 'type' => 'DEFENSE']), 201);
$newId = $one = null;
foreach (array_keys($calendar()) as $k) { if (str_starts_with($k, 'spaceres') && !in_array($k, ["spaceres{$p['id']}"], true)) { $newId = $k; } }
check('overwrite: old event removed, the new holder\'s event added', !isset($calendar()["spaceres{$b['id']}"]) && $newId !== null, implode(',', array_keys($calendar())));
expect('the overwrite is undone', $f1->call('POST', "/api/v1/overwrites/{$ow['id']}/undo", []), 200);
check('undo: the original booking is back on the calendar', isset($calendar()["spaceres{$b['id']}"]));
expect('Faculty One cancels it', $f1->call('POST', "/api/v1/reservations/{$b['id']}/cancel", []), 200);
check('cancelled -> off the calendar', !isset($calendar()["spaceres{$b['id']}"]));
@unlink(__DIR__ . '/../storage/fake-calendar.json');
$sync = expect('admin runs a FULL calendar sync (after the calendar was wiped by hand)', $admin->call('POST', '/api/v1/integrations/calendar-sync', ['full' => true]), 200);
check('the full sync puts back what belongs there, and only that', isset($calendar()["spaceres{$p['id']}"]) && !isset($calendar()["spaceres{$b['id']}"]) && ($sync['result']['FAILED'] ?? 1) === 0, json_encode($sync['result'] ?? null));

echo "\n[Holiday sync]\n";
$h = expect('admin syncs 2027 holidays (fake list)', $admin->call('POST', '/api/v1/blocked-dates/sync', ['year' => 2027]), 200);
check('9 Philippine holidays added', ($h['added'] ?? 0) === 9, json_encode($h));
$h2 = expect('sync again', $admin->call('POST', '/api/v1/blocked-dates/sync', ['year' => 2027]), 200);
check('nothing doubled', ($h2['added'] ?? -1) === 0 && ($h2['already_there'] ?? 0) === 9);
$list = expect('they show as HOLIDAY from NAGER', $s1->call('GET', '/api/v1/blocked-dates?date_from=2027-01-01&date_to=2027-12-31'), 200);
check('...visible to everyone', count(array_filter($list, static fn ($x) => $x['source'] === 'NAGER' && $x['type'] === 'HOLIDAY')) === 9);
$res = $f1->call('POST', '/api/v1/blocked-dates/sync', ['year' => 2027]);
check('faculty cannot sync (403)', $res[0] === 403);

echo "\n[Imports: Google Sheet (fake) and CSV]\n";
$imp = expect('admin imports rooms from the sheet', $admin->call('POST', '/api/v1/imports/rooms', ['source' => 'sheets']), 200);
check('rooms imported from the "rooms" tab', ($imp['imported'] ?? 0) >= 1, json_encode($imp));
$imp = expect('admin imports the schedule from the sheet', $admin->call('POST', '/api/v1/imports/schedule', ['source' => 'sheets']), 200);
check('schedule rows imported', ($imp['imported'] ?? 0) >= 1, json_encode($imp));
$csv = "code,name,building,floor,capacity,room_type,notes,photo_files\nRM-950,CSV Room,IT Building,2,35,CLASSROOM,,\n";
$imp = expect('admin imports rooms from CSV text', $admin->call('POST', '/api/v1/imports/rooms', ['source' => 'csv', 'csv' => $csv]), 200);
check('CSV room saved', ($imp['imported'] ?? 0) === 1);
$res = $admin->call('POST', '/api/v1/imports/rooms', ['source' => 'csv', 'csv' => "code,name,building,floor,capacity,room_type,notes,photo_files\nRM-951,Bad,IT,1,10,GARAGE,,\n"]);
check('a bad row -> 422 IMPORT_ROW_INVALID with its row number, nothing saved', $res[0] === 422 && code($res) === 'IMPORT_ROW_INVALID' && str_contains($res[1]['error']['message'] ?? '', 'Row 2'), substr((string) $res[2], 0, 200));
$res = $f1->call('POST', '/api/v1/imports/rooms', ['source' => 'sheets']);
check('faculty cannot import (403)', $res[0] === 403);
$res = $admin->call('POST', '/api/v1/imports/cats', ['source' => 'sheets']);
check('unknown import type -> 404', $res[0] === 404);

echo "\n[Exports: CSV download and Google Sheet (fake)]\n";
$ch = $head->handle('GET', '/api/v1/exports/teaching-load?format=csv');
curl_setopt($ch, CURLOPT_HEADER, true);
$raw = (string) curl_exec($ch); $st = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
check('Program Head downloads teaching load as CSV', $st === 200 && stripos($raw, 'Content-Type: text/csv') !== false && str_contains($raw, 'Teacher,Subjects,Students,Units'), substr($raw, 0, 300));
$t = expect('room usage as a JSON table (preview)', $head->call('GET', '/api/v1/exports/room-usage?date_from=2026-12-01&date_to=2026-12-31'), 200);
check('...header row + rooms + "Others"', ($t['rows'][0][0] ?? '') === 'Room' && str_contains(json_encode($t['rows']), 'Others'));
foreach (['daily', 'faculty-activity', 'petition-demand'] as $rep) {
    $t = expect("$rep table", $head->call('GET', "/api/v1/exports/$rep"), 200);
}
$x = expect('petition demand written to the sheet', $head->call('POST', '/api/v1/exports/petition-demand', ['term_id' => 2]), 201);
check('a tab with the rows (fake: storage/fake-sheets/petition-demand.csv)', is_file(__DIR__ . '/../storage/fake-sheets/petition-demand.csv') && ($x['rows'] ?? 0) >= 1, json_encode($x));
$res = $s1->call('GET', '/api/v1/exports/teaching-load');
check('students cannot export (403)', $res[0] === 403);
$res = $head->call('GET', '/api/v1/exports/salaries');
check('unknown report -> 404', $res[0] === 404);

echo "\n[Admin integrations page]\n";
$i = expect('admin opens it', $admin->call('GET', '/api/v1/integrations'), 200);
check('drivers are all "fake" here', ($i['drivers']['mail'] ?? '') === 'fake' && ($i['drivers']['calendar'] ?? '') === 'fake');
check('calendar sync numbers shown', isset($i['calendar']['events'], $i['calendar']['failing']));
$m = expect('admin sends a test email', $admin->call('POST', '/api/v1/integrations/test-email', ['to' => 'it-office@school.edu.ph']), 200);
check('test email logged by the fake', str_contains(implode("\n", $lines('mail')), 'it-office@school.edu.ph'));
$res = $head->call('GET', '/api/v1/integrations');
check('Program Head cannot open it (403)', $res[0] === 403);

echo "\n[API keys can use the new modules]\n";
$k = expect('admin makes a key for exports only', $admin->call('POST', '/api/v1/api-keys', ['name' => 'Sheets bot', 'scopes' => ['exports:read']]), 201);
$ch = curl_init("$base/api/v1/exports/teaching-load");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-API-Key: ' . $k['key']]]);
$raw = (string) curl_exec($ch); $st = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
check('the key can read exports', $st === 200, substr($raw, 0, 200));
$ch = curl_init("$base/api/v1/integrations");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-API-Key: ' . $k['key']]]);
$raw = (string) curl_exec($ch); $st = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
check('...but not the integrations page (403 SCOPE_MISSING)', $st === 403 && str_contains($raw, 'SCOPE_MISSING'));

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
