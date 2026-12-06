<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\HttpException;
use App\Services\AuditLogger;
use App\Services\ImportService;

/**
 * POST /imports/{type}   type = rooms | schedule   (Admin, settings.manage)
 *   {"source": "sheets", "range"?: "schedule", "strict"?: false}   from the Google Sheet (GOOGLE_SHEETS_SCHEDULE_ID)
 *   {"source": "csv", "csv": "<file text>", "strict"?: false}       CSV upload fallback
 * All-or-nothing; 422 IMPORT_ROW_INVALID names the row. Weekly clashes come back
 * as warnings (or stop the import with strict = true).
 */
final class ImportController extends Controller
{
    public function store(string $type): void
    {
        $this->authorize('settings.manage');
        $data = $this->validate([
            'source' => 'required|in:sheets,csv',
            'csv'    => 'nullable|string',
            'range'  => 'nullable|string|max:100',
            'strict' => 'nullable|bool',
        ], false);
        if (!in_array($type, ImportService::TYPES, true)) {
            throw new HttpException(404, 'Import type must be rooms or schedule.');
        }
        $rows = $data['source'] === 'sheets'
            ? ImportService::rowsFromSheet($type, $data['range'] ?? null)
            : ImportService::rowsFromCsv((string) ($data['csv'] ?? ''));
        if ($rows === []) {
            throw new HttpException(422, 'No rows to import (is the header row there?).', [], 'IMPORT_EMPTY');
        }
        $result = ImportService::import($type, $rows, (bool) ($data['strict'] ?? false));
        AuditLogger::log(AuditLogger::INTEGRATION, 'import', null, ['type' => $type, 'source' => $data['source'], 'rows' => $result['imported'], 'warnings' => count($result['warnings'])]);
        $this->json($result);
    }
}
