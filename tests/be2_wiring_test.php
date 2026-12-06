<?php

declare(strict_types=1);

/**
 * Wiring test: the connections between features added in the bug-fix pass
 * (Dec 5, round 2) — toggle + queue, attendance "room used" -> MOVED, overwrite
 * undo/chain rules, reject -> queue, weekly schedule checks, suspension scope,
 * housekeeping, validation hardening.
 *
 *   1. php database/migrate.php --fresh --seed          (fresh seed: this test expects it)
 *   2. php -S localhost:8000 -t public public/index.php
 *   3. php tests/be2_wiring_test.php http://localhost:8000
 *
 * Needs APP_ENV=local and AUTH_DRIVER=dev. Dates are in the seeded term
 * (Aug 10 – Dec 18, 2026); run it before Dec 14, 2026 or move the dates.
 *
 * Seed reminder: slot 1 = IT 101 IT1X Mon 08-10 RM-101 (Faculty One)
 *                slot 2 = IT 101 IT1X Wed 08-09 RM-101 (Faculty One)
 *                slot 4 = IT 103 IT1X Thu 10-12 RM-102 (Faculty Two)
 *                rooms: 1 RM-101, 2 RM-102, 3 LAB-201, 4 LAB-202, 5 RM-103
 */

$base = rtrim($argv[1] ?? 'http://localhost:8000', '/');
$domain = 'school.edu.ph';
$envFile = __DIR__ . '/../.env';
if (is_file($envFile) && preg_match('/^SCHOOL_EMAIL_DOMAIN=(\S+)/m', file_get_contents($envFile), $m)) {
    $domain = $m[1];
}
$passed = 0;
$failed = 0;
$jarDir = sys_get_temp_dir() . '/space_wiring_' . getmypid();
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


// Direct DB access for setting up past data (the API refuses past dates on purpose).
$env = parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW) ?: [];
$pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $env['DB_HOST'] ?? '127.0.0.1', $env['DB_PORT'] ?? '3306', $env['DB_DATABASE'] ?? 'space'),
    $env['DB_USERNAME'] ?? 'root', $env['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$one = static function (string $sql, array $p = []) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchColumn(); };
$slotOf = static function (array $schedule, int $slotId, string $date): ?array {
    foreach ($schedule['days'] ?? [] as $entries) {          // days: {"Monday": [entries…], …}
        foreach ($entries as $e) {
            if (($e['meeting_slot_id'] ?? null) === $slotId && ($e['date'] ?? null) === $date) { return $e; }
        }
    }
    return null;
};

echo "SPACE wiring test against $base\n\n[Validation hardening]\n";
$res = $f1->call('POST', '/api/v1/reservations/check', ['room_id' => 2, 'type' => 'DEFENSE', 'date' => ['2026-12-14'], 'start_time' => '13:00', 'end_time' => '14:00', 'purpose' => 'x']);
check('a list where one value is expected -> 422 (no PHP warning)', $res[0] === 422 && str_contains((string) ($res[1]['error']['fields']['date'][0] ?? ''), 'single value'), substr((string) $res[2], 0, 200));
$blocks = expect('blocked dates list', $admin->call('GET', '/api/v1/blocked-dates?date_from=2026-12-01&date_to=2026-12-31'), 200);
$res = $admin->call('PUT', '/api/v1/blocked-dates/' . $blocks[0]['id'], ['name' => null]);
check('blocked date name set to null -> 422, not a DB error', $res[0] === 422, substr((string) $res[2], 0, 200));
$types = $f1->call('GET', '/api/v1/reservations/types');
check('reservation types carry the 15-minute grid for pickers', ($types[1]['meta']['time_grid']['steps'][1] ?? '') === '07:15');

echo "\n[Reject frees the slot -> queue]\n";
$r = expect('Faculty One asks for a defense (PENDING)', $f1->call('POST', '/api/v1/reservations', ['room_id' => 2, 'type' => 'DEFENSE', 'date' => '2026-12-14', 'start_time' => '13:00', 'end_time' => '14:00', 'purpose' => 'Defense A']), 201);
check('it is PENDING', ($r['status'] ?? '') === 'PENDING');
$q = expect('Faculty Two queues for the same slot', $f2->call('POST', "/api/v1/reservations/{$r['id']}/queue", ['purpose' => 'Defense B', 'type' => 'DEFENSE']), 201);
expect('Program Head declines the first request', $head->call('POST', "/api/v1/reservations/{$r['id']}/reject", ['note' => 'clash']), 200);
$q2 = expect('queue entry', $f2->call('GET', "/api/v1/queue/{$q['id']}"), 200);
check('declining a PENDING request promotes the queue', ($q2['status'] ?? '') === 'SCHEDULED' && !empty($q2['scheduled_reservation_id']), json_encode($q2));
$chk = expect('Adviser checks the queue-made booking', $adviser->call('POST', '/api/v1/reservations/check', ['room_id' => 2, 'type' => 'DEFENSE', 'date' => '2026-12-14', 'start_time' => '13:00', 'end_time' => '14:00', 'purpose' => 'x']), 200);
check('a booking from the queue can be overwritten (only overwrite-held slots cannot)', ($chk['can_overwrite'] ?? null) === true, json_encode($chk));

echo "\n[Too late to approve]\n";
$pdo->exec("INSERT INTO reservations (room_id, type, reservation_date, start_time, end_time, requested_by, purpose, source, status)
            VALUES (5, 'SPECIAL', CURDATE() - INTERVAL 1 DAY, '08:00', '09:00', 4, 'Old request', 'DIRECT', 'PENDING')");
$oldId = (int) $pdo->lastInsertId();
$res = $head->call('POST', "/api/v1/reservations/$oldId/approve", []);
check('approving after the start time -> 409 TOO_LATE', $res[0] === 409 && code($res) === 'TOO_LATE', substr((string) $res[2], 0, 200));
$inbox = expect('approvals inbox', $head->call('GET', '/api/v1/approvals'), 200);
check('past requests are not in the inbox', !in_array($oldId, array_column($inbox['reservations'] ?? [], 'id'), true));

echo "\n[Section clash, cancelling pending / closed bookings]\n";
$res = $f2->call('POST', '/api/v1/reservations', ['room_id' => 5, 'type' => 'MAKEUP', 'date' => '2026-12-07', 'start_time' => '08:00', 'end_time' => '09:00', 'purpose' => 'Make-up', 'offering_id' => 3]);
$checks = array_column($res[1]['error']['fields']['conflicts'] ?? [], 'check');
check('make-up while the section has another class -> 409 (SECTION)', $res[0] === 409 && in_array('SECTION', $checks, true), json_encode($checks));
$pend = expect('Faculty One asks for a defense (PENDING)', $f1->call('POST', '/api/v1/reservations', ['room_id' => 4, 'type' => 'DEFENSE', 'date' => '2026-12-18', 'start_time' => '08:00', 'end_time' => '09:00', 'purpose' => 'Defense X']), 201);
$c = expect('cancel the pending request', $f1->call('POST', "/api/v1/reservations/{$pend['id']}/cancel", []), 200);
check('a PENDING request can be cancelled', ($c['status'] ?? '') === 'CANCELLED');
$res = $f1->call('POST', "/api/v1/reservations/{$pend['id']}/cancel", []);
check('cancelling it again -> 409 (already closed)', $res[0] === 409, substr((string) $res[2], 0, 160));

echo "\n[Overwrite a PENDING request, then undo]\n";
$p = expect('Faculty One asks for a special class (PENDING)', $f1->call('POST', '/api/v1/reservations', ['room_id' => 5, 'type' => 'SPECIAL', 'date' => '2026-12-15', 'start_time' => '09:00', 'end_time' => '10:00', 'purpose' => 'Special', 'offering_id' => 1]), 201);
$ow = expect('Faculty Two overwrites it', $f2->call('POST', "/api/v1/reservations/{$p['id']}/overwrite", ['reason' => 'urgent', 'type' => 'DEFENSE']), 201);
$res = $s1->call('GET', "/api/v1/overwrites/{$ow['id']}");
check('a student who is not part of it cannot open the overwrite (403)', $res[0] === 403, (string) $res[0]);
expect('Faculty One (Reserved) undoes', $f1->call('POST', "/api/v1/overwrites/{$ow['id']}/undo", []), 200);
$back = expect('the request', $f1->call('GET', "/api/v1/reservations/{$p['id']}"), 200);
check('undo returns it as PENDING (never skips the approval)', ($back['status'] ?? '') === 'PENDING', $back['status'] ?? '');

echo "\n[Toggle: weekly off, back on, queue as schedule owner]\n";
$off = expect('Faculty One turns Monday 08-10 off WEEKLY from Dec 7', $f1->call('POST', '/api/v1/meeting-slots/1/release', ['date' => '2026-12-07', 'scope' => 'WEEKLY']), 201);
check('released for Dec 7 and Dec 14', array_column($off['results'] ?? [], 'date') === ['2026-12-07', '2026-12-14'] && count(array_filter($off['results'], fn ($x) => $x['status'] === 'RELEASED')) === 2, json_encode($off));
$mk = expect('Faculty Two books RM-101 on Dec 14 08-10 (make-up)', $f2->call('POST', '/api/v1/reservations', ['room_id' => 1, 'type' => 'MAKEUP', 'date' => '2026-12-14', 'start_time' => '08:00', 'end_time' => '10:00', 'purpose' => 'Make-up', 'offering_id' => 3]), 201);
$on = expect('Faculty One turns it back on WEEKLY', $f1->call('DELETE', '/api/v1/meeting-slots/1/release?date=2026-12-07&scope=WEEKLY'), 200);
$st = array_column($on['results'] ?? [], 'status', 'date');
check('Dec 7 is ON, Dec 14 is QUEUED (room taken)', ($st['2026-12-07'] ?? '') === 'ON' && ($st['2026-12-14'] ?? '') === 'QUEUED', json_encode($on));
$rs = expect('RM-101 schedule Dec 14', $s1->call('GET', '/api/v1/rooms/1/schedule?date=2026-12-14'), 200);
$queue = $rs[0]['queue'] ?? [];
check('room shows the current holder', in_array('Reserved · Two Faculty Jr.', array_column($rs[0]['items'], 'holder_label'), true) || str_contains(json_encode($rs[0]['items']), 'Two Faculty'), json_encode($rs[0]['items']));
check('queue shows the schedule owner by name', ($queue[0]['is_class_owner'] ?? false) === true && str_contains($queue[0]['label'] ?? '', 'schedule owner'), json_encode($queue));
$sch = expect('student1 week of Dec 14', $s1->call('GET', '/api/v1/me/schedule?week_of=2026-12-14'), 200);
$e = $slotOf($sch, 1, '2026-12-14');
check('My Schedule shows WAITING_ROOM', ($e['status'] ?? '') === 'WAITING_ROOM', json_encode($e));
expect('Faculty Two cancels the make-up', $f2->call('POST', "/api/v1/reservations/{$mk['id']}/cancel", ['reason' => 'done']), 200);
$sch = expect('student1 week of Dec 14 again', $s1->call('GET', '/api/v1/me/schedule?week_of=2026-12-14'), 200);
check('the class came back on by itself', ($slotOf($sch, 1, '2026-12-14')['status'] ?? '') === 'SCHEDULED');
$notes = expect('Faculty One notifications', $f1->call('GET', '/api/v1/notifications'), 200);
check('owner told the class is back on', in_array('QUEUE_CLASS_BACK', array_column($notes, 'type'), true));
expect('off again for Dec 14', $f1->call('POST', '/api/v1/meeting-slots/1/release', ['date' => '2026-12-14']), 201);
expect('Faculty Two books it again', $f2->call('POST', '/api/v1/reservations', ['room_id' => 1, 'type' => 'MAKEUP', 'date' => '2026-12-14', 'start_time' => '08:00', 'end_time' => '10:00', 'purpose' => 'Make-up 2', 'offering_id' => 3]), 201);
expect('back on -> queued', $f1->call('DELETE', '/api/v1/meeting-slots/1/release?date=2026-12-14'), 200);
$off2 = expect('turning it off while waiting', $f1->call('POST', '/api/v1/meeting-slots/1/release', ['date' => '2026-12-14']), 201);
check('just leaves the queue', ($off2['results'][0]['status'] ?? '') === 'LEFT_QUEUE', json_encode($off2));

echo "\n[Attendance room used -> MOVED]\n";
$sess = expect('Faculty One takes attendance Wed Dec 9 in LAB-201 (class is in RM-101)', $f1->call('POST', '/api/v1/attendance-sessions', ['offering_id' => 1, 'session_date' => '2026-12-09', 'start_time' => '08:00', 'end_time' => '09:00', 'room_id' => 3]), 201);
check('meeting slot found by itself', ($sess['meeting_slot_id'] ?? null) === 2, json_encode($sess['meeting_slot_id'] ?? null));
check('class recorded as moved', !empty($sess['class_moved']));
$sch = expect('student1 week of Dec 7', $s1->call('GET', '/api/v1/me/schedule?week_of=2026-12-07'), 200);
$e = $slotOf($sch, 2, '2026-12-09');
check('My Schedule: MOVED to LAB-201, from attendance', ($e['status'] ?? '') === 'MOVED' && ($e['room']['code'] ?? '') === 'LAB-201' && ($e['from_attendance'] ?? false) === true, json_encode($e));
$vac = expect('vacant rooms Wed 08:00', $s1->call('GET', '/api/v1/rooms/vacant?at=2026-12-09T08:00&duration=60'), 200);
$codes = array_column($vac, 'code');
check('RM-101 is free, LAB-201 is not', in_array('RM-101', $codes, true) && !in_array('LAB-201', $codes, true), json_encode($codes));
$res = $f1->call('PUT', "/api/v1/attendance-sessions/{$sess['id']}/qr-mode", []);
check('qr-mode without "mode" -> 422, not 500', $res[0] === 422, substr((string) $res[2], 0, 200));
expect('room used changed to "Others…"', $f1->call('PUT', "/api/v1/attendance-sessions/{$sess['id']}", ['room_other' => 'Covered court']), 200);
$e = $slotOf(expect('schedule', $s1->call('GET', '/api/v1/me/schedule?week_of=2026-12-07'), 200), 2, '2026-12-09');
check('My Schedule: held at "Covered court"', array_key_exists('room', $e ?? []) && $e['room'] === null && ($e['room_other'] ?? '') === 'Covered court', json_encode($e));
expect('room used back to RM-101', $f1->call('PUT', "/api/v1/attendance-sessions/{$sess['id']}", ['room_id' => 1]), 200);
$e = $slotOf(expect('schedule', $s1->call('GET', '/api/v1/me/schedule?week_of=2026-12-07'), 200), 2, '2026-12-09');
check('back in its own room: no change left', ($e['status'] ?? '') === 'SCHEDULED' && ($e['room']['code'] ?? '') === 'RM-101', json_encode($e));
expect('session deleted', $f1->call('DELETE', "/api/v1/attendance-sessions/{$sess['id']}"), 204);

echo "\n[Attendance auto-overwrite, delete session gives the room back]\n";
$d = expect('Faculty Two asks for LAB-202 Wed Dec 16 08-09 (PENDING)', $f2->call('POST', '/api/v1/reservations', ['room_id' => 4, 'type' => 'DEFENSE', 'date' => '2026-12-16', 'start_time' => '08:00', 'end_time' => '09:00', 'purpose' => 'Defense C']), 201);
$sess = expect('Faculty One takes attendance there', $f1->call('POST', '/api/v1/attendance-sessions', ['offering_id' => 1, 'session_date' => '2026-12-16', 'start_time' => '08:00', 'end_time' => '09:00', 'room_id' => 4]), 201);
check('one automatic overwrite', count($sess['auto_overwrites'] ?? []) === 1);
check('the request is OVERWRITTEN', $one('SELECT status FROM reservations WHERE id = ?', [$d['id']]) === 'OVERWRITTEN');
expect('session deleted', $f1->call('DELETE', "/api/v1/attendance-sessions/{$sess['id']}"), 204);
check('deleting the session gives the request back (PENDING)', $one('SELECT status FROM reservations WHERE id = ?', [$d['id']]) === 'PENDING');

echo "\n[Attendance on a slot held through an overwrite -> chain]\n";
expect('Faculty Two drops Defense C first (frees their time)', $f2->call('POST', "/api/v1/reservations/{$d['id']}/cancel", []), 200);
$r0 = expect('Faculty Two asks for RM-103 Wed Dec 16 08-09', $f2->call('POST', '/api/v1/reservations', ['room_id' => 5, 'type' => 'DEFENSE', 'date' => '2026-12-16', 'start_time' => '08:00', 'end_time' => '09:00', 'purpose' => 'Defense D']), 201);
$oa = expect('Adviser overwrites it', $adviser->call('POST', "/api/v1/reservations/{$r0['id']}/overwrite", ['reason' => 'needed', 'type' => 'DEFENSE']), 201);
$sess = expect('Faculty One takes attendance in RM-103', $f1->call('POST', '/api/v1/attendance-sessions', ['offering_id' => 1, 'session_date' => '2026-12-16', 'start_time' => '08:00', 'end_time' => '09:00', 'room_id' => 5]), 201);
check('the automatic overwrite continues the chain', ($sess['auto_overwrites'][0]['previous_overwrite_id'] ?? null) === $oa['id'] && ($sess['auto_overwrites'][0]['reserved']['id'] ?? null) === 5, json_encode($sess['auto_overwrites'] ?? []));
$res = $adviser->call('POST', "/api/v1/overwrites/{$oa['id']}/undo", []);
check('older overwrite cannot be undone underneath -> CHAIN_NOT_LAST', $res[0] === 409 && code($res) === 'CHAIN_NOT_LAST', substr((string) $res[2], 0, 200));
expect('session deleted', $f1->call('DELETE', "/api/v1/attendance-sessions/{$sess['id']}"), 204);
expect('now the adviser can undo', $adviser->call('POST', "/api/v1/overwrites/{$oa['id']}/undo", []), 200);

echo "\n[An extra meeting (no class slot) keeps its room busy]\n";
expect('Faculty One takes attendance on Saturday Dec 12 in RM-102 (no class that day)', $f1->call('POST', '/api/v1/attendance-sessions', ['offering_id' => 4, 'session_date' => '2026-12-12', 'start_time' => '10:00', 'end_time' => '11:00', 'room_id' => 2]), 201);
$chk = expect('Faculty Two checks RM-102 then', $f2->call('POST', '/api/v1/reservations/check', ['room_id' => 2, 'type' => 'DEFENSE', 'date' => '2026-12-12', 'start_time' => '10:00', 'end_time' => '11:00', 'purpose' => 'x']), 200);
check('conflict: the attendance session', in_array('ATTENDANCE', array_column($chk['conflicts'] ?? [], 'kind'), true), json_encode($chk['conflicts'] ?? []));

echo "\n[Weekly schedule: teacher / section clash, booked dates -> queue, students told]\n";
$res = $f1->call('PUT', '/api/v1/meeting-slots/5', ['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '09:00', 'room_id' => 5]);
check('teacher already teaches then -> 409 WEEKLY_CONFLICT (TEACHER)', $res[0] === 409 && code($res) === 'WEEKLY_CONFLICT' && ($res[1]['error']['fields']['check'] ?? '') === 'TEACHER', substr((string) $res[2], 0, 250));
$res = $adviser->call('PUT', '/api/v1/meeting-slots/3', ['day_of_week' => 4, 'start_time' => '10:00', 'end_time' => '12:00', 'room_id' => 3]);
check('section already has a class then -> 409 (SECTION)', $res[0] === 409 && ($res[1]['error']['fields']['check'] ?? '') === 'SECTION', substr((string) $res[2], 0, 250));
expect('Faculty Two asks for LAB-201 Thu Dec 17 13-14', $f2->call('POST', '/api/v1/reservations', ['room_id' => 3, 'type' => 'DEFENSE', 'date' => '2026-12-17', 'start_time' => '13:00', 'end_time' => '14:00', 'purpose' => 'Defense E']), 201);
$upd = expect('Adviser moves IT 102 to Thu 13-16 LAB-201 (every week)', $adviser->call('PUT', '/api/v1/meeting-slots/3', ['day_of_week' => 4, 'start_time' => '13:00', 'end_time' => '16:00', 'room_id' => 3]), 200);
check('Dec 17 waits in the queue', in_array('2026-12-17', $upd['effects']['queued_dates'] ?? [], true), json_encode($upd['effects'] ?? null));
check('the 2 enrolled students were told', ($upd['effects']['notified'] ?? 0) === 2);
$sch = expect('student1 week of Dec 14', $s1->call('GET', '/api/v1/me/schedule?week_of=2026-12-14'), 200);
check('My Schedule: Dec 17 WAITING_ROOM', ($slotOf($sch, 3, '2026-12-17')['status'] ?? '') === 'WAITING_ROOM');
$notes = expect('student1 notifications', $s1->call('GET', '/api/v1/notifications'), 200);
check('student told about the permanent change', in_array('SCHEDULE_CHANGED', array_column($notes, 'type'), true));

echo "\n[Suspension only tells the classes it covers]\n";
$before = (int) $one("SELECT COUNT(*) FROM notifications WHERE user_id = 7 AND type = 'SUSPENSION'");
expect('admin suspends LAB-202 on Fri Dec 11 from 13:00', $admin->call('POST', '/api/v1/blocked-dates', ['blocked_date' => '2026-12-11', 'type' => 'SUSPENSION', 'name' => 'Lab maintenance (sample)', 'room_id' => 4, 'start_time' => '13:00']), 201);
check('IT1X student (no class there) is not told', (int) $one("SELECT COUNT(*) FROM notifications WHERE user_id = 7 AND type = 'SUSPENSION'") === $before);

echo "\n[Mayor role removed -> section has no mayor]\n";
expect('admin removes the Mayor role from mayor1', $admin->call('PUT', '/api/v1/users/6/roles', ['roles' => ['STUDENT']]), 200);
check('IT1X mayor cleared', $one('SELECT mayor_id FROM sections WHERE id = 1') === null);
expect('role back', $admin->call('PUT', '/api/v1/users/6/roles', ['roles' => ['STUDENT', 'MAYOR']]), 200);
$pdo->exec('UPDATE sections SET mayor_id = 6 WHERE id = 1');

echo "\n[Housekeeping (once a minute, inside the middleware chain)]\n";
$pdo->exec("INSERT INTO reservations (room_id, type, reservation_date, start_time, end_time, requested_by, purpose, source, status, decided_at)
            VALUES (5, 'DEFENSE', CURDATE() - INTERVAL 2 DAY, '08:00', '09:00', 5, 'Old booking', 'DIRECT', 'APPROVED', NOW())");
$past = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO slot_locks (lock_key, action, locked_by, expires_at) VALUES ('room:5:2000-01-01', 'RESERVE', 4, NOW() - INTERVAL 1 HOUR)");
@unlink(__DIR__ . '/../storage/cache/housekeeping.last');
$f1->call('GET', '/api/v1/me');
check('past APPROVED booking -> COMPLETED', $one('SELECT status FROM reservations WHERE id = ?', [$past]) === 'COMPLETED');
check('expired lock deleted', $one("SELECT COUNT(*) FROM slot_locks WHERE lock_key = 'room:5:2000-01-01'") === '0' || $one("SELECT COUNT(*) FROM slot_locks WHERE lock_key = 'room:5:2000-01-01'") === 0);

echo "\n[Petition lifecycle through every State]\n";
expect('student3 signs (3rd of 3)', $s3->call('POST', '/api/v1/petitions/1/sign', ['availability' => [['day_of_week' => 2, 'start_time' => '13:00', 'end_time' => '16:00']]]), 200);
check('-> THRESHOLD_REACHED', $one('SELECT status FROM petitions WHERE id = 1') === 'THRESHOLD_REACHED');
expect('the mayor signs too (still open for signing)', $mayor->call('POST', '/api/v1/petitions/1/sign', ['availability' => [['day_of_week' => 2, 'start_time' => '13:00', 'end_time' => '16:00']]]), 200);
check('stays THRESHOLD_REACHED, Program Head told only once', $one('SELECT status FROM petitions WHERE id = 1') === 'THRESHOLD_REACHED'
    && (int) $one("SELECT COUNT(*) FROM notifications WHERE user_id = 2 AND type = 'PETITION_THRESHOLD'") === 1);
expect('student1 withdraws (3 left)', $s1->call('DELETE', '/api/v1/petitions/1/sign'), 200);
expect('student3 withdraws (2 left)', $s3->call('DELETE', '/api/v1/petitions/1/sign'), 200);
check('below the minimum -> back to OPEN', $one('SELECT status FROM petitions WHERE id = 1') === 'OPEN');
expect('student3 signs again', $s3->call('POST', '/api/v1/petitions/1/sign', ['availability' => [['day_of_week' => 2, 'start_time' => '13:00', 'end_time' => '16:00']]]), 200);
$res = $head->call('POST', '/api/v1/petitions/1/confirm-claim', ['accept' => true]);
check('confirming before anyone claimed -> 409 NOT_CLAIMED', $res[0] === 409 && code($res) === 'NOT_CLAIMED', substr((string) $res[2], 0, 160));
$res = $f2->call('POST', '/api/v1/petitions/1/claim', []);
check('claiming before it is opened -> 409 INVALID_STATUS_CHANGE (State refuses)', $res[0] === 409 && code($res) === 'INVALID_STATUS_CHANGE', substr((string) $res[2], 0, 160));
expect('Program Head opens it', $head->call('POST', '/api/v1/petitions/1/open', []), 200);
$res = $s1->call('POST', '/api/v1/petitions/1/sign', ['availability' => [['day_of_week' => 2, 'start_time' => '13:00', 'end_time' => '16:00']]]);
check('signing an opened petition -> 409 CLOSED_FOR_SIGNING', $res[0] === 409 && code($res) === 'CLOSED_FOR_SIGNING', substr((string) $res[2], 0, 160));
expect('Faculty Two claims it', $f2->call('POST', '/api/v1/petitions/1/claim', []), 200);
expect('Program Head confirms the claim', $head->call('POST', '/api/v1/petitions/1/confirm-claim', ['accept' => true]), 200);
expect('Program Head schedules it (weekly check passes)', $head->call('POST', '/api/v1/petitions/1/schedule', ['room_id' => 5, 'day_of_week' => 2, 'start_time' => '14:00', 'end_time' => '15:30']), 200);
$res = $head->call('POST', '/api/v1/petitions/1/cancel', ['note' => 'x']);
check('a scheduled petition cannot be cancelled (close it instead) -> 409', $res[0] === 409, substr((string) $res[2], 0, 160));
expect('Program Head closes it', $head->call('POST', '/api/v1/petitions/1/close', []), 200);
check('-> CLOSED', $one('SELECT status FROM petitions WHERE id = 1') === 'CLOSED');

echo "\n[Admin switch: do defense / special / org bookings need approval?]\n";
$t = $f1->call('GET', '/api/v1/reservations/types');
check('switch is on by default', ($t[1]['meta']['approval_required'] ?? null) === true);
check('defense needs approval while on', in_array(['code' => 'DEFENSE', 'needs_approval' => true], array_map(fn ($x) => ['code' => $x['code'], 'needs_approval' => $x['needs_approval']], $t[1]['data']), true));
expect('Program Head cannot change it -> 403', $head->call('PUT', '/api/v1/settings', ['booking_approval_required' => '0']), 403);
$key = expect('admin makes an API key with every scope', $admin->call('POST', '/api/v1/api-keys', ['name' => 'switch test', 'scopes' => ['*']]), 201)['key'] ?? '';
$ch = curl_init("$base/api/v1/settings");
curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => 'PUT', CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => json_encode(['booking_approval_required' => '0']),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', "X-API-Key: $key"]]);
$raw = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
check('an API key cannot flip it -> 403 ADMIN_ACCOUNT_ONLY', $code === 403 && str_contains((string) $raw, 'ADMIN_ACCOUNT_ONLY'), (string) $raw);
expect('bad value -> 422', $admin->call('PUT', '/api/v1/settings', ['booking_approval_required' => 'maybe']), 422);
$set = expect('admin turns approval off', $admin->call('PUT', '/api/v1/settings', ['booking_approval_required' => 'off']), 200);
check('stored as 0', ($set['booking_approval_required'] ?? '') === '0');
$b = expect('Faculty Two books a defense', $f2->call('POST', '/api/v1/reservations', ['room_id' => 5, 'type' => 'DEFENSE', 'date' => '2026-12-18', 'start_time' => '13:00', 'end_time' => '14:00', 'purpose' => 'Defense F']), 201);
check('booked straight away (APPROVED)', ($b['status'] ?? '') === 'APPROVED', $b['status'] ?? '');
$m = expect('the mayor books an org activity', $mayor->call('POST', '/api/v1/reservations', ['room_id' => 5, 'type' => 'ORG', 'date' => '2026-12-18', 'start_time' => '15:00', 'end_time' => '16:00', 'purpose' => 'Org meeting', 'section_id' => 1]), 201);
check('mayor booking also direct while off', ($m['status'] ?? '') === 'APPROVED', $m['status'] ?? '');
expect('admin turns approval back on', $admin->call('PUT', '/api/v1/settings', ['booking_approval_required' => '1']), 200);
$b2 = expect('Faculty Two books another defense', $f2->call('POST', '/api/v1/reservations', ['room_id' => 5, 'type' => 'DEFENSE', 'date' => '2026-12-18', 'start_time' => '09:00', 'end_time' => '10:00', 'purpose' => 'Defense G']), 201);
check('waits for the Program Head again (PENDING)', ($b2['status'] ?? '') === 'PENDING', $b2['status'] ?? '');

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
