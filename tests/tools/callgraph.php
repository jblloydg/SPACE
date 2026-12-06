<?php
/**
 * Root-to-leaf call graph for SPACE-BE.
 *   php tests/tools/callgraph.php . [--json out.json]
 * Prints {stats, report:{unreachable, ambiguous_only, unresolved}}. Kept in tests/
 * so it is not part of the app (and not scanned as a root).
 * Roots: public/index.php (-> bootstrap -> config/routes.php -> every route file ->
 *        controller actions), CLI scripts (database/migrate.php, database/import.php,
 *        docs/tools/generate_erd.php). Tests are NOT roots.
 * Edges: static calls (resolved), new X, X::class, $this->m (with late binding to
 *        overrides), self/static/parent::m, ->m() by name (classified as exact when
 *        the name is unique or all candidates share a declaring ancestor
 *        = polymorphic; otherwise AMBIGUOUS), route callables, View::render('x'),
 *        require of files, global helper functions.
 * Leaves: SQL tables named in string literals.
 */
$root = rtrim(realpath($argv[1]), '/');
$jsonOut = null;
foreach ($argv as $i => $a) if ($a === '--json') $jsonOut = $argv[$i + 1];
chdir($root);
require "$root/app/autoload.php";

$scan = [];
foreach (['app', 'config', 'public', 'database', 'docs/tools'] as $d) {
    if (!is_dir("$root/$d")) continue;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$d", FilesystemIterator::SKIP_DOTS)) as $f) {
        if (str_ends_with((string) $f, '.php')) $scan[] = realpath((string) $f);
    }
}

$nodes = [];      // id => ['kind'=>'method|file|func', 'file'=>, 'tokens'=>[...], 'class'=>, 'name'=>, 'static'=>bool, 'abstract'=>bool]
$classInfo = [];  // fq => ['file', 'methods'=>[name=>id], 'parent', 'interfaces', 'abstract', 'interface']
$funcs = [];      // global function name => id
$fileUse = [];    // file => [ns, map]

function ident($t) { return is_array($t) && preg_match('/^[A-Za-z_]\\w*$/', $t[1]) === 1 && !in_array($t[0], [T_VARIABLE], true); }
function nameTok($t) { return is_array($t) && in_array($t[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_STATIC], true); }

foreach ($scan as $file) {
    $toks = array_values(array_filter(token_get_all(file_get_contents($file)), fn ($t) => !(is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true))));
    $ns = ''; $map = []; $n = count($toks);
    $fileNode = 'file:' . substr($file, strlen($root) + 1);
    $nodes[$fileNode] = ['kind' => 'file', 'file' => $file, 'tokens' => [], 'class' => null, 'name' => $fileNode];
    $depth = 0; $class = null; $classDepth = null; $method = null; $methodDepth = null; $pendingMethod = null;
    $funcName = null; $funcDepth = null;
    for ($i = 0; $i < $n; $i++) {
        $t = $toks[$i];
        if (is_array($t) && $t[0] === T_NAMESPACE) { $j = $i + 1; $ns = ''; while (!in_array($toks[$j], [';', '{'], true)) { $ns .= is_array($toks[$j]) ? $toks[$j][1] : ''; $j++; } }
        if (is_array($t) && $t[0] === T_USE && $class === null && $depth === 0) {
            $j = $i + 1; $name = ''; $alias = null;
            while ($toks[$j] !== ';') { if (is_array($toks[$j]) && $toks[$j][0] === T_AS) { $alias = $toks[$j + 1][1]; break; } $name .= is_array($toks[$j]) ? $toks[$j][1] : ''; $j++; }
            if (!str_contains($name, '{')) { $name = ltrim($name, '\\'); $map[$alias ?? (str_contains($name, '\\') ? substr($name, strrpos($name, '\\') + 1) : $name)] = $name; }
        }
        if (is_array($t) && in_array($t[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true) && !(isset($toks[$i - 1]) && is_array($toks[$i - 1]) && $toks[$i - 1][0] === T_DOUBLE_COLON) && is_array($toks[$i + 1]) && $toks[$i + 1][0] === T_STRING) {
            $class = ltrim("$ns\\" . $toks[$i + 1][1], '\\'); $classDepth = $depth;
            $rc = new ReflectionClass($class);
            $classInfo[$class] = ['file' => $file, 'methods' => [], 'parent' => $rc->getParentClass() ? $rc->getParentClass()->getName() : null,
                'interfaces' => $rc->getInterfaceNames(), 'abstract' => $rc->isAbstract(), 'interface' => $rc->isInterface()];
        }
        if (is_array($t) && $t[0] === T_FUNCTION && ident($toks[$i + 1] ?? null)) {
            // named function: method (inside class) or global function
            $isStatic = false; $isAbstract = false;
            for ($k = $i - 1; $k >= max(0, $i - 5); $k--) { if (is_array($toks[$k]) && $toks[$k][0] === T_STATIC) $isStatic = true; if (is_array($toks[$k]) && $toks[$k][0] === T_ABSTRACT) $isAbstract = true; if (!is_array($toks[$k])) break; }
            $fname = $toks[$i + 1][1];
            if ($class !== null && $method === null) {
                $id = "$class::$fname";
                $nodes[$id] = ['kind' => 'method', 'file' => $file, 'tokens' => [], 'class' => $class, 'name' => $fname, 'static' => $isStatic, 'abstract' => $isAbstract || $classInfo[$class]['interface']];
                $classInfo[$class]['methods'][$fname] = $id;
                // body or ';' (abstract)
                $j = $i + 2; $paren = 0;
                while ($j < $n) { if ($toks[$j] === '(') $paren++; if ($toks[$j] === ')') $paren--; if ($paren === 0 && ($toks[$j] === '{' || $toks[$j] === ';')) break; $j++; }
                if ($toks[$j] === '{') { $pendingMethod = $id; }
            } elseif ($class === null && $method === null && $funcName === null) {
                $funcName = $fname; $funcs[$fname] = "func:$fname";
                $nodes["func:$fname"] = ['kind' => 'func', 'file' => $file, 'tokens' => [], 'class' => null, 'name' => $fname];
                $j = $i + 2; $paren = 0;
                while ($j < $n) { if ($toks[$j] === '(') $paren++; if ($toks[$j] === ')') $paren--; if ($paren === 0 && $toks[$j] === '{') break; $j++; }
                $pendingMethod = "func:$fname";
            }
        }
        // track braces
        if ($t === '{' || (is_array($t) && in_array($t[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            if ($pendingMethod !== null && $t === '{') { $method = $pendingMethod; $methodDepth = $depth; $pendingMethod = null; }
            $depth++;
        } elseif ($t === '}') {
            $depth--;
            if ($method !== null && $depth === $methodDepth) { $method = null; $methodDepth = null; continue; }
            if ($class !== null && $depth === $classDepth) { $class = null; $classDepth = null; }
        }
        $owner = $method ?? ($class === null ? $fileNode : null);
        if ($owner !== null) $nodes[$owner]['tokens'][] = $t;
    }
    $fileUse[$file] = [$ns, $map];
}

// ---- helpers
$resolve = function (string $name, string $file, ?string $self) use ($fileUse) {
    [$ns, $map] = $fileUse[$file];
    $l = strtolower($name);
    if ($l === 'self' || $l === 'static') return $self;
    if ($l === 'parent') return $self ? (get_parent_class($self) ?: null) : null;
    if ($name[0] === '\\') return ltrim($name, '\\');
    $first = explode('\\', $name)[0];
    if (isset($map[$first])) return $map[$first] . substr($name, strlen($first));
    return ltrim("$ns\\$name", '\\');
};
$declaring = function (string $cls, string $m) use ($classInfo) {
    // walk up to find the class that declares $m
    for ($c = $cls; $c; $c = $classInfo[$c]['parent'] ?? (get_parent_class($c) ?: null)) { if (isset($classInfo[$c]['methods'][$m])) return $classInfo[$c]['methods'][$m]; if (!isset($classInfo[$c])) break; }
    foreach ($classInfo[$cls]['interfaces'] ?? [] as $if) if (isset($classInfo[$if]['methods'][$m])) return $classInfo[$if]['methods'][$m];
    return null;
};
$subclassOverrides = function (string $cls, string $m) use ($classInfo) {
    $out = [];
    foreach ($classInfo as $c => $info) if ($c !== $cls && is_subclass_of($c, $cls) && isset($info['methods'][$m])) $out[] = $info['methods'][$m];
    return $out;
};
$byName = [];
foreach ($classInfo as $c => $info) foreach ($info['methods'] as $m => $id) $byName[$m][] = $c;
$sharedDecl = function (array $classes, string $m) use ($classInfo) {
    // do all candidate classes derive from one class/interface that declares $m?
    if (count($classes) <= 1) return true;
    foreach ($classInfo as $base => $info) {
        if (!isset($info['methods'][$m])) continue;
        $all = true;
        foreach ($classes as $c) if ($c !== $base && !is_subclass_of($c, $base) && !in_array($base, class_implements($c) ?: [], true)) { $all = false; break; }
        if ($all) return true;
    }
    return false;
};

// ---- light type inference for "->m(" receivers
$retType = function (string $cls, string $m) use ($classInfo) {
    if (!method_exists($cls, $m)) return null;
    $t = (new ReflectionMethod($cls, $m))->getReturnType();
    if (!$t instanceof ReflectionNamedType) return null;
    $n = $t->getName();
    if (in_array($n, ['self', 'static'], true)) return $cls;
    return class_exists($n) || interface_exists($n) ? $n : null;
};
$propType = function (?string $cls, string $prop) {
    for ($c = $cls; $c; $c = get_parent_class($c) ?: null) {
        if (property_exists($c, $prop)) { $t = (new ReflectionProperty($c, $prop))->getType(); return $t instanceof ReflectionNamedType && (class_exists($t->getName()) || interface_exists($t->getName())) ? $t->getName() : null; }
    }
    return null;
};
// type of the expression that ends just before token $i (the "->")
$typeBefore = function (array $toks, int $i, string $file, ?string $self) use (&$typeBefore, $resolve, $retType, $propType) {
    $p = $toks[$i - 1] ?? null;
    if (is_array($p) && $p[0] === T_VARIABLE) {
        if ($p[1] === '$this') return $self;
        $var = $p[1]; $best = null;
        for ($k = $i - 2; $k >= 0; $k--) {
            $t = $toks[$k];
            if (!(is_array($t) && $t[0] === T_VARIABLE && $t[1] === $var)) continue;
            // typed parameter: Type $var
            $q = $toks[$k - 1] ?? null;
            if (is_array($q) && in_array($q[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) { $c = $resolve($q[1], $file, $self); if (class_exists($c) || interface_exists($c)) return $c; }
            // assignment: $var = new X | X::m(...) | $this->prop | expr->m(...)
            if (($toks[$k + 1] ?? null) === '=') {
                $a = $toks[$k + 2] ?? null;
                if (is_array($a) && $a[0] === T_NEW && is_array($toks[$k + 3])) { $c = $resolve($toks[$k + 3][1], $file, $self); if (class_exists($c)) return $c; }
                // find end of the right-hand side up to ';' and take the type of its last call
                $e = $k + 2; $depth = 0;
                while (isset($toks[$e]) && !($depth === 0 && $toks[$e] === ';')) { if (in_array($toks[$e], ['(', '['], true)) $depth++; if (in_array($toks[$e], [')', ']'], true)) $depth--; $e++; }
                if (($toks[$e - 1] ?? null) === ')') { $t2 = $typeBefore(array_merge(array_slice($toks, 0, $e), ['->']), $e, $file, $self); if ($t2) return $t2; }
                return null;
            }
        }
        return null;
    }
    if ($p === ')') { // result of a call: find its "(" and the callee before it
        $depth = 0;
        for ($k = $i - 1; $k >= 0; $k--) { if ($toks[$k] === ')') $depth++; if ($toks[$k] === '(') { $depth--; if ($depth === 0) break; } }
        // (new X(...))->m()
        if (is_array($toks[$k + 1] ?? null) && $toks[$k + 1][0] === T_NEW && nameTok($toks[$k + 2] ?? null)) { $c = $resolve($toks[$k + 2][1], $file, $self); return class_exists($c) ? $c : null; }
        $name = $toks[$k - 1] ?? null; $op = $toks[$k - 2] ?? null;
        if (!ident($name)) return null;
        if (is_array($op) && $op[0] === T_DOUBLE_COLON && is_array($toks[$k - 3] ?? null)) { $c = $resolve($toks[$k - 3][1], $file, $self); return $c && (class_exists($c) || interface_exists($c)) ? $retType($c, $name[1]) : null; }
        if (is_array($op) && in_array($op[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)) { $c = $typeBefore($toks, $k - 2, $file, $self); return $c ? $retType($c, $name[1]) : null; }
        return null;
    }
    if (is_array($p) && $p[0] === T_STRING && is_array($toks[$i - 2] ?? null) && in_array($toks[$i - 2][0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)) {
        $owner = $typeBefore($toks, $i - 2, $file, $self); // $x->prop->
        return $owner ? $propType($owner, $p[1]) : null;
    }
    return null;
};

// ---- edges
$edges = []; // from => [to => 'exact'|'poly'|'ambiguous']
$add = function ($from, $to, $kind) use (&$edges, &$nodes) { if ($to === null || !isset($nodes[$to]) || $from === $to) return; $prev = $edges[$from][$to] ?? null; $rank = ['ambiguous' => 0, 'poly' => 1, 'exact' => 2]; if ($prev === null || $rank[$kind] > $rank[$prev]) $edges[$from][$to] = $kind; };
$fileId = fn ($path) => 'file:' . substr(realpath($path) ?: $path, strlen($GLOBALS['root']) + 1);
$GLOBALS['root'] = $root;
$tables = []; // node => [table...]
$unresolved = [];

foreach ($nodes as $id => $node) {
    $toks = $node['tokens']; $n = count($toks); $self = $node['class']; $file = $node['file'];
    for ($i = 0; $i < $n; $i++) {
        $t = $toks[$i];
        // SQL tables (leaves)
        if (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING || (is_array($t) && $t[0] === T_ENCAPSED_AND_WHITESPACE)) {
            if (preg_match_all('/\b(?:FROM|JOIN|INTO|UPDATE|TABLE(?: IF NOT EXISTS)?)\s+`?([a-z_]+)`?/i', $t[1], $mm)) foreach ($mm[1] as $tb) if (!in_array(strtolower($tb), ['select', 'set', 'the', 'a', 'dual', 'information_schema'], true)) $tables[$id][$tb] = true;
        }
        // require / include
        if (is_array($t) && in_array($t[0], [T_REQUIRE, T_REQUIRE_ONCE, T_INCLUDE, T_INCLUDE_ONCE], true)) {
            for ($j = $i + 1; $j < min($n, $i + 6); $j++) if (is_array($toks[$j]) && $toks[$j][0] === T_CONSTANT_ENCAPSED_STRING) { $p = dirname($file) . trim($toks[$j][1], "'\""); if (is_file($p)) $add($id, $fileId($p), 'exact'); break; }
        }
        // glob(__DIR__ . '/...*.php') -> every matching file (route loader)
        if (is_array($t) && $t[0] === T_STRING && $t[1] === 'glob') {
            for ($j = $i + 1; $j < min($n, $i + 6); $j++) if (is_array($toks[$j]) && $toks[$j][0] === T_CONSTANT_ENCAPSED_STRING) { foreach (glob(dirname($file) . trim($toks[$j][1], "'\"")) as $p) $add($id, $fileId($p), 'exact'); break; }
        }
        // View::render('x') literal template + layout
        if (nameTok($t) && $t[1] === 'View' && ($toks[$i + 1][0] ?? null) === T_DOUBLE_COLON && ($toks[$i + 2][1] ?? '') === 'render' && is_array($toks[$i + 4]) && $toks[$i + 4][0] === T_CONSTANT_ENCAPSED_STRING) {
            $tpl = trim($toks[$i + 4][1], "'\"");
            $add($id, $fileId("$root/app/Views/$tpl.php"), 'exact');
            $add($id, $fileId("$root/app/Views/layout/main.php"), 'exact');
        }
        // [X::class, 'method'] callables (routes, maps)
        if (nameTok($t) && ($toks[$i + 1][0] ?? null) === T_DOUBLE_COLON && is_array($toks[$i + 2]) && strtolower($toks[$i + 2][1]) === 'class') {
            $cls = $resolve($t[1], $file, $self);
            if (class_exists($cls) || interface_exists($cls)) {
                $add($id, $declaring($cls, '__construct'), 'exact');
                $add($id, "class:$cls", 'exact');
                if ($toks[$i + 3] === ',' && is_array($toks[$i + 4]) && $toks[$i + 4][0] === T_CONSTANT_ENCAPSED_STRING) {
                    $m = trim($toks[$i + 4][1], "'\"");
                    $add($id, $declaring($cls, $m), 'exact');
                }
                // resource('/x', X::class) -> CRUD actions
                if ($i >= 4 && is_array($toks[$i - 4] ?? null) && ($toks[$i - 4][1] ?? '') === 'resource') foreach (['index', 'show', 'store', 'update', 'destroy'] as $m) $add($id, $declaring($cls, $m), 'exact');
            }
            continue;
        }
        // new $var(...) -> constructors of the classes this node lists with X::class
        if (is_array($t) && $t[0] === T_NEW && is_array($toks[$i + 1] ?? null) && $toks[$i + 1][0] === T_VARIABLE) {
            for ($k = 0; $k < $n; $k++) if (nameTok($toks[$k]) && ($toks[$k + 1][0] ?? null) === T_DOUBLE_COLON && strtolower($toks[$k + 2][1] ?? '') === 'class') {
                $c = $resolve($toks[$k][1], $file, $self); if (class_exists($c)) $add($id, $declaring($c, '__construct'), 'poly');
            }
            // a class constant list (e.g. Pipeline::LAYERS) also counts
            if ($self) foreach ((new ReflectionClass($self))->getConstants() as $v) foreach ((array) $v as $c) if (is_string($c) && class_exists($c)) $add($id, $declaring($c, '__construct'), 'poly');
            continue;
        }
        // new X
        if (is_array($t) && $t[0] === T_NEW && nameTok($toks[$i + 1] ?? null)) {
            $cls = $resolve($toks[$i + 1][1], $file, $self);
            if (class_exists($cls)) { $add($id, "class:$cls", 'exact'); $add($id, $declaring($cls, '__construct'), 'exact'); }
            continue;
        }
        // X::m(
        if (nameTok($t) && ($toks[$i + 1][0] ?? null) === T_DOUBLE_COLON && ident($toks[$i + 2] ?? null) && ($toks[$i + 3] ?? null) === '(') {
            $cls = $resolve($t[1], $file, $self); $m = $toks[$i + 2][1];
            if ($cls && isset($classInfo[$cls])) {
                $target = $declaring($cls, $m);
                if ($target === null && !method_exists($cls, $m)) $unresolved[] = "$id -> $cls::$m";
                $add($id, $target, 'exact');
                if (in_array(strtolower($t[1]), ['static', 'self'], true)) foreach ($subclassOverrides($cls, $m) as $o) $add($id, $o, 'poly');
            } elseif ($cls && !class_exists($cls) && !interface_exists($cls) && !enum_exists($cls)) { $unresolved[] = "$id -> unknown class {$t[1]}::$m"; }
            continue;
        }
        // $this->m(
        if (is_array($t) && $t[0] === T_VARIABLE && $t[1] === '$this' && is_array($toks[$i + 1] ?? null) && in_array($toks[$i + 1][0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true) && ident($toks[$i + 2] ?? null) && ($toks[$i + 3] ?? null) === '(') {
            $m = $toks[$i + 2][1];
            $target = $self ? $declaring($self, $m) : null;
            if ($target === null && $self) {
                // abstract parent calling a method only subclasses define
                foreach ($subclassOverrides($self, $m) as $o) $add($id, $o, 'poly');
                if ($subclassOverrides($self, $m) === []) $unresolved[] = "$id -> \$this->$m";
            }
            $add($id, $target, 'exact');
            if ($self) foreach ($subclassOverrides($self, $m) as $o) $add($id, $o, 'poly');
            $i += 2; continue;
        }
        // ->$name( : dynamic method; the receiver's methods named by string literals in this file
        if (is_array($t) && in_array($t[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true) && is_array($toks[$i + 1] ?? null) && $toks[$i + 1][0] === T_VARIABLE && ($toks[$i + 2] ?? null) === '(') {
            $type = $typeBefore($toks, $i, $file, $self);
            if ($type && isset($classInfo[$type])) {
                preg_match_all("/'([a-zA-Z_]\\w*)'/", file_get_contents($file), $lits);
                foreach (array_unique($lits[1]) as $lit) {
                    if (($d = $declaring($type, $lit)) !== null) { $add($id, $d, 'poly'); foreach ($subclassOverrides($type, $lit) as $o) $add($id, $o, 'poly'); }
                }
            }
            continue;
        }
        // ->m( on anything else: typed when the receiver type is known, else by name
        if (is_array($t) && in_array($t[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true) && ident($toks[$i + 1] ?? null) && ($toks[$i + 2] ?? null) === '(') {
            $m = $toks[$i + 1][1];
            $type = $typeBefore($toks, $i, $file, $self);
            if ($type !== null) {
                if (!isset($classInfo[$type]) && !str_starts_with($type, 'App\\')) { continue; } // PHP built-in class (PDO, DateTime…)
                $d = $declaring($type, $m);
                if ($d !== null) { $add($id, $d, 'exact'); foreach ($subclassOverrides($type, $m) as $o) $add($id, $o, 'poly'); continue; }
                // interface / abstract receiver: implementations
                $impl = array_filter(array_keys($classInfo), fn ($c) => is_subclass_of($c, $type) && isset($classInfo[$c]['methods'][$m]));
                foreach ($impl as $c) $add($id, $classInfo[$c]['methods'][$m], 'poly');
                if ($impl) continue;
            }
            $cands = $byName[$m] ?? [];
            $kind = count($cands) === 1 ? 'exact' : ($sharedDecl($cands, $m) ? 'poly' : 'ambiguous');
            foreach ($cands as $c) $add($id, $classInfo[$c]['methods'][$m], $kind);
            continue;
        }
        // global function call f(
        if (is_array($t) && $t[0] === T_STRING && ($toks[$i + 1] ?? null) === '(' && isset($funcs[$t[1]])) {
            $prev = $toks[$i - 1] ?? null;
            if (!(is_array($prev) && in_array($prev[0], [T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW], true))) $add($id, $funcs[$t[1]], 'exact');
        }
    }
}
// class:X pseudo nodes: a referenced class makes its interface methods callable by its users;
// nothing more is implied (methods still need a call edge).
foreach ($classInfo as $c => $i) $nodes["class:$c"] = ['kind' => 'class', 'file' => $i['file'], 'tokens' => [], 'class' => $c, 'name' => $c];

// ---- reachability
$roots = ['file:public/index.php', 'file:database/migrate.php', 'file:database/import.php', 'file:database/sync_holidays.php', 'file:docs/tools/generate_erd.php'];
$reach = function (array $roots, array $allowed) use ($edges) {
    $seen = []; $via = []; $stack = $roots;
    foreach ($roots as $r) $seen[$r] = true;
    while ($stack) { $x = array_pop($stack); foreach ($edges[$x] ?? [] as $y => $k) { if (!in_array($k, $allowed, true) || isset($seen[$y])) continue; $seen[$y] = true; $via[$y] = $x; $stack[] = $y; } }
    return [$seen, $via];
};
[$strict, $via] = $reach($roots, ['exact', 'poly']);
[$loose] = $reach($roots, ['exact', 'poly', 'ambiguous']);

$report = ['unreachable' => [], 'ambiguous_only' => [], 'unresolved' => array_values(array_unique($unresolved))];
foreach ($nodes as $id => $node) {
    if (!in_array($node['kind'], ['method', 'func', 'file'], true)) continue;
    if ($node['kind'] === 'method' && ($node['abstract'] ?? false)) continue;        // contracts, not code
    if ($node['kind'] === 'method' && str_starts_with($node['name'], '__') && $node['name'] !== '__construct' && $node['name'] !== '__invoke') continue;
    if ($node['kind'] === 'file' && (str_contains($id, '/migrations/') || str_contains($id, '/seeds/'))) continue;
    if ($node['kind'] === 'file' && in_array($node['file'], array_column($classInfo, 'file'), true)) continue; // class files: their methods are checked instead
    if (!isset($loose[$id])) $report['unreachable'][] = $id;
    elseif (!isset($strict[$id])) $report['ambiguous_only'][] = $id;
}
// route table: route -> action
$routes = [];
foreach (glob("$root/app/Routes/*/*.php") as $rf) {
    $src = file_get_contents($rf); preg_match_all('/^use\s+([\w\\\\]+);/m', $src, $u); $map = [];
    foreach ($u[1] as $x) $map[substr($x, strrpos($x, '\\') + 1)] = $x;
    $prefix = str_contains($rf, '/api/') ? '/api/v1' : '';
    preg_match_all("/->(get|post|put|patch|delete|resource)\('([^']+)',\s*\[?(\w+)::class(?:,\s*'(\w+)')?/", $src, $ms, PREG_SET_ORDER);
    foreach ($ms as $m) {
        $cls = $map[$m[3]] ?? null; if (!$cls) continue;
        $acts = $m[1] === 'resource' ? ['GET' => 'index', 'GET {id}' => 'show', 'POST' => 'store', 'PUT {id}' => 'update', 'DELETE {id}' => 'destroy'] : [strtoupper($m[1]) => $m[4]];
        foreach ($acts as $verb => $a) { $path = $prefix . $m[2] . (str_contains($verb, '{id}') ? '/{id}' : ''); $routes[] = [explode(' ', $verb)[0], $path, $declaring($cls, $a) ?? "MISSING $cls::$a", basename(dirname($rf)) . '/' . basename($rf)]; }
    }
}
$stats = ['methods' => count(array_filter($nodes, fn ($x) => $x['kind'] === 'method' && !($x['abstract'] ?? false))), 'routes' => count($routes),
    'edges' => array_sum(array_map('count', $edges)), 'reachable_strict' => count(array_filter(array_keys($strict), fn ($k) => str_contains($k, '::')))];
echo json_encode(['stats' => $stats, 'report' => $report], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
if ($jsonOut) {
    file_put_contents($jsonOut, json_encode(['edges' => $edges, 'tables' => array_map('array_keys', $tables), 'routes' => $routes, 'strict' => array_keys($strict),
        'nodes' => array_map(fn ($x) => ['kind' => $x['kind'], 'class' => $x['class'], 'name' => $x['name'], 'file' => substr($x['file'], strlen($root) + 1)], $nodes)], JSON_UNESCAPED_SLASHES));
}
