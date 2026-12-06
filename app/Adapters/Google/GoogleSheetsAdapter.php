<?php

declare(strict_types=1);

namespace App\Adapters\Google;

use App\Adapters\AdapterException;
use App\Adapters\Contracts\SheetsAdapter;
use App\Adapters\Http;
use App\Core\Env;

/** Google Sheets API v4 with the same service account (share the sheet with its email as Editor). */
final class GoogleSheetsAdapter implements SheetsAdapter
{
    private const SCOPE = 'https://www.googleapis.com/auth/spreadsheets';

    public function readRows(string $spreadsheetId, string $range): array
    {
        [$status, $body] = $this->call('GET', "/spreadsheets/$spreadsheetId/values/" . rawurlencode($range));
        if ($status !== 200) {
            throw new AdapterException("Google Sheets could not read $range ($status): " . Http::errorText($body));
        }
        return array_map(static fn ($r) => array_map('strval', $r), $body['values'] ?? []);
    }

    public function writeRows(string $spreadsheetId, string $title, array $rows): string
    {
        // Add the tab (an error just means it already exists), clear it, then write.
        $this->call('POST', "/spreadsheets/$spreadsheetId:batchUpdate", ['requests' => [['addSheet' => ['properties' => ['title' => $title]]]]]);
        $this->call('POST', "/spreadsheets/$spreadsheetId/values/" . rawurlencode("'$title'") . ':clear', []);
        [$status, $body] = $this->call('PUT', "/spreadsheets/$spreadsheetId/values/" . rawurlencode("'$title'!A1") . '?valueInputOption=RAW',
            ['values' => array_map(static fn ($r) => array_map(static fn ($v) => $v === null ? '' : (is_scalar($v) ? $v : json_encode($v)), array_values($r)), $rows)]);
        if ($status < 200 || $status >= 300) {
            throw new AdapterException("Google Sheets could not write \"$title\" ($status): " . Http::errorText($body));
        }
        return "https://docs.google.com/spreadsheets/d/$spreadsheetId";
    }

    private function call(string $method, string $path, ?array $body = null): array
    {
        $base = rtrim((string) Env::get('GOOGLE_SHEETS_API_BASE', 'https://sheets.googleapis.com/v4'), '/');
        return Http::request($method, $base . $path, ['Authorization' => 'Bearer ' . ServiceAccountToken::get(self::SCOPE)], $body);
    }
}
