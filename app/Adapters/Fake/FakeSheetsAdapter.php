<?php

declare(strict_types=1);

namespace App\Adapters\Fake;

use App\Adapters\AdapterException;
use App\Adapters\Contracts\SheetsAdapter;
use App\Adapters\FakeLog;

/**
 * A "spreadsheet" is a folder of CSV files: storage/fake-sheets/<tab>.csv.
 * Reading a tab that does not exist yet falls back to the template of the
 * same name in database/import/templates/ (e.g. "schedule" -> schedule_template.csv).
 */
final class FakeSheetsAdapter implements SheetsAdapter
{
    private string $dir;

    public function __construct()
    {
        $this->dir = __DIR__ . '/../../../storage/fake-sheets';
    }

    public function readRows(string $spreadsheetId, string $range): array
    {
        $tab = self::tab($range);
        $file = "$this->dir/$tab.csv";
        if (!is_file($file)) {
            $file = __DIR__ . "/../../../database/import/templates/{$tab}_template.csv";
        }
        if (!is_file($file)) {
            throw new AdapterException("Fake sheet tab \"$tab\" not found (put a CSV in storage/fake-sheets/$tab.csv).");
        }
        $rows = [];
        $fh = fopen($file, 'r');
        while (($line = fgetcsv($fh, escape: '')) !== false) {
            if ($line !== [null]) {
                $rows[] = array_map(static fn ($v) => (string) $v, $line);
            }
        }
        fclose($fh);
        FakeLog::write('sheets', "READ $tab (" . count($rows) . ' rows)');
        return $rows;
    }

    public function writeRows(string $spreadsheetId, string $title, array $rows): string
    {
        @mkdir($this->dir, 0777, true);
        $file = "$this->dir/" . self::tab($title) . '.csv';
        $fh = fopen($file, 'w');
        foreach ($rows as $r) {
            fputcsv($fh, array_map(static fn ($v) => is_scalar($v) || $v === null ? (string) $v : json_encode($v), $r), escape: '');
        }
        fclose($fh);
        FakeLog::write('sheets', "WRITE $title (" . count($rows) . ' rows) -> storage/fake-sheets/' . basename($file));
        return 'storage/fake-sheets/' . basename($file);
    }

    private static function tab(string $range): string
    {
        $tab = strtolower(trim(explode('!', $range)[0], "'\" "));
        return preg_replace('/[^a-z0-9_-]+/', '-', $tab) ?: 'sheet';
    }
}
