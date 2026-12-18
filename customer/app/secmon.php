<?php
/**
 * Cyber-attack monitoring — Settings › System health › Cyber attacks.                                   GAS-CP-R97-388
 * Two sources, read together:
 *   1. the sign-in history (login_log): refused sign-ins by address and by account, wrong authenticator codes, sessions ended because the device changed;
 *   2. hostile requests (sec_events), written by this module at the end of a request that
 *        · carried an attack pattern in its address (path traversal, SQL injection, script injection, file wrappers)  → inject
 *        · asked for a page that does not exist                                                                     → page
 *        · failed the request-token check                                                                           → csrf
 *        · was answered «no access» (403)                                                                           → denied
 * Nothing is blocked here — the website firewall and the sign-in rules do that; this module shows what is going on and warns.
 * Cost on an ordinary request: one pattern test on the address and one function at shutdown; the database is touched only for a hostile request,
 * and such requests are counted per address, kind and ten minutes (one row), so a flood cannot fill the table.
 */
declare(strict_types=1);

const SM_KINDS = ['inject', 'page', 'csrf', 'denied'];
const SM_BRUTE_IP = 15;      // refused sign-ins from one address in the period
const SM_SPRAY_ACC = 5;      // different accounts tried from one address
const SM_ACC_FAILS = 10;     // refused sign-ins on one account
const SM_CODE_FAILS = 3;     // wrong authenticator codes on one account — the password was right
const SM_AFTER_FAILS = 5;    // wrong passwords shortly before a successful sign-in
const SM_DEVICE = 3;         // sessions of one account ended because device or network changed
const SM_UNKNOWN = 10;       // different e-mail addresses tried that have no account
const SM_PAGE = 20; const SM_CSRF = 10; const SM_DENIED = 10; const SM_INJECT_HIGH = 10;

function sm_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'sec_events'"); } catch (Throwable $e) { $h = false; } } return $h; }
function sm_ip(): string { return mb_substr(trim(explode(',', (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? ''))[0]), 0, 45); }   // the address as the sign-in history writes it
/** The attack pattern in the address of the request, or '' — tested on the decoded query string only (typed text of forms is never judged). */
function sm_scan(string $qs): string {
    if ($qs === '') return ''; $s = strtolower(rawurldecode(rawurldecode(substr($qs, 0, 2000))));
    static $P = ['traversal' => '#\.\./|\.\.\\\\|/etc/passwd|\x00|%00|boot\.ini|/proc/self#', 'sql' => '#union[\s/*+]+(all[\s/*+]+)?select|information_schema|sleep\s*\(\s*\d|benchmark\s*\(|load_file\s*\(|into\s+outfile|\bor\s+1\s*=\s*1\b|xp_cmdshell|waitfor\s+delay#',
                 'script' => '#<\s*script|javascript\s*:|onerror\s*=|onload\s*=|<\s*iframe|<\s*svg[^>]*on#', 'wrapper' => '#php://|data://|expect://|phar://|file://|base64_decode\(|eval\(|passthru\(|shell_exec\(|\$\{jndi:#'];
    foreach ($P as $k => $re) if (preg_match($re, $s)) return $k;
    return '';
}
/** Called once when the portal starts: notes what the address carries and registers the writer for the end of the request. */
function sm_install(): void {
    if (PHP_SAPI === 'cli' || defined('CP_TICK')) return;
    $GLOBALS['sm_hit'] = sm_scan((string)($_SERVER['QUERY_STRING'] ?? ''));
    register_shutdown_function('sm_shutdown');
}
function sm_flag(string $kind): void { $GLOBALS['sm_flag'][$kind] = 1; }
function sm_shutdown(): void {
    try {
        $k = []; if (($GLOBALS['sm_hit'] ?? '') !== '') $k['inject'] = (string)$GLOBALS['sm_hit'];
        foreach (['page', 'csrf'] as $f) if (!empty($GLOBALS['sm_flag'][$f])) $k[$f] = '';
        if (http_response_code() === 403 && strpos((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/') === false) $k['denied'] = '';   // the apps are told «no access» in ordinary use — not counted
        if (!$k || !sm_has()) return;
        $ip = sm_ip(); if ($ip === '') return; $uid = (int)($_SESSION['cu_id'] ?? 0) ?: null;
        $page = mb_substr((string) preg_replace('/[^A-Za-z0-9_\-]/', '', (string)($_GET['p'] ?? (strpos((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/') !== false ? 'api' : ''))), 0, 60);
        $ua = mb_substr((string) preg_replace('/[\x00-\x1F\x7F]/', '', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 120);
        $bucket = date('Y-m-d H:i:00', (int)(floor(time() / 600) * 600));
        foreach ($k as $kind => $what) {
            $sample = $kind === 'inject' ? mb_substr($what . ' · ' . (string) preg_replace('/[\x00-\x1F\x7F]/', ' ', rawurldecode(substr((string)($_SERVER['QUERY_STRING'] ?? ''), 0, 400))), 0, 160) : null;   // the other kinds keep the page only — no values of the request
            q('INSERT INTO sec_events (bucket, ip, kind, n, user_id, page, sample, ua, first_at, last_at) VALUES (?,?,?,1,?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE n = n + 1, last_at = NOW(), user_id = COALESCE(VALUES(user_id), user_id), page = VALUES(page)', [$bucket, $ip, $kind, $uid, $page, $sample, $ua]);
        }
    } catch (Throwable $e) { /* monitoring never breaks a request */ }
}

/* ------------------------------------------------------------------ reading */
function sm_hours(int $h): int { return in_array($h, [24, 168, 720], true) ? $h : 24; }
/** Numbers of the period for the tiles and the daily report. */
function sm_counts(int $hours = 24): array {
    $hours = sm_hours($hours); $C = ['ok' => 0, 'refused' => 0, 'locked' => 0, 'codes' => 0, 'addr' => 0, 'paused' => 0, 'inject' => 0, 'page' => 0, 'csrf' => 0, 'denied' => 0, 'ev_addr' => 0];
    try { foreach (all("SELECT outcome, COUNT(*) n FROM login_log WHERE created_at >= NOW() - INTERVAL $hours HOUR GROUP BY outcome") as $r) { $o = (string)$r['outcome']; $n = (int)$r['n'];
            if (in_array($o, ['success', 'passkey'], true)) $C['ok'] += $n; if (in_array($o, ['failed', 'locked', 'disabled', 'twofa_failed', 'passkey_failed', 'stepup_failed', 'device'], true)) $C['refused'] += $n; if ($o === 'locked') $C['locked'] += $n; if (in_array($o, ['twofa_failed', 'stepup_failed'], true)) $C['codes'] += $n; }
          $C['addr'] = (int) scalar("SELECT COUNT(DISTINCT ip) FROM login_log WHERE created_at >= NOW() - INTERVAL $hours HOUR AND outcome IN ('failed','locked','disabled','twofa_failed','passkey_failed','stepup_failed','device')");   /* R97-435: the addresses of the same outcomes that «refused» counts */
          $C['paused'] = (int) scalar("SELECT COUNT(*) FROM (SELECT ip FROM login_log WHERE created_at >= NOW() - INTERVAL $hours HOUR AND outcome IN ('failed','twofa_failed') AND ip IS NOT NULL GROUP BY ip, FLOOR(UNIX_TIMESTAMP(created_at) / 900) HAVING COUNT(*) >= " . (defined('SEC_ADDR_FAILS') ? SEC_ADDR_FAILS : 20) . ") x"); } catch (Throwable $e) {}
    if (sm_has()) { try { foreach (all("SELECT kind, SUM(n) n FROM sec_events WHERE last_at >= NOW() - INTERVAL $hours HOUR GROUP BY kind") as $r) if (isset($C[$r['kind']])) $C[$r['kind']] = (int)$r['n']; $C['ev_addr'] = (int) scalar("SELECT COUNT(DISTINCT ip) FROM sec_events WHERE last_at >= NOW() - INTERVAL $hours HOUR"); } catch (Throwable $e) {} }
    return $C;
}
/** The signals of the period: what looks like an attack, most serious first. [sev high|med, kind, subject, n, detail, last] */
function sm_signals(int $hours = 24): array {
    $hours = sm_hours($hours); $S = []; $w = "created_at >= NOW() - INTERVAL $hours HOUR";
    $add = function (string $sev, string $kind, string $subject, int $n, string $detail, ?string $last) use (&$S) { $S[] = ['sev' => $sev, 'kind' => $kind, 'subject' => $subject, 'n' => $n, 'detail' => $detail, 'last' => $last]; };
    try { foreach (all("SELECT ip, COUNT(*) n, COUNT(DISTINCT NULLIF(email, '')) a, MAX(created_at) last FROM login_log WHERE $w AND outcome IN ('failed','locked','twofa_failed','passkey_failed','stepup_failed') AND ip IS NOT NULL AND ip <> '' GROUP BY ip HAVING n >= " . SM_BRUTE_IP . " OR a >= " . SM_SPRAY_ACC . " ORDER BY n DESC LIMIT 25") as $r) {
            if ((int)$r['a'] >= SM_SPRAY_ACC) $add((int)$r['a'] >= 2 * SM_SPRAY_ACC ? 'high' : 'med', 'spray', (string)$r['ip'], (int)$r['n'], t('sm.d_spray', ['n' => (int)$r['n'], 'a' => (int)$r['a']]), $r['last']);
            else $add((int)$r['n'] >= 50 ? 'high' : 'med', 'brute', (string)$r['ip'], (int)$r['n'], t('sm.d_brute', ['n' => (int)$r['n'], 'a' => (int)$r['a']]), $r['last']); } } catch (Throwable $e) {}
    try { foreach (all("SELECT email, COUNT(*) n, COUNT(DISTINCT ip) i, MAX(created_at) last FROM login_log WHERE $w AND outcome IN ('failed','locked') AND email <> '' GROUP BY email HAVING n >= " . SM_ACC_FAILS . " ORDER BY n DESC LIMIT 25") as $r) $add((int)$r['i'] >= 5 ? 'high' : 'med', 'account', (string)$r['email'], (int)$r['n'], t('sm.d_account', ['n' => (int)$r['n'], 'i' => (int)$r['i']]), $r['last']); } catch (Throwable $e) {}
    try { foreach (all("SELECT email, COUNT(*) n, COUNT(DISTINCT ip) i, MAX(created_at) last FROM login_log WHERE $w AND outcome IN ('twofa_failed','stepup_failed') AND email <> '' GROUP BY email HAVING n >= " . SM_CODE_FAILS . " ORDER BY n DESC LIMIT 25") as $r) $add('high', 'code', (string)$r['email'], (int)$r['n'], t('sm.d_code', ['n' => (int)$r['n'], 'i' => (int)$r['i']]), $r['last']); } catch (Throwable $e) {}
    try { $seen = []; foreach (all("SELECT s.email, s.ip, s.created_at AS last, (SELECT COUNT(*) FROM login_log f WHERE f.email = s.email AND f.outcome = 'failed' AND f.created_at BETWEEN s.created_at - INTERVAL 2 HOUR AND s.created_at) AS n FROM login_log s WHERE s.$w AND s.outcome = 'success' AND s.email <> '' HAVING n >= " . SM_AFTER_FAILS . " ORDER BY s.created_at DESC LIMIT 50") as $r) { if (isset($seen[$r['email']])) continue; $seen[$r['email']] = 1; $add('high', 'after', (string)$r['email'], (int)$r['n'], t('sm.d_after', ['n' => (int)$r['n'], 'ip' => (string)($r['ip'] ?: '—')]), $r['last']); } } catch (Throwable $e) {}
    try { foreach (all("SELECT email, COUNT(*) n, MAX(created_at) last FROM login_log WHERE $w AND outcome = 'device' AND email <> '' GROUP BY email HAVING n >= " . SM_DEVICE . " ORDER BY n DESC LIMIT 25") as $r) $add('med', 'device', (string)$r['email'], (int)$r['n'], t('sm.d_device', ['n' => (int)$r['n']]), $r['last']); } catch (Throwable $e) {}
    try { $r = one("SELECT COUNT(DISTINCT email) a, COUNT(*) n, MAX(created_at) last FROM login_log WHERE $w AND outcome = 'failed' AND user_id IS NULL AND email <> ''"); if ($r && (int)$r['a'] >= SM_UNKNOWN) $add('med', 'unknown', t('sm.s_unknown'), (int)$r['n'], t('sm.d_unknown', ['n' => (int)$r['n'], 'a' => (int)$r['a']]), $r['last']); } catch (Throwable $e) {}
    if (sm_has()) { try { $w2 = "e.last_at >= NOW() - INTERVAL $hours HOUR";
        foreach (all("SELECT e.ip, e.kind, SUM(e.n) n, MAX(e.last_at) last, MAX(e.user_id) uid, MAX(e.page) page, (SELECT cu.email FROM customer_users cu WHERE cu.id = MAX(e.user_id)) AS email FROM sec_events e WHERE $w2 GROUP BY e.ip, e.kind ORDER BY n DESC LIMIT 200") as $r) { $n = (int)$r['n']; $who = (string)$r['ip'] . ((string)($r['email'] ?? '') !== '' ? ' · ' . $r['email'] : '');
            if ($r['kind'] === 'inject') $add($n >= SM_INJECT_HIGH ? 'high' : 'med', 'inject', $who, $n, t('sm.d_inject', ['n' => $n]), $r['last']);
            elseif ($r['kind'] === 'page' && $n >= SM_PAGE) $add('med', 'page', $who, $n, t('sm.d_page', ['n' => $n]), $r['last']);
            elseif ($r['kind'] === 'csrf' && $n >= SM_CSRF) $add('med', 'csrf', $who, $n, t('sm.d_csrf', ['n' => $n]), $r['last']);
            elseif ($r['kind'] === 'denied' && $n >= SM_DENIED) $add((string)($r['email'] ?? '') !== '' ? 'high' : 'med', 'denied', $who, $n, t('sm.d_denied', ['n' => $n, 'p' => (string)$r['page']]), $r['last']); } } catch (Throwable $e) {} }
    try { $f = dirname(__DIR__) . '/storage/exports.log'; $bad = 0; $last = null; if ($hours === 24 && function_exists('dh_recent_lines')) foreach (dh_recent_lines($f, '/^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\t/') as $l) { $p = explode("\t", $l); if (count($p) >= 6 && $p[5] !== 'ok') { $bad++; $last = $p[0]; } } if ($bad >= 3) $add('med', 'export', t('sm.s_export'), $bad, t('sm.d_export', ['n' => $bad]), $last); } catch (Throwable $e) {}
    usort($S, fn($a, $b) => [$a['sev'] === 'high' ? 0 : 1, -$a['n']] <=> [$b['sev'] === 'high' ? 0 : 1, -$b['n']]);
    return $S;
}
function sm_level(array $signals): string { foreach ($signals as $s) if ($s['sev'] === 'high') return 'high'; return $signals ? 'med' : 'ok'; }
/** Hostile requests grouped by address and kind, newest first — for the table of the page. */
function sm_events(int $hours = 24, string $kind = '', string $q = ''): array {
    if (!sm_has()) return []; $hours = sm_hours($hours); $w = ["e.last_at >= NOW() - INTERVAL $hours HOUR"]; $a = [];
    if (in_array($kind, SM_KINDS, true)) { $w[] = 'e.kind = ?'; $a[] = $kind; }
    if ($q !== '') { $w[] = '(e.ip LIKE ? OR e.page LIKE ? OR cu.email LIKE ?)'; $l = '%' . $q . '%'; array_push($a, $l, $l, $l); }
    try { return all('SELECT e.ip, e.kind, SUM(e.n) n, MIN(e.first_at) first_at, MAX(e.last_at) last_at, MAX(e.page) page, MAX(e.sample) sample, MAX(e.ua) ua, MAX(cu.email) email FROM sec_events e LEFT JOIN customer_users cu ON cu.id = e.user_id WHERE ' . implode(' AND ', $w) . ' GROUP BY e.ip, e.kind ORDER BY last_at DESC LIMIT 2000', $a); } catch (Throwable $e) { return []; }
}
/** Refused sign-ins and hostile requests per day, newest first. */
function sm_days(int $days = 14): array {
    $D = []; for ($i = 0; $i < $days; $i++) $D[date('Y-m-d', time() - $i * 86400)] = ['refused' => 0, 'events' => 0];
    try { foreach (all("SELECT DATE(created_at) d, COUNT(*) n FROM login_log WHERE created_at >= CURDATE() - INTERVAL " . ($days - 1) . " DAY AND outcome IN ('failed','locked','twofa_failed','passkey_failed','stepup_failed','device') GROUP BY DATE(created_at)") as $r) if (isset($D[$r['d']])) $D[$r['d']]['refused'] = (int)$r['n']; } catch (Throwable $e) {}
    if (sm_has()) { try { foreach (all("SELECT DATE(last_at) d, SUM(n) n FROM sec_events WHERE last_at >= CURDATE() - INTERVAL " . ($days - 1) . " DAY GROUP BY DATE(last_at)") as $r) if (isset($D[$r['d']])) $D[$r['d']]['events'] = (int)$r['n']; } catch (Throwable $e) {} }
    return $D;
}

/* ------------------------------------------------------------------ warning — by the clock job, every ten minutes at most */
/* Recipients of the warning (cp_settings): sm_to = ids of active internal accounts, sm_mail 1|0 (default 1). When nobody is ticked, the people ticked for the
 * account-lock notices are used. The ticked people get the bell, the push notification on the phone (it follows the bell) and the e-mail; administrators always get the bell and the push. */
function sm_chosen(): array { $own = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) cp_setting('sm_to', '')))))); return $own ?: (function_exists('sec_lock_chosen') ? sec_lock_chosen() : []); }
function sm_own_chosen(): array { return array_values(array_unique(array_filter(array_map('intval', explode(',', (string) cp_setting('sm_to', '')))))); }
function sm_mail_on(): bool { return (string) cp_setting('sm_mail', '1') === '1'; }
function sm_save_from_post(): void { require_cp_admin(); $people = function_exists('sec_lock_people') ? sec_lock_people() : [];
    cp_setting_set('sm_to', implode(',', array_values(array_intersect(array_keys($people), array_map('intval', (array)($_POST['sm_to'] ?? [])))))); cp_setting_set('sm_mail', !empty($_POST['sm_mail']) ? '1' : '0'); }
/** Bell and push to administrators and the ticked people, e-mail to the ticked people. Returns [bells, e-mails]. */
function sm_send(string $title, string $body, array $lines, string $ref): array {
    $nb = 0; $nm = 0;
    try {
        $admins = array_map('intval', array_column(all("SELECT id FROM customer_users WHERE role = 'admin' AND is_active = 1"), 'id'));
        $people = function_exists('sec_lock_people') ? sec_lock_people() : []; $chosen = array_values(array_intersect(sm_chosen(), array_keys($people)));
        if (function_exists('nf_push') && function_exists('nf_has') && nf_has()) { if ($admins) $nb += nf_push($admins, 'sec:locked', $ref, $title, $body, url('admin_health', ['tab' => 'sec']), null, null); foreach (array_diff($chosen, $admins) as $uid) $nb += nf_push([(int)$uid], 'sec:locked', $ref, $title, $body, url('dashboard'), null, null); }   // the push to the phone follows the bell (pn_from_nf)
        if ($chosen && sm_mail_on() && function_exists('cp_mail')) foreach ($chosen as $uid) { try { if (cp_mail((string)$people[$uid]['email'], '[' . t('sm.title') . '] ' . $title, $title . "\n\n" . implode("\n", $lines) . "\n\n" . date('d/m/Y H:i') . "\n" . t('sm.mail_foot'))) $nm++; } catch (Throwable $e) { error_log('[sm] ' . $e->getMessage()); } }
    } catch (Throwable $e) {}
    return [$nb, $nm];
}
/** A serious signal that was not announced today goes out — checked by the clock job. */
function sm_watch(): int {
    if (!function_exists('cp_setting') || (int) cp_setting('sm_watch_at', '0') > time() - 600) return 0; cp_setting_set('sm_watch_at', (string) time());
    $high = array_values(array_filter(sm_signals(24), fn($s) => $s['sev'] === 'high')); if (!$high) return 0;
    $day = date('Y-m-d'); $sent = json_decode((string) cp_setting('sm_sent', ''), true); if (!is_array($sent) || ($sent['day'] ?? '') !== $day) $sent = ['day' => $day, 'k' => []];
    $new = []; foreach ($high as $s) { $key = substr(hash('sha256', $s['kind'] . '|' . $s['subject']), 0, 16); if (!in_array($key, $sent['k'], true)) { $sent['k'][] = $key; $new[] = $s; } }
    if (!$new) return 0; $sent['k'] = array_slice($sent['k'], -300); cp_setting_set('sm_sent', json_encode($sent));
    $line = fn($s) => t('sm.k_' . $s['kind']) . ': ' . $s['subject'] . ' — ' . $s['detail'];
    sm_send(t('sm.nf_t', ['n' => count($new)]), implode(' | ', array_map($line, array_slice($new, 0, 4))), array_map(fn($s) => '- ' . $line($s), $new), 'sec:attack:' . $day . ':' . count($sent['k']));
    return count($new);
}
function sm_test(): array { require_cp_admin(); return sm_send(t('sm.test_t'), t('sm.test_b'), ['- ' . t('sm.test_b')], 'sec:attack:test:' . time()); }
/** One line for Diagnostics and the daily report (no addresses, no accounts). */
function sm_summary(): array { $S = sm_signals(24); $C = sm_counts(24); $h = count(array_filter($S, fn($s) => $s['sev'] === 'high')); $by = []; foreach ($S as $s) $by[$s['kind']] = ($by[$s['kind']] ?? 0) + 1;
    return ['level' => sm_level($S), 'high' => $h, 'med' => count($S) - $h, 'counts' => $C, 'text' => t('sm.sum', ['r' => $C['refused'], 'a' => $C['addr'], 'h' => $C['inject'] + $C['page'] + $C['csrf'] + $C['denied'], 'p' => $C['paused']]) . ($by ? ' · ' . implode(' · ', array_map(fn($k) => t('sm.k_' . $k) . ' ' . $by[$k], array_keys($by))) : '')]; }
