<?php
/** Small cache for computed page blocks (menu badges, online list, dashboard cards) — APCu when the host has it, else files under storage/cache.
 *  Values are short-lived (seconds to minutes); nothing here is a source of truth.   GAS-CP-R69-002 */
declare(strict_types=1);

function cache_backend(): string { static $b = null; if ($b === null) $b = (function_exists('apcu_enabled') && apcu_enabled()) ? 'apcu' : 'file'; return $b; }
function cache_dir(): string { static $d = null; if ($d === null) { $d = dirname(__DIR__) . '/storage/cache'; if (!is_dir($d)) @mkdir($d, 0750, true); } return $d; }
function cache_key(string $k): string { return 'gascp:' . (defined('CP_VERSION') ? CP_VERSION : '0') . ':' . $k; }   // a release invalidates everything
function cache_get(string $k) {
    $key = cache_key($k);
    if (cache_backend() === 'apcu') { $ok = false; $v = apcu_fetch($key, $ok); return $ok ? $v : null; }
    $f = cache_dir() . '/' . sha1($key) . '.cache'; if (!is_file($f)) return null;
    $raw = @file_get_contents($f); if ($raw === false) return null; $d = @unserialize($raw, ['allowed_classes' => false]); if (!is_array($d) || ($d['exp'] ?? 0) < time()) { @unlink($f); return null; }
    return $d['v'];
}
function cache_set(string $k, $v, int $ttl): void {
    $key = cache_key($k); $ttl = max(1, $ttl);
    if (cache_backend() === 'apcu') { apcu_store($key, $v, $ttl); return; }
    $f = cache_dir() . '/' . sha1($key) . '.cache'; $tmp = $f . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, serialize(['exp' => time() + $ttl, 'v' => $v]), LOCK_EX) !== false) @rename($tmp, $f);
}
/** R97-386: a value that outlives a release (the key carries no version) — only for plain data that a page may show a few minutes old right after an update
 *  instead of computing it while the page is drawn. Files backend and APCu alike; an APCu restart empties it like everything else. */
function cache_keep_get(string $k) {
    $key = 'gascp:keep:' . $k;
    if (cache_backend() === 'apcu') { $ok = false; $v = apcu_fetch($key, $ok); return $ok ? $v : null; }
    $f = cache_dir() . '/' . sha1($key) . '.cache'; if (!is_file($f)) return null;
    $raw = @file_get_contents($f); if ($raw === false) return null; $d = @unserialize($raw, ['allowed_classes' => false]); if (!is_array($d) || ($d['exp'] ?? 0) < time()) { @unlink($f); return null; }
    return $d['v'];
}
function cache_keep_set(string $k, $v, int $ttl): void {
    $key = 'gascp:keep:' . $k; $ttl = max(1, $ttl);
    if (cache_backend() === 'apcu') { apcu_store($key, $v, $ttl); return; }
    $f = cache_dir() . '/' . sha1($key) . '.cache'; $tmp = $f . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, serialize(['exp' => time() + $ttl, 'v' => $v]), LOCK_EX) !== false) @rename($tmp, $f);
}
function cache_forget(string $k): void { $key = cache_key($k); if (cache_backend() === 'apcu') { apcu_delete($key); return; } @unlink(cache_dir() . '/' . sha1($key) . '.cache'); }
/** Compute once, keep for $ttl seconds. */
function cache_remember(string $k, int $ttl, callable $fn) { $v = cache_get($k); if ($v !== null) return $v; $v = $fn(); cache_set($k, $v, $ttl); return $v; }
/** Namespace versions (R77-021): a key built with cache_ver('fs') is dropped for good by cache_bump('fs') — cheaper than remembering every key written. */
function cache_ver(string $ns): int { static $m = []; if (!isset($m[$ns])) $m[$ns] = (int) (cache_get('ver:' . $ns) ?? 1); return $m[$ns]; }
/** Bump once the request is over (after the write and its redirect have been decided) — call at the top of every write path. */
function cache_bump_later(string $ns): void { static $seen = []; if (isset($seen[$ns])) return; $seen[$ns] = true; register_shutdown_function(fn() => cache_bump($ns)); }
function cache_bump(string $ns): void { $v = cache_ver($ns) + 1; cache_set('ver:' . $ns, $v, 86400 * 30); }
/** Drop everything (admin button, after imports). */
function cache_flush(): int { if (cache_backend() === 'apcu') { apcu_clear_cache(); return 0; } $n = 0; foreach ((array) @glob(cache_dir() . '/*.cache') as $f) if (@unlink($f)) $n++; return $n; }
/** Remove expired files (house-keeping). */
function cache_sweep(): int { if (cache_backend() === 'apcu') return 0; $n = 0; foreach ((array) @glob(cache_dir() . '/*.cache') as $f) { $raw = @file_get_contents($f); $d = $raw !== false ? @unserialize($raw, ['allowed_classes' => false]) : null; if (!is_array($d) || ($d['exp'] ?? 0) < time()) { @unlink($f); $n++; } } return $n; }

/* ------------------------------------------------------------------ query meter */
$GLOBALS['cp_q'] = ['n' => 0, 'ms' => 0.0, 't0' => microtime(true), 'slow' => [], 'rep' => []];
require_once __DIR__ . '/perf.php';   // R97-046 advanced diagnostics (phases, outbound calls, jobs, slow statements, errors, trend)
function db_meter(string $sql, float $ms): void { $m = &$GLOBALS['cp_q']; $m['n']++; $m['ms'] += $ms; if (isset($m['rep'][$sql])) $m['rep'][$sql]++; elseif (count($m['rep'] ?? []) < 600) $m['rep'][$sql] = 1;   /* R97-423: how many times each statement ran, for the slow-pages log */ if ($ms > 300 && count($m['slow']) < 5) $m['slow'][] = [round($ms), mb_substr(preg_replace('/\s+/', ' ', $sql), 0, 160)]; if ($ms > PERF_SLOW_SQL_MS) perf_slow_query($sql, $ms); }
function db_stats(): array { $m = $GLOBALS['cp_q']; return ['queries' => (int)$m['n'], 'db_ms' => (int) round($m['ms']), 'page_ms' => (int) round((microtime(true) - $m['t0']) * 1000), 'slow' => $m['slow']]; }
/** R97-423: the statements a page ran most often (5 times or more, the first three) — "34× SELECT …" — so that a page with hundreds of statements names the loop behind them.
 *  Statement text only: the values travel apart as parameters and are never written. */
function db_rep_text(int $top = 3, int $min = 5): string {
    $rep = $GLOBALS['cp_q']['rep'] ?? []; if (!$rep) return ''; arsort($rep); $o = [];
    foreach ($rep as $sql => $n) { if ($n < $min || count($o) >= $top) break; $o[] = $n . '× ' . mb_substr(trim((string) preg_replace('/\s+/', ' ', (string)$sql)), 0, 110); }
    return implode(' | ', $o);
}
/** Called at the end of a page: a slow page (> 2 s or > 150 queries) is logged for Diagnostics. */
function db_meter_finish(string $page): void {
    $s = db_stats(); perf_finish($page, $s);   // R97-046: every page feeds the trend
    if ($s['page_ms'] < 2000 && $s['queries'] < 150) return; $ph = perf_phases();
    $f = dirname(__DIR__) . '/storage/slow-pages.log'; $u = function_exists('current_user') ? current_user() : null;
    @file_put_contents($f, date('Y-m-d H:i:s') . "\t" . $page . "\t" . $s['page_ms'] . " ms\t" . $s['queries'] . " q\t" . $s['db_ms'] . " db ms\t" . (string)($u['email'] ?? '-') . "\t" . implode(' | ', array_map(fn($x) => $x[0] . ' ms ' . $x[1], $s['slow'])) . "\tboot=" . $ph['boot'] . ';prep=' . $ph['prep'] . ';render=' . $ph['render'] . ';out=' . $ph['out'] . ';outn=' . $ph['outn'] . ';sess=' . (int) round((float)($GLOBALS['cp_sess_ms'] ?? 0)) . ';conn=' . (int) round((float)($GLOBALS['cp_conn_ms'] ?? 0)) . (isset($ph['code']) ? ';code=' . $ph['code'] : '') . (function_exists('perf_opcache_text') ? perf_opcache_text() : '') . "\t" . db_rep_text() . "\n", FILE_APPEND | LOCK_EX);   // R97-046: 8th field = where the time went · R97-265: sess = waited for the session, conn = reaching the database (both inside boot) · R97-423: 9th field = the statements repeated most
}
/** Slowest pages for Diagnostics: last 200 lines, sorted by ms. */
function db_slow_pages(int $n = 8): array {
    $f = dirname(__DIR__) . '/storage/slow-pages.log'; if (!is_file($f)) return [];
    $lines = array_slice(array_filter(explode("\n", (string) @file_get_contents($f))), -200); $rows = [];
    foreach ($lines as $l) { $p = explode("\t", $l); if (count($p) < 5) continue; $rows[] = ['at' => $p[0], 'page' => $p[1], 'ms' => (int)$p[2], 'q' => (int)$p[3], 'db' => (int)$p[4], 'who' => $p[5] ?? '', 'slow' => $p[6] ?? '', 'ph' => isset($p[7]) ? perf_phase_text($p[7]) : [], 'rep' => trim((string)($p[8] ?? ''))]; }
    usort($rows, fn($a, $b) => $b['ms'] <=> $a['ms']); return array_slice($rows, 0, $n);
}

/* ------------------------------------------------------------------ house-keeping, once a day on the first visit */
function hk_tick(): void {
    try {
        $day = date('Y-m-d'); if (cp_setting('hk_day') === $day) return; cp_setting_set('hk_day', $day);
        $log = []; $storage = dirname(__DIR__) . '/storage';
        try { $log[] = 'notifications ' . q('DELETE FROM notifications WHERE read_at IS NOT NULL AND read_at < NOW() - INTERVAL 90 DAY LIMIT 5000')->rowCount(); } catch (Throwable $e) {}
        try { $log[] = 'login_log ' . q('DELETE FROM login_log WHERE created_at < NOW() - INTERVAL 365 DAY LIMIT 5000')->rowCount(); } catch (Throwable $e) {}
        try { $log[] = 'sec_events ' . q('DELETE FROM sec_events WHERE last_at < NOW() - INTERVAL 180 DAY LIMIT 5000')->rowCount(); } catch (Throwable $e) {}   // R97-388
        try { $log[] = 'ai_log ' . q('DELETE FROM ai_log WHERE created_at < NOW() - INTERVAL 180 DAY LIMIT 5000')->rowCount(); } catch (Throwable $e) {}
        try { $log[] = 'push_queue ' . q('DELETE FROM mob_push_queue WHERE sent_at IS NOT NULL AND sent_at < NOW() - INTERVAL 30 DAY LIMIT 5000')->rowCount(); } catch (Throwable $e) {}
        $n = 0; $cut = time() - 7 * 86400; foreach ((array) @glob($storage . '/sessions/sess_*') as $f) if (@filemtime($f) < $cut && @unlink($f)) $n++; $log[] = 'sessions ' . $n;
        $log[] = 'cache ' . cache_sweep();
        try { $log[] = 'perf ' . perf_rollup(); } catch (Throwable $e) {}   // R97-046: yesterday's page timings into the trend
        try { if (function_exists('pp_daily')) $log[] = pp_daily(); } catch (Throwable $e) { $log[] = 'pipeline err'; }   // R75-001
        try { if (function_exists('crm_daily')) $log[] = crm_daily(); } catch (Throwable $e) { $log[] = 'crm err'; }   // R97-403
        try { if (function_exists('crm_daily_d')) $log[] = crm_daily_d(); } catch (Throwable $e) { $log[] = 'crm4 err'; }   // R97-406
        try { if (function_exists('crm_weekly')) $log[] = crm_weekly(); } catch (Throwable $e) { $log[] = 'crm list err'; }   // R97-407
        try { if (function_exists('proc_feed_all') && cp_setting('proc_feed_v1', '') !== '1') { cp_setting_set('proc_feed_v1', '1'); $log[] = 'procurement stage ' . proc_feed_all(); } } catch (Throwable $e) { $log[] = 'procurement stage err'; }   // R97-096: once
        try { if (function_exists('rs_weekly')) $log[] = rs_weekly(); } catch (Throwable $e) { $log[] = 'subscriptions err'; }   // R97-092
        try { if (function_exists('hr_doc_daily')) $log[] = hr_doc_daily(); } catch (Throwable $e) { $log[] = 'hr-doc err'; }
        try { if (function_exists('hr_doc_charge_daily')) $log[] = hr_doc_charge_daily(); } catch (Throwable $e) { $log[] = 'hr-chg err'; }   // R97-444
        try { if (function_exists('ct_leavers_to_ceo')) $log[] = ct_leavers_to_ceo(); } catch (Throwable $e) { $log[] = 'leavers err'; }   // R97-466: contacts of people who left pass to the CEO
        try { if (function_exists('io_remote_monthly')) $log[] = io_remote_monthly(); } catch (Throwable $e) { $log[] = 'io-remote err'; }
        try { if (function_exists('erg_tw_daily')) $log[] = erg_tw_daily(); } catch (Throwable $e) { $log[] = 'erg-tw err'; }   /* R97-393 */
        try { if (function_exists('grt_daily')) $log[] = grt_daily(); } catch (Throwable $e) { $log[] = 'grt err'; }   /* R97-398 */   // R97-392   // R77-007
        try { if (function_exists('hr_log_weekly')) $log[] = hr_log_weekly(); } catch (Throwable $e) { $log[] = 'hr-log err'; }   // R97-246
        try { if (function_exists('wl_daily')) $log[] = wl_daily(); } catch (Throwable $e) { $log[] = 'wl err'; }   // R97-194
        try { if (function_exists('ft_daily')) $log[] = ft_daily(); } catch (Throwable $e) { $log[] = 'bin err'; }   // R97-190: files in the recycle bin longer than 30 days
        $dirs = (array) @glob($storage . '/backups/*', GLOB_ONLYDIR); rsort($dirs); $n = 0; foreach (array_slice($dirs, 3) as $d) { cp_rmtree((string)$d, $storage . '/backups'); if (!is_dir($d)) $n++; } $log[] = 'backups ' . $n;   // R97-104: backup folders hold sub-folders — the old loop could not empty them
        foreach (['/slow-pages.log' => 2, '/php-errors.log' => 20, '/gate_debug.log' => 2] as $f => $mb) { $p = $storage . $f; if (is_file($p) && filesize($p) > $mb * 1048576) { $tail = (string) @file_get_contents($p, false, null, max(0, filesize($p) - 512 * 1024)); @file_put_contents($p, $tail); $log[] = basename($f) . ' trimmed'; } }
        cp_setting_set('hk_last', $day . ' ' . implode(' · ', $log));
    } catch (Throwable $e) { error_log('hk_tick: ' . $e->getMessage()); }
}

/** Remove a folder with everything in it — only below $root, never through a link. */
function cp_rmtree(string $dir, string $root, int $depth = 0): void {
    $rr = realpath($root); $rd = realpath($dir); if ($rr === false || $rd === false || $depth > 12 || is_link($dir) || !str_starts_with($rd, $rr . DIRECTORY_SEPARATOR)) return;
    foreach ((array) @scandir($rd) as $f) { if ($f === '.' || $f === '..' || $f === false) continue; $p = $rd . DIRECTORY_SEPARATOR . $f; if (is_link($p) || !is_dir($p)) @unlink($p); else cp_rmtree($p, $root, $depth + 1); }
    @rmdir($rd);
}

