<?php

declare(strict_types=1);

namespace App\Adapters\Contracts;

/** Google Sheets: read the master schedule, write report exports. Fake: CSV files in storage/fake-sheets/. */
interface SheetsAdapter
{
    /** Rows of a tab, first row = header. Returns list<list<string>>. */
    public function readRows(string $spreadsheetId, string $range): array;

    /** Replace the whole tab $title with $rows (created when missing). Returns a link or path to it. */
    public function writeRows(string $spreadsheetId, string $title, array $rows): string;
}
