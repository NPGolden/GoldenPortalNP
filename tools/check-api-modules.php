<?php
/**
 * GAS-CP-R97-312 — the mobile API loads its own list of portal modules (customer/api/v1/bootstrap.php). A feature that works on the web
 * and answers «nothing» in the apps is a module missing from that list. This check reads every file of the API and fails when it calls a
 * function of customer/app/*.php whose module is neither in the list nor loaded by the same file.
 *   php tools/check-api-modules.php        exit 0 = ok, 1 = a module is missing
 */
$root = dirname(__DIR__) . '/customer'; $boot = file_get_contents($root . '/api/v1/bootstrap.php');
if (!preg_match('/foreach \(\[(.*?)\] as \$m\)/s', $boot, $m)) { fwrite(STDERR, "module list not found in bootstrap.php\n"); exit(1); }
preg_match_all("/'([a-z0-9_]+)'/", $m[1], $mm); $mods = array_flip($mm[1]); $defs = [];
foreach (glob($root . '/app/*.php') as $f) { $mod = basename($f, '.php'); if (preg_match_all('/^\s*function\s+([a-zA-Z0-9_]+)\s*\(/m', file_get_contents($f), $x)) foreach ($x[1] as $fn) $defs[$fn] ??= $mod; }
$bad = [];
foreach (array_merge(glob($root . '/api/v1/lib/*.php'), glob($root . '/api/v1/endpoints/*.php'), [$root . '/api/v1/index.php']) as $f) {
    $src = file_get_contents($f); $own = []; if (preg_match_all("/foreach \(\[([^\]]*)\] as \\\$m\) \{ \\\$f = CP_ROOT/", $src, $l)) foreach ($l[1] as $list) { preg_match_all("/'([a-z0-9_]+)'/", $list, $o); $own += array_flip($o[1]); }
    preg_match_all('/(?<![>:\w$])([a-z][a-z0-9_]*)\s*\(/', $src, $c);
    foreach (array_unique($c[1]) as $fn) { $mod = $defs[$fn] ?? null; if ($mod && !isset($mods[$mod]) && !isset($own[$mod])) $bad[$mod][basename($f)][] = $fn; }
}
if (!$bad) { echo "API modules: ok (" . count($mods) . " loaded)\n"; exit(0); }
foreach ($bad as $mod => $files) foreach ($files as $file => $fns) echo "API modules: app/{$mod}.php is not loaded by api/v1/bootstrap.php but {$file} calls " . implode(', ', array_slice($fns, 0, 6)) . (count($fns) > 6 ? ' …' : '') . "\n";
exit(1);
