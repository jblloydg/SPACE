<?php

declare(strict_types=1);

/**
 * End-to-end smoke test for the SPACE API.
 *
 *   1. php database/migrate.php --fresh --seed
 *   2. php -S localhost:8000 -t public public/index.php      (other terminal)
 *   3. php tests/api_smoke_test.php http://localhost:8000
 *
 * Needs APP_ENV=local and AUTH_DRIVER=dev (uses /dev/login instead of Google).
 * Each seeded user gets their own cookie jar, like separate browsers.
 */

$base = rtrim($argv[1] ?? 'http://localhost:8000', '/');
$envFile = __DIR__ . '/../.env';
$domain = 'school.edu.ph';
if (is_file($envFile) && preg_match('/^SCHOOL_EMAIL_DOMAIN=(\S+)/m', file_get_contents($envFile), $m)) {
    $domain = $m[1];
}

$passed = 0;
$failed = 0;
$jarDir = sys_get_temp_dir() . '/space_test_' . getmypid();
@mkdir($jarDir);

final class Client
{
    public ?string $csrf = null;

    public function __construct(public string $base, public string $jar)
    {
    }

    public function call(string $method, string $path, ?array $body = null, bool $withCsrf = true): array
    {
        $ch = curl_init($this->base . $path);
        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        if ($withCsrf && $this->csrf !== null && $method !== 'GET') {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_COOKIEJAR      => $this->jar,
            CURLOPT_COOKIEFILE     => $this->jar,
        ]);
        $raw = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$status, json_decode((string) $raw, true), $raw];
    }

    public function login(string $email, bool $remember = false): self
    {
        $this->call('GET', '/dev/login?json=1&email=' . urlencode($email) . ($remember ? '&remember=1' : ''));
        [, $me] = $this->call('GET', '/api/v1/me');
        $this->csrf = $me['data']['csrf_token'] ?? null;
        return $this;
    }
}

function check(string $label, bool $ok, string $extra = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  PASS  $label\n";
    } else {
        $failed++;
        echo "  FAIL  $label  $extra\n";
    }
}

function expect(string $label, array $res, int $status): array
{
    check($label, $res[0] === $status, "(got {$res[0]}: " . substr((string) $res[2], 0, 300) . ')');
    return $res[1]['data'] ?? [];
}

$as = static function (string $who, bool $remember = false) use ($base, $jarDir, $domain): Client {
    return (new Client($base, "$jarDir/$who.txt"))->login("$who@$domain", $remember);
};

echo "SPACE API smoke test against $base\n\n";

// ------------------------------------------------------------------
echo "[Auth, CSRF, sessions]\n";
$anon = new Client($base, "$jarDir/anon.txt");
expect('anonymous GET /terms -> 401', $anon->call('GET', '/api/v1/terms'), 401);
$res = $anon->call('GET', '/dev/login?json=1&email=someone@gmail.com');
expect('non-school domain rejected -> 403', $res, 403);

$admin = $as('admin');
$head = $as('programhead');
$adviser = $as('adviser1');
$f1 = $as('faculty1');
$f2 = $as('faculty2');
$mayor = $as('mayor1');
$s1 = $as('student1');
$s2 = $as('student2');
$s3 = $as('student3');

$me = expect('student1 GET /me', $s1->call('GET', '/api/v1/me'), 200);
check('csrf token returned', strlen($s1->csrf ?? '') === 64);
check('name formatted "Last, First M."', ($me['name_last_first'] ?? '') === 'Student, One S.', $me['name_last_first'] ?? '');
expect('POST without CSRF -> 403', $s1->call('POST', '/api/v1/join-requests', ['request_type' => 'REGULAR', 'section_id' => 2], false), 403);
$f2me = expect('faculty2 GET /me', $f2->call('GET', '/api/v1/me'), 200);
check('no-middle-name + suffix: "Faculty, Two, Jr."', ($f2me['name_last_first'] ?? '') === 'Faculty, Two, Jr.', $f2me['name_last_first'] ?? '');
check('first-last format: "Two Faculty Jr."', ($f2me['name_first_last'] ?? '') === 'Two Faculty Jr.', $f2me['name_first_last'] ?? '');

// ------------------------------------------------------------------
echo "\n[Terms, pre-electives, subjects]\n";
expect('student cannot create term -> 403', $s1->call('POST', '/api/v1/terms', ['school_year' => '2027-2028', 'semester' => 'FIRST', 'start_date' => '2027-08-09', 'end_date' => '2027-12-17']), 403);
expect('bad school year -> 422', $head->call('POST', '/api/v1/terms', ['school_year' => '2027-2029', 'semester' => 'FIRST', 'start_date' => '2027-08-09', 'end_date' => '2027-12-17']), 422);
$term = expect('program head creates term -> 201', $head->call('POST', '/api/v1/terms', ['school_year' => '2027-2028', 'semester' => 'FIRST', 'start_date' => '2027-08-09', 'end_date' => '2027-12-17']), 201);
check('default label generated', ($term['label'] ?? '') === '1st Sem 2027-2028');
expect('duplicate term -> 409', $head->call('POST', '/api/v1/terms', ['school_year' => '2027-2028', 'semester' => 'FIRST', 'start_date' => '2027-08-09', 'end_date' => '2027-12-17']), 409);
expect('update term (PATCH-style partial PUT)', $head->call('PUT', "/api/v1/terms/{$term['id']}", ['label' => 'AY 27-28 S1']), 200);
expect('delete unused term -> 204', $head->call('DELETE', "/api/v1/terms/{$term['id']}"), 204);
expect('delete term with sections -> 409', $head->call('DELETE', '/api/v1/terms/1'), 409);
$list = $s1->call('GET', '/api/v1/subjects?per_page=2');
check('pagination meta', ($list[1]['meta']['per_page'] ?? 0) === 2 && ($list[1]['meta']['total'] ?? 0) >= 4);
expect('create subject', $head->call('POST', '/api/v1/subjects', ['code' => 'it 104', 'title' => 'Sample Subject D', 'units' => 3]), 201);
expect('pre-elective code validation -> 422', $head->call('POST', '/api/v1/pre-electives', ['code' => 'B4N!', 'name' => 'x']), 422);

// ------------------------------------------------------------------
echo "\n[Sections]\n";
$sec = expect('adviser creates 3rd-year MGD section -> 201', $adviser->call('POST', '/api/v1/sections', ['term_id' => 1, 'year_level' => 3, 'pre_elective_id' => 2, 'letter' => 'b']), 201);
check('code auto-generated ITMGD3B', ($sec['code'] ?? '') === 'ITMGD3B', $sec['code'] ?? '');
check('adviser set to creator', (int) ($sec['adviser_id'] ?? 0) === 3);
expect('1st year with pre-elective -> 422', $adviser->call('POST', '/api/v1/sections', ['term_id' => 1, 'year_level' => 1, 'pre_elective_id' => 1, 'letter' => 'C']), 422);
expect('duplicate code in term -> 422', $adviser->call('POST', '/api/v1/sections', ['term_id' => 1, 'year_level' => 1, 'letter' => 'X']), 422);
$edited = expect('edit code manually', $adviser->call('PUT', "/api/v1/sections/{$sec['id']}", ['code' => 'itmgd3b-x']), 200);
check('custom code kept (uppercased)', ($edited['code'] ?? '') === 'ITMGD3B-X');
$prev = expect('preview code', $s1->call('GET', '/api/v1/sections/preview-code?year_level=4&pre_elective_id=3&letter=a'), 200);
check('preview = ITMMD4A', ($prev['code'] ?? '') === 'ITMMD4A');
expect('faculty cannot create section -> 403', $f1->call('POST', '/api/v1/sections', ['term_id' => 1, 'year_level' => 2, 'letter' => 'A']), 403);

// ------------------------------------------------------------------
echo "\n[Offerings and claims]\n";
$off = expect('adviser assigns IT 102 to IT1Y -> 201', $adviser->call('POST', '/api/v1/offerings', ['section_id' => 2, 'subject_id' => 2]), 201);
expect('same subject twice -> 409', $adviser->call('POST', '/api/v1/offerings', ['section_id' => 2, 'subject_id' => 2]), 409);
expect('student cannot claim -> 403', $s1->call('POST', "/api/v1/offerings/{$off['id']}/claim"), 403);

// Race: two teachers claim at the SAME time — exactly one must win.
$mh = curl_multi_init();
$handles = [];
foreach ([$f1, $f2] as $i => $c) {
    $h = curl_init("$base/api/v1/offerings/{$off['id']}/claim");
    curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $c->jar,
        CURLOPT_HTTPHEADER => ['X-CSRF-Token: ' . $c->csrf, 'Accept: application/json']]);
    curl_multi_add_handle($mh, $h);
    $handles[$i] = $h;
}
do {
    curl_multi_exec($mh, $running);
    curl_multi_select($mh);
} while ($running > 0);
$codes = array_map(static fn ($h) => curl_getinfo($h, CURLINFO_HTTP_CODE), $handles);
sort($codes);
check('simultaneous claims: one 200, one 409', $codes === [200, 409], json_encode($codes));
$winner = expect('offering now has a teacher', $s1->call('GET', "/api/v1/offerings/{$off['id']}"), 200);
$winnerClient = (int) $winner['teacher_id'] === 4 ? $f1 : $f2;
expect('reassign by mayor/student -> 403', $mayor->call('POST', "/api/v1/offerings/{$off['id']}/reassign", ['teacher_id' => 5]), 403);
$re = expect('adviser reassigns to faculty2', $adviser->call('POST', "/api/v1/offerings/{$off['id']}/reassign", ['teacher_id' => 5, 'reason' => 'load balancing']), 200);
check('teacher changed', (int) $re['teacher_id'] === 5);
expect('reassign to a student -> 422', $adviser->call('POST', "/api/v1/offerings/{$off['id']}/reassign", ['teacher_id' => 7]), 422);
$un = expect('unclaimed filter', $f1->call('GET', '/api/v1/offerings?unclaimed=1'), 200);
check('only unclaimed listed', array_reduce($un, static fn ($ok, $o) => $ok && $o['teacher_id'] === null, true));

// ------------------------------------------------------------------
echo "\n[Meeting slots]\n";
expect('room clash -> 409', $adviser->call('POST', '/api/v1/meeting-slots', ['offering_id' => $off['id'], 'day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '11:00', 'room_id' => 1]), 409);
expect('end before start -> 422', $adviser->call('POST', '/api/v1/meeting-slots', ['offering_id' => $off['id'], 'day_of_week' => 2, 'start_time' => '11:00', 'end_time' => '09:00', 'room_id' => 2]), 422);
expect('valid slot -> 201', $adviser->call('POST', '/api/v1/meeting-slots', ['offering_id' => $off['id'], 'day_of_week' => 2, 'start_time' => '08:00', 'end_time' => '11:00', 'room_id' => 4, 'slot_type' => 'LAB']), 201);

// ------------------------------------------------------------------
echo "\n[Join requests]\n";
$jr = expect('student3 REGULAR request for IT1Y -> 201', $s3->call('POST', '/api/v1/join-requests', ['request_type' => 'REGULAR', 'section_id' => 2]), 201);
expect('second regular request same term -> 409', $s3->call('POST', '/api/v1/join-requests', ['request_type' => 'REGULAR', 'section_id' => 1]), 409);
expect('missing section_id -> 422', $s3->call('POST', '/api/v1/join-requests', ['request_type' => 'REGULAR']), 422);
expect('mayor of another section cannot confirm -> 403', $mayor->call('POST', "/api/v1/join-requests/{$jr['id']}/confirm"), 403);
expect('faculty2 (teaches in IT1Y now) confirms regular -> 200', $f2->call('POST', "/api/v1/join-requests/{$jr['id']}/confirm", ['note' => 'welcome']), 200);
$enr = expect('student3 enrollments', $s3->call('GET', '/api/v1/enrollments?status=ACTIVE'), 200);
check('regular confirm enrolled in every IT1Y offering (2)', count($enr) === 2, (string) count($enr));
expect('confirm twice -> 409', $adviser->call('POST', "/api/v1/join-requests/{$jr['id']}/confirm"), 409);

$jr2 = expect('student3 IRREGULAR request for IT1X IT 103 -> 201', $s3->call('POST', '/api/v1/join-requests', ['request_type' => 'IRREGULAR', 'offering_id' => 3, 'message' => 'back subject']), 201);
$vis = expect('mayor sees requests of own section', $mayor->call('GET', '/api/v1/join-requests?status=PENDING'), 200);
check('mayor list has can_decide=true for it', (bool) array_filter($vis, static fn ($r) => (int) $r['id'] === (int) $jr2['id'] && $r['can_decide']));
expect('mayor confirms in own section -> 200', $mayor->call('POST', "/api/v1/join-requests/{$jr2['id']}/confirm"), 200);
expect('irregular for already-enrolled offering -> 409', $s3->call('POST', '/api/v1/join-requests', ['request_type' => 'IRREGULAR', 'offering_id' => 3]), 409);

$own = expect('mayor requests IT1Y offering', $mayor->call('POST', '/api/v1/join-requests', ['request_type' => 'IRREGULAR', 'offering_id' => 4]), 201);
expect('nobody decides their own request -> 403', $mayor->call('POST', "/api/v1/join-requests/{$own['id']}/confirm"), 403);
expect('adviser rejects -> 200', $adviser->call('POST', "/api/v1/join-requests/{$own['id']}/reject", ['note' => 'test']), 200);
$pend = expect('student2 sees own pending request', $s2->call('GET', '/api/v1/join-requests'), 200);
check('student2 only sees own', count($pend) === 1 && (int) $pend[0]['student_id'] === 8);
expect('student1 cannot see student2 request -> 404', $s1->call('GET', '/api/v1/join-requests/3'), 404);
expect('student2 cancels own pending -> 200', $s2->call('DELETE', '/api/v1/join-requests/3'), 200);

// ------------------------------------------------------------------
echo "\n[Enrollments: removal rules]\n";
$enr1 = expect('faculty1 lists IT 101 (IT1X) class', $f1->call('GET', '/api/v1/enrollments?offering_id=1&status=ACTIVE'), 200);
$s1row = array_values(array_filter($enr1, static fn ($e) => (int) $e['student_id'] === 7))[0] ?? null;
check('student1 is in the class list', $s1row !== null);
expect('mayor CANNOT remove -> 403', $mayor->call('DELETE', "/api/v1/enrollments/{$s1row['id']}"), 403);
expect('other teacher cannot remove -> 403', $f2->call('DELETE', "/api/v1/enrollments/{$s1row['id']}"), 403);
expect('assigned teacher removes -> 200', $f1->call('DELETE', "/api/v1/enrollments/{$s1row['id']}?reason=test"), 200);
expect('adviser reinstates (PUT status ACTIVE) -> 200', $adviser->call('PUT', "/api/v1/enrollments/{$s1row['id']}", ['status' => 'ACTIVE']), 200);

// ------------------------------------------------------------------
echo "\n[Attendance]\n";
$sess = expect('faculty1 opens session for IT 101 -> 201', $f1->call('POST', '/api/v1/attendance-sessions', ['offering_id' => 1, 'meeting_slot_id' => 1, 'session_date' => '2026-12-07', 'start_time' => '08:00', 'room_id' => 1, 'topic' => 'Intro']), 201);
check('records pre-filled for the 2 enrolled students', (int) $sess['present_count'] === 2, (string) $sess['present_count']);
expect('faculty2 cannot take this attendance -> 403', $f2->call('POST', "/api/v1/attendance-sessions/{$sess['id']}/records", ['records' => [['student_id' => 7, 'status' => 'ABSENT']]]), 403);
expect('mayor cannot take attendance -> 403', $mayor->call('POST', '/api/v1/attendance-sessions', ['offering_id' => 1, 'session_date' => '2026-12-08', 'start_time' => '08:00']), 403);
$marked = expect('teacher marks LATE + EXCUSED', $f1->call('POST', "/api/v1/attendance-sessions/{$sess['id']}/records", ['records' => [['student_id' => 7, 'status' => 'LATE', 'remarks' => '10 min'], ['student_id' => 6, 'status' => 'excused']]]), 200);
check('statuses saved', count(array_filter($marked, static fn ($r) => in_array($r['status'], ['LATE', 'EXCUSED'], true))) === 2);
expect('bad status -> 422', $f1->call('POST', "/api/v1/attendance-sessions/{$sess['id']}/records", ['records' => [['student_id' => 7, 'status' => 'SLEEPING']]]), 422);
expect('not-enrolled student -> 422', $f1->call('POST', "/api/v1/attendance-sessions/{$sess['id']}/records", ['records' => [['student_id' => 8, 'status' => 'PRESENT']]]), 422);
expect('close session', $f1->call('PUT', "/api/v1/attendance-sessions/{$sess['id']}", ['status' => 'CLOSED']), 200);
expect('changes after close -> 409', $f1->call('POST', "/api/v1/attendance-sessions/{$sess['id']}/records", ['records' => [['student_id' => 7, 'status' => 'PRESENT']]]), 409);
$mine = expect('student1 sees own attendance', $s1->call('GET', '/api/v1/attendance-records'), 200);
check('only own rows', count($mine) >= 1 && count(array_filter($mine, static fn ($r) => (int) $r['student_id'] !== 7)) === 0);
expect('student cannot list sessions -> 403', $s1->call('GET', '/api/v1/attendance-sessions'), 403);
$full = expect('adviser views session with records', $adviser->call('GET', "/api/v1/attendance-sessions/{$sess['id']}"), 200);
check('records included', count($full['records'] ?? []) === 2);

// ------------------------------------------------------------------
echo "\n[Schedule builder]\n";
$sch = expect('student1 term schedule', $s1->call('GET', '/api/v1/me/schedule'), 200);
check('3 offerings, 9 units', count($sch['offerings'] ?? []) === 3 && (float) $sch['total_units'] === 9.0, json_encode([count($sch['offerings'] ?? []), $sch['total_units'] ?? null]));
check('Monday has IT 101 08:00', ($sch['days']['Monday'][0]['start_time'] ?? '') === '08:00');
// BE-2 tables: release Monday 2026-12-07 slot 1, move Thursday 2026-12-10 slot 4 to RM-101.
$pdo = null;
if (preg_match_all('/^(DB_\w+)=(.*)$/m', (string) file_get_contents($envFile), $mm)) {
    $env = array_combine($mm[1], array_map(static fn ($v) => trim(preg_replace('/\s+#.*$/', '', $v), "\"' "), $mm[2]));
    $pdo = new PDO("mysql:host={$env['DB_HOST']};port={$env['DB_PORT']};dbname={$env['DB_DATABASE']}", $env['DB_USERNAME'], $env['DB_PASSWORD']);
    $pdo->exec("INSERT INTO slot_releases (meeting_slot_id, release_date, reason, released_by) VALUES (1, '2026-12-07', 'Faculty meeting', 4)");
    $pdo->exec("INSERT INTO slot_changes (meeting_slot_id, change_date, change_type, new_room_id, new_start_time, new_end_time, reason) VALUES (4, '2026-12-10', 'MOVED', 1, '13:00', '15:00', 'Room under repair')");
}
$wk = expect('week view (any date in the week)', $s1->call('GET', '/api/v1/me/schedule?week_of=2026-12-09'), 200);
check('week normalized to Monday 2026-12-07', ($wk['week']['start'] ?? '') === '2026-12-07');
check('Monday IT 101 RELEASED', ($wk['days']['Monday'][0]['status'] ?? '') === 'RELEASED');
$thu = $wk['days']['Thursday'][0] ?? [];
check('Thursday IT 103 MOVED to RM-101 13:00', ($thu['status'] ?? '') === 'MOVED' && ($thu['room']['code'] ?? '') === 'RM-101' && ($thu['start_time'] ?? '') === '13:00');
check('original kept for MOVED', ($thu['original']['room']['code'] ?? '') === 'RM-102');
expect('student cannot view another schedule -> 403', $s1->call('GET', '/api/v1/students/9/schedule'), 403);
expect('faculty can view a student schedule', $f1->call('GET', '/api/v1/students/9/schedule'), 200);
expect('bad week_of -> 422', $s1->call('GET', '/api/v1/me/schedule?week_of=12/09/2026'), 422);

// ------------------------------------------------------------------
echo "\n[Profile and settings]\n";
expect('admin rejects invalid regex -> 422', $admin->call('PUT', '/api/v1/settings', ['student_id_pattern' => '^[0-9{4}$']), 422);
expect('non-admin cannot change settings -> 403', $head->call('PUT', '/api/v1/settings', ['student_id_example' => 'x']), 403);
expect('admin sets ID format', $admin->call('PUT', '/api/v1/settings', ['student_id_pattern' => '^[0-9]{4}-[0-9]{4}$', 'student_id_example' => '2026-0001']), 200);
expect('middle name required unless ticked -> 422', $s2->call('PUT', '/api/v1/me/profile', ['last_name' => 'Student', 'first_name' => 'Two', 'no_middle_name' => false, 'student_id' => '2025-0003', 'year_level' => 2]), 422);
expect('wrong ID format -> 422', $s2->call('PUT', '/api/v1/me/profile', ['last_name' => 'Student', 'first_name' => 'Two', 'no_middle_name' => true, 'student_id' => '25-3', 'year_level' => 2]), 422);
expect('ID of another student -> 422', $s2->call('PUT', '/api/v1/me/profile', ['last_name' => 'Student', 'first_name' => 'Two', 'no_middle_name' => true, 'student_id' => '2026-0001', 'year_level' => 2]), 422);
expect('3rd year without pre-elective -> 422', $s2->call('PUT', '/api/v1/me/profile', ['last_name' => 'Student', 'first_name' => 'Two', 'no_middle_name' => true, 'student_id' => '2025-0003', 'year_level' => 3]), 422);
$prof = expect('valid profile (ALL CAPS tidied)', $s2->call('PUT', '/api/v1/me/profile', ['last_name' => 'DELA CRUZ', 'first_name' => 'two', 'middle_name' => 'ignored', 'no_middle_name' => true, 'suffix' => 'III', 'student_id' => '2025-0003', 'year_level' => 2]), 200);
check('formatted "Dela Cruz, Two, III"', ($prof['formatted']['name_last_first'] ?? '') === 'Dela Cruz, Two, III', $prof['formatted']['name_last_first'] ?? '');
check('middle name cleared when "no middle name" ticked', array_key_exists('middle_name', $prof) && $prof['middle_name'] === null);

// ------------------------------------------------------------------
echo "\n[Cookies]\n";
$p = expect('set theme+view cookies', $s1->call('PUT', '/api/v1/me/preferences', ['theme' => 'dark', 'view' => 'list']), 200);
check('read back dark/list', ($p['theme'] ?? '') === 'dark' && ($p['view'] ?? '') === 'list');
$p = expect('persisted on next request', $s1->call('GET', '/api/v1/me/preferences'), 200);
check('still dark/list', ($p['theme'] ?? '') === 'dark' && ($p['view'] ?? '') === 'list');
expect('invalid theme -> 422', $s1->call('PUT', '/api/v1/me/preferences', ['theme' => '<script>']), 422);
foreach ([3, 1, 3, 2] as $room) {
    $r = $s1->call('POST', '/api/v1/me/recent-rooms', ['room_id' => $room]);
}
check('recent rooms most-recent-first, no duplicates', ($r[1]['data']['last_viewed_rooms'] ?? []) === [2, 3, 1], json_encode($r[1]['data'] ?? null));
check('cookie jar has HttpOnly theme cookie', str_contains((string) file_get_contents($s1->jar), "#HttpOnly_localhost\tFALSE\t/\tFALSE\t") && str_contains((string) file_get_contents($s1->jar), 'space_theme'));

// ------------------------------------------------------------------
echo "\n[Remember me]\n";
$rm = $as('student1', true);
$jar = (string) file_get_contents($rm->jar);
check('remember cookie issued', str_contains($jar, 'space_remember'));
// New "browser": copy ONLY the remember cookie (no session).
$lines = array_filter(explode("\n", $jar), static fn ($l) => str_contains($l, 'space_remember'));
$oldCookie = implode("\n", $lines) . "\n";
file_put_contents("$jarDir/fresh.txt", $oldCookie);
$fresh = new Client($base, "$jarDir/fresh.txt");
$r = $fresh->call('GET', '/api/v1/me');
check('remember cookie logs in without session', $r[0] === 200 && ($r[1]['data']['email'] ?? '') === "student1@$domain");
check('token rotated', !str_contains((string) file_get_contents("$jarDir/fresh.txt"), explode("\t", trim($oldCookie))[6] ?? 'x'));
file_put_contents("$jarDir/replay.txt", $oldCookie);
$replay = new Client($base, "$jarDir/replay.txt");
expect('replaying the OLD cookie fails -> 401', $replay->call('GET', '/api/v1/me'), 401);

// ------------------------------------------------------------------
echo "\n[Users and audit]\n";
expect('admin pre-registers wrong domain -> 422', $admin->call('POST', '/api/v1/users', ['email' => 'x@gmail.com', 'roles' => ['FACULTY']]), 422);
$nu = expect('admin pre-registers faculty', $admin->call('POST', '/api/v1/users', ['email' => "faculty3@$domain", 'roles' => ['FACULTY'], 'last_name' => 'Faculty', 'first_name' => 'Three', 'no_middle_name' => true]), 201);
expect('invalid role -> 422', $admin->call('PUT', "/api/v1/users/{$nu['id']}/roles", ['roles' => ['WIZARD']]), 422);
$ru = expect('make them batch adviser too', $admin->call('PUT', "/api/v1/users/{$nu['id']}/roles", ['roles' => ['FACULTY', 'BATCH_ADVISER']]), 200);
check('roles updated', ($ru['roles'] ?? '') === 'FACULTY,BATCH_ADVISER', $ru['roles'] ?? '');
$f3 = $as('faculty3');
$f3me = expect('pre-registered user logs in with roles', $f3->call('GET', '/api/v1/me'), 200);
check('has 2 roles', count($f3me['roles'] ?? []) === 2);
$sw = expect('switch active role', $f3->call('POST', '/api/v1/me/active-role', ['role' => 'BATCH_ADVISER']), 200);
check('dashboard for adviser', ($sw['dashboard'] ?? '') === '/adviser');
expect('cannot switch to a role you lack -> 403', $f3->call('POST', '/api/v1/me/active-role', ['role' => 'ADMIN']), 403);
expect('admin disables user', $admin->call('DELETE', "/api/v1/users/{$nu['id']}"), 204);
expect('disabled user is logged out -> 401', $f3->call('GET', '/api/v1/me'), 401);
expect('students cannot list users -> 403', $s1->call('GET', '/api/v1/users'), 403);
$logs = expect('program head reads audit log', $head->call('GET', '/api/v1/audit-logs?per_page=100'), 200);
$actions = array_unique(array_column($logs, 'action'));
foreach (['offering.claim', 'offering.reassign', 'join.request', 'join.confirm', 'join.reject', 'join.cancel', 'enrollment.remove', 'user.roles'] as $a) {
    check("audit has $a", in_array($a, $actions, true));
}
expect('students cannot read audit log -> 403', $s1->call('GET', '/api/v1/audit-logs'), 403);
expect('unknown endpoint -> 404', $s1->call('GET', '/api/v1/nothing'), 404);
expect('wrong method -> 405', $s1->call('PATCH', '/api/v1/me/schedule', []), 405);

// cleanup
array_map('unlink', glob("$jarDir/*"));
@rmdir($jarDir);

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
