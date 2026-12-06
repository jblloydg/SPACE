<?php

declare(strict_types=1);

/**
 * Local stand-ins for the outside services, used by tests/real_drivers_test.php
 * to run the REAL adapters without internet or accounts:
 *   /brevo/v3/smtp/email                          Brevo (needs api-key: test-brevo-key)
 *   /google/token                                 Google OAuth token (checks the service-account JWT signature)
 *   /google/calendar/v3/calendars/{cal}/events…   Google Calendar (Bearer mock-token)
 *   /google/sheets/v4/spreadsheets/{id}…          Google Sheets
 *   /nager/api/v3/PublicHolidays/{year}/{cc}      Nager.Date
 *   /recaptcha/siteverify                         reCAPTCHA (response "good-token" passes)
 * Every request is appended to <temp>/space-mock.jsonl for the test to inspect.
 *
 *   php -S 127.0.0.1:8099 tests/tools/mock_services.php
 */

$tmp = sys_get_temp_dir();
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$raw = file_get_contents('php://input');
$json = json_decode($raw, true);
$headers = array_change_key_case(function_exists('getallheaders') ? getallheaders() : [], CASE_LOWER);
file_put_contents("$tmp/space-mock.jsonl", json_encode(['method' => $method, 'path' => $path, 'query' => $_GET, 'headers' => [
    'api-key' => $headers['api-key'] ?? null, 'authorization' => $headers['authorization'] ?? null], 'body' => $json ?? $raw]) . "\n", FILE_APPEND | LOCK_EX);

function out(int $status, mixed $body = null): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo $body === null ? '' : json_encode($body);
    exit;
}
function bearer(array $headers): void
{
    if (($headers['authorization'] ?? '') !== 'Bearer mock-token') {
        out(401, ['error' => ['message' => 'bad token']]);
    }
}

// ---- Brevo
if ($path === '/brevo/v3/smtp/email' && $method === 'POST') {
    if (($headers['api-key'] ?? '') !== 'test-brevo-key') {
        out(401, ['code' => 'unauthorized', 'message' => 'Key not found']);
    }
    if (empty($json['sender']['email']) || empty($json['to'][0]['email']) || empty($json['subject'])) {
        out(400, ['message' => 'missing fields']);
    }
    out(201, ['messageId' => '<mock-' . bin2hex(random_bytes(4)) . '@brevo>']);
}

// ---- Google token: verify the RS256 JWT with the test public key
if ($path === '/google/token' && $method === 'POST') {
    parse_str($raw, $form);
    $parts = explode('.', $form['assertion'] ?? '');
    $pub = @file_get_contents("$tmp/space-mock-pub.pem");
    $b64d = static fn ($s) => base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4));
    $claims = count($parts) === 3 ? json_decode($b64d($parts[1]), true) : null;
    $ok = ($form['grant_type'] ?? '') === 'urn:ietf:params:oauth:grant-type:jwt-bearer' && count($parts) === 3 && $pub
        && openssl_verify($parts[0] . '.' . $parts[1], $b64d($parts[2]), $pub, OPENSSL_ALGO_SHA256) === 1
        && ($claims['iss'] ?? '') === 'space-test@mock.iam.gserviceaccount.com' && !empty($claims['scope']) && ($claims['exp'] ?? 0) > time();
    $ok ? out(200, ['access_token' => 'mock-token', 'expires_in' => 3600, 'token_type' => 'Bearer']) : out(400, ['error' => 'invalid_grant']);
}

// ---- Google Calendar
if (preg_match('#^/google/calendar/v3/calendars/([^/]+)/events(?:/([^/]+))?$#', $path, $m)) {
    bearer($headers);
    $file = "$tmp/space-mock-calendar.json";
    $store = is_file($file) ? json_decode(file_get_contents($file), true) : [];
    $id = isset($m[2]) ? rawurldecode($m[2]) : ($json['id'] ?? null);
    if ($method === 'PUT') {
        if (!isset($store[$id])) {
            out(404, ['error' => ['message' => 'Not Found']]);
        }
        $store[$id] = $json;
    } elseif ($method === 'POST') {
        $store[$id] = $json;
    } elseif ($method === 'DELETE') {
        if (!isset($store[$id])) {
            out(404, ['error' => ['message' => 'Not Found']]);
        }
        unset($store[$id]);
        file_put_contents($file, json_encode($store));
        out(204);
    }
    file_put_contents($file, json_encode($store));
    out(200, $json + ['status' => 'confirmed']);
}

// ---- Google Sheets
if (preg_match('#^/google/sheets/v4/spreadsheets/([^/:]+)(.*)$#', $path, $m)) {
    bearer($headers);
    if ($method === 'GET' && str_starts_with($m[2], '/values/')) {
        out(200, ['values' => [
            ['code', 'name', 'building', 'floor', 'capacity', 'room_type', 'notes', 'photo_files'],
            ['RM-901', 'Mock Room 901', 'IT Building', '9', '30', 'CLASSROOM', 'from the mock sheet', ''],
        ]]);
    }
    if (str_ends_with($m[2], ':batchUpdate')) {
        out(400, ['error' => ['message' => 'A sheet with that name already exists.']]); // like a second run
    }
    out(200, ['spreadsheetId' => $m[1]]);
}

// ---- Nager.Date
if (preg_match('#^/nager/api/v3/PublicHolidays/(\d{4})/([A-Z]{2})$#', $path, $m)) {
    out(200, [
        ['date' => "{$m[1]}-01-01", 'localName' => 'Bagong Taon', 'name' => "New Year's Day", 'countryCode' => $m[2]],
        ['date' => "{$m[1]}-06-12", 'localName' => 'Araw ng Kalayaan', 'name' => 'Independence Day', 'countryCode' => $m[2]],
        ['date' => "{$m[1]}-12-25", 'localName' => 'Pasko', 'name' => 'Christmas Day', 'countryCode' => $m[2]],
    ]);
}

// ---- reCAPTCHA
if ($path === '/recaptcha/siteverify' && $method === 'POST') {
    parse_str($raw, $form);
    out(200, ['success' => ($form['response'] ?? '') === 'good-token' && ($form['secret'] ?? '') === 'test-secret']);
}

out(404, ['error' => ['message' => "mock: no route for $method $path"]]);
