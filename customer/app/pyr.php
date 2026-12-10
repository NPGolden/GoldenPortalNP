<?php
/**
 * Payroll — stage 1 of GAS-CP-PAY-SPEC-001: the roles, the payroll record of the employee and the periods.   GAS-CP-R97-382
 * A period gathers what changed in it for every person — presence of In / Out, leaves of every type, sickness, strikes,
 * accepted overtime to be paid, hirings and leavers — into one sheet. HR locks the sheet, the internal accountant checks it,
 * the external accountant takes it over. Nothing is calculated and nothing is sent to a State system in this stage.
 * Who: HR and the Owner / CEO prepare and lock · the internal accountant (chosen in the tab Roles) checks ·
 *      the external accountant (a staff role with the scope «payx») sees a period only after it is checked, and nothing else of the portal.
 * Rules: nobody checks a sheet he locked · a locked sheet is a stored copy and no longer follows the live data ·
 *        the stored lines are encrypted (libsodium secretbox) · every lock, check, return, take-over and download is written in the log.
 */
const PYR_TABS = ['periods' => 'pyr.t_periods', 'record' => 'pyr.t_record', 'lists' => 'pyr.t_lists', 'roles' => 'pyr.t_roles', 'log' => 'pyr.t_log'];
/** Lists the payroll fields are chosen from: collective agreements, their grades, speciality codes and insurance packages of the declaration to the
 *  social security fund (linked: package → speciality), official types of earnings of the two declarations, and the company's own kinds of earnings. */
const PYR_LISTS = ['cba', 'grade', 'eid', 'kpk', 'apd', 'fmy', 'earn', 'kad'];   // kad: activity codes of employers of the social security fund, filled by the import of its code guide (read only)
const PYR_LIST_PARENT = ['grade' => 'cba', 'kpk' => 'eid'];
const PYR_KINDS = ['month', 'xmas', 'easter', 'leave', 'corr'];
const PYR_STATUS = ['open', 'locked', 'checked', 'received'];
const PYR_PAY_KINDS = ['salary', 'wage'];
/** The external accountant: the only pages and actions an account of that scope may use. */
const PAYX_PAGES = ['payroll', 'account', 'manual', 'notifications', 'nf_open', 'avatar', 'logout', 'login', 'twofa', 'ping', 'relock', '404', 'privacy', 'password_change'];
const PAYX_ACTIONS = ['pyr_receive', 'pyr_return', 'pyr_list_confirm', 'account_save', 'account_revoke', 'sec_dev_forget', 'twofa_begin', 'twofa_confirm', 'twofa_off', 'twofa_enable', 'twofa_disable', 'twofa_setup', 'theme_save', 'avatar_save', 'avatar_remove',
                      'logout', 'login', 'twofa', 'password_change', 'nf_seen', 'nf_seen_all', 'nf_read', 'nf_read_all', 'pk_remove', 'flt_reset'];

function pyr_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'pyr_periods'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** A staff account whose role has the scope «payx»: the external accountant. Administrators are never limited by a scope. */
function payx_only(): bool {
    static $v = null; if ($v !== null) return $v; $u = current_user();
    if (!$u || !is_staff() || is_cp_admin() || empty($u['staff_role_id'])) return $v = false;
    try { return $v = staff_role_info()['scope'] === 'payx'; } catch (Throwable $e) { return $v = false; }
}
function payx_gate(string $page): void { if (payx_only() && !in_array($page, PAYX_PAGES, true)) { if ($page !== 'dashboard') flash('warn', t('pyr.only')); redirect('payroll'); } }
function pyr_is_int(): bool { static $v = null; if ($v === null) { $u = current_user(); try { $v = $u && is_staff() && pyr_has() && !payx_only() && (bool) scalar("SELECT 1 FROM pyr_roles WHERE user_id = ? AND kind = 'int'", [(int)$u['id']]); } catch (Throwable $e) { $v = false; } } return $v; }
/** HR and the Owner / CEO: the people who may read personal data of the staff — they prepare and lock a period. */
function pyr_is_hr(): bool { return pyr_has() && function_exists('hr_personal_can') && hr_personal_can(); }
function pyr_is_owner(): bool { return pyr_has() && function_exists('hr_owner') && hr_owner(); }
function pyr_can(): bool { static $v = null; if ($v === null) $v = is_staff() && pyr_has() && (payx_only() || pyr_is_int() || pyr_is_hr()); return $v; }
function require_pyr(): array { $u = require_staff(); if (!pyr_can()) { http_response_code(403); exit(t('err.noaccess')); } return $u; }
/** Both accountant roles work only with an authenticator on the account; HR and the Owner follow the general rule of the portal. */
function pyr_needs_2fa(): bool { $u = current_user(); return (payx_only() || (pyr_is_int() && !pyr_is_hr())) && empty($u['totp_enabled']); }
/** The code of the authenticator, asked again for a check, a take-over and a return. An account without an authenticator (HR, Owner) passes. */
function pyr_stepup(?string $code): void {
    $u = current_user(); if (empty($u['totp_enabled']) || empty($u['totp_secret'])) { if (payx_only() || pyr_is_int()) throw new RuntimeException(t('pyr.need_2fa')); return; }
    $code = preg_replace('/\D+/', '', (string)$code); if ($code === '' || !totp_verify((string)$u['totp_secret'], $code)) throw new RuntimeException(t('pyr.bad_code'));
}

/* ------------------------------------------------------------------ encryption at rest */
function pyr_key(): string {
    static $k = null; if ($k !== null) return $k;
    $salt = (string)(cp_setting('pyr_salt', '') ?? ''); if ($salt === '') { $salt = bin2hex(random_bytes(32)); cp_setting_set('pyr_salt', $salt); }
    return $k = sodium_crypto_generichash('gascp-pyr|' . lic_instance_id() . '|' . (string) cfg('app.session_name', 'GASCP') . '|' . $salt, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
}
function pyr_enc(string $v): string { $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES); return base64_encode($n . sodium_crypto_secretbox($v, $n, pyr_key())); }
function pyr_dec(string $v): string {
    $raw = base64_decode($v, true); if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return '';
    $p = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), pyr_key()); return $p === false ? '' : $p;
}
function pyr_log(?int $periodId, string $kind, ?string $note = null): void {
    try { q('INSERT INTO pyr_log (period_id, user_id, kind, note, ip) VALUES (?,?,?,?,?)', [$periodId ?: null, (int)(current_user()['id'] ?? 0) ?: null, mb_substr($kind, 0, 12), $note !== null ? mb_substr($note, 0, 300) : null, function_exists('io_client_ip') ? (mb_substr(io_client_ip(), 0, 45) ?: null) : null]); } catch (Throwable $e) {}
}

/* ------------------------------------------------------------------ periods */
function pyr_ym_ok(string $ym): bool { return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym); }
/** The dates a new period proposes — HR may change them when the period is opened. */
function pyr_default_range(string $ym, string $kind): array {
    $y = substr($ym, 0, 4); $last = date('Y-m-t', strtotime($ym . '-01'));
    return match ($kind) { 'xmas' => [$y . '-05-01', $y . '-12-31'], 'easter' => [$y . '-01-01', $y . '-04-30'], 'leave' => [$y . '-01-01', $y . '-12-31'], default => [$ym . '-01', $last] };
}
function pyr_period(int $id): ?array {
    if (!pyr_has() || $id <= 0) return null;
    return one('SELECT p.*, c.full_name AS created_name, l.full_name AS locked_name, k.full_name AS checked_name, r.full_name AS received_name, b.full_name AS returned_name
                FROM pyr_periods p LEFT JOIN customer_users c ON c.id = p.created_by LEFT JOIN customer_users l ON l.id = p.locked_by LEFT JOIN customer_users k ON k.id = p.checked_by
                LEFT JOIN customer_users r ON r.id = p.received_by LEFT JOIN customer_users b ON b.id = p.returned_by WHERE p.id = ?', [$id]);
}
/** What the signed-in account may see of a period: HR everything · the internal accountant from the lock · the external accountant from the check. */
function pyr_can_see(array $p): bool {
    if (pyr_is_hr()) return true;
    if (pyr_is_int()) return in_array($p['status'], ['locked', 'checked', 'received'], true);
    if (payx_only()) return in_array($p['status'], ['checked', 'received'], true);
    return false;
}
function pyr_periods(int $year): array {
    if (!pyr_has()) return [];
    $rows = all('SELECT p.*, l.full_name AS locked_name, k.full_name AS checked_name, r.full_name AS received_name FROM pyr_periods p LEFT JOIN customer_users l ON l.id = p.locked_by LEFT JOIN customer_users k ON k.id = p.checked_by LEFT JOIN customer_users r ON r.id = p.received_by
                 WHERE p.ym BETWEEN ? AND ? ORDER BY p.ym DESC, FIELD(p.kind, \'month\', \'xmas\', \'easter\', \'leave\', \'corr\'), p.seq', [$year . '-01', $year . '-12']);
    return array_values(array_filter($rows, 'pyr_can_see'));
}
function pyr_label(array $p): string { return t('pyr.k_' . $p['kind']) . ' ' . substr((string)$p['ym'], 5, 2) . '/' . substr((string)$p['ym'], 0, 4) . ((int)$p['seq'] > 1 ? ' #' . (int)$p['seq'] : ''); }
function pyr_period_open(string $ym, string $kind, string $from, string $to, string $note): int {
    if (!pyr_is_hr()) throw new RuntimeException(t('err.noaccess'));
    if (!pyr_ym_ok($ym) || !in_array($kind, PYR_KINDS, true)) throw new RuntimeException(t('pyr.bad_period'));
    [$df, $dt] = pyr_default_range($ym, $kind); $ok = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
    if (!$ok($from)) $from = $df; if (!$ok($to)) $to = $dt; if ($to < $from || (strtotime($to) - strtotime($from)) > 400 * 86400) throw new RuntimeException(t('pyr.bad_dates'));
    $seq = 1; if ($kind === 'corr') $seq = 1 + (int) scalar("SELECT COALESCE(MAX(seq), 0) FROM pyr_periods WHERE ym = ? AND kind = 'corr'", [$ym]);
    elseif (scalar('SELECT 1 FROM pyr_periods WHERE ym = ? AND kind = ?', [$ym, $kind])) throw new RuntimeException(t('pyr.exists'));
    q('INSERT INTO pyr_periods (ym, kind, seq, date_from, date_to, note, created_by) VALUES (?,?,?,?,?,?,?)', [$ym, $kind, $seq, $from, $to, mb_substr(trim($note), 0, 300) ?: null, (int) current_user()['id']]);
    $id = (int) db()->lastInsertId(); pyr_log($id, 'open', $ym . ' ' . $kind . ' ' . $from . ' – ' . $to); return $id;
}
function pyr_period_delete(int $id): void {
    if (!pyr_is_hr()) throw new RuntimeException(t('err.noaccess')); $p = pyr_period($id); if (!$p) throw new RuntimeException(t('err.notfound'));
    if ($p['status'] !== 'open' || $p['locked_at']) throw new RuntimeException(t('pyr.no_delete'));   // a period that was ever locked stays, with its history
    q('DELETE FROM pyr_lines WHERE period_id = ?', [$id]); q('DELETE FROM pyr_periods WHERE id = ?', [$id]); pyr_log($id, 'delete', $p['ym'] . ' ' . $p['kind']);
}

/* ------------------------------------------------------------------ the sheet of changes */
/** People of the payroll run in a span of dates: Greek jurisdiction, marked as part of the run, employed at some day of the span. */
function pyr_people(string $from, string $to): array {
    $demo = []; try { if (scalar("SHOW COLUMNS FROM customer_users LIKE 'is_demo'")) $demo = array_map('intval', array_column(all('SELECT id FROM customer_users WHERE is_demo = 1'), 'id')); } catch (Throwable $e) {}
    $out = [];
    foreach (hr_people(false) as $p) {
        if ((function_exists('hr_jurisdiction') ? hr_jurisdiction($p) : 'GR') !== 'GR') continue; if (isset($p['pay_run']) && (int)$p['pay_run'] === 0) continue;
        if (!empty($p['user_id']) && in_array((int)$p['user_id'], $demo, true)) continue;
        if (!empty($p['hire_date']) && $p['hire_date'] > $to) continue;
        if (!empty($p['left_date']) && $p['left_date'] < $from) continue; if (empty($p['is_active']) && empty($p['left_date'])) continue;
        $out[(int)$p['id']] = $p;
    }
    return $out;
}
/** What the payroll needs on the card of a person and is still empty. */
function pyr_missing(array $p): array {
    $m = []; foreach (['amka', 'afm', 'iban', 'gross_salary', 'hire_date', 'pay_kind', 'pay_kpk', 'pay_eid'] as $f) if (trim((string)($p[$f] ?? '')) === '' || ($f === 'gross_salary' && (float)$p[$f] <= 0)) $m[] = $f;
    if (!in_array('afm', $m, true) && !preg_match('/^\d{9}$/', trim((string)$p['afm']))) $m[] = 'afm'; if (!in_array('amka', $m, true) && !preg_match('/^\d{11}$/', trim((string)$p['amka']))) $m[] = 'amka';
    return $m;
}
/**
 * The sheet of a span of dates from the live data: ['rows' => [person id => line], 'open' => counts of what is still open, 'from', 'to'].
 * Read by HR only (leaves, personal data). A locked period never calls this again — it shows its stored copy.
 */
function pyr_build(string $from, string $to): array {
    if (!pyr_is_hr()) throw new RuntimeException(t('err.noaccess'));
    $people = pyr_people($from, $to); $rows = []; $open = ['leave' => 0, 'punch' => 0, 'ot' => 0, 'doc' => 0, 'record' => 0]; if (!$people) return ['rows' => [], 'open' => $open, 'from' => $from, 'to' => $to];
    $byUser = []; $types = []; foreach (hr_types(false) as $t) $types[(string)$t['code']] = $t;
    foreach ($people as $pid => $p) {
        if (!empty($p['user_id'])) $byUser[(int)$p['user_id']] = $pid; $miss = pyr_missing($p); if ($miss) $open['record']++;
        $a = max($from, (string)($p['hire_date'] ?: $from)); $b = min($to, (string)($p['left_date'] ?: $to));
        $rows[$pid] = ['pid' => $pid, 'emp' => (string)($p['emp_code'] ?? ''), 'payroll_code' => (string)($p['payroll_code'] ?? ''), 'name_el' => (string)($p['name_el'] ?? ''), 'name' => (string)$p['name_en'], 'dept' => (string)($p['department'] ?: ($p['discipline'] ?? '')),
            'hire' => (string)($p['hire_date'] ?? ''), 'left' => (string)($p['left_date'] ?? ''), 'hired_in' => !empty($p['hire_date']) && $p['hire_date'] >= $from && $p['hire_date'] <= $to, 'left_in' => !empty($p['left_date']) && $p['left_date'] >= $from && $p['left_date'] <= $to,
            'contract' => (string)($p['contract_type'] ?? ''), 'part_time' => (string)($p['part_time'] ?? ''), 'pay_kind' => (string)($p['pay_kind'] ?? ''), 'gross' => $p['gross_salary'] !== null && $p['gross_salary'] !== '' ? (float)$p['gross_salary'] : null,
            'kpk' => (string)($p['pay_kpk'] ?? ''), 'eid' => (string)($p['pay_eid'] ?? ''), 'cba' => (string)($p['pay_cba'] ?? ''), 'grade' => (string)($p['pay_grade'] ?? ''),
            'work_days' => $b >= $a ? (int) hr_working_days($p, $a, $b) : 0, 'days_present' => 0, 'min_present' => 0, 'abs' => [], 'entries' => [], 'ot_pay_min' => 0, 'ot_pay_rest_min' => 0, 'ot_toil_min' => 0, 'ot' => [], 'miss' => $miss];
    }
    // leaves of every type, month by month (the monthly status of HR — R97-314), awaiting approval counted as open
    for ($m = strtotime(substr($from, 0, 7) . '-01'); $m <= strtotime($to); $m = strtotime('+1 month', $m)) {
        $rep = hr_lvm_report(date('Y-m', $m), 0, true);
        foreach ($rep['entries'] as $x) {
            $pid = (int)$x['pid']; if (!isset($rows[$pid])) continue; $dates = array_values(array_filter($x['dates'] ?? [], fn($d) => $d >= $from && $d <= $to));
            if ($x['unit'] !== 'hour' && !$dates) continue; if ($x['unit'] === 'hour' && ($x['from'] < $from || $x['from'] > $to)) continue;
            if (in_array($x['status'], ['pending_pd', 'pending_mgr', 'pending_hr'], true)) { $open['leave']++; continue; }
            $qty = $x['unit'] === 'hour' ? (float)$x['hours'] : (float) count($dates); if ($qty <= 0) continue; if ($x['doc'] === 'missing') $open['doc']++;
            $t = $types[$x['code']] ?? null; $paid = $t ? (int)($t['paid'] ?? 1) : 1;
            $rows[$pid]['abs'][$x['code']] = ['name' => (string)$x['type'], 'unit' => (string)$x['unit'], 'paid' => $paid, 'qty' => ($rows[$pid]['abs'][$x['code']]['qty'] ?? 0) + $qty];
            $rows[$pid]['entries'][] = ['code' => (string)$x['code'], 'type' => (string)$x['type'], 'unit' => (string)$x['unit'], 'from' => $x['unit'] === 'hour' ? (string)$x['from'] : $dates[0], 'to' => $x['unit'] === 'hour' ? (string)$x['from'] : $dates[count($dates) - 1], 'qty' => $qty, 'paid' => $paid, 'doc' => (string)$x['doc'], 'tf' => (string)($x['tf'] ?? ''), 'tt' => (string)($x['tt'] ?? '')];
        }
    }
    // presence of In / Out: days with a punch and the time between In and Out (before breaks)
    if ($byUser && function_exists('io_has') && io_has()) {
        $in = implode(',', array_keys($byUser)); $cur = null; $openAt = null; $days = [];
        foreach (all("SELECT user_id, local_day, kind, at_utc, status FROM io_entries WHERE user_id IN ($in) AND local_day BETWEEN ? AND ? ORDER BY user_id, at_utc, id", [$from, $to]) as $r) {
            $pid = $byUser[(int)$r['user_id']]; if ($r['status'] === 'pending') $open['punch']++; if ($r['status'] === 'rejected') continue;
            $key = $pid . '|' . $r['local_day']; if ($cur !== $key) { $cur = $key; $openAt = null; }
            if (!isset($days[$key])) { $days[$key] = 1; $rows[$pid]['days_present']++; }
            $ts = strtotime($r['at_utc'] . ' UTC'); if ($r['kind'] === 'in') { if ($openAt === null) $openAt = $ts; } elseif ($openAt !== null) { $rows[$pid]['min_present'] += (int) round(max(0, $ts - $openAt) / 60); $openAt = null; }
        }
        // overtime of In / Out: accepted and to be paid, accepted as time off, still waiting for a decision
        $hasSettle = function_exists('io_ot2_has') && io_ot2_has();
        foreach (all("SELECT o.*, p.project_code FROM io_overtime o LEFT JOIN projects p ON p.id = " . ($hasSettle ? 'o.project_id' : '0') . " WHERE o.user_id IN ($in) AND o.day BETWEEN ? AND ? ORDER BY o.user_id, o.day", [$from, $to]) as $o) {
            $pid = $byUser[(int)$o['user_id']]; if ($o['status'] === 'pending') { $open['ot']++; continue; } if ($o['status'] !== 'approved') continue;
            $min = (int)$o['minutes']; $how = (string)($o['settled_how'] ?? '') ?: (string)($o['settle'] ?? ''); $rest = false;
            try { if (function_exists('wc_day') && function_exists('wc_user_calendar')) $rest = !wc_day(wc_user_calendar((int)$o['user_id']), (string)$o['day'])['workday']; } catch (Throwable $e) {}
            if ($how === 'toil') $rows[$pid]['ot_toil_min'] += $min; elseif ($rest) $rows[$pid]['ot_pay_rest_min'] += $min; else $rows[$pid]['ot_pay_min'] += $min;
            $rows[$pid]['ot'][] = ['day' => (string)$o['day'], 'min' => $min, 'how' => $how === 'toil' ? 'toil' : 'pay', 'rest' => $rest, 'project' => (string)($o['project_code'] ?? ''), 'settled' => !empty($o['settled_at'])];
        }
    }
    uasort($rows, fn($a, $b) => strcmp($a['name'], $b['name']));
    return ['rows' => $rows, 'open' => $open, 'from' => $from, 'to' => $to];
}
/** The lines of a period: the stored copy once it is locked, the live data while it is open (HR only). */
function pyr_sheet(array $p): array {
    if (!pyr_can_see($p)) throw new RuntimeException(t('err.noaccess'));
    if ($p['status'] === 'open') return pyr_build((string)$p['date_from'], (string)$p['date_to']);
    $rows = []; foreach (all('SELECT person_id, data_enc FROM pyr_lines WHERE period_id = ?', [(int)$p['id']]) as $l) { $d = json_decode(pyr_dec((string)$l['data_enc']), true); if (is_array($d)) $rows[(int)$l['person_id']] = $d; }
    uasort($rows, fn($a, $b) => strcmp((string)$a['name'], (string)$b['name']));
    return ['rows' => $rows, 'open' => json_decode((string)($p['open_points'] ?? ''), true) ?: [], 'from' => (string)$p['date_from'], 'to' => (string)$p['date_to']];
}
function pyr_canon(array $rows): string { ksort($rows); return json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION); }
function pyr_staff_ids(string $who): array {
    try {
        if ($who === 'int') return array_map('intval', array_column(all("SELECT r.user_id FROM pyr_roles r JOIN customer_users cu ON cu.id = r.user_id WHERE r.kind = 'int' AND cu.is_active = 1"), 'user_id'));
        if ($who === 'ext') return array_map('intval', array_column(all("SELECT cu.id FROM customer_users cu JOIN staff_roles r ON r.id = cu.staff_role_id WHERE r.scope = 'payx' AND cu.is_active = 1 AND cu.role = 'staff'"), 'id'));
    } catch (Throwable $e) {} return [];
}
function pyr_notify(array $to, array $p, string $what, string $extra = ''): void {
    $me = current_user(); $to = array_values(array_diff(array_unique(array_filter(array_map('intval', $to))), [(int)($me['id'] ?? 0)])); if (!$to || !function_exists('nf_push')) return;
    try { nf_push($to, 'pyr', 'pyr:' . (int)$p['id'] . ':' . $what . ':' . date('YmdHi'), t('pyr.nf_' . $what, ['p' => pyr_label($p)]), $extra !== '' ? $extra : null, url('payroll', ['id' => (int)$p['id']]), (int)($me['id'] ?? 0) ?: null, (string)($me['full_name'] ?? '')); } catch (Throwable $e) {}
}
/** HR locks: the sheet is read once more from the live data and stored. Open points stop the lock unless HR confirms them. */
function pyr_lock(int $id, bool $ack): void {
    if (!pyr_is_hr()) throw new RuntimeException(t('err.noaccess')); $p = pyr_period($id); if (!$p || $p['status'] !== 'open') throw new RuntimeException(t('pyr.not_open'));
    $s = pyr_build((string)$p['date_from'], (string)$p['date_to']); if (!$s['rows']) throw new RuntimeException(t('pyr.no_people'));
    if (array_sum($s['open']) > 0 && !$ack) throw new RuntimeException(t('pyr.lock_open'));
    $sha = hash('sha256', pyr_canon($s['rows'])); $pdo = db(); $pdo->beginTransaction();
    try {
        q('DELETE FROM pyr_lines WHERE period_id = ?', [$id]);
        foreach ($s['rows'] as $pid => $row) q('INSERT INTO pyr_lines (period_id, person_id, data_enc) VALUES (?,?,?)', [$id, (int)$pid, pyr_enc(json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION))]);
        q("UPDATE pyr_periods SET status = 'locked', people = ?, open_points = ?, sha256 = ?, locked_by = ?, locked_at = NOW(), checked_by = NULL, checked_at = NULL, check_note = NULL, received_by = NULL, received_at = NULL WHERE id = ? AND status = 'open'",
            [count($s['rows']), json_encode($s['open']), $sha, (int) current_user()['id'], $id]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    pyr_log($id, 'lock', count($s['rows']) . ' · ' . substr($sha, 0, 12) . (array_sum($s['open']) ? ' · open ' . json_encode($s['open']) : ''));
    pyr_notify(pyr_staff_ids('int'), $p, 'locked');
}
/** Back to open, with the reason: by the internal accountant (locked or checked), the external accountant (checked) or HR (its own lock, before the check). */
function pyr_return(int $id, string $note, ?string $code): void {
    $p = pyr_period($id); if (!$p) throw new RuntimeException(t('err.notfound')); $st = (string)$p['status']; $note = trim($note);
    $ok = (pyr_is_int() && in_array($st, ['locked', 'checked'], true)) || (payx_only() && $st === 'checked') || (pyr_is_hr() && $st === 'locked');
    if (!$ok) throw new RuntimeException(t('err.noaccess')); if (mb_strlen($note) < 5) throw new RuntimeException(t('pyr.note_needed'));
    if (pyr_is_int() || payx_only()) pyr_stepup($code);
    q("UPDATE pyr_periods SET status = 'open', returned_by = ?, returned_at = NOW(), return_note = ?, checked_by = NULL, checked_at = NULL, check_note = NULL, sha256 = NULL WHERE id = ? AND status = ?", [(int) current_user()['id'], mb_substr($note, 0, 300), $id, $st]);
    q('DELETE FROM pyr_lines WHERE period_id = ?', [$id]); pyr_log($id, 'return', $note);
    pyr_notify(array_merge([(int)$p['locked_by']], $st === 'checked' ? [(int)$p['checked_by']] : []), $p, 'returned', $note);
}
function pyr_check(int $id, string $note, ?string $code): void {
    if (!pyr_is_int()) throw new RuntimeException(t('err.noaccess')); $p = pyr_period($id); if (!$p || $p['status'] !== 'locked') throw new RuntimeException(t('pyr.not_locked'));
    if ((int)$p['locked_by'] === (int) current_user()['id']) throw new RuntimeException(t('pyr.own_lock'));   // nobody checks a sheet he locked
    pyr_stepup($code);
    q("UPDATE pyr_periods SET status = 'checked', checked_by = ?, checked_at = NOW(), check_note = ? WHERE id = ? AND status = 'locked'", [(int) current_user()['id'], mb_substr(trim($note), 0, 300) ?: null, $id]);
    pyr_log($id, 'check', trim($note) ?: null); pyr_notify(array_merge(pyr_staff_ids('ext'), [(int)$p['locked_by']]), $p, 'checked');
}
function pyr_receive(int $id, ?string $code): void {
    if (!payx_only()) throw new RuntimeException(t('err.noaccess')); $p = pyr_period($id); if (!$p || $p['status'] !== 'checked') throw new RuntimeException(t('pyr.not_checked'));
    pyr_stepup($code);
    q("UPDATE pyr_periods SET status = 'received', received_by = ?, received_at = NOW() WHERE id = ? AND status = 'checked'", [(int) current_user()['id'], $id]);
    pyr_log($id, 'receive'); pyr_notify(array_merge(pyr_staff_ids('int'), [(int)$p['locked_by']]), $p, 'received');
}
function pyr_hm(int $min): string { return sprintf('%d:%02d', intdiv(max(0, $min), 60), max(0, $min) % 60); }
function pyr_abs_text(array $r, ?int $paid = null): string {
    $o = []; foreach ($r['abs'] ?? [] as $code => $a) { if ($paid !== null && (int)$a['paid'] !== $paid) continue; $o[] = $code . ' ' . rtrim(rtrim(number_format((float)$a['qty'], 2, '.', ''), '0'), '.') . ($a['unit'] === 'hour' ? ' h' : ' d'); }
    return implode(' · ', $o);
}
/** The sheet as an Excel workbook: one line per person, the leaves, the overtime and what is missing on the cards. */
function pyr_sheets(array $p, array $s): array {
    $d = fn($x) => $x ? date('d/m/Y', (int) strtotime((string)$x)) : ''; $hrs = fn(int $m) => round($m / 60, 2); $A = []; $B = []; $C = []; $D = [];
    foreach ($s['rows'] as $r) {
        $A[] = [$r['emp'], $r['payroll_code'], $r['name_el'] !== '' ? $r['name_el'] : $r['name'], $r['name'], $r['dept'], $d($r['hire']), $d($r['left']), $r['hired_in'] ? t('pyr.yes') : '', $r['left_in'] ? t('pyr.yes') : '',
            $r['pay_kind'] !== '' ? t('pyr.pk_' . $r['pay_kind']) : '', $r['gross'], $r['kpk'], $r['eid'], $r['work_days'], $r['days_present'], $hrs((int)$r['min_present']), pyr_abs_text($r, 1), pyr_abs_text($r, 0), $hrs((int)$r['ot_pay_min']), $hrs((int)$r['ot_pay_rest_min']), $hrs((int)$r['ot_toil_min'])];
        foreach ($r['entries'] as $x) $B[] = [$r['emp'], $r['name'], $x['code'], $x['type'], $d($x['from']), $d($x['to']), $x['unit'] === 'hour' ? '' : $x['qty'], $x['unit'] === 'hour' ? $x['qty'] : '', trim($x['tf'] . ($x['tt'] !== '' ? '–' . $x['tt'] : '')), $x['paid'] ? t('pyr.yes') : t('pyr.no'), t('pyr.doc_' . $x['doc'])];
        foreach ($r['ot'] as $o) $C[] = [$r['emp'], $r['name'], $d($o['day']), $hrs((int)$o['min']), t('pyr.ot_' . $o['how']), $o['rest'] ? t('pyr.yes') : '', $o['project'], $o['settled'] ? t('pyr.yes') : ''];
        if ($r['miss']) $D[] = [$r['emp'], $r['name'], implode(', ', array_map(fn($f) => t('pyr.f_' . $f), $r['miss']))];
    }
    $info = [[t('pyr.x_period'), pyr_label($p)], [t('pyr.x_dates'), $d($p['date_from']) . ' – ' . $d($p['date_to'])], [t('pyr.x_status'), t('pyr.s_' . $p['status'])], [t('pyr.x_people'), count($s['rows'])],
        [t('pyr.x_locked'), trim((string)($p['locked_name'] ?? '') . ' ' . ($p['locked_at'] ? date('d/m/Y H:i', strtotime((string)$p['locked_at'])) : ''))], [t('pyr.x_checked'), trim((string)($p['checked_name'] ?? '') . ' ' . ($p['checked_at'] ? date('d/m/Y H:i', strtotime((string)$p['checked_at'])) : ''))],
        ['SHA-256', (string)($p['sha256'] ?? '')], [t('pyr.x_note'), t('pyr.x_note_text')]];
    return [
        ['name' => t('pyr.x_sheet'), 'first' => true, 'header' => [t('pyr.h_emp'), t('pyr.h_pcode'), t('pyr.h_name_el'), t('pyr.h_name'), t('pyr.h_dept'), t('pyr.h_hire'), t('pyr.h_left'), t('pyr.h_hired_in'), t('pyr.h_left_in'), t('pyr.h_paykind'), t('pyr.h_gross'), t('pyr.h_kpk'), t('pyr.h_eid'), t('pyr.h_workdays'), t('pyr.h_present'), t('pyr.h_present_h'), t('pyr.h_abs_paid'), t('pyr.h_abs_unpaid'), t('pyr.h_ot_pay'), t('pyr.h_ot_rest'), t('pyr.h_ot_toil')], 'rows' => $A, 'widths' => [10, 10, 30, 30, 20, 12, 12, 8, 8, 12, 12, 8, 8, 9, 9, 10, 36, 36, 10, 10, 10]],
        ['name' => t('pyr.x_leaves'), 'header' => [t('pyr.h_emp'), t('pyr.h_name'), t('pyr.h_code'), t('pyr.h_type'), t('pyr.h_from'), t('pyr.h_to'), t('pyr.h_days'), t('pyr.h_hours'), t('pyr.h_time'), t('pyr.h_paid'), t('pyr.h_doc')], 'rows' => $B, 'widths' => [10, 30, 8, 30, 12, 12, 8, 8, 12, 8, 16]],
        ['name' => t('pyr.x_ot'), 'header' => [t('pyr.h_emp'), t('pyr.h_name'), t('pyr.h_day'), t('pyr.h_hours'), t('pyr.h_settle'), t('pyr.h_restday'), t('pyr.h_project'), t('pyr.h_settled')], 'rows' => $C, 'widths' => [10, 30, 12, 8, 14, 10, 16, 10]],
        ['name' => t('pyr.x_missing'), 'header' => [t('pyr.h_emp'), t('pyr.h_name'), t('pyr.h_missing')], 'rows' => $D, 'widths' => [10, 30, 70]],
        ['name' => t('pyr.x_info'), 'header' => [t('pyr.x_item'), t('pyr.x_value')], 'rows' => $info, 'widths' => [26, 80]],
    ];
}

/* ------------------------------------------------------------------ payroll record of the employee */
function pyr_record_rows(string $q = '', string $only = ''): array {
    if (!(pyr_is_hr() || pyr_is_int())) throw new RuntimeException(t('err.noaccess')); $out = []; $q = mb_strtolower(trim($q));
    foreach (hr_people(true) as $p) {
        if ((function_exists('hr_jurisdiction') ? hr_jurisdiction($p) : 'GR') !== 'GR') continue; $miss = pyr_missing($p);
        if ($q !== '' && mb_strpos(mb_strtolower($p['name_en'] . ' ' . ($p['name_el'] ?? '') . ' ' . ($p['emp_code'] ?? '')), $q) === false) continue;
        if ($only === 'miss' && !$miss) continue; if ($only === 'out' && (int)($p['pay_run'] ?? 1) !== 0) continue;
        $out[] = ['pid' => (int)$p['id'], 'emp' => (string)($p['emp_code'] ?? ''), 'name' => (string)$p['name_en'], 'name_el' => (string)($p['name_el'] ?? ''), 'dept' => (string)($p['department'] ?: ($p['discipline'] ?? '')), 'miss' => $miss,
            'pay_kind' => (string)($p['pay_kind'] ?? ''), 'pay_kpk' => (string)($p['pay_kpk'] ?? ''), 'pay_eid' => (string)($p['pay_eid'] ?? ''), 'pay_cba' => (string)($p['pay_cba'] ?? ''), 'pay_grade' => (string)($p['pay_grade'] ?? ''), 'pay_run' => (int)($p['pay_run'] ?? 1)];
    }
    usort($out, fn($a, $b) => strcmp($a['name'], $b['name'])); return $out;
}
/** HR saves the payroll fields of the people of one page of the list; every change is written on the card's change log. */
function pyr_record_save_from_post(): int {
    if (!pyr_is_hr()) throw new RuntimeException(t('err.noaccess')); $n = 0; $in = array_slice((array)($_POST['p'] ?? []), 0, 200, true); $clean = fn($v, int $max) => mb_substr(trim((string) preg_replace('/[\x00-\x1F]+/', ' ', (string)$v)), 0, $max);
    foreach ($in as $pid => $f0) {
        $pid = (int)$pid; if (!is_array($f0)) continue; $p = one('SELECT id, pay_kind, pay_kpk, pay_eid, pay_cba, pay_grade, pay_run FROM hr_people WHERE id = ?', [$pid]); if (!$p) continue;
        $new = ['pay_kind' => in_array($f0['pay_kind'] ?? '', PYR_PAY_KINDS, true) ? (string)$f0['pay_kind'] : '', 'pay_kpk' => trim((string)($f0['pay_kpk'] ?? '')), 'pay_eid' => trim((string)($f0['pay_eid'] ?? '')),
            'pay_cba' => $clean($f0['pay_cba'] ?? '', 120), 'pay_grade' => $clean($f0['pay_grade'] ?? '', 40), 'pay_run' => empty($f0['pay_run']) ? 0 : 1];
        foreach (['pay_kpk', 'pay_eid'] as $f) if ($new[$f] !== '' && !preg_match('/^\d{1,6}$/', $new[$f])) throw new RuntimeException(t('pyr.bad_code_field', ['f' => t('pyr.f_' . $f)]));
        if ($new['pay_kpk'] !== '' && $new['pay_eid'] !== '' && ($new['pay_kpk'] !== (string)($p['pay_kpk'] ?? '') || $new['pay_eid'] !== (string)($p['pay_eid'] ?? ''))) { $forEid = array_map(fn($r) => (string)$r['code'], array_filter(pyr_list('kpk'), fn($r) => (string)$r['parent'] === $new['pay_eid'])); if ($forEid && !in_array($new['pay_kpk'], $forEid, true)) throw new RuntimeException(t('pyr.kpk_not_of_eid', ['k' => $new['pay_kpk'], 'e' => $new['pay_eid']])); }   // the package must be one the code guide links to the speciality
        foreach (['pay_eid' => 'eid', 'pay_kpk' => 'kpk', 'pay_cba' => 'cba', 'pay_grade' => 'grade'] as $f => $k) { $opt = pyr_list_codes($k); if ($opt && $new[$f] !== '' && $new[$f] !== (string)($p[$f] ?? '') && !in_array($new[$f], $opt, true)) throw new RuntimeException(t('pyr.not_in_list', ['f' => t('pyr.f_' . $f), 'v' => $new[$f]])); }   // once a list has entries only its codes are accepted (a value saved before stays until it is changed)
        $set = []; $arg = [];
        foreach ($new as $f => $v) { $old = (string)($p[$f] ?? ''); if ((string)$v === $old) continue; $set[] = "$f = ?"; $arg[] = $f === 'pay_run' ? (int)$v : ($v === '' ? null : $v); if (function_exists('hr_audit')) hr_audit($pid, 'card', $f, $old, (string)$v, 'payroll'); }
        if ($set) { $arg[] = $pid; q('UPDATE hr_people SET ' . implode(', ', $set) . ' WHERE id = ?', $arg); $n++; }
    }
    if ($n) pyr_log(null, 'record', (string)$n); return $n;
}

/* ------------------------------------------------------------------ lists */
function pyr_list(string $kind, bool $activeOnly = true): array {
    static $c = []; $k = $kind . (int)$activeOnly; if (!in_array($kind, PYR_LISTS, true)) return [];
    if (!isset($c[$k]) || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { try { $c[$k] = all('SELECT l.*, cu.full_name AS confirmed_name FROM pyr_lists l LEFT JOIN customer_users cu ON cu.id = l.confirmed_by WHERE l.kind = ?' . ($activeOnly ? ' AND l.is_active = 1' : '') . ' ORDER BY l.is_active DESC, l.parent, l.code', [$kind]); } catch (Throwable $e) { $c[$k] = []; } }
    return $c[$k];
}
function pyr_list_codes(string $kind): array { return array_values(array_unique(array_map(fn($r) => (string)$r['code'], pyr_list($kind)))); }
function pyr_list_can_edit(): bool { return pyr_is_hr() || pyr_is_int(); }
/** HR or the internal accountant add or change an entry; a changed entry loses its confirmation. */
function pyr_list_save(array $in): void {
    if (!pyr_list_can_edit()) throw new RuntimeException(t('err.noaccess')); $kind = (string)($in['kind'] ?? ''); if (!in_array($kind, PYR_LISTS, true)) throw new RuntimeException(t('err.notfound'));
    $clean = fn($v, int $max) => mb_substr(trim((string) preg_replace('/[\x00-\x1F]+/', ' ', (string)$v)), 0, $max); $id = (int)($in['lid'] ?? 0);
    $code = $clean($in['code'] ?? '', 12); $label = $clean($in['label'] ?? '', 200); $parent = isset(PYR_LIST_PARENT[$kind]) ? $clean($in['parent'] ?? '', 12) : '';
    if ($code === '' || $label === '') throw new RuntimeException(t('pyr.l_need')); if ($kind === 'kad') throw new RuntimeException(t('pyr.l_kad_ro')); if (in_array($kind, ['eid', 'kpk', 'apd', 'fmy'], true) && !preg_match('/^\d{1,6}$/', $code)) throw new RuntimeException(t('pyr.bad_code_field', ['f' => t('pyr.l_code')]));
    if ($parent !== '' && !in_array($parent, pyr_list_codes(PYR_LIST_PARENT[$kind]), true)) throw new RuntimeException(t('pyr.l_bad_parent'));
    $d = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : null; $tri = fn($v) => $v === '1' || $v === 1 ? 1 : ($v === '0' || $v === 0 ? 0 : null);
    $row = [$code, $label, $parent, $kind === 'earn' ? ($clean($in['apd'] ?? '', 4) ?: null) : null, $kind === 'earn' ? ($clean($in['fmy'] ?? '', 3) ?: null) : null, $kind === 'earn' ? $tri($in['soc'] ?? '') : null, $kind === 'earn' ? $tri($in['tax'] ?? '') : null,
        $d($in['valid_from'] ?? ''), $d($in['valid_to'] ?? ''), $clean($in['source'] ?? '', 200) ?: null, empty($in['is_active']) && $id ? 0 : 1, (int) current_user()['id']];
    if ($kind === 'earn') { foreach (['apd' => 3, 'fmy' => 4] as $lk => $i) if ($row[$i] !== null && !in_array($row[$i], pyr_list_codes($lk), true)) throw new RuntimeException(t('pyr.not_in_list', ['f' => t('pyr.lk_' . $lk), 'v' => $row[$i]])); }
    try {
        if ($id) { $row[] = $id; $row[] = $kind; q('UPDATE pyr_lists SET code = ?, label = ?, parent = ?, apd = ?, fmy = ?, soc = ?, tax = ?, valid_from = ?, valid_to = ?, source = ?, is_active = ?, updated_by = ?, updated_at = NOW(), confirmed_by = NULL, confirmed_at = NULL WHERE id = ? AND kind = ?', $row); }
        else { array_unshift($row, $kind); q('INSERT INTO pyr_lists (kind, code, label, parent, apd, fmy, soc, tax, valid_from, valid_to, source, is_active, updated_by, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())', $row); }
    } catch (PDOException $e) { if ((string)$e->getCode() === '23000') throw new RuntimeException(t('pyr.l_dup')); throw $e; }
    pyr_log(null, 'list', $kind . ' ' . $code . ($id ? ' ✎' : ' +'));
}
/** Many entries at once, pasted from a spreadsheet: one line each, columns divided by a tab or a semicolon — code, description[, parent]. Lines that exist are left as they are. */
function pyr_list_paste(string $kind, string $text, string $source): array {
    if (!pyr_list_can_edit()) throw new RuntimeException(t('err.noaccess')); if (!in_array($kind, ['cba', 'grade', 'eid', 'kpk'], true)) throw new RuntimeException(t('err.notfound'));
    $add = 0; $skip = 0; $lines = array_slice(preg_split('/\r\n|\r|\n/', $text), 0, 3000); $numeric = in_array($kind, ['eid', 'kpk'], true); $src = mb_substr(trim($source), 0, 200) ?: null; $par = isset(PYR_LIST_PARENT[$kind]) ? pyr_list_codes(PYR_LIST_PARENT[$kind]) : [];
    foreach ($lines as $ln) {
        if (trim($ln) === '') continue; $c = array_map(fn($x) => mb_substr(trim((string) preg_replace('/[\x00-\x1F]+/', ' ', $x)), 0, 200), preg_split('/\t|;/', $ln));
        $code = mb_substr($c[0] ?? '', 0, 12); $label = $c[1] ?? ''; $parent = isset(PYR_LIST_PARENT[$kind]) ? mb_substr($c[2] ?? '', 0, 12) : '';
        if ($code === '' || $label === '' || ($numeric && !preg_match('/^\d{1,6}$/', $code)) || ($parent !== '' && !in_array($parent, $par, true))) { $skip++; continue; }
        $n = q('INSERT IGNORE INTO pyr_lists (kind, code, label, parent, source, updated_by, updated_at) VALUES (?,?,?,?,?,?,NOW())', [$kind, $code, $label, $parent, $src, (int) current_user()['id']])->rowCount(); $n ? $add++ : $skip++;
    }
    pyr_log(null, 'list', $kind . ' paste +' . $add . ' / ' . $skip); return [$add, $skip];
}
/** The external accountant confirms the ticked entries of a list (the code of the authenticator is asked). Nobody else can confirm. */
function pyr_list_confirm(string $kind, array $ids, ?string $code): int {
    if (!payx_only()) throw new RuntimeException(t('err.noaccess')); if (!in_array($kind, PYR_LISTS, true)) throw new RuntimeException(t('err.notfound')); $ids = array_slice(array_values(array_filter(array_map('intval', $ids))), 0, 500); if (!$ids) return 0;
    pyr_stepup($code); $n = q('UPDATE pyr_lists SET confirmed_by = ?, confirmed_at = NOW() WHERE kind = ? AND confirmed_at IS NULL AND id IN (' . implode(',', $ids) . ')', [(int) current_user()['id'], $kind])->rowCount();
    pyr_log(null, 'list', $kind . ' ✓ ' . $n); return $n;
}

/* ------------------------------------------------------------------ the code guide of the social security fund (Ο.ΣΥ.Κ.) */
function pyr_osyk_path(): string { $d = cp_storage() . '/pyr'; if (!is_dir($d)) @mkdir($d, 0750, true); return $d . '/osyk.zip'; }
/** The text files of the archive, recognised by the shape of their lines (the names inside the archive are in an old Greek code page): kad, eid, kpk, osyk. Nothing is written to disk. */
function pyr_osyk_read(string $zipPath): array {
    if (!class_exists('ZipArchive') || !function_exists('iconv')) throw new RuntimeException(t('pyr.o_no_zip'));
    $z = new ZipArchive(); if ($z->open($zipPath) !== true) throw new RuntimeException(t('pyr.o_bad')); $out = []; if ($z->numFiles > 20) { $z->close(); throw new RuntimeException(t('pyr.o_bad')); }
    for ($i = 0; $i < $z->numFiles; $i++) {
        $st = $z->statIndex($i); if (!$st || $st['size'] <= 0 || $st['size'] > 12 * 1048576) continue; $raw = $z->getFromIndex($i); if ($raw === false) continue;
        $txt = @iconv('CP1253', 'UTF-8//IGNORE', $raw); if ($txt === false) continue; $lines = preg_split('/\r\n|\r|\n/', $txt); $first = ''; foreach ($lines as $l) if (trim($l) !== '') { $first = trim($l); break; }
        if (preg_match('/^\d{4};\d{6};\d{3,4};\d{6};\d{6}$/', $first)) $out['osyk'] = $lines;
        elseif (preg_match('/^\d{6};\S/u', $first)) $out['eid'] = $lines;
        elseif (preg_match('/^\d{3,4};.+;[\d.]+;[\d.]+;[\d.]+;\d{6}$/u', $first)) $out['kpk'] = $lines;
        elseif (preg_match('/^\d{4};\D/u', $first)) $out['kad'] = $lines;
    }
    $z->close(); foreach (['osyk', 'eid', 'kpk', 'kad'] as $k) if (empty($out[$k])) throw new RuntimeException(t('pyr.o_missing', ['f' => $k])); return $out;
}
/** Step 1: the official archive is checked, kept in the closed storage and its activity codes become the list «kad». */
function pyr_osyk_upload(array $file): int {
    if (!pyr_list_can_edit()) throw new RuntimeException(t('err.noaccess'));
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) throw new RuntimeException(t('pyr.o_bad'));
    if ((int)$file['size'] > 5 * 1048576 || (string) file_get_contents($file['tmp_name'], false, null, 0, 4) !== "PK\x03\x04") throw new RuntimeException(t('pyr.o_bad'));
    $d = pyr_osyk_read($file['tmp_name']); $n = 0; $me = (int) current_user()['id'];
    foreach ($d['kad'] as $l) { if (!preg_match('/^(\d{4});(.+)$/u', trim($l), $m)) continue; $n += q("INSERT INTO pyr_lists (kind, code, label, parent, source, updated_by, updated_at) VALUES ('kad', ?, ?, '', 'e-ΕΦΚΑ — Ο.ΣΥ.Κ.', ?, NOW()) ON DUPLICATE KEY UPDATE label = VALUES(label)", [$m[1], mb_substr(trim(preg_replace('/\s+/u', ' ', $m[2])), 0, 200), $me])->rowCount() ? 1 : 0; }
    if (!@move_uploaded_file($file['tmp_name'], pyr_osyk_path())) throw new RuntimeException(t('pyr.o_store'));
    cp_setting_set('pyr_osyk_at', date('Y-m-d H:i')); cp_setting_set('pyr_osyk_sha', hash_file('sha256', pyr_osyk_path())); pyr_log(null, 'list', 'osyk upload · kad ' . count($d['kad'])); return count($d['kad']);
}
/** Step 2: for the activity code of the company, the specialities and the insurance packages linked to each of them, as open today, become entries of the lists «eid» and «kpk» (to be confirmed). */
function pyr_osyk_import(string $kad): array {
    if (!pyr_list_can_edit()) throw new RuntimeException(t('err.noaccess')); if (!preg_match('/^\d{4}$/', $kad) || !is_file(pyr_osyk_path())) throw new RuntimeException(t('pyr.o_first'));
    $d = pyr_osyk_read(pyr_osyk_path()); $ym = date('Ym'); $pairs = [];
    foreach ($d['osyk'] as $l) { $c = explode(';', trim($l)); if (count($c) !== 5 || $c[0] !== $kad || $c[3] > $ym || $c[4] < $ym) continue; $pairs[$c[1]][ltrim($c[2], '0') === '' ? '0' : $c[2]] = 1; }
    if (!$pairs) throw new RuntimeException(t('pyr.o_no_kad', ['k' => $kad]));
    $eidName = []; foreach ($d['eid'] as $l) if (preg_match('/^(\d{6});(.+)$/u', trim($l), $m) && isset($pairs[$m[1]])) $eidName[$m[1]] = mb_substr(trim(preg_replace('/\s+/u', ' ', $m[2])), 0, 200);
    $kpkName = []; foreach ($d['kpk'] as $l) { $c = explode(';', trim($l)); if (count($c) === 6 && preg_match('/^\d{3,4}$/', $c[0])) $kpkName[$c[0]] = mb_substr(trim(preg_replace('/\s+/u', ' ', $c[1])), 0, 200); }   // the last line of a package is its latest description
    $src = 'e-ΕΦΚΑ — Ο.ΣΥ.Κ. · ΚΑΔ ' . $kad; $me = (int) current_user()['id']; $ne = 0; $nk = 0;
    foreach ($pairs as $eid => $ks) {
        $ne += q("INSERT IGNORE INTO pyr_lists (kind, code, label, parent, source, updated_by, updated_at) VALUES ('eid', ?, ?, '', ?, ?, NOW())", [$eid, $eidName[$eid] ?? $eid, $src, $me])->rowCount();
        foreach (array_keys($ks) as $k) $nk += q("INSERT IGNORE INTO pyr_lists (kind, code, label, parent, source, updated_by, updated_at) VALUES ('kpk', ?, ?, ?, ?, ?, NOW())", [(string)$k, $kpkName[(string)$k] ?? (string)$k, $eid, $src, $me])->rowCount();
    }
    cp_setting_set('pyr_kad', $kad); pyr_log(null, 'list', 'osyk import · kad ' . $kad . ' · eid +' . $ne . ' · kpk +' . $nk); return [$ne, $nk];
}

/* ------------------------------------------------------------------ roles */
function pyr_int_list(): array { return pyr_has() ? all("SELECT r.user_id, r.set_at, cu.full_name, cu.email, cu.is_active, cu.totp_enabled, s.full_name AS set_name FROM pyr_roles r JOIN customer_users cu ON cu.id = r.user_id LEFT JOIN customer_users s ON s.id = r.set_by WHERE r.kind = 'int' ORDER BY cu.full_name") : []; }
function pyr_ext_list(): array { try { return all("SELECT cu.id AS user_id, cu.full_name, cu.email, cu.is_active, cu.totp_enabled, r.name AS role_name FROM customer_users cu JOIN staff_roles r ON r.id = cu.staff_role_id WHERE r.scope = 'payx' AND cu.role = 'staff' ORDER BY cu.full_name"); } catch (Throwable $e) { return []; } }
function pyr_role_set(int $uid, bool $on): void {
    if (!pyr_is_owner()) throw new RuntimeException(t('err.noaccess'));
    $cu = one("SELECT cu.id, cu.full_name, COALESCE(r.scope, '') AS scope FROM customer_users cu LEFT JOIN staff_roles r ON r.id = cu.staff_role_id WHERE cu.id = ? AND cu.role IN ('staff', 'admin') AND cu.is_active = 1", [$uid]); if (!$cu) throw new RuntimeException(t('err.notfound'));
    if ($on) { if ($cu['scope'] === 'payx') throw new RuntimeException(t('pyr.role_not_both')); q("INSERT IGNORE INTO pyr_roles (user_id, kind, set_by) VALUES (?, 'int', ?)", [$uid, (int) current_user()['id']]); }
    else q('DELETE FROM pyr_roles WHERE user_id = ?', [$uid]);
    pyr_log(null, 'role', ($on ? '+ ' : '− ') . $cu['full_name']);
}
function pyr_log_rows(int $page, int $per = 50): array {
    if (!(pyr_is_hr() || pyr_is_int())) throw new RuntimeException(t('err.noaccess')); $tot = (int) scalar('SELECT COUNT(*) FROM pyr_log');
    return [all('SELECT l.*, cu.full_name, p.ym, p.kind AS pkind, p.seq FROM pyr_log l LEFT JOIN customer_users cu ON cu.id = l.user_id LEFT JOIN pyr_periods p ON p.id = l.period_id ORDER BY l.id DESC LIMIT ' . (int)$per . ' OFFSET ' . max(0, ($page - 1) * $per)), $tot];
}

/* ------------------------------------------------------------------ actions */
function pyr_handle_action(string $action): bool {
    if (!str_starts_with($action, 'pyr_')) return false;
    if (!pyr_can()) throw new RuntimeException(t('err.noaccess')); if (pyr_needs_2fa()) throw new RuntimeException(t('pyr.need_2fa'));
    $id = (int)($_POST['id'] ?? 0); $back = fn(array $x = []) => redirect('payroll', $x);
    if ($action === 'pyr_open') { $nid = pyr_period_open((string)($_POST['ym'] ?? ''), (string)($_POST['kind'] ?? 'month'), (string)($_POST['date_from'] ?? ''), (string)($_POST['date_to'] ?? ''), (string)($_POST['note'] ?? '')); flash('good', t('pyr.opened')); $back(['id' => $nid]); }
    if ($action === 'pyr_delete') { pyr_period_delete($id); flash('good', t('pyr.deleted')); $back(); }
    if ($action === 'pyr_lock') { pyr_lock($id, !empty($_POST['ack'])); flash('good', t('pyr.locked_ok')); $back(['id' => $id]); }
    if ($action === 'pyr_return') { pyr_return($id, (string)($_POST['note'] ?? ''), $_POST['code'] ?? null); flash('good', t('pyr.returned_ok')); $back(payx_only() ? [] : ['id' => $id]); }
    if ($action === 'pyr_check') { pyr_check($id, (string)($_POST['note'] ?? ''), $_POST['code'] ?? null); flash('good', t('pyr.checked_ok')); $back(['id' => $id]); }
    if ($action === 'pyr_receive') { pyr_receive($id, $_POST['code'] ?? null); flash('good', t('pyr.received_ok')); $back(['id' => $id]); }
    if ($action === 'pyr_record') { $n = pyr_record_save_from_post(); flash('good', t('pyr.record_saved', ['n' => $n])); $back(['tab' => 'record', 'q' => (string)($_POST['q'] ?? ''), 'only' => (string)($_POST['only'] ?? ''), 'pp' => max(1, (int)($_POST['pp'] ?? 1))]); }
    if ($action === 'pyr_list_save') { pyr_list_save($_POST); flash('good', t('pyr.l_saved')); $back(['tab' => 'lists', 'k' => (string)($_POST['kind'] ?? '')]); }
    if ($action === 'pyr_list_paste') { [$a, $sk] = pyr_list_paste((string)($_POST['kind'] ?? ''), (string)($_POST['text'] ?? ''), (string)($_POST['source'] ?? '')); flash('good', t('pyr.l_pasted', ['a' => $a, 's' => $sk])); $back(['tab' => 'lists', 'k' => (string)($_POST['kind'] ?? '')]); }
    if ($action === 'pyr_list_confirm') { $n = pyr_list_confirm((string)($_POST['kind'] ?? ''), (array)($_POST['ids'] ?? []), $_POST['code'] ?? null); flash('good', t('pyr.l_confirmed', ['n' => $n])); $back(['tab' => 'lists', 'k' => (string)($_POST['kind'] ?? '')]); }
    if ($action === 'pyr_osyk_upload') { $n = pyr_osyk_upload($_FILES['osyk'] ?? []); flash('good', t('pyr.o_uploaded', ['n' => $n])); $back(['tab' => 'lists', 'k' => 'kad']); }
    if ($action === 'pyr_osyk_import') { [$ne, $nk] = pyr_osyk_import((string)($_POST['kad'] ?? '')); flash('good', t('pyr.o_imported', ['e' => $ne, 'k' => $nk])); $back(['tab' => 'lists', 'k' => 'eid']); }
    if ($action === 'pyr_role') { pyr_role_set((int)($_POST['user_id'] ?? 0), ($_POST['do'] ?? '') === 'add'); flash('good', t('pyr.role_saved')); $back(['tab' => 'roles']); }
    throw new RuntimeException(t('err.noaccess'));
}
