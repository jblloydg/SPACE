<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Services\AuditLogger;
use App\Services\ExportService;

/**
 * Reports as tables (Program Head, Admin — reports.view):
 *   GET  /exports/{report}?format=csv&…   CSV download (fallback, no Google needed)
 *   GET  /exports/{report}&…              the same table as JSON (for previews)
 *   POST /exports/{report}  {…filters}    write it to its own tab of the Google Sheet
 * report = daily | teaching-load | faculty-activity | room-usage | petition-demand
 */
final class ExportController extends Controller
{
    public function show(string $report): void
    {
        $this->authorize('reports.view');
        $q = $this->query();
        if (($q['format'] ?? '') === 'csv') {
            $file = ExportService::toCsv($report, $q);
            http_response_code(200);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $file['filename'] . '"');
            header('X-Content-Type-Options: nosniff');
            echo $file['csv'];
            return;
        }
        $this->json(ExportService::table($report, $q));
    }

    public function store(string $report): void
    {
        $this->authorize('reports.view');
        $result = ExportService::toSheets($report, $this->request->all());
        AuditLogger::log(AuditLogger::INTEGRATION, 'export', null, ['report' => $report, 'rows' => $result['rows']]);
        $this->created($result);
    }
}
