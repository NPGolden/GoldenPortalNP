<?php
/** Diagnostics — database and application checks that catch what makes the portal hang or fail, run on demand from Settings › About.   GAS-CP-R69-001
 *  Every check is read-only, bounded in time, wrapped in try/catch; a check that cannot run reports WARN with the reason instead of breaking the page. */
declare(strict_types=1);

const DIAG_CORE_TABLES = ['customer_users', 'customers', 'vessels', 'projects', 'subprojects', 'tickets', 'ticket_comments', 'timesheets', 'timesheet_lines', 'plan_entries', 'hr_people', 'hr_requests', 'hr_entitlements', 'notifications', 'disciplines', 'cp_settings'];

/** One result row. */
function diag_row(string $group, string $name, string $state, string $detail = '', string $fix = ''): array { return ['group' => $group, 'name' => $name, 'state' => $state, 'detail' => $detail, 'fix' => $fix]; }
function diag_fmt_bytes(int $b): string { return $b >= 1073741824 ? round($b / 1073741824, 2) . ' GB' : ($b >= 1048576 ? round($b / 1048576, 1) . ' MB' : round($b / 1024) . ' kB'); }
function diag_error_log_path(): string { return dirname(__DIR__) . '/storage/php-errors.log'; }

/** Run everything; returns ['rows' => [...], 'ms' => total time, 'at' => datetime]. */
/** R97-265: max_execution_time, opcache and the secure flag of the session cookie as the WEB server has them. A run in the browser reads them and keeps them
 *  (setting diag_web); a run from the command line (the daily report of the clock job) shows the kept ones with their date, or says that none were kept yet —
 *  the values of the command line (0 s, off, off) said nothing about the portal. */
function diag_web_values(): array {
    static $W = null; if ($W !== null) return $W;
    if (PHP_SAPI !== 'cli') {
        $W = ['have' => true, 'met' => (string) ini_get('max_execution_time'), 'opc' => (bool)(function_exists('opcache_get_status') && @opcache_get_status(false)), 'sec' => (bool) ini_get('session.cookie_secure'), 'note' => ''];
        try { if (function_exists('cp_setting_set')) cp_setting_set('diag_web', json_encode(['met' => $W['met'], 'opc' => $W['opc'], 'sec' => $W['sec'], 'at' => date('Y-m-d')])); } catch (Throwable $e) {}
        return $W;
    }
    $k = null; try { $k = function_exists('cp_setting') ? json_decode((string) cp_setting('diag_web', ''), true) : null; } catch (Throwable $e) {}
    if (is_array($k) && isset($k['met'], $k['at'])) return $W = ['have' => true, 'met' => (string)$k['met'], 'opc' => !empty($k['opc']), 'sec' => !empty($k['sec']), 'note' => ' · ' . t('dg.web_as_of', ['d' => date('d/m/Y', (int) strtotime((string)$k['at']))])];
    return $W = ['have' => false, 'met' => '', 'opc' => false, 'sec' => false, 'note' => ' · ' . t('dg.web_none')];
}
function diag_run(): array {
    $t0 = microtime(true); $R = []; $storage = dirname(__DIR__) . '/storage';
    $try = function (callable $f, string $group, string $name) use (&$R) { try { $t = microtime(true); $f(); } catch (Throwable $e) { $R[] = diag_row($group, $name, 'warn', t('dg.check_failed') . ': ' . mb_substr($e->getMessage(), 0, 200)); } };

    /* ---------------------------------------------------------------- database */
    $try(function () use (&$R) {
        $v = (string) scalar('SELECT VERSION()'); $st = []; foreach (all("SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected','Threads_running','Uptime','Aborted_connects','Slow_queries','Innodb_row_lock_waits','Innodb_row_lock_time_max')") as $r) $st[$r['Variable_name']] = $r['Value'];
        $vars = []; foreach (all("SHOW GLOBAL VARIABLES WHERE Variable_name IN ('max_connections','wait_timeout','max_allowed_packet','innodb_lock_wait_timeout','long_query_time','sql_mode')") as $r) $vars[$r['Variable_name']] = $r['Value'];
        $conn = (int)($st['Threads_connected'] ?? 0); $max = (int)($vars['max_connections'] ?? 0); $pct = $max ? (int) round($conn / $max * 100) : 0;
        $R[] = diag_row('db', t('dg.db_server'), 'ok', 'MySQL ' . $v . ' · ' . t('dg.uptime') . ' ' . (int) round(((int)($st['Uptime'] ?? 0)) / 3600) . ' h · ' . t('dg.connections') . ' ' . $conn . ' / ' . $max . ' (' . t('dg.running') . ' ' . (int)($st['Threads_running'] ?? 0) . ')');
        if ($pct >= 80) $R[] = diag_row('db', t('dg.connections'), 'fail', $conn . ' / ' . $max . ' (' . $pct . ' %)', t('dg.fix_connections'));
        if ((int)($vars['max_allowed_packet'] ?? 0) < 16 * 1048576) $R[] = diag_row('db', 'max_allowed_packet', 'warn', diag_fmt_bytes((int)$vars['max_allowed_packet']), t('dg.fix_packet'));
        if ((int)($st['Innodb_row_lock_waits'] ?? 0) > 0) $R[] = diag_row('db', t('dg.lock_waits'), (int)($st['Innodb_row_lock_time_max'] ?? 0) > 10000 ? 'warn' : 'ok', t('dg.lock_waits_detail', ['n' => (int)$st['Innodb_row_lock_waits'], 'ms' => (int)($st['Innodb_row_lock_time_max'] ?? 0)]));
        // R97-056: the counter belongs to the whole database server (shared hosting: every account on it) and counts refused sign-ins since its restart — judged per hour, not as a total
        $ab = (int)($st['Aborted_connects'] ?? 0); $abH = $ab / max(1, (int)($st['Uptime'] ?? 0) / 3600);
        $R[] = diag_row('db', t('dg.aborted'), $abH > 300 ? 'warn' : 'ok', t('dg.aborted_v', ['n' => $ab, 'h' => (int) round($abH)]), $abH > 300 ? t('dg.fix_aborted') : '');
        if (str_contains((string)($vars['sql_mode'] ?? ''), 'ONLY_FULL_GROUP_BY')) $R[] = diag_row('db', 'sql_mode', 'ok', 'ONLY_FULL_GROUP_BY ' . t('dg.on'));
    }, 'db', t('dg.db_server'));

    // migrations (the About page already lists them; here only the missing ones)
    $try(function () use (&$R) {
        $state = cp_migration_state(); $missing = [];
        foreach (cp_patches() as $p) if (!empty($p['check']) && isset($state[$p['check']]) && !$state[$p['check']]) $missing[] = $p['ref'] . ' (' . ($p['db'] ?? '') . ')';
        $R[] = $missing ? diag_row('db', t('dg.migrations'), 'fail', implode(', ', $missing), t('dg.fix_migrations')) : diag_row('db', t('dg.migrations'), 'ok', count(array_filter($state)) . ' / ' . count($state));
    }, 'db', t('dg.migrations'));

    // what is running now — the usual cause of a "hung" portal
    $try(function () use (&$R) {
        $long = all("SELECT id, user, time, state, LEFT(info, 160) AS info FROM information_schema.processlist WHERE command <> 'Sleep' AND time > 15 AND id <> CONNECTION_ID() ORDER BY time DESC LIMIT 8");
        $R[] = $long ? diag_row('db', t('dg.long_queries'), 'fail', implode(' | ', array_map(fn($q) => $q['time'] . ' s · ' . ($q['state'] ?: '—') . ' · ' . ($q['info'] ?: '—'), $long)), t('dg.fix_long')) : diag_row('db', t('dg.long_queries'), 'ok', t('dg.none'));
        $sleep = (int) scalar("SELECT COUNT(*) FROM information_schema.processlist WHERE command = 'Sleep' AND time > 300");
        if ($sleep > 20) $R[] = diag_row('db', t('dg.idle_conn'), 'warn', (string)$sleep, t('dg.fix_idle'));
        $trx = []; try { $trx = all("SELECT trx_id, trx_state, TIMESTAMPDIFF(SECOND, trx_started, NOW()) AS secs, trx_rows_locked, LEFT(trx_query, 120) AS q FROM information_schema.innodb_trx WHERE TIMESTAMPDIFF(SECOND, trx_started, NOW()) > 20 ORDER BY trx_started LIMIT 5"); } catch (Throwable $e) {}
        if ($trx) $R[] = diag_row('db', t('dg.open_trx'), 'fail', implode(' | ', array_map(fn($x) => $x['secs'] . ' s · ' . $x['trx_state'] . ' · ' . t('dg.rows_locked') . ' ' . $x['trx_rows_locked'] . ' · ' . ($x['q'] ?: '—'), $trx)), t('dg.fix_trx'));
        $waits = 0; try { $waits = (int) scalar('SELECT COUNT(*) FROM performance_schema.data_lock_waits'); } catch (Throwable $e) { try { $waits = (int) scalar('SELECT COUNT(*) FROM information_schema.innodb_lock_waits'); } catch (Throwable $e2) {} }
        if ($waits) $R[] = diag_row('db', t('dg.lock_now'), 'fail', (string)$waits, t('dg.fix_trx'));
    }, 'db', t('dg.long_queries'));

    // table health
    $try(function () use (&$R) {
        $bad = []; $n = 0;
        foreach (DIAG_CORE_TABLES as $t) { try { foreach (all("CHECK TABLE `$t` QUICK") as $r) { $n++; if (strtolower((string)$r['Msg_type']) !== 'status' || strtolower((string)$r['Msg_text']) !== 'ok') $bad[] = $t . ': ' . $r['Msg_text']; } } catch (Throwable $e) { $bad[] = $t . ': ' . mb_substr($e->getMessage(), 0, 80); } }
        $R[] = $bad ? diag_row('db', t('dg.tables'), 'fail', implode(' | ', $bad), t('dg.fix_tables')) : diag_row('db', t('dg.tables'), 'ok', t('dg.tables_ok', ['n' => $n]));
        $sizes = all("SELECT table_name AS t, table_rows AS r, data_length + index_length AS bytes FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY bytes DESC LIMIT 6");
        $R[] = diag_row('db', t('dg.sizes'), 'ok', implode(' · ', array_map(fn($s) => $s['t'] . ' ' . diag_fmt_bytes((int)$s['bytes']) . ' (' . number_format((int)$s['r']) . ')', $sizes)));
        foreach (['notifications' => 300000, 'login_log' => 300000, 'ai_log' => 100000, 'hr_audit' => 300000, 'plan_entries' => 500000] as $t => $lim) { try { $c = (int) scalar("SELECT COUNT(*) FROM `$t`"); if ($c > $lim) $R[] = diag_row('db', $t, 'warn', number_format($c) . ' ' . t('dg.rows'), t('dg.fix_bigtable')); } catch (Throwable $e) {} }
    }, 'db', t('dg.tables'));

    // orphans and duplicates — the things that make pages throw or show half the data
    $try(function () use (&$R) {
        $orph = [];
        $q = [
            'hr_people → disciplines' => 'SELECT COUNT(*) FROM hr_people p LEFT JOIN disciplines d ON d.id = p.department_id WHERE p.department_id IS NOT NULL AND d.id IS NULL',
            'customer_users → disciplines' => 'SELECT COUNT(*) FROM customer_users u LEFT JOIN disciplines d ON d.id = u.discipline_id WHERE u.discipline_id IS NOT NULL AND d.id IS NULL',
            'customer_users → manager' => 'SELECT COUNT(*) FROM customer_users u LEFT JOIN customer_users m ON m.id = u.manager_user_id WHERE u.manager_user_id IS NOT NULL AND m.id IS NULL',
            'hr_people → customer_users' => 'SELECT COUNT(*) FROM hr_people p LEFT JOIN customer_users u ON u.id = p.user_id WHERE p.user_id IS NOT NULL AND u.id IS NULL',
            'hr_requests → hr_people' => 'SELECT COUNT(*) FROM hr_requests r LEFT JOIN hr_people p ON p.id = r.person_id WHERE p.id IS NULL',
            'hr_requests → hr_leave_types' => 'SELECT COUNT(*) FROM hr_requests r LEFT JOIN hr_leave_types t ON t.id = r.type_id WHERE t.id IS NULL',
            'plan_entries → customer_users' => 'SELECT COUNT(*) FROM plan_entries e LEFT JOIN customer_users u ON u.id = e.user_id WHERE u.id IS NULL',
            'plan_entries → hr_requests' => 'SELECT COUNT(*) FROM plan_entries e LEFT JOIN hr_requests r ON r.id = e.request_id WHERE e.request_id IS NOT NULL AND r.id IS NULL',
            'tickets → vessels' => 'SELECT COUNT(*) FROM tickets t LEFT JOIN vessels v ON v.id = t.vessel_id WHERE t.vessel_id IS NOT NULL AND v.id IS NULL',
            'subprojects → projects' => 'SELECT COUNT(*) FROM subprojects s LEFT JOIN projects p ON p.id = s.project_id WHERE p.id IS NULL',
            'projects → vessels' => 'SELECT COUNT(*) FROM projects p LEFT JOIN vessels v ON v.id = p.vessel_id WHERE p.vessel_id IS NOT NULL AND v.id IS NULL',
            'timesheet_lines → timesheets' => 'SELECT COUNT(*) FROM timesheet_lines l LEFT JOIN timesheets t ON t.id = l.timesheet_id WHERE t.id IS NULL',
            'hr_targets → disciplines / people' => 'SELECT (SELECT COUNT(*) FROM hr_targets t LEFT JOIN disciplines d ON d.id = t.department_id WHERE t.scope = "department" AND d.id IS NULL) + (SELECT COUNT(*) FROM hr_targets t LEFT JOIN hr_people p ON p.id = t.person_id WHERE t.scope = "person" AND p.id IS NULL)',
            'hr_training_members → trainings' => 'SELECT COUNT(*) FROM hr_training_members m LEFT JOIN hr_trainings tr ON tr.id = m.training_id WHERE tr.id IS NULL',
        ];
        foreach ($q as $k => $sql) { try { $n = (int) scalar($sql); if ($n) $orph[] = $k . ' ' . $n; } catch (Throwable $e) {} }
        $R[] = $orph ? diag_row('db', t('dg.orphans'), 'warn', implode(' · ', $orph), t('dg.fix_orphans')) : diag_row('db', t('dg.orphans'), 'ok', t('dg.none'));
        $dup = [];
        try { $names = []; foreach (all('SELECT id, name FROM disciplines') as $d) { $k = function_exists('disc_norm') ? disc_norm($d['name']) : mb_strtolower($d['name']); $names[$k][] = $d['name']; } foreach ($names as $g) if (count($g) > 1) $dup[] = t('dg.disciplines') . ': ' . implode(' = ', $g); } catch (Throwable $e) {}
        try { foreach (all('SELECT name_en, COUNT(*) n FROM hr_people WHERE is_active = 1 GROUP BY name_en HAVING n > 1') as $d) $dup[] = t('dg.people') . ': ' . $d['name_en'] . ' ×' . $d['n']; } catch (Throwable $e) {}
        try { foreach (all('SELECT LOWER(email) e, COUNT(*) n FROM customer_users GROUP BY LOWER(email) HAVING n > 1') as $d) $dup[] = t('dg.accounts') . ': ' . $d['e'] . ' ×' . $d['n']; } catch (Throwable $e) {}
        try { foreach (all('SELECT name, COUNT(*) n FROM vessels' . (function_exists('vm_has') && vm_has() ? ' WHERE merged_into IS NULL' : '') . ' GROUP BY name HAVING n > 1 LIMIT 5') as $d) $dup[] = t('nav.vessels') . ': ' . $d['name'] . ' ×' . $d['n'] . ' → ' . t('vm.title'); } catch (Throwable $e) {}   // R71-003: records already folded into a master (merged_into) are not duplicates
        $R[] = $dup ? diag_row('db', t('dg.duplicates'), 'warn', implode(' · ', array_slice($dup, 0, 12)), t('dg.fix_duplicates')) : diag_row('db', t('dg.duplicates'), 'ok', t('dg.none'));
    }, 'db', t('dg.orphans'));

    // backlog that grows silently
    $try(function () use (&$R) {
        $n = (int) scalar('SELECT COUNT(*) FROM notifications WHERE read_at IS NULL'); if ($n > 20000) $R[] = diag_row('db', t('dg.unread_nf'), 'warn', number_format($n), t('dg.fix_bigtable'));
        try { $q = (int) scalar("SELECT COUNT(*) FROM mob_push_queue WHERE sent_at IS NULL"); if ($q > 500) $R[] = diag_row('db', t('dg.push_queue'), 'warn', number_format($q), t('dg.fix_push')); } catch (Throwable $e) {}
        try { $f = (int) scalar("SELECT COUNT(*) FROM login_log WHERE outcome IN ('failed','locked') AND created_at > NOW() - INTERVAL 1 DAY"); if ($f > 50) $R[] = diag_row('db', t('dg.failed_logins'), 'warn', number_format($f) . ' / 24 h', t('dg.fix_logins')); } catch (Throwable $e) {}
        try { $a = (int) scalar("SELECT COUNT(*) FROM ai_log WHERE ok = 0 AND created_at > NOW() - INTERVAL 1 DAY"); if ($a > 5) $R[] = diag_row('db', t('dg.ai_errors'), 'warn', (string)$a . ' / 24 h · ' . (string)(scalar("SELECT error FROM ai_log WHERE ok = 0 ORDER BY id DESC LIMIT 1") ?? ''), t('dg.fix_ai')); } catch (Throwable $e) {}
    }, 'db', t('dg.unread_nf'));

    // timing of the heaviest page pieces — a slow dashboard feels like a hang
    $try(function () use (&$R) {
        $samples = []; $y = (int) date('Y');
        if (function_exists('act_top')) { $t = microtime(true); act_top("$y-01-01", date('Y-m-d'), 10); $samples['Fleet & activity'] = (int) round((microtime(true) - $t) * 1000); }
        if (function_exists('hr_people')) { $t = microtime(true); $pp = hr_people(false); $samples['HR people'] = (int) round((microtime(true) - $t) * 1000); if (function_exists('hr_balance') && function_exists('hr_annual_type_id') && $pp && ($ann = hr_annual_type_id())) { $t = microtime(true); $k = 0; foreach (array_slice($pp, 0, 10) as $p) { hr_balance($p, $ann, $y); $k++; } $samples['HR balances ×' . $k] = (int) round((microtime(true) - $t) * 1000); } }
        if (function_exists('cel_upcoming')) { $t = microtime(true); cel_upcoming(14); $samples['Celebrations'] = (int) round((microtime(true) - $t) * 1000); }
        $t = microtime(true); scalar('SELECT COUNT(*) FROM tickets'); $samples['tickets COUNT'] = (int) round((microtime(true) - $t) * 1000);
        $slow = array_filter($samples, fn($ms) => $ms > 1500); $state = $slow ? 'warn' : 'ok';
        $R[] = diag_row('app', t('dg.timings'), $state, implode(' · ', array_map(fn($k, $v) => $k . ' ' . $v . ' ms', array_keys($samples), $samples)), $slow ? t('dg.fix_slow') : '');
    }, 'app', t('dg.timings'));

    /* ---------------------------------------------------------------- application */
    $try(function () use (&$R, $storage) {
        $W = diag_web_values();   // R97-265: three values differ between the web server and the command line (the daily report runs from the clock job) — the report shows the ones of the web server
        $R[] = diag_row('app', 'PHP', version_compare(PHP_VERSION, '8.1.0', '>=') ? 'ok' : 'fail', PHP_VERSION . ' · memory_limit ' . ini_get('memory_limit') . ($W['have'] ? ' · max_execution_time ' . $W['met'] . ' s' : '') . ' · upload ' . ini_get('upload_max_filesize') . ' / post ' . ini_get('post_max_size') . ' / ' . ini_get('max_file_uploads') . ' files' . ($W['have'] ? ' · opcache ' . ($W['opc'] ? t('dg.on') : t('dg.off')) : '') . $W['note'], version_compare(PHP_VERSION, '8.1.0', '>=') ? '' : t('dg.fix_php'));
        $ext = []; foreach (['pdo_mysql', 'mbstring', 'curl', 'sodium', 'zip', 'json', 'openssl', 'gd', 'fileinfo', 'intl'] as $e) if (!extension_loaded($e)) $ext[] = $e;
        $R[] = $ext ? diag_row('app', t('dg.extensions'), in_array('pdo_mysql', $ext, true) || in_array('mbstring', $ext, true) ? 'fail' : 'warn', t('dg.missing') . ': ' . implode(', ', $ext), t('dg.fix_ext')) : diag_row('app', t('dg.extensions'), 'ok', t('dg.all_present'));
        $mem = (int) ini_get('memory_limit'); if ($mem > 0 && $mem < 128) $R[] = diag_row('app', 'memory_limit', 'warn', ini_get('memory_limit'), t('dg.fix_memory'));
        $met = (int) ini_get('max_execution_time'); if ($met > 0 && $met < 60) $R[] = diag_row('app', 'max_execution_time', 'warn', $met . ' s', t('dg.fix_exec'));
        if (ini_get('display_errors') === '1') $R[] = diag_row('app', 'display_errors', 'warn', t('dg.on'), t('dg.fix_display'));
    }, 'app', 'PHP');

    $try(function () use (&$R, $storage) {
        $bad = []; foreach (['', '/uploads', '/hr', '/updates', '/backups', '/sessions', '/private', '/import'] as $d) { $p = $storage . $d; if (!is_dir($p)) @mkdir($p, 0750, true); if (!is_dir($p) || !is_writable($p)) $bad[] = 'storage' . $d; }
        $R[] = $bad ? diag_row('app', t('dg.storage'), 'fail', t('dg.not_writable') . ': ' . implode(', ', $bad), t('dg.fix_storage')) : diag_row('app', t('dg.storage'), 'ok', t('dg.all_writable'));
        $hb = function_exists('cp_storage_guard') ? cp_storage_guard() : [$storage]; $hf = $storage . '/.htaccess';   // R97-005
        $R[] = !$hb && is_file($hf) ? diag_row('app', t('dg.storage_web'), 'ok', t('dg.storage_web_ok')) : diag_row('app', t('dg.storage_web'), 'fail', implode(', ', $hb ?: [$storage]), t('dg.fix_storage_web'));
        $R[] = function_exists('csrf_ok') && !csrf_ok('', '') && !csrf_ok('a', '') && !csrf_ok('', 'a') && !csrf_ok('a', 'b') && csrf_ok('a', 'a') ? diag_row('app', t('dg.csrf'), 'ok', t('dg.csrf_ok')) : diag_row('app', t('dg.csrf'), 'fail', '', t('dg.fix_csrf'));
        $free = @disk_free_space($storage); if ($free !== false) $R[] = diag_row('app', t('dg.disk'), $free < 300 * 1048576 ? 'fail' : ($free < 1024 * 1048576 ? 'warn' : 'ok'), diag_fmt_bytes((int)$free) . ' ' . t('dg.free'), $free < 1024 * 1048576 ? t('dg.fix_disk') : '');
        $n = 0; $old = 0; $cut = time() - 7 * 86400; foreach ((array) @glob($storage . '/sessions/sess_*') as $f) { $n++; if (@filemtime($f) < $cut) $old++; }
        $R[] = diag_row('app', t('dg.sessions'), $old > 2000 ? 'warn' : 'ok', t('dg.sessions_detail', ['n' => $n, 'o' => $old]), $old > 2000 ? t('dg.fix_sessions') : '');
        $bk = 0; $bkB = 0; foreach ((array) @glob($storage . '/backups/*', GLOB_ONLYDIR) as $d) { $bk++; foreach ((array) @glob($d . '/*') as $f) $bkB += (int) @filesize($f); }
        if ($bk > 15 || $bkB > 2 * 1073741824) $R[] = diag_row('app', t('dg.backups'), 'warn', $bk . ' · ' . diag_fmt_bytes($bkB), t('dg.fix_backups'));
        $lockF = $storage . '/update.lock'; if (is_file($lockF)) { $h = @fopen($lockF, 'c'); $locked = $h && !flock($h, LOCK_EX | LOCK_NB); if ($h) { @flock($h, LOCK_UN); fclose($h); } if ($locked) $R[] = diag_row('app', t('dg.update_lock'), 'fail', t('dg.update_running'), t('dg.fix_lock')); }
    }, 'app', t('dg.storage'));

    $try(function () use (&$R) {
        $tok = (string) cfg('update.token', ''); $https = str_starts_with((string) cfg('app.base_url', ''), 'https://');
        $R[] = diag_row('app', t('dg.config'), (strlen($tok) >= 32 && $https) ? 'ok' : 'warn', ($https ? 'https' : 'http') . ' · ' . t('dg.update_token') . ' ' . (strlen($tok) >= 32 ? t('dg.set') : t('dg.weak')) . (($W = diag_web_values())['have'] ? ' · ' . t('dg.cookie_secure') . ' ' . ($W['sec'] ? t('dg.on') : t('dg.off')) : '') . $W['note'], (strlen($tok) >= 32 && $https) ? '' : t('dg.fix_config'));
        if (function_exists('ai_can') && function_exists('ai_setting') && ai_setting('ai_enabled', '0') === '1') { $t = microtime(true); $ch = curl_init(rtrim((string) cfg('ai.base_url', 'https://api.anthropic.com'), '/') . '/v1/models'); curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_SSL_VERIFYPEER => true]); curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch); $ms = (int) round((microtime(true) - $t) * 1000); $R[] = diag_row('app', t('dg.ai_reach'), $code > 0 ? 'ok' : 'warn', $code > 0 ? 'HTTP ' . $code . ' · ' . $ms . ' ms' : $err, $code > 0 ? '' : t('dg.fix_ai')); }
    }, 'app', t('dg.config'));

    $try(function () use (&$R) {   // R97-258: the public pages through the website firewall — tested now, and kept as the result of the day
        if (!function_exists('sec_pubtest')) return; $r = sec_pubtest(); if (function_exists('cp_setting_set')) cp_setting_set('sec_pubtest', json_encode($r));
        if (!$r || !array_key_exists('ok', $r)) { $R[] = diag_row('app', t('dg.pubtest'), 'warn', t('dg.pub_none'), ''); return; }
        $one = $r['oneclick'] === false ? ' · ' . t('dg.pub_one_no') : ($r['oneclick'] === true ? ' · ' . t('dg.pub_one_ok') : '');
        $R[] = diag_row('app', t('dg.pubtest'), $r['ok'] === false ? 'fail' : ($r['ok'] === null || $r['oneclick'] === false ? 'warn' : 'ok'), (string)$r['at'] . ' · ' . ($r['ok'] === false ? implode(' · ', (array)$r['issues']) : ($r['ok'] === null ? implode(' · ', (array)$r['issues']) : t('dg.pub_ok') . (!empty($r['n']) ? ' (' . (int)$r['n'] . ')' : ''))) . $one, $r['ok'] === false ? t('dg.fix_pub') : ($r['oneclick'] === false ? t('dg.fix_pub_one') : ''));
    }, 'app', t('dg.pubtest'));

    // R69-002: block cache, house-keeping and the slow-pages log
    $try(function () use (&$R) {
        if (!function_exists('cache_backend')) return;
        $n = cache_backend() === 'apcu' ? '-' : count((array) @glob(cache_dir() . '/*.cache'));
        $R[] = diag_row('app', t('dg.cache'), is_writable(cache_dir()) || cache_backend() === 'apcu' ? 'ok' : 'warn', (cache_backend() === 'apcu' ? 'APCu' : t('dg.cache_files')) . ($n === '-' ? '' : ' · ' . $n . ' ' . t('dg.cache_entries')), is_writable(cache_dir()) || cache_backend() === 'apcu' ? '' : t('dg.fix_storage'));
        $hk = (string) cp_setting('hk_last', ''); $R[] = diag_row('app', t('dg.housekeeping'), $hk === '' || str_contains($hk, 'no-ceo') ? 'warn' : (substr($hk, 0, 10) < date('Y-m-d', strtotime('-2 days')) ? 'warn' : 'ok'), $hk === '' ? t('dg.hk_never') : $hk, str_contains($hk, 'no-ceo') ? t('dg.hk_noceo') : '');   // R97-469: «leavers no-ceo» is a warning
        $sp = db_slow_pages(8); if (!$sp) { $R[] = diag_row('app', t('dg.slow_pages'), 'ok', t('dg.slow_none')); return; }
        $R[] = diag_row('app', t('dg.slow_pages'), $sp[0]['ms'] > 8000 ? 'warn' : 'ok', implode("\n", array_map(fn($r) => $r['at'] . ' · ' . $r['page'] . ' · ' . $r['ms'] . ' ms · ' . $r['q'] . ' q · db ' . $r['db'] . ' ms' . (!empty($r['ph']) ? ' · other servers ' . (int)($r['ph']['out'] ?? 0) . ' ms · start ' . (int)($r['ph']['boot'] ?? 0) . ' / data ' . (int)($r['ph']['prep'] ?? 0) . ' / draw ' . (int)($r['ph']['render'] ?? 0) . ' ms' . (isset($r['ph']['sess']) ? ' · of the start: session wait ' . (int)$r['ph']['sess'] . ' / database connection ' . (int)($r['ph']['conn'] ?? 0) . (isset($r['ph']['code']) ? ' / loading the code ' . (int)$r['ph']['code'] : '') . ' ms' . (isset($r['ph']['opage']) && (int)$r['ph']['opage'] >= 0 ? ' · code cache emptied ' . (int)$r['ph']['opage'] . ' s before, ' . (int)($r['ph']['opmem'] ?? 0) . ' % in use' . (!empty($r['ph']['opfull']) ? ', FULL' : '') : '') : '') : '') . ($r['slow'] ? ' · ' . mb_substr($r['slow'], 0, 160) : '') . (!empty($r['rep']) ? ' · repeated: ' . mb_substr($r['rep'], 0, 300) : ''), $sp)), $sp[0]['ms'] > 8000 ? t('dg.fix_slow') : '');
    }, 'app', t('dg.slow_pages'));

    // the error log the portal keeps since R69-001
    $try(function () use (&$R) {
        $f = diag_error_log_path(); if (!is_file($f)) { $R[] = diag_row('app', t('dg.errlog'), 'ok', t('dg.errlog_empty')); return; }
        $size = (int) filesize($f); $tail = ''; $h = fopen($f, 'r'); if ($h) { fseek($h, max(0, $size - 65536)); $tail = (string) stream_get_contents($h); fclose($h); }
        $lines = array_values(array_filter(explode("\n", $tail))); $recent = array_slice($lines, -12); $cut = date('d-M-Y', time() - 7 * 86400);
        [$fatal, $week, $old] = diag_errlog_count($lines, strtotime($cut));   // R97-386: a fatal error older than seven days no longer fails the check — it is counted apart
        $R[] = diag_row('app', t('dg.errlog'), $fatal ? 'fail' : ($week ? 'warn' : 'ok'), diag_fmt_bytes($size) . ' · ' . t('dg.errlog_detail', ['f' => $fatal, 'w' => $week]) . ($old ? ' · ' . t('dg.errlog_old', ['n' => $old]) : '') . ($recent && ($fatal || $week) ? "\n" . implode("\n", array_map(fn($l) => mb_substr($l, 0, 220), $recent)) : ''), $fatal || $week ? t('dg.fix_errlog') : '');
        if ($size > 20 * 1048576) $R[] = diag_row('app', t('dg.errlog'), 'warn', diag_fmt_bytes($size), t('dg.fix_errlog_size'));
    }, 'app', t('dg.errlog'));

    $try(function () use (&$R) {   // R97-388: signals of an attack in the last 24 hours — counts only, the page Settings › System health › Cyber attacks names them
        if (!function_exists('sm_summary')) return; $m = sm_summary();
        $R[] = diag_row('app', t('sm.title'), $m['level'] === 'high' ? 'fail' : ($m['level'] === 'med' ? 'warn' : 'ok'), $m['text'] . ($m['high'] || $m['med'] ? ' · ' . t('sm.sum_sig', ['h' => $m['high'], 'm' => $m['med']]) : ''), $m['level'] === 'ok' ? '' : t('sm.fix'));
    }, 'app', t('sm.title'));

    return ['rows' => $R, 'ms' => (int) round((microtime(true) - $t0) * 1000), 'at' => date('Y-m-d H:i:s')];
}
/** Plain-text report for download / e-mail to the developer. */
function diag_text(array $res): string {
    $o = 'Golden A/S Customer Portal — diagnostics ' . $res['at'] . ' · v' . CP_VERSION . ' · ' . $res['ms'] . " ms\n\n";
    foreach ($res['rows'] as $r) $o .= sprintf("[%s] %s › %s: %s%s\n", strtoupper($r['state']), $r['group'], $r['name'], str_replace("\n", "\n        ", $r['detail']), $r['fix'] !== '' ? "\n        → " . $r['fix'] : '');
    return $o;
}
/** Truncate the error log (admin). */
function diag_cache_flush(): int { require_cp_admin(); return cache_flush(); }   // R69-002
function diag_slowlog_clear(): void { require_cp_admin(); $f = dirname(__DIR__) . '/storage/slow-pages.log'; if (is_file($f)) @file_put_contents($f, ''); }
/** R97-386: [fatal lines of the last seven days, dated entries of the last seven days, fatal lines before that]. A line without a date (stack trace, «thrown in») belongs to the dated line above it. */
function diag_errlog_count(array $lines, int $cutTs): array {
    $fatal = 0; $week = 0; $old = 0; $in = false;
    foreach ($lines as $l) {
        if (preg_match('/^\[(\d{2}-\w{3}-\d{4})/', (string)$l, $m)) { $ts = strtotime($m[1]); $in = $ts !== false && $ts >= $cutTs; if ($in) $week++; }
        if (stripos((string)$l, 'fatal') !== false || stripos((string)$l, 'Uncaught') !== false) { if ($in) $fatal++; else $old++; }
    }
    return [$fatal, $week, $old];
}
function diag_errlog_clear(): void { require_cp_admin(); $f = diag_error_log_path(); if (is_file($f)) @file_put_contents($f, ''); }

/* ================================================================ R97-045: daily health report by e-mail
 * Settings (cp_settings): dh_on 1|0 (default 1), dh_time HH:MM (default 07:00, company time), dh_to = ids of administrators (empty = every administrator),
 * dh_last = day of the last report. Sent from the background sweep: on the first sweep at or after dh_time, once a day. Recipients can only be active
 * portal administrators — the report carries server paths and error lines and must not travel to an arbitrary address. */
function dh_on(): bool { return (string) cp_setting('dh_on', '1') === '1'; }
function dh_time(): string { $v = (string) cp_setting('dh_time', '07:00'); return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : '07:00'; }
function dh_admins(): array { $o = []; try { foreach (all("SELECT id, full_name, email FROM customer_users WHERE role = 'admin' AND is_active = 1 ORDER BY full_name") as $r) $o[(int)$r['id']] = $r; } catch (Throwable $e) {} return $o; }
function dh_chosen(): array { return array_values(array_filter(array_map('intval', explode(',', (string) cp_setting('dh_to', ''))))); }
/** [id => row] of the people who receive the report. */
function dh_recipients(): array { $a = dh_admins(); $c = array_intersect_key($a, array_flip(dh_chosen())); return $c ?: $a; }
/** Lines of a log file not older than $hours, newest last. $re must capture the timestamp in group 1. */
function dh_recent_lines(string $file, string $re, int $hours = 24, int $maxBytes = 400000): array {
    if (!is_file($file)) return []; $size = (int) filesize($file); $fh = @fopen($file, 'rb'); if (!$fh) return [];
    if ($size > $maxBytes) fseek($fh, $size - $maxBytes); $raw = (string) stream_get_contents($fh); fclose($fh); $min = time() - $hours * 3600; $o = [];
    foreach (explode("\n", $raw) as $l) { if ($l === '' || !preg_match($re, $l, $m)) continue; $ts = strtotime($m[1]); if ($ts !== false && $ts >= $min) $o[] = $l; }
    return $o;
}
/** [subject, plain-text body] */
function dh_build(): array {
    $res = diag_run(); $nF = count(array_filter($res['rows'], fn($r) => $r['state'] === 'fail')); $nW = count(array_filter($res['rows'], fn($r) => $r['state'] === 'warn'));
    $storage = dirname(__DIR__) . '/storage'; $L = [];
    $L[] = 'Golden A/S Customer Portal — daily health report'; $L[] = date('d/m/Y H:i') . ' ' . (function_exists('tz_abbr') ? tz_abbr() : '') . ' · v' . CP_VERSION . ' (' . CP_BUILD . ')'; $L[] = '';
    $L[] = 'SUMMARY'; $L[] = '  Checks: ' . count($res['rows']) . ' · failed: ' . $nF . ' · warnings: ' . $nW . ' · diagnostics run: ' . $res['ms'] . ' ms';
    // slow pages of the last 24 hours (the log keeps: time, page, ms, queries, db ms, user, slow statements — the user is left out of the e-mail)
    $slow = []; foreach (dh_recent_lines($storage . '/slow-pages.log', '/^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\t/') as $l) { $p = explode("\t", $l); if (count($p) >= 5) $slow[] = ['at' => $p[0], 'page' => $p[1], 'ms' => (int)$p[2], 'q' => (int)$p[3], 'db' => (int)$p[4]]; }
    $by = []; foreach ($slow as $s) { $b = &$by[$s['page']]; $b = $b ?? ['n' => 0, 'max' => 0, 'sum' => 0]; $b['n']++; $b['max'] = max($b['max'], $s['ms']); $b['sum'] += $s['ms']; unset($b); } uasort($by, fn($a, $b) => $b['sum'] <=> $a['sum']);   // most total waiting time first
    $L[] = '  Slow pages in the last 24 h (over 2 s or over 150 queries): ' . count($slow);
    // PHP errors of the last 24 hours, grouped by message
    $errs = dh_recent_lines(diag_error_log_path(), '/^\[(\d{1,2}-[A-Za-z]{3}-\d{4} \d\d:\d\d:\d\d)[^\]]*\]/'); $grp = []; $fatal = 0;
    foreach ($errs as $l) { $m = trim((string) preg_replace('/^\[[^\]]*\]\s*/', '', $l)); if (preg_match('/PHP (Fatal|Parse)/', $m)) $fatal++; $k = mb_substr((string) preg_replace('/\d+/', 'N', str_replace(dirname(__DIR__), '', $m)), 0, 200); $grp[$k] = ($grp[$k] ?? 0) + 1; } arsort($grp);
    $L[] = '  PHP log entries in the last 24 h: ' . count($errs) . ' · fatal: ' . $fatal . ' · different messages: ' . count($grp);
    // background work
    try { $run = (string) scalar("SELECT run_at FROM nf_cursor WHERE source = '_meta'"); $L[] = '  Background sweep last ran: ' . ($run !== '' ? fmt_datetime($run) : 'never'); } catch (Throwable $e) {}
    try { if (function_exists('nl_has') && nl_has()) $L[] = '  Newsletters: ' . (int) scalar("SELECT COUNT(*) FROM nl_sends WHERE status IN ('queued','sending')") . ' queued · ' . (int) scalar("SELECT COUNT(*) FROM nl_sends WHERE status = 'failed'") . ' failed · ' . (int) scalar("SELECT COUNT(*) FROM nl_sends WHERE status = 'sent' AND sent_at >= NOW() - INTERVAL 1 DAY") . ' sent in 24 h'; } catch (Throwable $e) {}
    try {   // R97-287: the refused sign-ins by reason, with how many accounts and addresses they came from — a wave against one account or from one address shows at once (no address is printed)
        $rfIn = "('failed','locked','disabled','twofa_failed','passkey_failed','stepup_failed','device')"; $rfLbl = ['failed' => 'wrong password', 'locked' => 'account locked', 'disabled' => 'account closed', 'twofa_failed' => 'wrong code', 'passkey_failed' => 'passkey refused', 'stepup_failed' => 'wrong code on a page that holds secrets', 'device' => 'session ended, device or network changed'];   /* R97-437: the same outcomes as the line Cyber attacks (sm_counts) */
        $rfBy = []; foreach (all("SELECT outcome, COUNT(*) n FROM login_log WHERE created_at >= NOW() - INTERVAL 1 DAY AND outcome IN $rfIn GROUP BY outcome ORDER BY n DESC") as $r) $rfBy[(string)$r['outcome']] = (int)$r['n'];
        $rfN = array_sum($rfBy); $rfTxt = ''; $rfMark = '';
        if ($rfN) { $w = one("SELECT COUNT(DISTINCT NULLIF(email, '')) a, COUNT(DISTINCT ip) i, COALESCE(SUM(email = ''), 0) ne FROM login_log WHERE created_at >= NOW() - INTERVAL 1 DAY AND outcome IN $rfIn");
            $top = (int) scalar("SELECT COUNT(*) n FROM login_log WHERE created_at >= NOW() - INTERVAL 1 DAY AND outcome IN $rfIn AND ip IS NOT NULL GROUP BY ip ORDER BY n DESC LIMIT 1");
            $topA = (int) scalar("SELECT COUNT(*) n FROM login_log WHERE created_at >= NOW() - INTERVAL 1 DAY AND outcome IN ('failed','locked','twofa_failed') AND email <> '' GROUP BY email ORDER BY n DESC LIMIT 1");
            $rfTxt = ' (' . implode(' · ', array_map(fn($k) => ($rfLbl[$k] ?? $k) . ' ' . $rfBy[$k], array_keys($rfBy))) . ') · accounts: ' . (int)($w['a'] ?? 0) . ' · addresses: ' . (int)($w['i'] ?? 0) . ' · most from one address: ' . $top . ' · most on one account: ' . $topA . ((int)($w['ne'] ?? 0) ? ' · without e-mail: ' . (int)$w['ne'] : '');   // R97-295: attempts that named no account
            if ($top >= 15 || $topA >= 10) $rfMark = '  <-- CHECK: Settings › Login history'; }
        $L[] = '  Sign-ins in 24 h: ' . (int) scalar("SELECT COUNT(*) FROM login_log WHERE created_at >= NOW() - INTERVAL 1 DAY AND outcome IN ('success','passkey')") . ' · refused: ' . $rfN . $rfTxt . $rfMark;
    } catch (Throwable $e) {}
    try { if (function_exists('sm_summary')) { $sm = sm_summary(); $c = $sm['counts']; $L[] = '  Cyber-attack signals in 24 h: serious ' . $sm['high'] . ' · to watch ' . $sm['med'] . ' · hostile requests ' . ($c['inject'] + $c['page'] + $c['csrf'] + $c['denied']) . ' (attack patterns ' . $c['inject'] . ' · unknown pages ' . $c['page'] . ' · failed request tokens ' . $c['csrf'] . ' · no access ' . $c['denied'] . ') from ' . $c['ev_addr'] . ' address(es) · addresses paused at sign-in ' . $c['paused'] . ($sm['high'] ? '  <-- CHECK: Settings › System health › Cyber attacks' : ''); } } catch (Throwable $e) {}   // R97-388: counts only — no address or account in the e-mail
    // R97-046: trend, new errors since the release, failing calls and jobs
    $newE = []; $outBad = []; $jobBad = [];
    try { $tr = perf_trend(8); $days = array_keys($tr); $y = date('Y-m-d', time() - 86400); if (isset($tr[$y]) && $tr[$y]['all']['n']) { $a = $tr[$y]['all']; $prev = array_filter(array_map(fn($d) => $tr[$d]['all']['p50'], array_filter($days, fn($d) => $d < $y))); $base = $prev ? (int) round(array_sum($prev) / count($prev)) : 0;
        $L[] = '  Yesterday: ' . $a['n'] . ' pages · typical ' . $a['p50'] . ' ms · slow 5 % ' . $a['p95'] . ' ms · ' . $a['q'] . ' statements per page' . ($base ? ' · typical of the days before ' . $base . ' ms' . ($a['p50'] > $base * 1.5 && $a['p50'] - $base > 80 ? '  <-- SLOWER' : '') : ''); } } catch (Throwable $e) {}
    try { foreach (perf_errors() as $g) if ($g['new']) $newE[] = $g; $L[] = '  New kinds of PHP error since v' . CP_VERSION . ' went live: ' . count($newE); } catch (Throwable $e) {}
    try { foreach (perf_out_summary(24) as $o) if ($o['fail']) $outBad[] = $o; $L[] = '  Calls to other servers failing: ' . count($outBad) . ' purpose(s)'; } catch (Throwable $e) {}
    $exp = []; foreach (dh_recent_lines(dirname(__DIR__) . '/storage/exports.log', '/^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\t/') as $l) { $p = explode("\t", $l); if (count($p) >= 6) $exp[] = $p; }   // R97-047
    $L[] = '  Exports of contacts / organisations / customers / accounts in 24 h: ' . count(array_filter($exp, fn($p) => $p[5] === 'ok')) . ' · refused attempts: ' . count(array_filter($exp, fn($p) => $p[5] !== 'ok'));
    try { foreach (perf_jobs() as $k => $j) if ($k !== '_sweep' && empty($j['ok'])) $jobBad[$k] = $j; $L[] = '  Background jobs failing: ' . count($jobBad); } catch (Throwable $e) {}
    try { if (function_exists('hr_gone_accounts')) { $gone = hr_gone_accounts(); $ga = count(array_filter($gone, fn($g) => $g['role'] === 'admin')); $L[] = '  Accounts still open for people who are not active in HR: ' . count($gone) . ($gone ? ' (administrators: ' . $ga . ')  <-- CLOSE: HR settings › People' . ($ga ? ', Settings › Users for administrators' : '') : ''); } } catch (Throwable $e) {}   // R97-094: counts only — no names in the e-mail
    try { if (function_exists('hr_leavers_holding')) { $lh = hr_leavers_holding(); $L[] = '  People who left and still hold something (equipment, discipline, team members, projects, tasks, vacancies, open administrator account): ' . count($lh) . ($lh ? '  <-- HAND OVER: HR dashboard › People who left' : ''); } } catch (Throwable $e) {}   // R97-123
    $L[] = '';
    if ($newE) { $L[] = 'NEW ERRORS SINCE THIS RELEASE — times · pages · message'; foreach (array_slice($newE, 0, 10) as $g) $L[] = '  ' . str_pad((string)$g['n'], 5, ' ', STR_PAD_LEFT) . '  ' . (implode(',', array_slice(array_keys($g['pages']), 0, 3)) ?: '-') . '  ' . mb_substr($g['sample'], 0, 220); $L[] = ''; }
    if ($outBad) { $L[] = 'OTHER SERVERS (24 h) — purpose · server · calls · failed · last failure'; foreach ($outBad as $o) $L[] = '  ' . $o['what'] . ' · ' . $o['host'] . ' · ' . $o['n'] . ' · ' . $o['fail'] . ' · ' . $o['last_fail']; $L[] = ''; }
    if ($jobBad) { $L[] = 'BACKGROUND JOBS FAILING'; foreach ($jobBad as $k => $j) $L[] = '  ' . $k . ' · ' . ($j['err_at'] ?? '') . ' · ' . ($j['err'] ?? ''); $L[] = ''; }
    if ($exp) { $L[] = 'DATA EXPORTS (24 h) — time · who · what · rows · result'; foreach (array_slice($exp, -20) as $p) $L[] = '  ' . $p[0] . ' · ' . $p[2] . ' · ' . $p[3] . ' · ' . $p[4] . ' · ' . $p[5]; $L[] = ''; }
    if ($nF || $nW) { $L[] = 'NEEDS ATTENTION'; foreach ($res['rows'] as $r) if ($r['state'] !== 'ok') $L[] = '  [' . strtoupper($r['state']) . '] ' . $r['name'] . ': ' . mb_substr(str_replace("\n", ' | ', $r['detail']), 0, 400) . ($r['fix'] !== '' ? "\n      -> " . $r['fix'] : ''); $L[] = ''; }
    if ($by) { $L[] = 'SLOW PAGES (24 h) — page · times · slowest · average'; foreach (array_slice($by, 0, 10, true) as $pg => $b) $L[] = '  ' . str_pad((string)$pg, 24) . str_pad((string)$b['n'], 6, ' ', STR_PAD_LEFT) . str_pad($b['max'] . ' ms', 11, ' ', STR_PAD_LEFT) . str_pad((int) round($b['sum'] / $b['n']) . ' ms', 11, ' ', STR_PAD_LEFT); $L[] = ''; }
    if ($grp) { $L[] = 'PHP LOG (24 h) — times · message'; foreach (array_slice($grp, 0, 12, true) as $m => $n) $L[] = '  ' . str_pad((string)$n, 5, ' ', STR_PAD_LEFT) . '  ' . $m; $L[] = ''; }
    $L[] = 'FULL DIAGNOSTICS'; $L[] = diag_text($res); $L[] = 'Details: Settings › System health (trend, slow pages, other servers, background jobs, slow statements, errors). Schedule and recipients: Settings › About / Versions › Diagnostics › Daily health report.';
    $state = $nF ? $nF . ' failed' : ($nW || $fatal ? ($nW + ($fatal ? 1 : 0)) . ' warning(s)' : 'all OK'); if ($newE) $state .= ' · ' . count($newE) . ' new error(s)';
    return ['Golden A/S Portal — health report ' . date('d/m/Y') . ' — ' . $state, implode("\n", $L)];
}
/** Send now; returns the number of e-mails accepted. */
function dh_send(): int { [$sub, $body] = dh_build(); $n = 0; foreach (dh_recipients() as $r) { try { if (cp_mail((string)$r['email'], $sub, $body)) $n++; } catch (Throwable $e) { error_log('[dh] ' . $e->getMessage()); } } cp_setting_set('dh_last_n', (string)$n); cp_setting_set('dh_last_at', date('Y-m-d H:i')); return $n; }
/** From the sweep: once a day, at or after the chosen time. The day is marked first, so two sweeps can not both send. */
function dh_maybe(): void { if (!dh_on() || !function_exists('cp_mail') || date('H:i') < dh_time() || (string) cp_setting('dh_last', '') === date('Y-m-d')) return; cp_setting_set('dh_last', date('Y-m-d')); dh_send(); }
function dh_save_from_post(): void {
    require_cp_admin(); cp_setting_set('dh_on', !empty($_POST['dh_on']) ? '1' : '0');
    $tm = (string)($_POST['dh_time'] ?? ''); if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $tm)) cp_setting_set('dh_time', $tm);
    cp_setting_set('dh_to', implode(',', array_values(array_intersect(array_keys(dh_admins()), array_map('intval', (array)($_POST['dh_to'] ?? []))))));
}

