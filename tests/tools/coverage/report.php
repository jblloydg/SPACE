<?php
// Which methods actually ran (pcov dumps from prepend.php) vs all methods in app/.
// Usage: php tests/tools/coverage/report.php .
$root = realpath($argv[1]);
require "$root/app/autoload.php";
$hit = [];
foreach (glob(sys_get_temp_dir() . '/space-coverage/*.json') as $f) foreach (json_decode(file_get_contents($f), true) ?: [] as $file => $lines) foreach ($lines as $l) $hit[$file][$l] = true;
$total = 0; $ran = 0; $missed = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/app", FilesystemIterator::SKIP_DOTS)) as $f) {
    $file = realpath((string) $f);
    if (!str_ends_with($file, '.php') || str_contains($file, '/Views/')) continue;
    $src = file_get_contents($file);
    if (!preg_match('/^namespace\s+([^;]+);/m', $src, $ns) || !preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*(class|trait|enum)\s+(\w+)/m', $src, $m)) continue;
    $cls = $ns[1] . '\\' . $m[2];
    foreach ((new ReflectionClass($cls))->getMethods() as $rm) {
        if ($rm->getDeclaringClass()->getName() !== $cls || $rm->isAbstract()) continue;
        $total++;
        $any = false;
        for ($l = $rm->getStartLine(); $l <= $rm->getEndLine(); $l++) if (isset($hit[$file][$l])) { $any = true; break; }
        if ($any) $ran++; else $missed[] = "$cls::" . $rm->getName() . "  (" . substr($file, strlen($root) + 1) . ':' . $rm->getStartLine() . ')';
    }
}
printf("methods: %d, ran at least once: %d (%.1f%%), never ran: %d\n", $total, $ran, 100 * $ran / $total, count($missed));
foreach ($missed as $x) echo "  $x\n";
