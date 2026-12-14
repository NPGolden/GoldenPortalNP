<?php
/** HR › Leaves — company-wide leave view per period, collective leave periods (groups), assistant questions.   GAS-CP-R61-001 */
declare(strict_types=1);

function hr_lv_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'hr_leave_periods'"); } catch (Throwable $e) { $h = false; } } return $h; }

/** Everybody's absences in a date range: [person_id][date] => ['code','kind','status','hours'] from requests (approved + pending) and board-only entries. */
function hr_lv_matrix(string $from, string $to, array $people): array {
    $m = []; $ids = array_map(fn($p) => (int)$p['id'], $people); if (!$ids) return $m;
    $in = implode(',', $ids); $types = hr_types(false);
    foreach (all("SELECT r.person_id, r.type_id, r.date_from, r.date_to, r.status, r.hours FROM hr_requests r WHERE r.person_id IN ($in) AND r.status IN ('approved','pending_pd','pending_mgr','pending_hr') AND r.date_from <= ? AND r.date_to >= ?", [$to, $from]) as $r) {
        $t = $types[(int)$r['type_id']] ?? null; if (!$t) continue;
        for ($d = max(strtotime($r['date_from']), strtotime($from)); $d <= min(strtotime($r['date_to']), strtotime($to)); $d += 86400) { $k = date('Y-m-d', $d); $m[(int)$r['person_id']][$k] = ['code' => $t['code'], 'kind' => $t['kind'], 'status' => $r['status'], 'hours' => $r['hours'], 'name' => $t['name']]; }
    }
    $byUser = []; foreach ($people as $p) if ($p['user_id']) $byUser[(int)$p['user_id']] = (int)$p['id'];
    if ($byUser) foreach (all('SELECT e.user_id, e.plan_date, e.kind, e.hours, t.code, t.name FROM plan_entries e LEFT JOIN hr_leave_types t ON t.id = e.leave_type_id WHERE e.user_id IN (' . implode(',', array_keys($byUser)) . ") AND e.kind <> 'work' AND e.request_id IS NULL AND e.plan_date BETWEEN ? AND ?", [$from, $to]) as $e) {
        $pid = $byUser[(int)$e['user_id']]; if (isset($m[$pid][$e['plan_date']])) continue; $m[$pid][$e['plan_date']] = ['code' => $e['code'] ?: t('pl.k_' . $e['kind']), 'kind' => $e['kind'], 'status' => 'board', 'hours' => $e['hours'], 'name' => $e['name'] ?? ''];
    }
    return $m;
}
/** Totals per type code over the matrix (days; hour types in hours). */
function hr_lv_totals(array $m): array { $t = []; foreach ($m as $days) foreach ($days as $c) { $k = $c['code']; $t[$k] = ($t[$k] ?? 0) + ($c['hours'] ? (float)$c['hours'] : 1); } arsort($t); return $t; }
/** Plain-text summary of the period for the assistant: who is away when, per discipline, with balances. */
function hr_lv_summary(string $from, string $to, array $people, array $m, int $year): string {
    $s = "Leave overview " . fmt_date($from) . ' – ' . fmt_date($to) . " (" . count($people) . " people)\n";
    foreach ($people as $p) { $pid = (int)$p['id']; $days = $m[$pid] ?? []; $b = hr_annual_type_id() ? hr_balance($p, hr_annual_type_id(), $year) : null;
        $s .= '- ' . $p['name_en'] . ' (' . ($p['department'] ?: '—') . ')' . ($b && $b['available'] !== null ? ' · annual ' . $year . ': entitled ' . ($b['entitled'] + $b['carry']) . ', taken ' . ($b['taken'] + $b['opening']) . ', pending ' . $b['pending'] . ', available ' . $b['available'] : '');
        if ($days) { ksort($days); $runs = []; $prev = null; foreach ($days as $d => $c) { if ($prev && $prev['code'] === $c['code'] && $prev['status'] === $c['status'] && (strtotime($d) - strtotime($prev['to'])) <= 3 * 86400) { $prev['to'] = $d; $prev['n']++; } else { if ($prev) $runs[] = $prev; $prev = ['code' => $c['code'], 'status' => $c['status'], 'from' => $d, 'to' => $d, 'n' => 1]; } } if ($prev) $runs[] = $prev;
            $s .= ' · away: ' . implode('; ', array_map(fn($r) => $r['code'] . ' ' . fmt_date($r['from']) . ($r['to'] !== $r['from'] ? '–' . fmt_date($r['to']) : '') . ' (' . $r['n'] . 'd' . ($r['status'] !== 'approved' ? ', ' . $r['status'] : '') . ')', $runs)); }
        $s .= "\n"; }
    return $s;
}
/* ------------------------------------------------------------ collective leave periods */
function hr_periods(): array { return hr_lv_has() ? all('SELECT lp.*, t.code, cu.full_name AS by_name FROM hr_leave_periods lp JOIN hr_leave_types t ON t.id = lp.type_id LEFT JOIN customer_users cu ON cu.id = lp.created_by ORDER BY lp.date_from DESC, lp.id DESC') : []; }
function hr_period_people(array $lp): array {
    $all = array_values(array_filter(hr_people(false), fn($p) => $p['is_active'] && !(function_exists('hr_is_contractor') && hr_is_contractor($p))));
    $ids = array_map('intval', array_filter(explode(',', (string)($lp['target_ids'] ?? ''))));
    if ($lp['target'] === 'disciplines') return array_values(array_filter($all, fn($p) => in_array((int)($p['department_id'] ?? 0), $ids, true)));
    if ($lp['target'] === 'people') return array_values(array_filter($all, fn($p) => in_array((int)$p['id'], $ids, true)));
    return $all;
}
function hr_period_save_from_post(): int {
    if (!hr_can() || !hr_lv_has()) throw new RuntimeException(t('err.noaccess'));
    $id = (int)($_POST['id'] ?? 0); $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120); if ($name === '') throw new RuntimeException(t('hr.period_need_name'));
    $tid = (int)($_POST['type_id'] ?? 0); if (!hr_type($tid)) throw new RuntimeException(t('err.notfound'));
    $from = (string)($_POST['date_from'] ?? ''); $to = (string)($_POST['date_to'] ?? '') ?: $from;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from || (strtotime($to) - strtotime($from)) > 120 * 86400) throw new RuntimeException(t('pl.bad_dates'));
    $target = in_array($_POST['target'] ?? '', ['all', 'disciplines', 'people'], true) ? $_POST['target'] : 'all';
    $ids = $target === 'all' ? null : implode(',', array_unique(array_filter(array_map('intval', (array)($_POST[$target === 'disciplines' ? 'discipline_ids' : 'person_ids'] ?? [])))));
    if ($target !== 'all' && !$ids) throw new RuntimeException(t('hr.period_need_target'));
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 300) ?: null; $me = (int)(current_user()['id'] ?? 0);
    $max = (int)($_POST['max_people'] ?? 0) ?: null; $status = in_array($_POST['status'] ?? '', ['open', 'closed'], true) ? $_POST['status'] : 'open'; $mand = (int)!empty($_POST['mandatory']);
    if ($id) { if (scalar('SELECT status FROM hr_leave_periods WHERE id = ?', [$id]) === 'applied') throw new RuntimeException(t('hr.period_applied_lock')); q('UPDATE hr_leave_periods SET name = ?, type_id = ?, date_from = ?, date_to = ?, target = ?, target_ids = ?, note = ?, max_people = ?, status = ?, mandatory = ? WHERE id = ?', [$name, $tid, $from, $to, $target, $ids, $note, $max, $status, $mand, $id]); return $id; }
    q('INSERT INTO hr_leave_periods (name, type_id, date_from, date_to, target, target_ids, note, max_people, status, mandatory, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$name, $tid, $from, $to, $target, $ids, $note, $max, $status, $mand, $me]); return (int) db()->lastInsertId();
}
/** Apply: one HR-approved request per person (working days only, skipping people who already have a request overlapping the period for the same type); written to the board. */
function hr_period_apply(int $id): array {
    if (!hr_can() || !hr_lv_has()) throw new RuntimeException(t('err.noaccess')); $lp = one('SELECT * FROM hr_leave_periods WHERE id = ?', [$id]); if (!$lp) throw new RuntimeException(t('err.notfound'));
    if ($lp['status'] === 'applied') throw new RuntimeException(t('hr.period_applied_lock')); $t = hr_type((int)$lp['type_id']); $me = (int)(current_user()['id'] ?? 0); $n = 0; $skipped = [];
    db()->beginTransaction();
    try {
        foreach (hr_period_people($lp) as $p) {
            if (function_exists('hr_type_enabled') && !hr_type_enabled($p, $t)) { $skipped[] = $p['name_en']; continue; }
            if (scalar("SELECT COUNT(*) FROM hr_requests WHERE person_id = ? AND type_id = ? AND status IN ('pending_pd','pending_mgr','pending_hr','approved') AND date_from <= ? AND date_to >= ?", [(int)$p['id'], (int)$t['id'], $lp['date_to'], $lp['date_from']])) { $skipped[] = $p['name_en']; continue; }
            $days = $t['unit'] === 'day' ? (float) hr_working_days($p, $lp['date_from'], $lp['date_to']) : 0.0; if ($t['unit'] === 'day' && $days <= 0) { $skipped[] = $p['name_en']; continue; }
            q('INSERT INTO hr_requests (person_id, user_id, type_id, date_from, date_to, days, reason, status, hr_user_id, hr_at, hr_note, created_by, period_id) VALUES (?,?,?,?,?,?,?,?,?,NOW(),?,?,?)', [(int)$p['id'], (int)($p['user_id'] ?? 0) ?: null, (int)$t['id'], $lp['date_from'], $lp['date_to'], $days, $lp['name'], 'approved', $me, $lp['note'] ?: t('hr.period_note', ['n' => $lp['name']]), $me, $id]);
            hr_request_to_board((int) db()->lastInsertId()); $n++;
        }
        q("UPDATE hr_leave_periods SET status = 'applied', applied_n = ?, applied_at = NOW() WHERE id = ?", [$n, $id]);
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    return ['applied' => $n, 'skipped' => $skipped];
}
/** Undo: remove the leave "Assign to all" created (not what employees joined themselves); the period goes back to closed. */
function hr_period_undo(int $id): int {
    if (!hr_can() || !hr_lv_has()) throw new RuntimeException(t('err.noaccess')); $n = 0;
    foreach (all('SELECT id FROM hr_requests WHERE period_id = ? AND created_by <> COALESCE(user_id, 0)', [$id]) as $r) { q('DELETE FROM plan_entries WHERE request_id = ?', [(int)$r['id']]); q('DELETE FROM hr_requests WHERE id = ?', [(int)$r['id']]); $n++; }
    q("UPDATE hr_leave_periods SET status = 'closed', applied_n = 0, applied_at = NULL WHERE id = ?", [$id]); return $n;
}
/** R62-003: recount the days of every request of a period (after the weekend / holiday fix) and rewrite their board entries. */
function hr_period_recount(int $id): int {
    if (!hr_can() || !hr_lv_has()) throw new RuntimeException(t('err.noaccess')); $n = 0;
    foreach (all('SELECT r.id, r.person_id, r.date_from, r.date_to, r.days, t.unit FROM hr_requests r JOIN hr_leave_types t ON t.id = r.type_id WHERE r.period_id = ? AND r.status <> "rejected"', [$id]) as $r) {
        if ($r['unit'] !== 'day') continue; $p = hr_person((int)$r['person_id']); if (!$p) continue; $days = (float) hr_working_days($p, $r['date_from'], $r['date_to']);
        if (abs($days - (float)$r['days']) > 0.001) { q('UPDATE hr_requests SET days = ? WHERE id = ?', [$days, (int)$r['id']]); $n++; }
        hr_request_to_board((int)$r['id']);
    }
    return $n;
}
/** Participants of a period: the requests that carry its id (pending with the manager, approved, rejected). */
function hr_period_members(int $id): array { return hr_lv_has() ? all('SELECT r.id, r.person_id, r.date_from, r.date_to, r.days, r.status, p.name_en, p.department_id FROM hr_requests r JOIN hr_people p ON p.id = r.person_id WHERE r.period_id = ? ORDER BY r.status, p.name_en', [$id]) : []; }
/** Open periods a given person may join (target matches, dates in the future, not yet joined). */
function hr_periods_for(array $p): array {
    if (!hr_lv_has()) return []; $out = [];
    foreach (all("SELECT lp.*, t.code, t.name AS tname FROM hr_leave_periods lp JOIN hr_leave_types t ON t.id = lp.type_id WHERE lp.status IN ('open','applied') AND lp.date_to >= CURDATE() ORDER BY lp.date_from") as $lp) {
        if ($lp['status'] === 'applied' && empty($lp['mandatory'])) continue;                                          // assigned ordinary periods are not shown as joinable
        $ids = array_map('intval', array_filter(explode(',', (string)($lp['target_ids'] ?? ''))));
        if ($lp['target'] === 'disciplines' && !in_array((int)($p['department_id'] ?? 0), $ids, true)) continue;
        if ($lp['target'] === 'people' && !in_array((int)$p['id'], $ids, true)) continue;
        $lp['joined'] = one("SELECT id, status, date_from, date_to FROM hr_requests WHERE period_id = ? AND person_id = ? AND status <> 'cancelled' AND status <> 'rejected' ORDER BY id DESC LIMIT 1", [(int)$lp['id'], (int)$p['id']]);
        $lp['n_approved'] = (int) scalar("SELECT COUNT(*) FROM hr_requests WHERE period_id = ? AND status = 'approved'", [(int)$lp['id']]);
        $lp['full'] = $lp['max_people'] && $lp['n_approved'] >= (int)$lp['max_people'];
        $out[] = $lp;
    }
    return $out;
}
/** An employee joins a period with dates inside it: a normal request (balance, overlap, working days checked) that goes to the manager, whose approval is final. */
function hr_period_join(array $p, int $periodId, string $from, string $to): int {
    $lp = one('SELECT * FROM hr_leave_periods WHERE id = ?', [$periodId]); if (!$lp || $lp['status'] !== 'open') throw new RuntimeException(t('hr.period_not_open'));
    $ok = false; foreach (hr_periods_for($p) as $x) if ((int)$x['id'] === $periodId) { $ok = true; if ($x['joined']) throw new RuntimeException(t('hr.period_already')); if ($x['full']) throw new RuntimeException(t('hr.period_full')); }
    if (!$ok) throw new RuntimeException(t('err.noaccess'));
    $from = $from ?: $lp['date_from']; $to = $to ?: $lp['date_to'];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $from < $lp['date_from'] || $to > $lp['date_to'] || $to < $from) throw new RuntimeException(t('hr.period_dates'));
    $_POST = ['type_id' => (int)$lp['type_id'], 'date_from' => $from, 'date_to' => $to, 'reason' => $lp['name']] + $_POST;
    $id = hr_request_create_from_post(null); q('UPDATE hr_requests SET period_id = ? WHERE id = ?', [$periodId, $id]); return $id;
}
function hr_period_delete(int $id): void { if (!hr_can() || !hr_lv_has()) throw new RuntimeException(t('err.noaccess')); if (scalar('SELECT status FROM hr_leave_periods WHERE id = ?', [$id]) === 'applied') hr_period_undo($id); q('UPDATE hr_requests SET period_id = NULL WHERE period_id = ?', [$id]); q('DELETE FROM hr_leave_periods WHERE id = ?', [$id]); }   // joined leave stays as ordinary requests
/** Ask the assistant about the period shown (server-side: the summary is the page data, the question the input). */
function hr_leaves_ask(string $from, string $to, int $disc, string $q): array {
    if (!hr_can() || !function_exists('ai_run')) throw new RuntimeException(t('err.noaccess'));
    $people = hr_lv_people($disc); $m = hr_lv_matrix($from, $to, $people);
    return ai_run('ask', ['title' => t('hr.leaves'), 'headline' => hr_lv_summary($from, $to, $people, $m, (int) substr($from, 0, 4))], $q, null, 'hr_leaves');
}
function hr_lv_people(int $disc = 0): array { return array_values(array_filter(hr_people(false), fn($p) => $p['is_active'] && (!$disc || (int)($p['department_id'] ?? 0) === $disc))); }

/* ---- R97-314: monthly status of the personnel — every leave of the month, of every type, with or without its supporting document; export to Excel ---- */
function hr_lvm_ok(string $ym): string { return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym) ? $ym : date('Y-m'); }
/** Document state of a request: yes (attached) · missing (required and not handed in) · none (not required, none attached). */
function hr_lvm_doc(array $r): string { return !empty($r['doc_path']) ? 'yes' : ((!empty($r['needs_doc']) || !empty($r['doc_due'])) ? 'missing' : 'none'); }
/**
 * The month of a discipline (0 = whole company): ['entries' => rows, 'people' => summary per person, 'codes' => [code => [name, unit]], 'tot' => totals].
 * Entries: leave requests that touch the month (approved; awaiting approval when $pending) and absences entered on the planning without a request.
 * Days are the working days that fall inside the month. $doc filters: '' all · yes · no (none + missing) · missing.
 */
function hr_lvm_report(string $ym, int $disc = 0, bool $pending = false, string $doc = '', string $jur = ''): array {
    if (!hr_can()) throw new RuntimeException(t('err.noaccess'));
    $ym = hr_lvm_ok($ym); $from = $ym . '-01'; $to = date('Y-m-t', strtotime($from)); $types = hr_types(false);
    $people = []; foreach (hr_people(false) as $p) if ((!$disc || (int)($p['department_id'] ?? 0) === $disc || (int)($p['discipline_id'] ?? 0) === $disc) && ($jur === '' || (function_exists('hr_jurisdiction') ? hr_jurisdiction($p) : 'GR') === $jur)) $people[(int)$p['id']] = $p;
    $E = []; $covered = []; if (!$people) return ['entries' => [], 'people' => [], 'codes' => [], 'tot' => ['n' => 0, 'yes' => 0, 'none' => 0, 'missing' => 0, 'days' => 0.0, 'hours' => 0.0], 'from' => $from, 'to' => $to];
    $in = implode(',', array_keys($people)); $st = $pending ? "'approved','pending_pd','pending_mgr','pending_hr'" : "'approved'"; $hasR = hr_req_has_reasons();
    foreach (all("SELECT r.* FROM hr_requests r WHERE r.person_id IN ($in) AND r.status IN ($st) AND r.date_from <= ? AND r.date_to >= ? ORDER BY r.date_from, r.id", [$to, $from]) as $r) {
        $t = $types[(int)$r['type_id']] ?? null; if (!$t) continue; $p = $people[(int)$r['person_id']];
        $a = max((string)$r['date_from'], $from); $b = min((string)$r['date_to'], $to); $whole = $r['date_from'] >= $from && $r['date_to'] <= $to; $hour = ($t['unit'] ?? 'day') === 'hour';
        $days = $hour ? 0.0 : ($whole ? (float)$r['days'] : (float) hr_working_days($p, $a, $b)); $hours = $hour ? ($whole ? (float)$r['hours'] : 0.0) : 0.0;
        if ($hour && !$whole && (string)$r['date_from'] >= $from) $hours = (float)$r['hours'];   // an hour entry belongs to the month of its first day
        $dates = [];   // R97-315: the days of the leave inside the month, for the day-by-day sheet — working days of the person; an hour entry is its first day
        if ($hour) { if ((string)$r['date_from'] >= $from) $dates[] = (string)$r['date_from']; }
        else for ($d = strtotime($a); $d <= strtotime($b); $d += 86400) { $k = date('Y-m-d', $d); $covered[(int)$r['person_id']][$k] = 1; if (hr_working_days($p, $k, $k) > 0) $dates[] = $k; }
        $E[] = ['pid' => (int)$r['person_id'], 'req' => (int)$r['id'], 'code' => (string)$t['code'], 'type' => (string)$t['name'], 'unit' => $hour ? 'hour' : 'day', 'from' => (string)$r['date_from'], 'to' => (string)$r['date_to'], 'days' => $days, 'hours' => $hours,
            'status' => (string)$r['status'], 'reason' => trim(($hasR && !empty($r['reason_code']) ? hr_reason_label($r['reason_code']) : '') . ($r['reason'] ? ($hasR && !empty($r['reason_code']) ? ' — ' : '') . $r['reason'] : '')),
            'doc' => hr_lvm_doc($r + ['needs_doc' => $t['needs_doc'] ?? 0]), 'doc_name' => (string)($r['doc_name'] ?? ''), 'doc_due' => (string)($r['doc_due'] ?? ''),
            'kind' => (string)($t['kind'] ?? 'leave'), 'tf' => $hour && $r['time_from'] ? substr((string)$r['time_from'], 0, 5) : '', 'tt' => $hour && $r['time_to'] ? substr((string)$r['time_to'], 0, 5) : '', 'dates' => $dates, 'cal' => $hour ? 0 : (int) round((strtotime($b) - strtotime($a)) / 86400) + 1];
    }
    $byUser = []; foreach ($people as $p) if ($p['user_id']) $byUser[(int)$p['user_id']] = (int)$p['id'];
    if ($byUser) { $run = null; $flush = function () use (&$run, &$E) { if ($run) $E[] = $run; $run = null; };
        foreach (all('SELECT e.user_id, e.plan_date, e.kind, e.hours, t.code, t.name FROM plan_entries e LEFT JOIN hr_leave_types t ON t.id = e.leave_type_id WHERE e.user_id IN (' . implode(',', array_keys($byUser)) . ") AND e.kind IN ('leave','sick','parental','strike','remote') AND e.request_id IS NULL AND e.plan_date BETWEEN ? AND ? ORDER BY e.user_id, e.plan_date", [$from, $to]) as $e) {
            $pid = $byUser[(int)$e['user_id']]; if (isset($covered[$pid][$e['plan_date']])) continue; $code = (string)($e['code'] ?: t('pl.k_' . $e['kind'])); $h = (float)($e['hours'] ?? 0);
            if ($run && $run['pid'] === $pid && $run['code'] === $code && !$h && $run['unit'] === 'day' && (strtotime($e['plan_date']) - strtotime($run['to'])) <= 3 * 86400) { $run['to'] = $e['plan_date']; $run['days'] += 1; $run['dates'][] = $e['plan_date']; $run['cal'] = (int) round((strtotime($run['to']) - strtotime($run['from'])) / 86400) + 1; continue; }
            $flush(); $run = ['pid' => $pid, 'req' => 0, 'code' => $code, 'type' => (string)($e['name'] ?: t('pl.k_' . $e['kind'])), 'unit' => $h ? 'hour' : 'day', 'from' => $e['plan_date'], 'to' => $e['plan_date'], 'days' => $h ? 0.0 : 1.0, 'hours' => $h, 'status' => 'board', 'reason' => '', 'doc' => 'none', 'doc_name' => '', 'doc_due' => '', 'kind' => (string)$e['kind'], 'tf' => '', 'tt' => '', 'dates' => [$e['plan_date']], 'cal' => $h ? 0 : 1];
        } $flush(); }
    if ($doc !== '') $E = array_values(array_filter($E, fn($x) => $doc === 'yes' ? $x['doc'] === 'yes' : ($doc === 'missing' ? $x['doc'] === 'missing' : $x['doc'] !== 'yes')));
    $P = []; $codes = []; $tot = ['n' => 0, 'yes' => 0, 'none' => 0, 'missing' => 0, 'days' => 0.0, 'hours' => 0.0];
    foreach ($people as $pid => $p) if ($p['is_active']) $P[$pid] = ['pid' => $pid, 'emp' => (string)($p['emp_code'] ?? ''), 'name_el' => (string)($p['name_el'] ?? ''), 'name' => (string)$p['name_en'], 'disc' => (string)($p['department'] ?: ($p['discipline'] ?? '')), 'by' => [], 'days' => 0.0, 'hours' => 0.0, 'n' => 0, 'yes' => 0, 'none' => 0, 'missing' => 0];
    foreach ($E as $i => $x) { $pid = $x['pid']; $p = $people[$pid];
        if (!isset($P[$pid])) $P[$pid] = ['pid' => $pid, 'emp' => (string)($p['emp_code'] ?? ''), 'name_el' => (string)($p['name_el'] ?? ''), 'name' => (string)$p['name_en'], 'disc' => (string)($p['department'] ?: ($p['discipline'] ?? '')), 'by' => [], 'days' => 0.0, 'hours' => 0.0, 'n' => 0, 'yes' => 0, 'none' => 0, 'missing' => 0];
        $E[$i]['name'] = $P[$pid]['name']; $E[$i]['disc'] = $P[$pid]['disc']; $E[$i]['emp'] = (string)($p['emp_code'] ?? ''); $E[$i]['name_el'] = (string)($p['name_el'] ?? ''); $E[$i]['jur'] = function_exists('hr_jurisdiction') ? hr_jurisdiction($p) : 'GR'; $v = $x['unit'] === 'hour' ? $x['hours'] : $x['days'];
        $codes[$x['code']] = ['name' => $x['type'], 'unit' => $x['unit']]; $P[$pid]['by'][$x['code']] = ($P[$pid]['by'][$x['code']] ?? 0) + $v;
        $rw_ = ($x['kind'] ?? '') === 'remote';   /* R97-391: remote work is listed with its own code and days, and is not added to the days of leave */
        if (!$rw_) { $P[$pid]['days'] += $x['days']; $P[$pid]['hours'] += $x['hours']; $P[$pid][$x['doc']]++; $tot[$x['doc']]++; } $P[$pid]['n']++;
        $tot['n']++; if ($rw_) $tot['remote'] = ($tot['remote'] ?? 0) + $x['days']; else { $tot['days'] += $x['days']; $tot['hours'] += $x['hours']; } }
    usort($E, fn($a, $b) => [$a['name'], $a['from']] <=> [$b['name'], $b['from']]); uasort($P, fn($a, $b) => strcmp($a['name'], $b['name'])); ksort($codes);
    return ['entries' => $E, 'people' => array_values($P), 'codes' => $codes, 'tot' => $tot, 'from' => $from, 'to' => $to];
}
function hr_lvm_doc_label(array $x): string { return $x['doc'] === 'yes' ? t('hr.lvm_doc_yes') : ($x['doc'] === 'missing' ? t('hr.lvm_doc_missing') . ($x['doc_due'] ? ' (' . fmt_date($x['doc_due']) . ')' : '') : t('hr.lvm_doc_none')); }
function hr_lvm_status_label(string $s): string { return $s === 'board' ? t('hr.lvm_board') : t('hr.s_' . $s); }
/** The tax number of the people of a report, read only when the export asks for it (R97-315). */
function hr_lvm_afm(array $rep): array { $ids = array_unique(array_map(fn($x) => (int)$x['pid'], $rep['entries'])); if (!$ids || !hr_can()) return []; $o = []; foreach (all('SELECT id, afm FROM hr_people WHERE id IN (' . implode(',', $ids) . ')') as $r) $o[(int)$r['id']] = (string)($r['afm'] ?? ''); return $o; }
/** Three sheets: one line per person, one line per leave, one line per person and day (the form the declarations of leave are typed from). */
function hr_lvm_sheets(string $ym, array $rep, bool $all, bool $afm = false): array {
    $f = fn($v) => (float)$v == 0.0 ? '' : (float)$v; $codes = array_keys($rep['codes']); $A = []; $B = []; $C = []; $tax = $afm ? hr_lvm_afm($rep) : [];
    $kind = fn(string $k) => t('pl.k_' . $k); $dmy = fn(string $d) => date('d/m/Y', strtotime($d));
    foreach ($rep['people'] as $p) { if (!$all && !$p['n']) continue; $row = [$p['emp'], $p['name'], $p['name_el'], $p['disc']]; foreach ($codes as $c) $row[] = $f($p['by'][$c] ?? 0); array_push($row, $f($p['days']), $f($p['hours']), $p['n'] ?: '', $p['yes'] ?: '', $p['none'] ?: '', $p['missing'] ?: ''); $A[] = $row; }
    foreach ($rep['entries'] as $x) {
        $id = [$x['emp'], $x['name'], $x['name_el']]; if ($afm) $id[] = $tax[$x['pid']] ?? '';
        $B[] = array_merge($id, [$x['disc'], t('hr.jur_' . $x['jur']), $x['code'], $x['type'], $kind($x['kind']), $dmy($x['from']), $dmy($x['to']), $f($x['days']), $x['cal'] ?: '', $f($x['hours']), $x['tf'], $x['tt'], hr_lvm_status_label($x['status']), $x['reason'], hr_lvm_doc_label($x), $x['doc_name']]);
        foreach ($x['dates'] as $d) $C[] = array_merge($id, [$dmy($d), date('D', strtotime($d)), $x['code'], $x['type'], $kind($x['kind']), $x['unit'] === 'hour' ? '' : (count($x['dates']) === 1 && $x['days'] > 0 && $x['days'] < 1 ? (float)$x['days'] : 1), $f($x['hours']), $x['tf'], $x['tt'], hr_lvm_status_label($x['status']), hr_lvm_doc_label($x)]);
    }
    usort($C, fn($a, $b) => [$a[1], substr($a[$afm ? 4 : 3], 6, 4) . substr($a[$afm ? 4 : 3], 3, 2) . substr($a[$afm ? 4 : 3], 0, 2)] <=> [$b[1], substr($b[$afm ? 4 : 3], 6, 4) . substr($b[$afm ? 4 : 3], 3, 2) . substr($b[$afm ? 4 : 3], 0, 2)]);
    $hId = [t('hr.emp_code'), t('io.th_person'), t('hr.name_el')]; $wId = [12, 28, 28]; if ($afm) { $hId[] = t('hr.afm'); $wId[] = 14; }
    $hA = [t('hr.emp_code'), t('io.th_person'), t('hr.name_el'), t('disc.one')]; foreach ($codes as $c) $hA[] = $c . ($rep['codes'][$c]['unit'] === 'hour' ? ' (h)' : ''); array_push($hA, t('hr.lvm_days'), t('hr.hours'), t('hr.lvm_entries'), t('hr.lvm_doc_yes'), t('hr.lvm_doc_none'), t('hr.lvm_doc_missing'));
    return [['name' => t('hr.lvm_sheet_people') . ' ' . $ym, 'first' => true, 'header' => $hA, 'rows' => $A, 'widths' => array_merge([12, 28, 28, 22], array_fill(0, count($codes), 9), [10, 9, 9, 13, 13, 13])],
            ['name' => t('hr.lvm_sheet_entries') . ' ' . $ym, 'header' => array_merge($hId, [t('disc.one'), t('hr.lvm_country'), t('th.code'), t('hr.type'), t('hr.lvm_kind'), t('pl.from'), t('pl.to'), t('hr.lvm_days'), t('hr.lvm_cal_days'), t('hr.hours'), t('hr.lvm_time_from'), t('hr.lvm_time_to'), t('th.status'), t('hr.reason'), t('hr.document'), t('hr.lvm_file')]), 'rows' => $B, 'widths' => array_merge($wId, [22, 10, 8, 26, 12, 12, 12, 9, 9, 9, 9, 9, 16, 40, 26, 30])],
            ['name' => t('hr.lvm_sheet_days') . ' ' . $ym, 'header' => array_merge($hId, [t('th.date'), t('hr.lvm_weekday'), t('th.code'), t('hr.type'), t('hr.lvm_kind'), t('hr.lvm_day1'), t('hr.hours'), t('hr.lvm_time_from'), t('hr.lvm_time_to'), t('th.status'), t('hr.document')]), 'rows' => $C, 'widths' => array_merge($wId, [12, 7, 8, 26, 12, 7, 8, 9, 9, 16, 26])]];
}
