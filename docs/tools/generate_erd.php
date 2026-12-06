<?php

declare(strict_types=1);

/**
 * Generates the ERD straight from the live database, so it always matches
 * the migrations.
 *
 *   php docs/tools/generate_erd.php            -> docs/erd/*.dot and *.mmd
 *   dot -Tsvg docs/erd/erd_full.dot -o docs/erd/erd_full.svg   (needs Graphviz)
 *
 * Output:
 *   erd_core  — BE-1 tables only, without "who did it" links like decided_by (best for one slide)
 *   erd_full  — every table; BE-2 tables shaded differently
 *   erd_full.mmd — Mermaid version (paste into GitHub/markdown or mermaid.live)
 */

require __DIR__ . '/../../app/autoload.php';

use App\Core\Database;
use App\Core\Env;

Env::load(__DIR__ . '/../../.env');
$db = Database::getInstance();
$schema = Env::get('DB_DATABASE', 'space');
$outDir = __DIR__ . '/../erd';
@mkdir($outDir, 0777, true);

/** "Who did it" columns: hidden on the slide version so the main relationships stay readable. */
const ACTOR_COLUMNS = ['assigned_by', 'decided_by', 'enrolled_by', 'removed_by', 'marked_by', 'created_by',
    'updated_by', 'actor_id', 'released_by', 'approved_by', 'locked_by'];

const BE2_TABLES = ['rooms', 'room_photos', 'reservations', 'slot_releases', 'overwrites', 'reservation_queue',
    'slot_locks', 'blocked_dates', 'petitions', 'notifications', 'api_keys'];

$columns = $db->fetchAll(
    "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY
       FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = ? AND TABLE_NAME <> 'migrations'
      ORDER BY TABLE_NAME, ORDINAL_POSITION",
    [$schema]
);
$fks = $db->fetchAll(
    "SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
       FROM information_schema.KEY_COLUMN_USAGE
      WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL",
    [$schema]
);
$fkSet = [];
foreach ($fks as $fk) {
    $fkSet[$fk['TABLE_NAME'] . '.' . $fk['COLUMN_NAME']] = true;
}
$tables = [];
foreach ($columns as $c) {
    $tables[$c['TABLE_NAME']][] = $c;
}

function shortType(string $t): string
{
    $t = preg_replace('/ unsigned$/', '', $t);
    if (str_starts_with($t, 'enum(')) {
        return 'enum';
    }
    return $t;
}

function dot(array $tables, array $fks, array $fkSet, bool $coreOnly): string
{
    $out = "digraph ERD {\n  graph [rankdir=LR, splines=true, overlap=false, nodesep=0.5, ranksep=1.1, fontname=\"Helvetica\", bgcolor=\"white\"];\n"
         . "  node [shape=plain, fontname=\"Helvetica\", fontsize=10];\n  edge [color=\"#5b6573\", arrowsize=0.8, penwidth=1.1];\n";
    foreach ($tables as $name => $cols) {
        $be2 = in_array($name, BE2_TABLES, true);
        if ($coreOnly && $be2 && $name !== 'rooms') {
            continue;
        }
        $head = $be2 ? '#7a5c00' : '#1f4e9b';
        $bg = $be2 ? '#fff7e0' : '#eef3fb';
        $out .= "  $name [label=<<table border=\"0\" cellborder=\"1\" cellspacing=\"0\" cellpadding=\"3\" bgcolor=\"$bg\">\n"
              . "    <tr><td colspan=\"3\" bgcolor=\"$head\"><font color=\"white\"><b>$name</b></font></td></tr>\n";
        foreach ($cols as $c) {
            $key = $c['COLUMN_KEY'] === 'PRI' ? 'PK' : '';
            if (isset($fkSet["$name.{$c['COLUMN_NAME']}"])) {
                $key = $key ? 'PK FK' : 'FK';
            } elseif ($c['COLUMN_KEY'] === 'UNI' && $key === '') {
                $key = 'UQ';
            }
            $colName = $c['COLUMN_KEY'] === 'PRI' ? "<b>{$c['COLUMN_NAME']}</b>" : $c['COLUMN_NAME'];
            $null = $c['IS_NULLABLE'] === 'YES' ? '<font color="#8a94a3">?</font>' : '';
            $out .= "    <tr><td align=\"left\">" . ($key === '' ? ' ' : "<font color=\"#b42318\">$key</font>") . "</td><td align=\"left\" port=\"{$c['COLUMN_NAME']}\">$colName$null</td><td align=\"left\"><font color=\"#5b6573\">" . htmlspecialchars(shortType($c['COLUMN_TYPE'])) . "</font></td></tr>\n";
        }
        $out .= "  </table>>];\n";
    }
    $nullable = [];
    foreach ($tables as $name => $cols) {
        foreach ($cols as $c) {
            $nullable["$name.{$c['COLUMN_NAME']}"] = $c['IS_NULLABLE'] === 'YES';
        }
    }
    foreach ($fks as $fk) {
        $child = $fk['TABLE_NAME'];
        $parent = $fk['REFERENCED_TABLE_NAME'];
        if ($coreOnly && ((in_array($child, BE2_TABLES, true) && $child !== 'rooms') || (in_array($parent, BE2_TABLES, true) && $parent !== 'rooms'))) {
            continue;
        }
        if ($coreOnly && in_array($fk['COLUMN_NAME'], ACTOR_COLUMNS, true)) {
            continue;
        }
        // Crow's foot: many on the child side; one (or zero-or-one if nullable) on the parent side.
        $one = $nullable["$child.{$fk['COLUMN_NAME']}"] ? 'teeodot' : 'teetee';
        $out .= "  $child:{$fk['COLUMN_NAME']} -> $parent [dir=both, arrowtail=crowodot, arrowhead=$one];\n";
    }
    return $out . "}\n";
}

function mermaid(array $tables, array $fks): string
{
    $out = "erDiagram\n";
    foreach ($fks as $fk) {
        $out .= "    {$fk['REFERENCED_TABLE_NAME']} ||--o{ {$fk['TABLE_NAME']} : \"{$fk['COLUMN_NAME']}\"\n";
    }
    foreach ($tables as $name => $cols) {
        $out .= "    $name {\n";
        foreach ($cols as $c) {
            $type = preg_replace('/[^a-z0-9_]/', '_', strtolower(explode('(', shortType($c['COLUMN_TYPE']))[0]));
            $key = $c['COLUMN_KEY'] === 'PRI' ? ' PK' : ($c['COLUMN_KEY'] === 'UNI' ? ' UK' : '');
            $out .= "        $type {$c['COLUMN_NAME']}$key\n";
        }
        $out .= "    }\n";
    }
    return $out;
}

file_put_contents("$outDir/erd_full.dot", dot($tables, $fks, $fkSet, false));
file_put_contents("$outDir/erd_core.dot", dot($tables, $fks, $fkSet, true));
file_put_contents("$outDir/erd_full.mmd", mermaid($tables, $fks));
echo 'Wrote ' . count($tables) . " tables, " . count($fks) . " relationships to docs/erd/\n";
