<?php

declare(strict_types=1);

/**
 * Web pages (PHP sessions, cookies, CSRF, flash messages, the 2-step profile
 * form) end to end, like a browser: login page -> dev login -> profile wizard
 * -> demo page (cookies) -> role switch -> logout. Also the Google sign-in
 * entry when Google is not configured on this machine.
 *
 * Usage:  php -S 127.0.0.1:8000 -t public public/index.php   (APP_ENV=local, AUTH_DRIVER=dev)
 *         php database/migrate.php --fresh --seed
 *         php tests/web_pages_test.php [base-url]
 */

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8000', '/');
$jar = tempnam(sys_get_temp_dir(), 'space_web_');
$passed = 0;
$failed = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $label . ($ok || $detail === '' ? '' : "  -> $detail") . "\n";
}

/** Browser-like request (cookie jar, no redirect following). Returns [status, location, body, set-cookie headers]. */
function web(string $method, string $path, array $form = []): array
{
    global $base, $jar;
    $ch = curl_init($base . $path);
    $headers = [];
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR      => $jar,
        CURLOPT_COOKIEFILE     => $jar,
        CURLOPT_HEADERFUNCTION => static function ($ch, $h) use (&$headers) { $headers[] = trim($h); return strlen($h); },
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
    }
    $body = (string) curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $location = null;
    $cookies = [];
    foreach ($headers as $h) {
        if (stripos($h, 'Location:') === 0) { $location = trim(substr($h, 9)); }
        if (stripos($h, 'Set-Cookie:') === 0) { $cookies[] = trim(substr($h, 11)); }
    }
    return [$status, $location, $body, $cookies];
}
function csrf(string $html): string
{
    return preg_match('/name="_csrf" value="([^"]+)"/', $html, $m) ? html_entity_decode($m[1]) : '';
}
function path(?string $location): string
{
    return $location === null ? '' : (parse_url($location, PHP_URL_PATH) . (parse_url($location, PHP_URL_QUERY) ? '?' . parse_url($location, PHP_URL_QUERY) : ''));
}

echo "SPACE web pages test against $base\n\n[Login page]\n";
[$st, , $html] = web('GET', '/login');
check('GET /login shows the page', $st === 200 && str_contains($html, '<html'));
check('dev login offered (APP_ENV=local, AUTH_DRIVER=dev)', str_contains($html, '/dev/login'));
[$st, $loc] = web('GET', '/auth/google?g-recaptcha-response=fail');
check('a failed robot check -> back to /login (fake reCAPTCHA refuses "fail")', $st === 302 && path($loc) === '/login', "$st $loc");
[, , $html] = web('GET', '/login');
check('...with "I\'m not a robot" message', str_contains($html, 'not a robot'));
[$st, $loc] = web('GET', '/auth/google');
check('Sign in with Google without Google set up -> back to /login (no error page)', $st === 302 && path($loc) === '/login', "$st $loc");
[, , $html] = web('GET', '/login');
check('...with the reason shown as a flash message', str_contains($html, 'not configured'));

echo "\n[First login -> 2-step profile form]\n";
[$st, $loc, , $cookies] = web('GET', '/dev/login?email=web.newcomer@school.edu.ph&remember=1');
check('dev login of a new account -> /profile', $st === 302 && path($loc) === '/profile', "$st $loc");
check('remember-me cookie set (HttpOnly, SameSite=Lax)', (bool) array_filter($cookies, static fn ($c) => str_starts_with($c, 'space_remember=') && stripos($c, 'HttpOnly') !== false && stripos($c, 'SameSite=Lax') !== false), implode(' | ', $cookies));
[$st, , $html] = web('GET', '/profile');
$token = csrf($html);
check('profile step 1 page with a CSRF field', $st === 200 && $token !== '');
[$st, $loc] = web('POST', '/profile/step1', ['first_name' => 'Web', 'last_name' => 'Newcomer']);
check('form without the CSRF token is refused (403)', $st === 403, (string) $st);
[$st, $loc] = web('POST', '/profile/step1', ['_csrf' => $token, 'first_name' => '', 'last_name' => '']);
check('empty names -> back to step 1', $st === 302 && path($loc) === '/profile?step=1', "$st $loc");
[$st, , $html] = web('GET', '/profile?step=1');
check('...with the errors shown', $st === 200 && preg_match('/required|empty|missing/i', $html) === 1);
[$st, $loc] = web('POST', '/profile/step1', ['_csrf' => $token, 'first_name' => 'web', 'last_name' => 'newcomer', 'no_middle_name' => '1', 'suffix' => '']);
check('valid names -> step 2 (progress kept in the session)', $st === 302 && path($loc) === '/profile?step=2', "$st $loc");
[$st, , $html] = web('GET', '/profile?step=2');
check('step 2 page shows the saved names', $st === 200 && str_contains($html, 'Newcomer'));
[$st, $loc] = web('POST', '/profile', ['_csrf' => $token, 'student_id' => 'bad-id', 'year_level' => '2']);
check('Student ID in the wrong format -> back to /profile', $st === 302 && path($loc) === '/profile', "$st $loc");
[$st, $loc] = web('POST', '/profile', ['_csrf' => $token, 'student_id' => '2026-9001', 'year_level' => '2']);
check('valid Student ID -> profile saved, on to /demo/state', $st === 302 && path($loc) === '/demo/state', "$st $loc");

echo "\n[Demo page: sessions and cookies]\n";
[$st, , $html] = web('GET', '/demo/state');
check('demo page shows the saved name (Last, First)', $st === 200 && str_contains($html, 'Newcomer, Web'));
$token = csrf($html);
[$st, $loc, , $cookies] = web('POST', '/demo/preferences', ['_csrf' => $token, 'theme' => 'dark', 'view' => 'day', 'room_id' => '2']);
check('preferences saved -> back to the demo page', $st === 302 && path($loc) === '/demo/state', "$st $loc");
$names = array_map(static fn ($c) => strstr($c, '=', true), $cookies);
check('theme, view and last-viewed-rooms cookies set', count(array_intersect(['space_theme', 'space_view', 'space_rooms_seen'], $names)) === 3, implode(', ', $names));
[$st, , $html] = web('GET', '/demo/state');
check('cookies are read back on the next page', str_contains($html, 'dark'));
[$st, $loc] = web('POST', '/demo/active-role', ['_csrf' => $token, 'role' => 'ADMIN']);
[, , $html] = web('GET', '/demo/state');
check('switching to a role you do not have does nothing', $st === 302 && !str_contains($html, 'Active role switched to ADMIN'));
[$st, $loc] = web('POST', '/demo/active-role', ['_csrf' => $token, 'role' => 'STUDENT']);
[, , $html] = web('GET', '/demo/state');
check('switching to your own role works (flash shown)', $st === 302 && str_contains($html, 'Active role switched to STUDENT'));

echo "\n[Front-end pages: app/Views/pages/<area>/<page>.php]\n";
// Make two throw-away pages the way the front end will, then remove them.
$pages = __DIR__ . '/../app/Views/pages';
@mkdir("$pages/student", 0777, true); @mkdir("$pages/app", 0777, true);
$made = ["$pages/student/dashboard.php", "$pages/student/zz-test.php", "$pages/app/zz-test.php"];
foreach ($made as $f) { file_put_contents($f, '<p>PAGE-OK <?= e($area) ?>/<?= e($page) ?> csrf=<?= strlen($csrfToken) ?></p>'); }
[$st, , $html] = web('GET', '/student');
check('/student shows app/Views/pages/student/dashboard.php', $st === 200 && str_contains($html, 'PAGE-OK student/dashboard csrf=64'), (string) $st);
[$st, , $html] = web('GET', '/student/zz-test');
check('/student/zz-test shows pages/student/zz-test.php', $st === 200 && str_contains($html, 'PAGE-OK student/zz-test'), (string) $st);
[$st, , $html] = web('GET', '/app/zz-test');
check('/app/zz-test (shared page) works for any logged-in user', $st === 200 && str_contains($html, 'PAGE-OK app/zz-test'), (string) $st);
[$st] = web('GET', '/student/not-made-yet');
check('a page with no file yet -> 404', $st === 404, (string) $st);
[$st] = web('GET', '/admin');
check('a student opening /admin -> 403', $st === 403, (string) $st);
[$st] = web('GET', '/student/..%2Fadmin');
check('odd page names are refused (404)', $st === 404, (string) $st);
[$st, $loc] = web('GET', '/login');
check('logged in + dashboard exists: /login sends you to /student', $st === 302 && path($loc) === '/student', "$st $loc");
foreach ($made as $f) { unlink($f); }
@rmdir("$pages/student"); @rmdir("$pages/app");
[$st, $loc] = web('GET', '/login');
check('...and back to /demo/state while no dashboard exists', $st === 302 && path($loc) === '/demo/state', "$st $loc");

echo "\n[Logout]\n";
[$st, $loc, , $cookies] = web('POST', '/logout', ['_csrf' => $token]);
check('logout -> /login', $st === 302 && path($loc) === '/login', "$st $loc");
check('remember-me cookie cleared', (bool) array_filter($cookies, static fn ($c) => str_starts_with($c, 'space_remember=') && (str_contains($c, 'deleted') || str_contains($c, 'Max-Age=0') || str_contains($c, 'expires=Thu, 01 Jan 1970'))), implode(' | ', $cookies));
[$st, , $html] = web('GET', '/login');
check('login page says you are logged out', $st === 200 && str_contains($html, 'logged out'));
[$st, $loc] = web('GET', '/demo/state');
check('pages that need a login send you to /login now', in_array($st, [302, 401], true), "$st $loc");

@unlink($jar);
echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
