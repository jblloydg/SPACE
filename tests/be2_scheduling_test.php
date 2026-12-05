<?php

declare(strict_types=1);

/**
 * End-to-end test of the scheduling engine (BE-2) + the Dec 5 decisions.
 *
 *   1. php database/migrate.php --fresh --seed          (fresh seed: this test expects it)
 *   2. php -S localhost:8000 -t public public/index.php
 *   3. php tests/be2_scheduling_test.php http://localhost:8000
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
$jarDir = sys_get_temp_dir() . '/space_be2_' . getmypid();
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

echo "SPACE BE-2 scheduling test against $base\n\n[Envelope]\n";
$res = $f1->call('GET', '/api/v1/rooms');
check('success has ok:true + data + meta', ($res[1]['ok'] ?? null) === true && array_key_exists('meta', $res[1]));
$res = $f1->call('GET', '/api/v1/nope');
check('error has ok:false + code + message + fields', ($res[1]['ok'] ?? null) === false && ($res[1]['error']['code'] ?? '') === 'NOT_FOUND' && array_key_exists('fields', $res[1]['error']));

echo "\n[Rooms: admin CRUD, tracing number, hide]\n";
$room = expect('admin creates a laboratory', $admin->call('POST', '/api/v1/rooms', ['code' => 'lab-301', 'name' => 'Lab 301', 'room_type' => 'LABORATORY', 'building' => 'IT Building', 'floor' => 3, 'capacity' => 30]), 201);
check('tracing number RM-0006', ($room['room_no'] ?? '') === 'RM-0006', json_encode($room));
check('code uppercased', ($room['code'] ?? '') === 'LAB-301');
expect('bad room type -> 422', $admin->call('POST', '/api/v1/rooms', ['code' => 'X1', 'name' => 'x', 'room_type' => 'LECTURE']), 422);
expect('faculty cannot create rooms -> 403', $f1->call('POST', '/api/v1/rooms', ['code' => 'X2', 'name' => 'x', 'room_type' => 'CLASSROOM']), 403);
expect('admin edits', $admin->call('PUT', "/api/v1/rooms/{$room['id']}", ['capacity' => 32]), 200);
expect('DELETE hides', $admin->call('DELETE', "/api/v1/rooms/{$room['id']}"), 204);
$list = expect('list', $f1->call('GET', '/api/v1/rooms?per_page=100'), 200);
check('hidden room not listed', !in_array('LAB-301', array_column($list, 'code'), true));
$all = expect('admin include_hidden', $admin->call('GET', '/api/v1/rooms?include_hidden=1&per_page=100'), 200);
check('hidden room still in the database', in_array('LAB-301', array_column($all, 'code'), true));
$r = $f1->call('POST', '/api/v1/reservations/check', ['room_id' => $room['id'], 'type' => 'DEFENSE', 'date' => '2026-12-14', 'start_time' => '13:00', 'end_time' => '14:00', 'purpose' => 'x']);
expect('hidden room cannot be booked -> 422', $r, 422);
expect('restore', $admin->call('PUT', "/api/v1/rooms/{$room['id']}", ['restore' => true]), 200);

echo "\n[Subjects: tracing number, type, description, hide]\n";
$sub = expect('create subject', $head->call('POST', '/api/v1/subjects', ['code' => 'it 499', 'title' => 'Sample Seminar', 'description' => 'Placeholder', 'subject_type' => 'LEC_LAB', 'units' => 3]), 201);
check('SUBJ-0005 + LEC_LAB', ($sub['subject_no'] ?? '') === 'SUBJ-0005' && ($sub['subject_type'] ?? '') === 'LEC_LAB', json_encode($sub));
expect('bad subject type -> 422', $head->call('POST', '/api/v1/subjects', ['code' => 'IT 498', 'title' => 'x', 'units' => 3, 'subject_type' => 'LAB']), 422);
expect('DELETE hides subject', $head->call('DELETE', "/api/v1/subjects/{$sub['id']}"), 204);
$subs = expect('subjects list', $s1->call('GET', '/api/v1/subjects?per_page=100'), 200);
check('hidden subject not listed', !in_array('IT 499', array_column($subs, 'code'), true));

echo "\n[15-minute grid]\n";
$r = $f2->call('POST', '/api/v1/reservations', ['room_id' => 2, 'type' => 'MAKEUP', 'offering_id' => 3, 'date' => '2026-12-14', 'start_time' => '13:10', 'end_time' => '15:00', 'purpose' => 'x']);
check('13:10 rejected (not on the 15-min grid) -> 422', $r[0] === 422 && isset($r[1]['error']['fields']['start_time']), $r[2]);
$r = $f2->call('POST', '/api/v1/reservations', ['room_id' => 2, 'type' => 'MAKEUP', 'offering_id' => 3, 'date' => '2026-12-14', 'start_time' => '06:45', 'end_time' => '08:00', 'purpose' => 'x']);
check('06:45 rejected (before 7:00 AM) -> 422', $r[0] === 422);

echo "\n[Vacant Room Finder]\n";
$v = expect('vacant Mon 2026-12-14 08:00 for 60 min', $s1->call('GET', '/api/v1/rooms/vacant?at=2026-12-14T08:00&duration=60'), 200);
$codes = array_column($v, 'code');
check('RM-101 busy (IT 101 class)', !in_array('RM-101', $codes, true), json_encode($codes));
check('RM-102 free', in_array('RM-102', $codes, true));
check('free_until given', isset($v[0]['free_until']));
$v = expect('capacity filter 36+', $s1->call('GET', '/api/v1/rooms/vacant?at=2026-12-14T08:00&duration=60&capacity=36'), 200);
check('labs (35 seats) filtered out', !in_array('LAB-201', array_column($v, 'code'), true));

echo "\n[Reservations: types, conflicts, suggestions]\n";
$types = expect('types', $f1->call('GET', '/api/v1/reservations/types'), 200);
check('5 types', count($types) === 5);
$mk = expect('Faculty Two books a make-up (instant type) -> APPROVED', $f2->call('POST', '/api/v1/reservations', ['room_id' => 2, 'type' => 'MAKEUP', 'offering_id' => 3, 'date' => '2026-12-14', 'start_time' => '13:00', 'end_time' => '15:00', 'purpose' => 'Make-up IT 103']), 201);
check('status APPROVED, Reserved · label', ($mk['status'] ?? '') === 'APPROVED' && str_starts_with($mk['holder_label'] ?? '', 'Reserved · '), json_encode($mk));
expect('make-up for an offering you do not teach -> 403', $f1->call('POST', '/api/v1/reservations', ['room_id' => 3, 'type' => 'MAKEUP', 'offering_id' => 3, 'date' => '2026-12-14', 'start_time' => '13:00', 'end_time' => '14:00', 'purpose' => 'x']), 403);
$chk = expect('Faculty One checks the same room/time', $f1->call('POST', '/api/v1/reservations/check', ['room_id' => 2, 'type' => 'DEFENSE', 'date' => '2026-12-14', 'start_time' => '14:00', 'end_time' => '15:00', 'purpose' => 'Defense']), 200);
check('not ok_to_book, can_queue, can_overwrite', ($chk['ok_to_book'] ?? true) === false && ($chk['can_queue'] ?? false) && ($chk['can_overwrite'] ?? false), json_encode($chk));
check('smart suggestions offered', count($chk['suggestions'] ?? []) > 0);
$r = $f1->call('POST', '/api/v1/reservations', ['room_id' => 2, 'type' => 'DEFENSE', 'date' => '2026-12-14', 'start_time' => '14:00', 'end_time' => '15:00', 'purpose' => 'Defense']);
check('booking a taken slot -> 409 BOOKING_CONFLICT with suggestions', $r[0] === 409 && code($r) === 'BOOKING_CONFLICT' && !empty($r[1]['error']['fields']['suggestions']), $r[2]);
$r = $f1->call('POST', '/api/v1/reservations', ['room_id' => 1, 'type' => 'DEFENSE', 'date' => '2026-12-14', 'start_time' => '09:00', 'end_time' => '10:00', 'purpose' => 'x']);
check('teacher busy in own class -> 409 (TEACHER/ROOM)', $r[0] === 409);
$r = $mayor->call('POST', '/api/v1/reservations', ['room_id' => 5, 'type' => 'MAKEUP', 'date' => '2026-12-14', 'start_time' => '15:00', 'end_time' => '16:00', 'purpose' => 'x']);
check('mayor cannot book a make-up -> 403', $r[0] === 403);
$rv = expect('mayor books a review session for own section', $mayor->call('POST', '/api/v1/reservations', ['room_id' => 5, 'type' => 'REVIEW', 'section_id' => 1, 'date' => '2026-12-14', 'start_time' => '15:00', 'end_time' => '16:00', 'purpose' => 'Review']), 201);
check('mayor booking waits (PENDING)', ($rv['status'] ?? '') === 'PENDING');
$r = $f1->call('POST', '/api/v1/reservations', ['room_id' => 3, 'type' => 'ORG', 'date' => '2026-12-25', 'start_time' => '09:00', 'end_time' => '10:00', 'purpose' => 'x']);
check('holiday (Dec 25) blocked -> 409 with BLOCKED_DATE', $r[0] === 409 && in_array('BLOCKED_DATE', array_column($r[1]['error']['fields']['conflicts'] ?? [], 'check'), true), $r[2]);

echo "\n[Queue]\n";
$q = expect('Faculty One queues for that slot', $f1->call('POST', "/api/v1/reservations/{$mk['id']}/queue", ['purpose' => 'Defense practice', 'type' => 'DEFENSE']), 201);
check('position 1', ($q['position'] ?? 0) === 1, json_encode($q));
expect('queueing twice -> 409', $f1->call('POST', "/api/v1/reservations/{$mk['id']}/queue", ['purpose' => 'again', 'type' => 'DEFENSE']), 409);
$r = $f1->call('POST', '/api/v1/queue', ['room_id' => 5, 'type' => 'ORG', 'date' => '2026-12-14', 'start_time' => '17:00', 'end_time' => '18:00', 'purpose' => 'x']);
check('queueing for a free room -> 409 ROOM_FREE', code($r) === 'ROOM_FREE', $r[2]);

echo "\n[Overwrite: Reserved / Scheduled, chain, undo]\n";
expect('mayor cannot overwrite -> 403', $mayor->call('POST', "/api/v1/reservations/{$mk['id']}/overwrite", ['reason' => 'x']), 403);
expect('own booking cannot be overwritten', $f2->call('POST', "/api/v1/reservations/{$mk['id']}/overwrite", ['reason' => 'x']), 409);
$ow = expect('Faculty One overwrites Faculty Two (no approval)', $f1->call('POST', "/api/v1/reservations/{$mk['id']}/overwrite", ['reason' => 'Owner forgot to release', 'type' => 'DEFENSE']), 201);
check('Reserved = Faculty Two, Scheduled = Faculty One', ($ow['reserved']['id'] ?? 0) === 5 && ($ow['scheduled']['id'] ?? 0) === 4, json_encode($ow));
check('label "Overwritten · Scheduled · …"', str_starts_with($ow['label'] ?? '', 'Overwritten · Scheduled · '));
$orig = expect('original booking', $f2->call('GET', "/api/v1/reservations/{$mk['id']}"), 200);
check('original now OVERWRITTEN', ($orig['status'] ?? '') === 'OVERWRITTEN');
$notes = expect('Faculty Two notifications', $f2->call('GET', '/api/v1/notifications'), 200);
check('Reserved was notified', in_array('OVERWRITE', array_column($notes, 'type'), true));
$r = $adviser->call('POST', "/api/v1/reservations/{$ow['new_reservation_id']}/overwrite", ['reason' => 'x']);
check('overwrite of an overwrite -> 409 OVERWRITE_OF_OVERWRITE', code($r) === 'OVERWRITE_OF_OVERWRITE' && ($r[1]['error']['fields']['on_overwrite_id'] ?? 0) === $ow['id'], $r[2]);
$req = expect('adviser makes a new request on the overwritten slot', $adviser->call('POST', '/api/v1/reservations', ['on_overwrite_id' => $ow['id'], 'purpose' => 'Need it for a defense', 'type' => 'DEFENSE']), 201);
check('request PENDING', ($req['status'] ?? '') === 'PENDING');
expect('Program Head cannot accept it (not his business) -> 403', $head->call('POST', "/api/v1/reservations/{$req['id']}/approve"), 403);
$pend = expect('Scheduled sees it in pending approvals', $f1->call('GET', '/api/v1/reservations?pending_approval=1'), 200);
check('listed for Faculty One', in_array($req['id'], array_column($pend, 'id'), true));
$acc = expect('Scheduled (Faculty One) accepts', $f1->call('POST', "/api/v1/reservations/{$req['id']}/approve"), 200);
$chain = $acc['overwrite_chain'] ?? [];
check('chain: original Reserved = Faculty Two, 2 steps', ($chain['original']['user']['id'] ?? 0) === 5 && count($chain['steps'] ?? []) === 2, json_encode($chain));
check('request became Scheduled (APPROVED, source OVERWRITE)', ($acc['status'] ?? '') === 'APPROVED' && ($acc['source'] ?? '') === 'OVERWRITE');
$second = $chain['steps'][1]['id'] ?? 0;
expect('Program Head cannot undo -> 403', $head->call('POST', "/api/v1/overwrites/$second/undo"), 403);
$r = $f1->call('POST', "/api/v1/overwrites/{$ow['id']}/undo");
check('undo the first while a newer one is active -> 409 CHAIN_NOT_LAST', code($r) === 'CHAIN_NOT_LAST', $r[2]);
expect('Reserved (Faculty Two) undoes the latest', $f2->call('POST', "/api/v1/overwrites/$second/undo", ['note' => 'I need it back']), 200);
expect('Scheduled (Faculty One) undoes the first', $f1->call('POST', "/api/v1/overwrites/{$ow['id']}/undo"), 200);
$orig = expect('original booking again', $f2->call('GET', "/api/v1/reservations/{$mk['id']}"), 200);
check('back to Reserved (APPROVED)', ($orig['status'] ?? '') === 'APPROVED', json_encode($orig['status'] ?? null));
$mine = expect('overwrites list (involved only)', $s1->call('GET', '/api/v1/overwrites'), 200);
check('a student sees none', $mine === []);

echo "\n[Queue promotion -> Scheduled]\n";
expect('Faculty Two cancels the make-up', $f2->call('POST', "/api/v1/reservations/{$mk['id']}/cancel", ['reason' => 'Not needed']), 200);
$q = expect('Faculty One queue entry', $f1->call('GET', "/api/v1/queue/{$q['id']}"), 200);
check('promoted: queue entry SCHEDULED', ($q['status'] ?? '') === 'SCHEDULED' && !empty($q['scheduled_reservation_id']), json_encode($q));
$promoted = expect('promoted booking', $f1->call('GET', "/api/v1/reservations/{$q['scheduled_reservation_id']}"), 200);
check('Scheduled · label, source QUEUE, DEFENSE waits for approval', ($promoted['source'] ?? '') === 'QUEUE' && str_starts_with($promoted['holder_label'] ?? '', 'Scheduled · ') && ($promoted['status'] ?? '') === 'PENDING', json_encode($promoted));
expect('faculty cannot approve -> 403', $f2->call('POST', "/api/v1/reservations/{$promoted['id']}/approve"), 403);
$ap = expect('Program Head approves the defense', $head->call('POST', "/api/v1/reservations/{$promoted['id']}/approve", ['note' => 'OK']), 200);
check('APPROVED', ($ap['status'] ?? '') === 'APPROVED');
expect('approve twice -> 409 (State)', $head->call('POST', "/api/v1/reservations/{$promoted['id']}/approve"), 409);

echo "\n[Release: anonymous to students, visible to Program Head]\n";
expect('Faculty Two cannot release Faculty One class -> 403', $f2->call('POST', '/api/v1/meeting-slots/1/release', ['date' => '2026-12-14']), 403);
expect('wrong weekday -> 422', $f1->call('POST', '/api/v1/meeting-slots/1/release', ['date' => '2026-12-15']), 422);
expect('Faculty One releases Monday 2026-12-14', $f1->call('POST', '/api/v1/meeting-slots/1/release', ['date' => '2026-12-14', 'reason' => 'Seminar']), 201);
$wk = expect('student week view', $s1->call('GET', '/api/v1/me/schedule?week_of=2026-12-14'), 200);
$mon = $wk['days']['Monday'][0] ?? [];
check('RELEASED + "There\'s no class in this hour." (no reason shown)', ($mon['status'] ?? '') === 'RELEASED' && ($mon['note'] ?? '') === "There's no class in this hour.", json_encode($mon));
$rs = expect('student room view RM-101', $s1->call('GET', '/api/v1/rooms/1/schedule?date=2026-12-14'), 200);
$item = $rs[0]['items'][0] ?? [];
check('public sees "Available" with no subject/teacher', ($item['label'] ?? '') === 'Available' && !isset($item['holder_label']), json_encode($item));
$rs = expect('Program Head room view', $head->call('GET', '/api/v1/rooms/1/schedule?date=2026-12-14'), 200);
check('Program Head sees who released', ($rs[0]['items'][0]['released_by'] ?? 0) === 4, json_encode($rs[0]['items'][0] ?? null));
$rel = expect('slot-releases for Program Head', $head->call('GET', '/api/v1/slot-releases'), 200);
check('released_by name shown to Program Head', ($rel[0]['released_by']['id'] ?? 0) === 4);
$rel = expect('slot-releases for Faculty Two', $f2->call('GET', '/api/v1/slot-releases'), 200);
check('another teacher sees nobody else\'s release', $rel === []);
$v = expect('vacant at that hour', $s1->call('GET', '/api/v1/rooms/vacant?at=2026-12-14T08:00&duration=60'), 200);
check('RM-101 now free', in_array('RM-101', array_column($v, 'code'), true));
$n = expect('student notifications', $s1->call('GET', '/api/v1/notifications'), 200);
check('no notification for a release', !in_array('SLOT_RELEASE', array_column($n, 'type'), true));

echo "\n[Online class + Meet link; moved class]\n";
expect('http link rejected -> 422', $f1->call('POST', '/api/v1/meeting-slots/2/changes', ['date' => '2026-12-16', 'change_type' => 'ONLINE', 'meet_link' => 'http://meet.google.com/abc']), 422);
expect('Faculty One marks Wed 2026-12-16 ONLINE', $f1->call('POST', '/api/v1/meeting-slots/2/changes', ['date' => '2026-12-16', 'change_type' => 'ONLINE', 'meet_link' => 'https://meet.google.com/abc-defg-hij']), 201);
$wk = expect('student week view', $s1->call('GET', '/api/v1/me/schedule?week_of=2026-12-16'), 200);
$wed = $wk['days']['Wednesday'][0] ?? [];
check('ONLINE with Meet link, no room', ($wed['status'] ?? '') === 'ONLINE' && ($wed['meet_link'] ?? '') === 'https://meet.google.com/abc-defg-hij' && array_key_exists('room', $wed) && $wed['room'] === null, json_encode($wed));
$n = expect('student notifications', $s1->call('GET', '/api/v1/notifications'), 200);
check('students told about the online class', in_array('CLASS_ONLINE', array_column($n, 'type'), true));
$r = $f2->call('POST', '/api/v1/meeting-slots/4/changes', ['date' => '2026-12-17', 'change_type' => 'MOVED', 'room_id' => 1, 'start_time' => '08:00', 'end_time' => '10:00']);
check('move into a free room -> 201', $r[0] === 201, $r[2]);
$wk = expect('Faculty Two timetable', $f2->call('GET', '/api/v1/me/timetable?week_of=2026-12-17'), 200);
$thu = $wk['days']['Thursday'][0] ?? [];
check('MOVED to RM-101 08:00, original kept', ($thu['status'] ?? '') === 'MOVED' && ($thu['room']['code'] ?? '') === 'RM-101' && ($thu['original']['room']['code'] ?? '') === 'RM-102', json_encode($thu));

echo "\n[Overwrite one date of a class]\n";
$co = expect('Faculty One overwrites Faculty Two class on 2026-12-17', $f1->call('POST', '/api/v1/meeting-slots/4/overwrite', ['date' => '2026-12-17', 'reason' => 'Emergency defense', 'type' => 'DEFENSE']), 201);
$wk = expect('Faculty Two timetable', $f2->call('GET', '/api/v1/me/timetable?week_of=2026-12-17'), 200);
$thu = $wk['days']['Thursday'][0] ?? [];
check('class shows OVERWRITTEN · Scheduled · Faculty One, Reserved = Faculty Two', ($thu['status'] ?? '') === 'OVERWRITTEN' && ($thu['overwrite']['scheduled']['id'] ?? 0) === 4 && ($thu['overwrite']['reserved']['id'] ?? 0) === 5, json_encode($thu));
$r = $adviser->call('POST', '/api/v1/meeting-slots/4/overwrite', ['date' => '2026-12-17', 'reason' => 'x']);
check('overwriting it again -> 409 OVERWRITE_OF_OVERWRITE', code($r) === 'OVERWRITE_OF_OVERWRITE', $r[2]);
expect('Reserved (Faculty Two) undoes', $f2->call('POST', "/api/v1/overwrites/{$co['id']}/undo"), 200);

echo "\n[Slot lock: \"[Name] is claiming this room…\"]\n";
$lk = expect('Faculty Two takes the lock for RM-103 on 2026-12-15', $f2->call('POST', '/api/v1/slot-locks', ['room_id' => 5, 'date' => '2026-12-15', 'action' => 'RESERVE']), 200);
$st = expect('Faculty One polls the status', $f1->call('GET', '/api/v1/slot-locks/status?room_id=5&date=2026-12-15'), 200);
check('locked by Faculty Two, with a message', ($st['locked'] ?? false) && ($st['holder']['id'] ?? 0) === 5 && str_contains($st['message'] ?? '', 'is reserving this room'), json_encode($st));
$r = $f1->call('POST', '/api/v1/reservations', ['room_id' => 5, 'type' => 'ORG', 'date' => '2026-12-15', 'start_time' => '09:00', 'end_time' => '10:00', 'purpose' => 'x']);
check('someone else booking meanwhile -> 423 LOCKED', $r[0] === 423 && code($r) === 'LOCKED', $r[2]);
expect('Faculty Two releases', $f2->call('DELETE', '/api/v1/slot-locks?room_id=5&date=2026-12-15'), 204);
expect('Faculty One can book now', $f1->call('POST', '/api/v1/reservations', ['room_id' => 5, 'type' => 'ORG', 'date' => '2026-12-15', 'start_time' => '09:00', 'end_time' => '10:00', 'purpose' => 'Org meeting']), 201);

echo "\n[Concurrency: two simultaneous bookings, exactly one wins]\n";
$mh = curl_multi_init();
$body = ['room_id' => 3, 'type' => 'DEFENSE', 'date' => '2026-12-16', 'start_time' => '15:00', 'end_time' => '16:00', 'purpose' => 'Race'];
$h1 = $f1->handle('POST', '/api/v1/reservations', $body);
$h2 = $f2->handle('POST', '/api/v1/reservations', $body);
curl_multi_add_handle($mh, $h1);
curl_multi_add_handle($mh, $h2);
do {
    curl_multi_exec($mh, $running);
    curl_multi_select($mh);
} while ($running > 0);
$codes = [curl_getinfo($h1, CURLINFO_HTTP_CODE), curl_getinfo($h2, CURLINFO_HTTP_CODE)];
sort($codes);
check('one 201 and one 409', $codes === [201, 409], json_encode($codes));

echo "\n[Attendance: room used, automatic overwrite, QR]\n";
$sug = expect('room suggestion for IT 101 on Monday', $f1->call('GET', '/api/v1/attendance-sessions/room-suggestion?offering_id=1&date=2026-12-07&start_time=08:00'), 200);
check('pre-fills RM-101, lists rooms, "Others…"', ($sug['suggested_room']['code'] ?? '') === 'RM-101' && count($sug['rooms'] ?? []) >= 5 && ($sug['others_label'] ?? '') === 'Others…', json_encode($sug['suggested_room'] ?? null));
$r = $f1->call('POST', '/api/v1/attendance-sessions', ['offering_id' => 1, 'session_date' => '2026-12-10', 'start_time' => '10:00', 'end_time' => '12:00']);
check('room used missing -> 422', $r[0] === 422 && isset($r[1]['error']['fields']['room_id']), $r[2]);
$sess = expect('session in RM-102 Thu 10-12 (Faculty Two\'s class there)', $f1->call('POST', '/api/v1/attendance-sessions', ['offering_id' => 1, 'session_date' => '2026-12-10', 'start_time' => '10:00', 'end_time' => '12:00', 'room_id' => 2]), 201);
$auto = $sess['auto_overwrites'] ?? [];
check('automatic overwrite of Faculty Two class (source ATTENDANCE)', count($auto) === 1 && ($auto[0]['source'] ?? '') === 'ATTENDANCE' && ($auto[0]['reserved']['id'] ?? 0) === 5, json_encode($auto));
$wk = expect('Faculty Two timetable', $f2->call('GET', '/api/v1/me/timetable?week_of=2026-12-10'), 200);
check('Faculty Two class shows OVERWRITTEN', ($wk['days']['Thursday'][0]['status'] ?? '') === 'OVERWRITTEN');
$up = expect('change room used to "Others…"', $f1->call('PUT', "/api/v1/attendance-sessions/{$sess['id']}", ['room_other' => 'Covered court']), 200);
check('room_used_label "Others", no automatic overwrite now', ($up['room_used_label'] ?? '') === 'Others' && ($up['auto_overwrites'] ?? ['x']) === [], json_encode($up));
$wk = expect('Faculty Two timetable', $f2->call('GET', '/api/v1/me/timetable?week_of=2026-12-10'), 200);
check('Faculty Two class back to SCHEDULED', ($wk['days']['Thursday'][0]['status'] ?? '') === 'SCHEDULED');

$qr = expect('student QR', $s1->call('GET', '/api/v1/me/qr'), 200);
check('payload SPACE-QR:<token>, no id inside', str_starts_with($qr['payload'] ?? '', 'SPACE-QR:') && strlen($qr['payload']) > 30);
$r = $mayor->call('POST', "/api/v1/attendance-sessions/{$sess['id']}/scan", ['qr' => $qr['payload']]);
check('mayor scan while QR mode OFF -> 409 QR_MODE_OFF', code($r) === 'QR_MODE_OFF', $r[2]);
expect('teacher turns QR mode TEACHER', $f1->call('PUT', "/api/v1/attendance-sessions/{$sess['id']}/qr-mode", ['mode' => 'TEACHER']), 200);
expect('mayor still cannot scan -> 403', $mayor->call('POST', "/api/v1/attendance-sessions/{$sess['id']}/scan", ['qr' => $qr['payload']]), 403);
expect('teacher opens it for the mayor (TEACHER_MAYOR)', $f1->call('PUT', "/api/v1/attendance-sessions/{$sess['id']}/qr-mode", ['mode' => 'TEACHER_MAYOR']), 200);
$open = expect('mayor sees the open QR session', $mayor->call('GET', '/api/v1/attendance-sessions/qr-open'), 200);
check('listed for the mayor, without records', count($open) === 1 && !isset($open[0]['records']));
$scan = expect('mayor scans student1', $mayor->call('POST', "/api/v1/attendance-sessions/{$sess['id']}/scan", ['qr' => $qr['payload']]), 200);
check('result shows only the name + status', isset($scan['scanned'], $scan['status']) && count($scan) === 3, json_encode($scan));
expect('mayor cannot open the attendance list -> 403', $mayor->call('GET', "/api/v1/attendance-sessions/{$sess['id']}"), 403);
expect('unknown QR -> 404', $f1->call('POST', "/api/v1/attendance-sessions/{$sess['id']}/scan", ['qr' => 'SPACE-QR:nope']), 404);
$q3 = expect('student3 QR', $s3->call('GET', '/api/v1/me/qr'), 200);
expect('student not in the class -> 422', $f1->call('POST', "/api/v1/attendance-sessions/{$sess['id']}/scan", ['qr' => $q3['payload']]), 422);
$old = $qr['payload'];
expect('student resets QR', $s1->call('POST', '/api/v1/me/qr/reset'), 200);
expect('old QR no longer works -> 404', $f1->call('POST', "/api/v1/attendance-sessions/{$sess['id']}/scan", ['qr' => $old]), 404);

echo "\n[Time status: done (gray) / next]\n";
$wk = expect('Faculty One timetable this week', $f1->call('GET', '/api/v1/me/timetable?week_of=' . date('Y-m-d')), 200);
$statuses = [];
foreach ($wk['days'] ?? [] as $entries) {
    foreach ($entries as $e) {
        $statuses[] = $e['time_status'];
    }
}
check('every class has a time_status, exactly one NEXT at most', $statuses !== [] && !in_array(null, $statuses, true) && count(array_keys($statuses, 'NEXT', true)) <= 1, json_encode($statuses));

echo "\n[Class suspension]\n";
$sp = expect('admin declares a suspension on 2026-12-15 from 13:00', $admin->call('POST', '/api/v1/blocked-dates', ['blocked_date' => '2026-12-15', 'type' => 'SUSPENSION', 'name' => 'Typhoon (sample)', 'start_time' => '13:00']), 201);
check('morning booking kept, cancelled count 0', ($sp['cancelled_bookings'] ?? -1) === 0, json_encode($sp));
$sp2 = expect('whole-day suspension on 2026-12-16', $admin->call('POST', '/api/v1/blocked-dates', ['blocked_date' => '2026-12-16', 'type' => 'SUSPENSION', 'name' => 'Sample suspension']), 201);
check('the race-winner booking was cancelled', ($sp2['cancelled_bookings'] ?? 0) >= 1, json_encode($sp2));
expect('faculty cannot declare -> 403', $f1->call('POST', '/api/v1/blocked-dates', ['blocked_date' => '2026-12-17', 'type' => 'ADMIN', 'name' => 'x']), 403);

echo "\n[Settings]\n";
expect('admin moves the day end to 21:00', $admin->call('PUT', '/api/v1/settings', ['schedule_day_end' => '21:00']), 200);
$r = $f1->call('POST', '/api/v1/reservations/check', ['room_id' => 3, 'type' => 'ORG', 'date' => '2026-12-17', 'start_time' => '21:00', 'end_time' => '21:30', 'purpose' => 'x']);
check('21:30 now outside the grid -> 422', $r[0] === 422, $r[2]);
expect('bad setting -> 422', $admin->call('PUT', '/api/v1/settings', ['schedule_day_end' => '21:10']), 422);
expect('restore 22:00', $admin->call('PUT', '/api/v1/settings', ['schedule_day_end' => '22:00']), 200);


echo "\n[Reports (Program Head + admin)]\n";
$d = expect('daily report', $head->call('GET', '/api/v1/reports/daily?date=2026-12-10'), 200);
check('classes with status labels, enrolled count, room used', isset($d['classes'][0]['status_label'], $d['classes'][0]['enrolled_count']) && array_key_exists('room_used', $d['classes'][0]), json_encode($d['classes'][0] ?? null));
check('who is teaching today', isset($d['faculty'][0]['status']));
$m = expect('faculty activity for December', $head->call('GET', '/api/v1/reports/faculty-activity?month=2026-12'), 200);
check('31 days in the chart, 3 series', count($m['charts']['per_day']['labels'] ?? []) === 31 && count($m['charts']['per_day']['series'] ?? []) === 3);
$l = expect('teaching load', $head->call('GET', '/api/v1/reports/teaching-load'), 200);
check('faculty -> subjects with enrolled counts', isset($l['faculty'][0]['subjects'][0]['enrolled_count']));
$u = expect('room usage', $admin->call('GET', '/api/v1/reports/room-usage?date_from=2026-12-01&date_to=2026-12-18'), 200);
check('"Others" counted as one group', ($u['others_sessions'] ?? 0) >= 1 && in_array('Others', $u['charts']['room_used_incl_others']['labels'] ?? [], true), json_encode($u['others_sessions'] ?? null));
expect('summary tiles', $admin->call('GET', '/api/v1/reports/summary'), 200);
expect('teacher cannot open reports -> 403', $f1->call('GET', '/api/v1/reports/daily'), 403);
expect('student cannot open reports -> 403', $s1->call('GET', '/api/v1/reports/teaching-load'), 403);
$own = expect('teacher sees own load', $f1->call('GET', '/api/v1/faculty/4/load'), 200);
check('own subjects listed with student counts', ($own['subject_count'] ?? 0) >= 1);
expect('teacher cannot see another teacher load -> 403', $f1->call('GET', '/api/v1/faculty/5/load'), 403);

echo "\n[Petitions]\n";
$p = expect('seeded petition (2 of 3)', $s1->call('GET', '/api/v1/petitions/1'), 200);
check('i_signed + progress', ($p['i_signed'] ?? false) && ($p['signature_count'] ?? 0) === 2);
expect('signing twice -> 409', $s1->call('POST', '/api/v1/petitions/1/sign', ['availability' => [['day_of_week' => 2, 'start_time' => '13:00', 'end_time' => '15:00']]]), 409);
expect('availability off the grid -> 422', $s3->call('POST', '/api/v1/petitions/1/sign', ['availability' => [['day_of_week' => 2, 'start_time' => '13:05', 'end_time' => '16:00']]]), 422);
$p = expect('student3 signs (3rd)', $s3->call('POST', '/api/v1/petitions/1/sign', ['availability' => [['day_of_week' => 2, 'start_time' => '13:00', 'end_time' => '16:00']]]), 200);
check('THRESHOLD_REACHED', ($p['status'] ?? '') === 'THRESHOLD_REACHED', json_encode($p['status'] ?? null));
$dm = expect('demand / best slots', $head->call('GET', '/api/v1/petitions/1/demand?minutes=90'), 200);
check('best slot fits 3 of 3 on Tuesday', ($dm['best_slots'][0]['fits'] ?? 0) === 3 && ($dm['best_slots'][0]['day_of_week'] ?? 0) === 2, json_encode($dm['best_slots'][0] ?? null));
expect('teacher cannot open -> 403', $f1->call('POST', '/api/v1/petitions/1/open'), 403);
expect('claim before opening -> 409', $f1->call('POST', '/api/v1/petitions/1/claim'), 409);
expect('Program Head opens', $head->call('POST', '/api/v1/petitions/1/open'), 200);
expect('Faculty One claims', $f1->call('POST', '/api/v1/petitions/1/claim'), 200);
expect('Faculty Two claims too -> 409', $f2->call('POST', '/api/v1/petitions/1/claim'), 409);
$appr = expect('Program Head approvals inbox', $head->call('GET', '/api/v1/approvals'), 200);
check('claim waiting for confirmation', count($appr['petition_claims'] ?? []) === 1);
$p = expect('Program Head confirms the claim', $head->call('POST', '/api/v1/petitions/1/confirm-claim', ['accept' => true]), 200);
check('FACULTY_ASSIGNED', ($p['status'] ?? '') === 'FACULTY_ASSIGNED');
$p = expect('Program Head schedules Tue 14:00-15:30 in RM-103', $head->call('POST', '/api/v1/petitions/1/schedule', ['room_id' => 5, 'day_of_week' => 2, 'start_time' => '14:00', 'end_time' => '15:30']), 200);
check('SCHEDULED with an offering', ($p['status'] ?? '') === 'SCHEDULED' && !empty($p['offering_id']), json_encode($p));
$n = expect('petitioner notifications', $s3->call('GET', '/api/v1/notifications'), 200);
check('petitioners told it is scheduled', in_array('PETITION_SCHEDULED', array_column($n, 'type'), true));
$np = expect('student files a new petition', $s3->call('POST', '/api/v1/petitions', ['subject_id' => 4, 'kind' => 'SUMMER', 'availability' => [['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '12:00']]]), 201);
$r = $s1->call('POST', '/api/v1/petitions', ['subject_id' => 4, 'kind' => 'SUMMER', 'availability' => [['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '12:00']]]);
check('duplicate petition -> 409 PETITION_EXISTS (sign it instead)', code($r) === 'PETITION_EXISTS', $r[2]);
expect('teacher cannot file a petition -> 403', $f1->call('POST', '/api/v1/petitions', ['subject_id' => 2, 'availability' => [['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '09:00']]]), 403);
$c = expect('creator alone cancels', $s3->call('POST', "/api/v1/petitions/{$np['id']}/cancel", ['note' => 'Changed my mind']), 200);
check('CANCELLED', ($c['status'] ?? '') === 'CANCELLED');

echo "\n[Announcements]\n";
$a = expect('Program Head posts for students + notifies', $head->call('POST', '/api/v1/announcements', ['title' => 'Room change week', 'body' => 'Check My Schedule.', 'audience' => 'STUDENTS', 'notify' => true]), 201);
$list = expect('student sees it', $s1->call('GET', '/api/v1/announcements'), 200);
check('listed for students', in_array($a['id'], array_column($list, 'id'), true));
$list = expect('faculty list', $f2->call('GET', '/api/v1/announcements'), 200);
check('not listed for faculty-only users', !in_array($a['id'], array_column($list, 'id'), true));
expect('student cannot post -> 403', $s1->call('POST', '/api/v1/announcements', ['title' => 'x', 'body' => 'y']), 403);

echo "\n[API keys (Decorator middleware)]\n";
$k = expect('admin creates a read-only rooms key for Faculty One', $admin->call('POST', '/api/v1/api-keys', ['name' => 'Hallway display', 'user_id' => 4, 'scopes' => ['rooms:read']]), 201);
check('key shown once, starts with space_', str_starts_with($k['key'] ?? '', 'space_'));
$keys = expect('list', $admin->call('GET', '/api/v1/api-keys'), 200);
check('list never shows the key', !str_contains(json_encode($keys), $k['key']));
expect('bad scope -> 422', $admin->call('POST', '/api/v1/api-keys', ['name' => 'x', 'scopes' => ['nope:read']]), 422);
expect('faculty cannot manage keys -> 403', $f1->call('GET', '/api/v1/api-keys'), 403);
$call = static function (string $method, string $path, ?string $key, ?array $body = null) use ($base): array {
    $ch = curl_init($base . $path);
    $headers = ['Accept: application/json'];
    if ($key !== null) {
        $headers[] = 'X-API-Key: ' . $key;
    }
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers]);
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$status, json_decode((string) $raw, true), $raw];
};
expect('no login, no key -> 401', $call('GET', '/api/v1/rooms', null), 401);
expect('with the key -> 200 (no cookie, no CSRF)', $call('GET', '/api/v1/rooms', $k['key']), 200);
$r = $call('GET', '/api/v1/reservations', $k['key']);
check('outside its scopes -> 403 SCOPE_MISSING', $r[0] === 403 && code($r) === 'SCOPE_MISSING', $r[2]);
$r = $call('GET', '/api/v1/rooms', 'space_wrong');
check('wrong key -> 401 INVALID_API_KEY', $r[0] === 401 && code($r) === 'INVALID_API_KEY');
$w = expect('admin creates a write key for Faculty One', $admin->call('POST', '/api/v1/api-keys', ['name' => 'Booking bot', 'user_id' => 4, 'scopes' => ['reservations:write']]), 201);
$r = $call('POST', '/api/v1/reservations', $w['key'], ['room_id' => 4, 'type' => 'DEFENSE', 'date' => '2026-12-18', 'start_time' => '08:00', 'end_time' => '09:00', 'purpose' => 'Booked through the API']);
check('write with a key works without CSRF; acts as Faculty One', $r[0] === 201 && ($r[1]['data']['requested_by'] ?? 0) === 4, $r[2]);
expect('admin revokes', $admin->call('POST', "/api/v1/api-keys/{$k['id']}/revoke"), 200);
expect('revoked key -> 401', $call('GET', '/api/v1/rooms', $k['key']), 401);

echo "\n[Rate limit]\n";
expect('admin sets 10 calls per minute', $admin->call('PUT', '/api/v1/settings', ['api_rate_limit_per_minute' => '10']), 200);
$codes = [];
for ($i = 0; $i < 12; $i++) {
    $codes[] = $s3->call('GET', '/api/v1/rooms')[0];
}
check('11th call in a minute -> 429', in_array(429, $codes, true) && $codes[0] === 200, json_encode($codes));
$r = $s3->call('GET', '/api/v1/rooms');
check('code RATE_LIMITED', code($r) === 'RATE_LIMITED');

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
