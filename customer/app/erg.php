<?php
/**
 * ERGANI console — the link of the portal with the ERGANI II information system of the Ministry of Labour.   GAS-CP-R97-379
 * First service: the Digital Work Card. A punch of In / Out becomes an event in a queue; the queue is sent to the
 * interface of ERGANI (Documents/WRKCardSE) right after the punch and by the clock job, with the protocol number kept.
 * Who: Accounting, Management and administrators. Sending is OFF until it is switched on in the tab Connection and the
 *      environment is the TRIAL one by default. Only people ticked in the tab People are sent.
 * Secrets: the user name and the password of ERGANI are stored encrypted (libsodium secretbox) and never shown again;
 *          the access token is kept encrypted; the log holds no password, no token and no tax number.
 * Further services of the interface are added as tabs: see ERG_TABS and erg_services().
 */
const ERG_TABS = ['card' => 'erg.t_card', 'people' => 'erg.t_people', 'sites' => 'erg.t_sites', 'tw' => 'erg.t_tw', 'conn' => 'erg.t_conn', 'log' => 'erg.t_log', 'services' => 'erg.t_services'];
const ERG_TRIAL_URL = 'https://trialeservices.yeka.gr/WebServicesAPI/api';
const ERG_REASONS = ['001', '002', '003'];      // late declaration: power or telecommunications · systems of the employer · connection with ERGANI
const ERG_ON_TIME = 900;                         // seconds within which an event must reach ERGANI
const ERG_MAX_TRIES = 40;

function erg_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'erg_events'"); } catch (Throwable $e) { $h = false; } } return $h; }
function erg_can(): bool { static $v = null; if ($v === null) $v = is_staff() && erg_has() && ((function_exists('mgmt_can') && mgmt_can()) || (function_exists('col_flag') && col_flag('is_accounting')) || is_cp_admin()); return $v; }
function require_erg(): array { $u = require_staff(); if (!erg_can()) { http_response_code(403); exit(t('err.noaccess')); } return $u; }
function erg_set(string $k, string $d = ''): string { return (string) (cp_setting('erg_' . $k, $d) ?? $d); }
function erg_on(): bool { return erg_has() && erg_set('on', '0') === '1'; }
function erg_env(): string { return erg_set('env', 'trial') === 'prod' ? 'prod' : 'trial'; }
function erg_base(?string $env = null): string { $env = $env ?? erg_env(); $u = $env === 'prod' ? erg_set('url_prod') : erg_set('url_trial', ERG_TRIAL_URL); return rtrim($u !== '' ? $u : ($env === 'prod' ? '' : ERG_TRIAL_URL), '/'); }
function erg_mode(): string { return erg_set('mode', 'first') === 'all' ? 'all' : 'first'; }

/* ------------------------------------------------------------------ encryption at rest */
function erg_key(): string {
    static $k = null; if ($k !== null) return $k;
    $salt = erg_set('salt'); if ($salt === '') { $salt = bin2hex(random_bytes(32)); cp_setting_set('erg_salt', $salt); }
    return $k = sodium_crypto_generichash('gascp-erg|' . lic_instance_id() . '|' . (string) cfg('app.session_name', 'GASCP') . '|' . $salt, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
}
function erg_enc(string $v): string { if ($v === '') return ''; $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES); return base64_encode($n . sodium_crypto_secretbox($v, $n, erg_key())); }
function erg_dec(string $v): string {
    if ($v === '') return ''; $raw = base64_decode($v, true); if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return '';
    $p = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), erg_key()); return $p === false ? '' : $p;
}
function erg_ready(): array {   // what is still missing before anything can be sent
    $m = [];
    if (!function_exists('curl_init') || !function_exists('sodium_crypto_secretbox')) $m[] = 'php';
    if (erg_base() === '' || !str_starts_with(erg_base(), 'https://')) $m[] = 'url';
    if (erg_set('user_enc') === '' || erg_set('pass_enc') === '') $m[] = 'cred';
    if (!preg_match('/^\d{9}$/', erg_set('afm'))) $m[] = 'afm';
    return $m;
}

/* ------------------------------------------------------------------ the interface of ERGANI */
function erg_log(string $kind, int $http, int $ms, bool $ok, ?string $msg, ?int $eventId = null): void {
    try { q('INSERT INTO erg_log (kind, env, http, ms, ok, event_id, by_user, msg) VALUES (?,?,?,?,?,?,?,?)', [$kind, erg_env(), $http, $ms, (int)$ok, $eventId, PHP_SAPI === 'cli' ? null : ((int)(current_user()['id'] ?? 0) ?: null), $msg !== null ? mb_substr(erg_clean($msg), 0, 300) : null]); } catch (Throwable $e) {}
}
/** A message of ERGANI made safe for the log and the screen: no tax numbers, no long tokens. */
function erg_clean(string $s): string { $s = preg_replace('/[\x00-\x1F]+/', ' ', $s); $s = preg_replace('/\b\d{9}\b/', '•••••••••', (string)$s); return trim((string) preg_replace('/[A-Za-z0-9_\-\.]{60,}/', '…', (string)$s)); }
/** One call. Returns [http, decoded body or null, raw text, error of the network]. */
function erg_http(string $method, string $path, ?array $body, ?string $token, string $what, int $timeout = 20): array {
    $base = erg_base(); if ($base === '' || !str_starts_with($base, 'https://')) return [0, null, '', 'no address'];
    $ch = curl_init($base . '/' . ltrim($path, '/')); $h = ['Accept: application/json', 'User-Agent: GoldenPortal-ERGANI/' . (defined('CP_VERSION') ? CP_VERSION : '1')]; if ($body !== null) $h[] = 'Content-Type: application/json'; if ($token) $h[] = 'Authorization: Bearer ' . $token;
    $o = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $h, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS];
    if ($body !== null) $o[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (defined('ERG_TEST_CA') && is_file((string) ERG_TEST_CA)) $o[CURLOPT_CAINFO] = ERG_TEST_CA;   // test bench only
    curl_setopt_array($ch, $o); $t0 = microtime(true);
    $raw = curl_exec($ch); if (function_exists('perf_out')) perf_out($ch, 'ERGANI ' . $what); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    $GLOBALS['erg_last_ms'] = (int) round((microtime(true) - $t0) * 1000);
    if ($raw === false) return [0, null, '', $err ?: 'network'];
    $d = json_decode((string)$raw, true); return [$code, is_array($d) ? $d : null, (string)$raw, ''];
}
function erg_err_text(int $code, ?array $d, string $raw, string $net): string {
    if ($net !== '') return 'network: ' . $net;
    $m = is_array($d) ? (string)($d['message'] ?? $d['Message'] ?? $d['error'] ?? $d['title'] ?? '') : '';
    if ($m === '' && $d === null && preg_match('/<(!doctype|html|head|body)\b/i', $raw)) {   // R97-380: a web page instead of an answer of the interface = refused by the gateway in front of ERGANI, before the sign-in
        $ti = preg_match('~<title[^>]*>(.*?)</title>~is', $raw, $x) ? trim(html_entity_decode(strip_tags($x[1]), ENT_QUOTES, 'UTF-8')) : '';
        return 'HTTP ' . $code . ' — ' . t('erg.e_gateway') . ($ti !== '' ? ' («' . mb_substr($ti, 0, 80) . '»)' : '');
    }
    if ($m === '') $m = trim(strip_tags(mb_substr((string) preg_replace('~<(style|script)\b.*?(</\1>|$)~is', ' ', $raw), 0, 240)));
    return 'HTTP ' . $code . ($m !== '' ? ' — ' . $m : '');
}
/** The access token, signed in when needed. $fresh = sign in again whatever is kept. Throws with the answer of ERGANI. */
function erg_token(bool $fresh = false, int $timeout = 20): string {
    if (!$fresh) { $t = erg_dec(erg_set('tok_enc')); if ($t !== '' && (int) erg_set('tok_exp', '0') > time() + 120 && erg_set('tok_env') === erg_env()) return $t; }
    $u = erg_dec(erg_set('user_enc')); $p = erg_dec(erg_set('pass_enc')); if ($u === '' || $p === '') throw new RuntimeException(t('erg.e_cred'));
    [$code, $d, $raw, $net] = erg_http('POST', 'Authentication', ['Username' => $u, 'Password' => $p, 'UserType' => erg_set('usertype', '02') === '01' ? '01' : '02'], null, 'sign-in', $timeout);
    $tok = is_array($d) ? (string)($d['accessToken'] ?? '') : '';
    $ok = $code === 200 && $tok !== ''; erg_log('auth', $code, (int)($GLOBALS['erg_last_ms'] ?? 0), $ok, $ok ? null : erg_err_text($code, $d, $raw, $net));
    if (!$ok) throw new RuntimeException(erg_clean(erg_err_text($code, $d, $raw, $net)));
    $ttl = (int)($d['accessTokenExpired'] ?? 0); if ($ttl < 300 || $ttl > 86400) $ttl = 3600;
    cp_setting_set('erg_tok_enc', erg_enc($tok)); cp_setting_set('erg_tok_exp', (string)(time() + $ttl)); cp_setting_set('erg_tok_env', erg_env());
    return $tok;
}
function erg_token_drop(): void { cp_setting_set('erg_tok_enc', ''); cp_setting_set('erg_tok_exp', '0'); }
/** Signs in and reads the list of submissions the account may make. Returns ['ok', 'msg', 'n']. */
function erg_test(): array {
    $miss = erg_ready(); if ($miss) return ['ok' => false, 'msg' => t('erg.miss_' . $miss[0]), 'n' => 0];
    try { $tok = erg_token(true); } catch (Throwable $e) { return ['ok' => false, 'msg' => $e->getMessage(), 'n' => 0]; }
    [$code, $d, $raw, $net] = erg_http('GET', 'Lookup/Submissions', null, $tok, 'services');
    $ok = $code === 200 && is_array($d); erg_log('services', $code, (int)($GLOBALS['erg_last_ms'] ?? 0), $ok, $ok ? null : erg_err_text($code, $d, $raw, $net));
    if ($ok) { $list = []; foreach ((isset($d[0]) ? $d : ($d['submissions'] ?? $d['Submissions'] ?? [])) as $r) { if (!is_array($r)) continue; $c = (string)($r['code'] ?? $r['Code'] ?? $r['submissionCode'] ?? ''); $n = (string)($r['description'] ?? $r['Description'] ?? $r['name'] ?? $r['Name'] ?? ''); if ($c !== '' || $n !== '') $list[] = [mb_substr($c, 0, 40), mb_substr($n, 0, 200)]; if (count($list) >= 300) break; }
        cp_setting_set('erg_services', json_encode(['at' => date('Y-m-d H:i:s'), 'env' => erg_env(), 'list' => $list], JSON_UNESCAPED_UNICODE)); }
    cp_setting_set('erg_test', json_encode(['at' => date('Y-m-d H:i:s'), 'env' => erg_env(), 'ok' => true, 'services' => $ok]));
    return ['ok' => true, 'msg' => $ok ? '' : erg_clean(erg_err_text($code, $d, $raw, $net)), 'n' => $ok ? count($list) : 0];
}
function erg_services(): array { $d = json_decode(erg_set('services'), true); return is_array($d) ? $d : ['at' => null, 'env' => null, 'list' => []]; }

/* ------------------------------------------------------------------ people and branches */
/** Staff with an account, with what ERGANI needs. The tax number never leaves this function in clear except under 'afm' for sending. */
function erg_people(): array {
    if (!erg_has() || !function_exists('hr_people')) return [];
    $ep = []; foreach (all('SELECT * FROM erg_people') as $r) $ep[(int)$r['user_id']] = $r;
    $o = [];
    foreach (hr_people(true) as $p) { $uid = (int)($p['user_id'] ?? 0); if (!$uid) continue; $e = $ep[$uid] ?? null; $afm = preg_replace('/\D/', '', (string)($p['afm'] ?? ''));
        [$ln, $fn] = erg_split_name((string)($p['name_el'] ?? ''));
        $o[$uid] = ['user_id' => $uid, 'name' => (string)($p['name_en'] ?: $p['account_name']), 'name_el' => (string)($p['name_el'] ?? ''), 'department' => (string)($p['department'] ?? ''), 'afm' => $afm, 'afm_ok' => strlen($afm) === 9,
            'send' => (int)($e['send'] ?? 0), 'last_name' => (string)($e['last_name'] ?? '') ?: $ln, 'first_name' => (string)($e['first_name'] ?? '') ?: $fn, 'set' => $e !== null && (string)$e['last_name'] !== ''];
    }
    return $o;
}
/** «Name Surname» of the staff list proposed as surname and name: the last word is taken as the surname. */
function erg_split_name(string $n): array { $w = preg_split('/\s+/u', trim($n), -1, PREG_SPLIT_NO_EMPTY) ?: []; if (count($w) < 2) return [$n, '']; $ln = array_pop($w); return [mb_strtoupper($ln), mb_strtoupper(implode(' ', $w))]; }
function erg_person_ok(array $p): bool { return $p['afm_ok'] && $p['last_name'] !== '' && $p['first_name'] !== ''; }
function erg_people_save_from_post(): int {
    $u = require_erg(); $all = erg_people(); $n = 0;
    foreach ((array)($_POST['p'] ?? []) as $uid => $r) { $uid = (int)$uid; if (!isset($all[$uid]) || !is_array($r)) continue;
        $ln = mb_substr(trim((string)($r['last_name'] ?? '')), 0, 80); $fn = mb_substr(trim((string)($r['first_name'] ?? '')), 0, 80); $send = (int)!empty($r['send']);
        if ($send && (!$all[$uid]['afm_ok'] || $ln === '' || $fn === '')) $send = 0;   // nobody is sent without tax number, surname and name
        q('INSERT INTO erg_people (user_id, send, last_name, first_name, updated_by, updated_at) VALUES (?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE send = VALUES(send), last_name = VALUES(last_name), first_name = VALUES(first_name), updated_by = VALUES(updated_by), updated_at = NOW()', [$uid, $send, $ln ?: null, $fn ?: null, (int)$u['id']]); $n++; }
    return $n;
}
function erg_branch_of_site(?int $siteId): string {
    $def = preg_match('/^\d{1,6}$/', erg_set('branch', '0')) ? erg_set('branch', '0') : '0'; if (!$siteId) return $def;
    try { $b = (string) (scalar('SELECT erg_branch FROM io_sites WHERE id = ?', [$siteId]) ?? ''); } catch (Throwable $e) { $b = ''; }
    return preg_match('/^\d{1,6}$/', $b) ? $b : $def;
}
function erg_sites_save_from_post(): void {
    require_erg(); foreach ((array)($_POST['b'] ?? []) as $sid => $b) { $b = trim((string)$b); if ($b !== '' && !preg_match('/^\d{1,6}$/', $b)) throw new RuntimeException(t('erg.e_branch')); q('UPDATE io_sites SET erg_branch = ? WHERE id = ?', [$b !== '' ? $b : null, (int)$sid]); }
    $d = trim((string)($_POST['branch'] ?? '0')); if (!preg_match('/^\d{1,6}$/', $d)) throw new RuntimeException(t('erg.e_branch')); cp_setting_set('erg_branch', $d);
}

/* ------------------------------------------------------------------ the queue */
/** Called after a punch is stored. Never throws: In / Out must work whatever happens here. */
function erg_enqueue(array $e, bool $sendNow = true): ?int {
    try {
        if (!erg_on() || empty($e['id'])) return null;
        if (in_array('remote', explode(',', (string)($e['flags'] ?? '')), true)) return null;   // R97-391: a day of remote work is declared in the organisation of working time, not on the digital work card
        $uid = (int)$e['user_id']; $pp = one('SELECT send FROM erg_people WHERE user_id = ?', [$uid]); if (!$pp || !(int)$pp['send']) return null;
        if (scalar('SELECT id FROM erg_events WHERE entry_id = ?', [(int)$e['id']])) return null;
        $kind = $e['kind'] === 'out' ? 1 : 0; $day = (string)$e['local_day']; $at = $day . ' ' . (string)$e['local_time'];
        if ($kind === 0 && erg_mode() === 'first' && scalar("SELECT COUNT(*) FROM erg_events WHERE user_id = ? AND ref_day = ? AND kind = 0 AND status <> 'skip'", [$uid, $day])) return null;   // only the first In of the day
        if ($kind === 1) { $in = one('SELECT ref_day, at_local FROM erg_events WHERE user_id = ? AND kind = 0 AND at_local <= ? AND at_local >= DATE_SUB(?, INTERVAL 24 HOUR) ORDER BY at_local DESC LIMIT 1', [$uid, $at, $at]); if ($in) $day = (string)$in['ref_day']; }   // an Out after midnight belongs to the day of its In
        $age = time() - (int) strtotime((string)$e['at_utc'] . ' UTC'); $late = $age > ERG_ON_TIME ? 1 : 0;
        $status = 'wait'; $reason = null;
        if ($late) { if (erg_set('offline', 'hold') === 'late') $reason = in_array(erg_set('reason', '002'), ERG_REASONS, true) ? erg_set('reason', '002') : '002'; else $status = 'hold'; }
        q('INSERT INTO erg_events (entry_id, user_id, kind, ref_day, at_local, tz_min, branch, status, reason, late, next_try) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())', [(int)$e['id'], $uid, $kind, $day, $at, (int)$e['tz_min'], erg_branch_of_site(isset($e['site_id']) ? (int)$e['site_id'] : null), $status, $reason, $late]);
        $id = (int) db()->lastInsertId();
        if ($sendNow && $status === 'wait' && !erg_ready()) { try { erg_send($id, 8); } catch (Throwable $x) {} }
        return $id;
    } catch (Throwable $x) { return null; }
}
function erg_fdate(string $local, int $tzMin): string { $s = $tzMin < 0 ? '-' : '+'; $a = abs($tzMin); return str_replace(' ', 'T', $local) . '.000000' . $s . sprintf('%02d%02d', intdiv($a, 60), $a % 60); }
/** Sends one event. Returns true when ERGANI accepted it. */
function erg_send(int $id, int $timeout = 20): bool {
    $ev = one('SELECT * FROM erg_events WHERE id = ?', [$id]); if (!$ev || !in_array($ev['status'], ['wait', 'error'], true)) return false;
    $ppl = erg_people(); $p = $ppl[(int)$ev['user_id']] ?? null; $fail = null;
    if (erg_ready()) $fail = t('erg.miss_' . erg_ready()[0]); elseif (!$p || !erg_person_ok($p)) $fail = t('erg.e_person');
    if ($fail !== null) { q("UPDATE erg_events SET status = 'error', err = ?, next_try = DATE_ADD(NOW(), INTERVAL 30 MINUTE) WHERE id = ?", [mb_substr($fail, 0, 300), $id]); return false; }
    $reason = (string)($ev['reason'] ?? ''); $age = time() - ((int) strtotime((string)$ev['at_local'] . ' UTC') - (int)$ev['tz_min'] * 60);
    if ($reason === '' && $age > ERG_ON_TIME) { $reason = (int)$ev['tries'] > 0 ? '003' : (in_array(erg_set('reason', '002'), ERG_REASONS, true) ? erg_set('reason', '002') : '002'); }   // late because earlier attempts failed: connection with ERGANI
    $card = ['f_afm_ergodoti' => erg_set('afm'), 'f_aa' => (int)$ev['branch'], 'f_comments' => '', 'Details' => ['CardDetails' => [[
        'f_afm' => $p['afm'], 'f_eponymo' => $p['last_name'], 'f_onoma' => $p['first_name'], 'f_type' => (string)(int)$ev['kind'], 'f_reference_date' => (string)$ev['ref_day'], 'f_date' => erg_fdate((string)$ev['at_local'], (int)$ev['tz_min']), 'f_aitiologia' => $reason]]]];
    $call = function (bool $fresh) use ($card, $timeout) { $tok = erg_token($fresh, $timeout); return erg_http('POST', 'Documents/WRKCardSE', ['Cards' => ['Card' => [$card]]], $tok, 'work card', $timeout); };
    $exc = null;
    try { [$code, $d, $raw, $net] = $call(false); if ($code === 401) { erg_token_drop(); [$code, $d, $raw, $net] = $call(true); } }
    catch (Throwable $x) { $code = 0; $d = null; $raw = ''; $net = ''; $exc = $x->getMessage(); }
    $ms = (int)($GLOBALS['erg_last_ms'] ?? 0); $row = is_array($d) ? (isset($d[0]) && is_array($d[0]) ? $d[0] : $d) : null;
    if ($code === 200 && $row && (isset($row['protocol']) || isset($row['id']))) {
        $sd = DateTime::createFromFormat('d/m/Y H:i', (string)($row['submitDate'] ?? '')) ?: new DateTime('now', new DateTimeZone(tz_app()));
        q("UPDATE erg_events SET status = 'sent', tries = tries + 1, env = ?, protocol = ?, erg_id = ?, submitted_at = ?, reason = ?, late = ?, err = NULL, next_try = NULL WHERE id = ?", [erg_env(), mb_substr((string)($row['protocol'] ?? ''), 0, 60) ?: null, mb_substr((string)($row['id'] ?? ''), 0, 40) ?: null, $sd->format('Y-m-d H:i:s'), $reason !== '' ? $reason : null, (int)($reason !== ''), $id]);
        erg_log('card', $code, $ms, true, null, $id); return true;
    }
    $msg = erg_clean($exc !== null ? t('erg.e_signin') . ': ' . $exc : erg_err_text($code, $d, $raw, $net));
    $tries = (int)$ev['tries'] + 1; $wait = min(60, [1, 2, 5, 5, 10, 15, 30][min($tries - 1, 6)] ?? 60);
    $final = $tries >= ERG_MAX_TRIES || $code === 400;   // a refusal of the content is not tried again by itself
    q("UPDATE erg_events SET status = 'error', tries = ?, env = ?, err = ?, next_try = " . ($final ? 'NULL' : 'DATE_ADD(NOW(), INTERVAL ' . (int)$wait . ' MINUTE)') . ' WHERE id = ?', [$tries, erg_env(), mb_substr($msg, 0, 300), $id]);
    erg_log('card', $code, $ms, false, $msg, $id);
    return false;
}
/** The clock job: sends what waits. At most $max events and about $secs seconds per run. */
function erg_tick(int $max = 40, int $secs = 40): ?array {
    if (!erg_on() || erg_ready()) return null;
    $ids = array_column(all("SELECT id FROM erg_events WHERE status IN ('wait','error') AND next_try IS NOT NULL AND next_try <= NOW() ORDER BY at_local LIMIT " . (int)$max), 'id'); if (!$ids) return null;
    $t0 = time(); $ok = 0; $bad = 0; foreach ($ids as $id) { if (time() - $t0 > $secs) break; erg_send((int)$id) ? $ok++ : $bad++; if ($bad >= 3 && $ok === 0) break; }   // ERGANI does not answer: the rest waits for the next run
    if ($bad && function_exists('nf_push') && erg_set('warned') !== date('Y-m-d')) { cp_setting_set('erg_warned', date('Y-m-d')); try { $to = array_column(all("SELECT id FROM customer_users WHERE is_active = 1 AND is_accounting = 1"), 'id'); if ($to) nf_push(array_map('intval', $to), 'erg:error', 'erg:' . date('Ymd'), t('erg.nf_title'), t('erg.nf_body'), url('ergani', ['tab' => 'card', 'st' => 'error']), null, null); } catch (Throwable $e) {} }
    return ['sent' => $ok, 'failed' => $bad];
}
/** Counters of the queue for the head of the console. */
function erg_counts(): array {
    $c = ['wait' => 0, 'sent' => 0, 'error' => 0, 'hold' => 0, 'skip' => 0, 'late' => 0];
    foreach (all("SELECT status, COUNT(*) n, SUM(late) l FROM erg_events WHERE ref_day >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY status") as $r) { if (isset($c[$r['status']])) $c[$r['status']] = (int)$r['n']; if ($r['status'] === 'sent') $c['late'] = (int)$r['l']; }
    return $c;
}
/** The card: one line per person and day, from the punches, with the events sent. Filters: from, to, user, st. */
function erg_card(array $f, int $page, int $per): array {
    $w = ["e.status <> 'rejected'", 'e.local_day BETWEEN ? AND ?']; $a = [$f['from'], $f['to']];
    if ($f['user']) { $w[] = 'e.user_id = ?'; $a[] = $f['user']; }
    $w[] = 'e.user_id IN (SELECT user_id FROM erg_people WHERE send = 1)';
    $having = '';
    if (in_array($f['st'], ['wait', 'sent', 'error', 'hold'], true)) { $having = ' HAVING SUM(v.status = ?) > 0'; $a[] = $f['st']; }
    elseif ($f['st'] === 'none') $having = ' HAVING COUNT(v.id) = 0';
    elseif ($f['st'] === 'odd') $having = ' HAVING MOD(COUNT(e.id), 2) = 1';
    $base = ' FROM io_entries e LEFT JOIN erg_events v ON v.entry_id = e.id WHERE ' . implode(' AND ', $w) . ' GROUP BY e.user_id, e.local_day' . $having;
    $total = (int) scalar('SELECT COUNT(*) FROM (SELECT e.user_id' . $base . ') x', $a);
    $rows = all("SELECT e.user_id, e.local_day, MIN(CASE WHEN e.kind = 'in' THEN e.local_time END) first_in, MAX(CASE WHEN e.kind = 'out' THEN e.local_time END) last_out, COUNT(e.id) punches,
            SUM(v.status = 'sent') n_sent, SUM(v.status = 'wait') n_wait, SUM(v.status = 'error') n_err, SUM(v.status = 'hold') n_hold, SUM(v.status = 'skip') n_skip, SUM(v.late) n_late, COUNT(v.id) n_ev" . $base . ' ORDER BY e.local_day DESC, e.user_id LIMIT ' . (int)$per . ' OFFSET ' . (int)(($page - 1) * $per), $a);
    return [$rows, $total];
}
function erg_day_events(int $uid, string $day): array { return all('SELECT v.*, e.source, e.late_sync, e.flags, e.status AS entry_status FROM erg_events v JOIN io_entries e ON e.id = v.entry_id WHERE v.user_id = ? AND (v.ref_day = ? OR e.local_day = ?) ORDER BY v.at_local', [$uid, $day, $day]); }

/* The tab Connection is locked behind the authenticator code: area «erg» of app/stepup.php (R97-381, shared since R97-383). */

/* ------------------------------------------------------------------ settings and actions */
function erg_conn_save_from_post(): void {
    require_erg();
    $env = ($_POST['env'] ?? '') === 'prod' ? 'prod' : 'trial';
    foreach (['url_trial', 'url_prod'] as $k) { $v = rtrim(trim((string)($_POST[$k] ?? '')), '/'); if ($v !== '' && (!preg_match('~^https://[a-z0-9.-]+\.(yeka\.gr|gov\.gr)(/[A-Za-z0-9/_.-]*)?$~i', $v))) throw new RuntimeException(t('erg.e_url')); cp_setting_set('erg_' . $k, mb_substr($v, 0, 200)); }   // only addresses of the Ministry
    if ($env === 'prod' && erg_set('url_prod') === '') throw new RuntimeException(t('erg.e_url_prod'));
    $afm = preg_replace('/\D/', '', (string)($_POST['afm'] ?? '')); if ($afm !== '' && strlen($afm) !== 9) throw new RuntimeException(t('erg.e_afm'));
    if (erg_set('env', 'trial') !== $env) erg_token_drop();
    cp_setting_set('erg_env', $env); cp_setting_set('erg_afm', $afm); cp_setting_set('erg_usertype', ($_POST['usertype'] ?? '') === '01' ? '01' : '02');
    cp_setting_set('erg_mode', ($_POST['mode'] ?? '') === 'all' ? 'all' : 'first'); cp_setting_set('erg_offline', ($_POST['offline'] ?? '') === 'late' ? 'late' : 'hold');
    cp_setting_set('erg_reason', in_array($_POST['reason'] ?? '', ERG_REASONS, true) ? (string)$_POST['reason'] : '002');
    $un = trim((string)($_POST['erg_user'] ?? '')); $pw = (string)($_POST['erg_pass'] ?? '');   // empty = keep what is stored
    if ($un !== '') { cp_setting_set('erg_user_enc', erg_enc(mb_substr($un, 0, 120))); erg_token_drop(); }
    if ($pw !== '') { cp_setting_set('erg_pass_enc', erg_enc(mb_substr($pw, 0, 200))); erg_token_drop(); }
    if (!empty($_POST['forget'])) { cp_setting_set('erg_user_enc', ''); cp_setting_set('erg_pass_enc', ''); erg_token_drop(); cp_setting_set('erg_on', '0'); }
    $on = !empty($_POST['on']) && empty($_POST['forget']) ? '1' : '0'; if ($on === '1' && erg_ready()) throw new RuntimeException(t('erg.miss_' . erg_ready()[0]));
    if ($on !== erg_set('on', '0')) erg_log('switch', 0, 0, true, $on === '1' ? 'sending on (' . $env . ')' : 'sending off');
    cp_setting_set('erg_on', $on);
}
/* ---- R97-392: telework — the list ERGANI asks for (organisation of working time: type ΤΗΛΕΡΓΑΣΙΑ with from – to, declared before the work starts) ---- */
function erg_tw_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'erg_telework'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** The remote days of a period, one line per person and day: from – to (of the request for hours, else the working hours of the person's calendar), source and whether it was declared. $state: '' | 'open' | 'done'. */
function erg_tw_rows(string $from, string $to, string $state = '', int $uid = 0): array {
    if (!erg_tw_has()) return []; $w = $uid ? ' AND e.user_id = ' . (int)$uid : ''; $pe = erg_people(); $o = [];
    foreach (all("SELECT e.user_id, e.plan_date, MAX(e.hours) hours, MAX(e.request_id) request_id, cu.full_name, MAX(r.time_from) tf, MAX(r.time_to) tt, MAX(r.status) rstatus, d.declared_at, d.declared_name
                  FROM plan_entries e JOIN customer_users cu ON cu.id = e.user_id LEFT JOIN hr_requests r ON r.id = e.request_id LEFT JOIN erg_telework d ON d.user_id = e.user_id AND d.day = e.plan_date
                  WHERE e.kind = 'remote' AND e.plan_date BETWEEN ? AND ?$w GROUP BY e.user_id, e.plan_date, cu.full_name, d.declared_at, d.declared_name ORDER BY e.plan_date, cu.full_name LIMIT 5000", [$from, $to]) as $r) {
        $u = (int)$r['user_id']; $day = (string)$r['plan_date']; $hrs = $r['hours'] !== null && (float)$r['hours'] > 0;
        if ($state === 'open' && $r['declared_at']) continue; if ($state === 'done' && !$r['declared_at']) continue;
        $tf = $hrs && $r['tf'] ? substr((string)$r['tf'], 0, 5) : ''; $tt = $hrs && $r['tt'] ? substr((string)$r['tt'], 0, 5) : '';
        if (!$hrs) { $d = function_exists('wc_day') ? wc_day(function_exists('wc_user_calendar') ? wc_user_calendar($u) : 'GR', $day) : ['rule' => null]; $tf = !empty($d['rule']['start_time']) ? substr((string)$d['rule']['start_time'], 0, 5) : ''; $tt = !empty($d['rule']['end_time']) ? substr((string)$d['rule']['end_time'], 0, 5) : ''; }
        $p = $pe[$u] ?? null;
        $o[] = ['uid' => $u, 'day' => $day, 'name' => (string)$r['full_name'], 'last' => (string)($p['last_name'] ?? ''), 'first' => (string)($p['first_name'] ?? ''), 'afm' => (string)($p['afm'] ?? ''), 'part' => $hrs, 'hours' => $hrs ? (float)$r['hours'] : null, 'from' => $tf, 'to' => $tt,
                'src' => $r['request_id'] ? 'request' : 'board', 'declared_at' => $r['declared_at'], 'declared_name' => (string)($r['declared_name'] ?? ''), 'late' => !$r['declared_at'] && $day <= date('Y-m-d')];
    }
    return $o;
}
function erg_tw_open_count(): int { static $n = null; if ($n !== null) return $n; if (!erg_tw_has()) return $n = 0; try { return $n = (int) scalar("SELECT COUNT(*) FROM (SELECT e.user_id, e.plan_date FROM plan_entries e LEFT JOIN erg_telework d ON d.user_id = e.user_id AND d.day = e.plan_date WHERE e.kind = 'remote' AND e.plan_date >= CURDATE() AND d.user_id IS NULL GROUP BY e.user_id, e.plan_date) x"); } catch (Throwable $e) { return $n = 0; } }
/** Tick «declared in ERGANI» on or off for the chosen lines («user:day»). Returns the number changed. */
function erg_tw_mark(array $keys, bool $on): int {
    if (!erg_can() || !erg_tw_has()) throw new RuntimeException(t('err.noaccess')); $u = current_user(); $n = 0;
    foreach (array_slice($keys, 0, 500) as $k) { if (!preg_match('/^(\d+):(\d{4}-\d{2}-\d{2})$/', (string)$k, $m)) continue; $uid = (int)$m[1]; $day = $m[2];
        if (!scalar("SELECT 1 FROM plan_entries WHERE user_id = ? AND plan_date = ? AND kind = 'remote' LIMIT 1", [$uid, $day])) continue;
        if ($on) q('INSERT IGNORE INTO erg_telework (user_id, day, declared_at, declared_by, declared_name) VALUES (?,?,NOW(),?,?)', [$uid, $day, (int)$u['id'], (string)$u['full_name']]); else q('DELETE FROM erg_telework WHERE user_id = ? AND day = ?', [$uid, $day]);
        $n++; }
    if ($n) erg_log('telework', 0, 0, true, ($on ? 'declared' : 'undone') . ' ' . $n);
    return $n;
}
/** Approved remote work: the people of the ERGANI console are told that it must be declared before it starts. */
function erg_tw_notify(array $r, array $p): void {
    if (!erg_tw_has() || !function_exists('nf_push')) return; $to = [];
    try { $to = array_map('intval', array_column(all("SELECT id FROM customer_users WHERE is_active = 1 AND role IN ('staff','admin') AND is_accounting = 1"), 'id')); } catch (Throwable $e) {}
    if (!$to) return; $d = fmt_date($r['date_from']) . ($r['date_to'] !== $r['date_from'] ? ' – ' . fmt_date($r['date_to']) : '');
    foreach ($to as $id) nf_push([$id], 'erg:telework', 'erg:tw:' . (int)$r['id'], t('erg.tw_nf', ['n' => (string)($p['name_en'] ?? ''), 'd' => $d]), null, url('ergani', ['tab' => 'tw']), (int)(current_user()['id'] ?? 0) ?: null, (string)(current_user()['full_name'] ?? ''));
}
/** R97-393, daily job: one reminder to Accounting for the telework of the next day (up to the next working day) that is not yet marked as declared. */
function erg_tw_daily(): string {
    if (!erg_tw_has() || !function_exists('nf_push')) return 'erg-tw off'; $today = date('Y-m-d'); if (cp_setting('erg_tw_day', '') === $today) return 'erg-tw —'; cp_setting_set('erg_tw_day', $today);
    $from = date('Y-m-d', strtotime('+1 day')); $to = $from; while ((int) date('N', strtotime($to)) >= 6) $to = date('Y-m-d', strtotime($to . ' +1 day'));
    $rows = all("SELECT e.user_id, e.plan_date FROM plan_entries e LEFT JOIN erg_telework d ON d.user_id = e.user_id AND d.day = e.plan_date WHERE e.kind = 'remote' AND e.plan_date BETWEEN ? AND ? AND d.user_id IS NULL GROUP BY e.user_id, e.plan_date", [$from, $to]); if (!$rows) return 'erg-tw 0';
    $n = count($rows); $pp = count(array_unique(array_column($rows, 'user_id'))); $to_ = [];
    try { $to_ = array_map('intval', array_column(all("SELECT id FROM customer_users WHERE is_active = 1 AND role IN ('staff','admin') AND is_accounting = 1"), 'id')); } catch (Throwable $e) {}
    foreach ($to_ as $id) nf_push([$id], 'erg:tw_due', 'erg:twd:' . $from, t('erg.tw_nf_due', ['n' => $n, 'p' => $pp, 'd' => fmt_date($from) . ($to !== $from ? ' – ' . fmt_date($to) : '')]), null, url('ergani', ['tab' => 'tw', 'from' => $from, 'to' => $to, 'st' => 'open']), null, null);
    return 'erg-tw ' . $n;
}
function erg_tw_sheets(string $from, string $to, array $rows): array {
    $R = []; foreach ($rows as $x) $R[] = [$x['afm'], $x['last'], $x['first'], $x['name'], date('d/m/Y', strtotime($x['day'])), date('D', strtotime($x['day'])), 'ΤΗΛΕΡΓΑΣΙΑ', $x['from'], $x['to'], $x['part'] ? $x['hours'] : '', t($x['part'] ? 'erg.tw_part' : 'erg.tw_full'), t('erg.tw_src_' . $x['src']), $x['declared_at'] ? date('d/m/Y H:i', strtotime((string)$x['declared_at'])) : '', $x['declared_name']];
    return [['name' => 'Telework ' . $from . ' ' . $to, 'header' => ['ΑΦΜ', t('erg.tw_last'), t('erg.tw_first'), t('io.th_person'), t('th.date'), t('hr.lvm_weekday'), t('erg.tw_type'), t('th.from'), t('th.to'), t('hr.hours'), t('erg.tw_kind'), t('erg.tw_src'), t('erg.tw_declared'), t('erg.tw_by')], 'rows' => $R]];
}
function erg_handle_action(string $action): bool {
    if (!str_starts_with($action, 'erg_')) return false;
    if (!erg_can()) throw new RuntimeException(t('err.noaccess'));
    $back = fn(string $tab, array $x = []) => redirect('ergani', ['tab' => $tab] + $x);
    if ($action === 'erg_conn') { erg_conn_save_from_post(); flash('good', t('erg.saved')); $back('conn'); }
    if ($action === 'erg_test') { $r = erg_test(); flash($r['ok'] ? 'good' : 'bad', $r['ok'] ? t('erg.test_ok', ['n' => $r['n']]) . ($r['msg'] !== '' ? ' ' . t('erg.test_nolist') : '') : t('erg.test_bad', ['m' => $r['msg']])); $back('conn'); }
    if ($action === 'erg_people') { $n = erg_people_save_from_post(); flash('good', t('erg.saved')); $back('people', ['pp' => max(1, (int)($_POST['pp'] ?? 1))]); }
    if ($action === 'erg_sites') { erg_sites_save_from_post(); flash('good', t('erg.saved')); $back('sites'); }
    if ($action === 'erg_event') {
        $id = (int)($_POST['id'] ?? 0); $do = (string)($_POST['do'] ?? ''); $ev = one('SELECT * FROM erg_events WHERE id = ?', [$id]); if (!$ev) throw new RuntimeException(t('err.noaccess'));
        $keep = ['day' => (string)$ev['ref_day'], 'u' => (int)$ev['user_id']];
        if ($do === 'send' && in_array($ev['status'], ['wait', 'error', 'hold'], true)) {
            if ($ev['status'] === 'hold') { $rs = in_array($_POST['reason'] ?? '', ERG_REASONS, true) ? (string)$_POST['reason'] : '002'; q("UPDATE erg_events SET status = 'wait', reason = ?, next_try = NOW() WHERE id = ?", [$rs, $id]); }
            if (!erg_on()) { flash('bad', t('erg.off_now')); $back('card', $keep); }
            $ok = erg_send($id); flash($ok ? 'good' : 'bad', $ok ? t('erg.sent_ok') : t('erg.sent_bad')); $back('card', $keep);
        }
        if ($do === 'skip' && in_array($ev['status'], ['wait', 'error', 'hold'], true)) { q("UPDATE erg_events SET status = 'skip', next_try = NULL, err = ? WHERE id = ?", [mb_substr(t('erg.skipped_by', ['n' => (string)(current_user()['full_name'] ?? '')]), 0, 300), $id]); erg_log('skip', 0, 0, true, null, $id); flash('good', t('erg.saved')); $back('card', $keep); }
        throw new RuntimeException(t('err.noaccess'));
    }
    if ($action === 'erg_tw_mark') { $n = erg_tw_mark((array)($_POST['k'] ?? []), empty($_POST['undo'])); flash('good', t('erg.tw_marked', ['n' => $n])); $back('tw', array_filter(['from' => (string)($_POST['from'] ?? ''), 'to' => (string)($_POST['to'] ?? ''), 'st' => (string)($_POST['st'] ?? '')])); }   // R97-392
    if ($action === 'erg_log_clear') { q('DELETE FROM erg_log WHERE at < DATE_SUB(NOW(), INTERVAL 90 DAY)'); flash('good', t('erg.saved')); $back('log'); }
    throw new RuntimeException(t('err.noaccess'));
}
