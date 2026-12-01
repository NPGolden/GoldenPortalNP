<?php
/** Utilization — hours on projects vs. without, per portal user and period.   GAS-CP-R83-001
 *  Capacity comes from the person's working calendar (wc_day), project hours from the timesheets (approved, invoiced and
 *  submitted), the service reports (submitted, accepted) and the remote-support sessions (R97-316; the same day and project on
 *  timesheet and service report counts once — the larger), absences and internal work (office, warehouse, training, travel, other) from the planning board. The day is the
 *  unit: idle = capacity − absence − project − internal, never below zero, so overtime on one day never hides an empty one.
 *  Used by HR / management to evaluate the engineer and by the project managers to see how the people they plan are used. */
declare(strict_types=1);

const UT_ABSENT   = ['leave', 'sick', 'parental', 'strike'];
const UT_INTERNAL = ['office', 'warehouse', 'training', 'travel', 'other'];
const UT_TS_STATES = ['approved', 'invoiced', 'submitted'];

function ut_has(): bool { return function_exists('pl_has') && pl_has() && function_exists('wc_day'); }
/** HR, owner, management and administrators see everybody; a discipline / personal manager his people; everyone himself. */
function ut_can(): bool { return is_staff() && ut_has(); }
function ut_all(): bool { static $v = null; if ($v === null) $v = is_staff() && ((function_exists('hr_can') && hr_can()) || (function_exists('mgmt_can') && mgmt_can()) || is_cp_admin()); return $v; }
/** The user ids the current user may look at (null = everybody). */
function ut_scope(): ?array {
    if (ut_all()) return null;
    $me = (int)(current_user()['id'] ?? 0); $ids = [$me];
    if (function_exists('hr_is_manager') && hr_is_manager()) {
        foreach (all('SELECT id FROM customer_users WHERE is_active = 1 AND (manager_user_id = ? OR discipline_id IN (SELECT id FROM disciplines WHERE manager_user_id = ?))', [$me, $me]) as $r) $ids[] = (int)$r['id'];
    }
    return array_values(array_unique($ids));
}
function ut_can_view(int $uid): bool { $s = ut_scope(); return $s === null || in_array($uid, $s, true); }
/** People the current user may pick, in planning order. */
function ut_people(): array {
    $s = ut_scope(); $rows = pl_people(true);
    return $s === null ? $rows : array_values(array_filter($rows, fn($p) => in_array((int)$p['id'], $s, true)));
}

/** Timesheet hours per user / date / project (+ activity) in a period: [uid][date] => [[project_id, code, name, hours, activity, status], …] */
function ut_ts_hours(string $from, string $to, ?int $uid = null): array {
    $w = 'l.work_date BETWEEN ? AND ? AND t.status IN (' . implode(',', array_fill(0, count(UT_TS_STATES), '?')) . ')'; $a = array_merge([$from, $to], UT_TS_STATES);
    if ($uid) { $w .= ' AND t.user_id = ?'; $a[] = $uid; }
    $g = [];
    foreach (all("SELECT t.user_id, t.project_id, t.status, l.work_date, l.hours, l.hour_type, l.activity, p.project_code, p.name AS project_name, s.code AS sub_code
                  FROM timesheet_lines l JOIN timesheets t ON t.id = l.timesheet_id LEFT JOIN projects p ON p.id = t.project_id LEFT JOIN subprojects s ON s.id = l.subproject_id
                  WHERE {$w}", $a) as $r) $g[(int)$r['user_id']][$r['work_date']][] = $r;
    return $g;
}

/* ---- R97-316: every source that declares manhours of a person — timesheets, service reports, remote-support sessions; attended training as internal time ---- */
/** Staff accounts by lower-case full name — the way a service report names its engineers. */
function ut_users_by_name(): array { static $m = null; if ($m === null) { $m = []; foreach (all("SELECT id, full_name FROM customer_users WHERE role IN ('staff','admin')") as $u) $m[mb_strtolower(trim((string)$u['full_name']))] = (int)$u['id']; } return $m; }
/** Hour lines of the service reports (submitted or accepted; WT, TT and NC — not chargeable is still time of the engineer), with the account the engineer's name matches (uid 0 = no account of that name). */
function ut_fsr_rows(string $from, string $to): array {
    static $memo = []; $k = $from . '|' . $to; if (isset($memo[$k])) return $memo[$k];
    try { if (!scalar("SHOW TABLES LIKE 'fsr_lines'")) return $memo[$k] = []; } catch (Throwable $e) { return $memo[$k] = []; }
    $ext = function_exists('fsr_ext_has') && fsr_ext_has() ? " AND r.kind = 'internal'" : ''; $by = ut_users_by_name(); $out = [];
    foreach (all("SELECT l.engineer, l.time_type, l.hours, r.report_date AS work_date, r.project_id, r.status, r.report_no, p.project_code, p.name AS project_name
                  FROM fsr_lines l JOIN fsr_reports r ON r.id = l.report_id LEFT JOIN projects p ON p.id = r.project_id
                  WHERE r.report_date BETWEEN ? AND ? AND r.status IN ('submitted','accepted') AND l.hours > 0{$ext}", [$from, $to]) as $r) { $r['uid'] = $by[mb_strtolower(trim((string)$r['engineer']))] ?? 0; $out[] = $r; }
    return $memo[$k] = $out;
}
/** Service-report hours whose engineer name matches no account: ['hours' => h, 'names' => [name => hours]] — shown to those who see everybody, so the names can be corrected. */
function ut_fsr_unmatched(string $from, string $to): array { $o = ['hours' => 0.0, 'names' => []]; foreach (ut_fsr_rows($from, $to) as $r) if (!$r['uid'] && trim((string)$r['engineer']) !== '') { $o['hours'] += (float)$r['hours']; $n = trim((string)$r['engineer']); $o['names'][$n] = ($o['names'][$n] ?? 0.0) + (float)$r['hours']; } arsort($o['names']); return $o; }
/**
 * All declared work hours per user / date, in the shape of ut_ts_hours() with 'src' on every line (ts · fsr · rs).
 * The same day on the same project is often written twice — on the timesheet and on the service report: the larger of the two counts, never the sum
 * ('dup' on the added line carries the hours left out).
 */
function ut_work_hours(string $from, string $to, ?int $uid = null): array {
    $g = ut_ts_hours($from, $to, $uid); foreach ($g as &$days) foreach ($days as &$lines) foreach ($lines as &$l) $l['src'] = 'ts'; unset($days, $lines, $l);
    $F = []; foreach (ut_fsr_rows($from, $to) as $r) { $u = (int)$r['uid']; if (!$u || ($uid && $u !== $uid)) continue; $k = $r['work_date'] . '|' . (int)$r['project_id'];
        if (!isset($F[$u][$k])) $F[$u][$k] = ['h' => 0.0, 'pend' => false, 'row' => $r]; $F[$u][$k]['h'] += (float)$r['hours']; if ($r['status'] === 'submitted') $F[$u][$k]['pend'] = true; }
    foreach ($F as $u => $set) foreach ($set as $x) { $r = $x['row']; $date = (string)$r['work_date']; $pid = (int)$r['project_id'];
        $tsH = 0.0; foreach ($g[$u][$date] ?? [] as $l) if (($l['src'] ?? '') === 'ts' && (int)$l['project_id'] === $pid) $tsH += (float)$l['hours'];
        $extra = round($x['h'] - $tsH, 2); $dup = min($x['h'], $tsH);
        $g[$u][$date][] = ['user_id' => $u, 'project_id' => $pid, 'status' => $x['pend'] ? 'submitted' : 'approved', 'work_date' => $date, 'hours' => max(0.0, $extra), 'hour_type' => 'normal', 'activity' => '', 'project_code' => $r['project_code'], 'project_name' => $r['project_name'], 'sub_code' => null, 'src' => 'fsr', 'dup' => $dup, 'declared' => $x['h']]; }
    try { $rsOk = (bool) scalar("SHOW TABLES LIKE 'rs_sessions'"); } catch (Throwable $e) { $rsOk = false; }
    if ($rsOk) foreach (all('SELECT s.engineer_id, s.session_date, s.hours FROM rs_sessions s WHERE s.session_date BETWEEN ? AND ? AND s.hours > 0 AND s.engineer_id IS NOT NULL' . ($uid ? ' AND s.engineer_id = ?' : ''), $uid ? [$from, $to, $uid] : [$from, $to]) as $r)
        $g[(int)$r['engineer_id']][$r['session_date']][] = ['user_id' => (int)$r['engineer_id'], 'project_id' => -1, 'status' => 'approved', 'work_date' => $r['session_date'], 'hours' => (float)$r['hours'], 'hour_type' => 'normal', 'activity' => '', 'project_code' => '', 'project_name' => t('ut.src_rs'), 'sub_code' => null, 'src' => 'rs'];
    return $g;
}
/** Hours of attended training per user / date: the hours of the course spread over its working days. Internal time, not project time. */
function ut_training_hours(string $from, string $to, ?int $uid = null): array {
    $o = []; try { if (!scalar("SHOW TABLES LIKE 'hr_training_members'")) return $o; } catch (Throwable $e) { return $o; }
    foreach (all("SELECT p.user_id, tr.date_from, tr.date_to, tr.hours FROM hr_training_members m JOIN hr_trainings tr ON tr.id = m.training_id JOIN hr_people p ON p.id = m.person_id
                  WHERE m.status = 'attended' AND tr.hours > 0 AND p.user_id IS NOT NULL AND tr.date_from <= ? AND COALESCE(tr.date_to, tr.date_from) >= ?" . ($uid ? ' AND p.user_id = ?' : ''), $uid ? [$to, $from, $uid] : [$to, $from]) as $r) {
        $u = (int)$r['user_id']; $cal = function_exists('wc_user_calendar') ? wc_user_calendar($u) : 'GR'; $a = (string)$r['date_from']; $b = (string)($r['date_to'] ?: $r['date_from']); if ((strtotime($b) - strtotime($a)) > 120 * 86400) continue;
        $wd = []; for ($d = strtotime($a); $d <= strtotime($b); $d += 86400) { $x = date('Y-m-d', $d); if (wc_day($cal, $x)['workday']) $wd[] = $x; } if (!$wd) $wd = [$a];
        foreach ($wd as $x) if ($x >= $from && $x <= $to) $o[$u][$x] = ($o[$u][$x] ?? 0.0) + (float)$r['hours'] / count($wd); }
    return $o;
}

/** The report of one user over a period: per day → months, projects, activities, totals. */
function ut_user(array $p, string $from, string $to, ?array $grid = null, ?array $ts = null, ?array $trn = null): array {
    $uid = (int)$p['id']; $cal = function_exists('wc_user_calendar') ? wc_user_calendar($uid) : 'GR';
    $grid = $grid ?? pl_grid($from, $to, $uid); $ts = $ts ?? ut_work_hours($from, $to, $uid); $trn = $trn ?? ut_training_hours($from, $to, $uid);
    $hp = function_exists('hr_person_of_user') ? hr_person_of_user($uid) : null; $hire = $hp['hire_date'] ?? null; $left = $hp['left_date'] ?? null;   // capacity only while employed
    $z = fn() => ['cap' => 0.0, 'project' => 0.0, 'internal' => 0.0, 'absent' => 0.0, 'idle' => 0.0, 'overtime' => 0.0, 'days' => 0, 'idle_days' => 0, 'missing_days' => 0, 'pending' => 0.0];
    $R = ['id' => $uid, 'name' => (string)$p['full_name'], 'discipline' => (string)($p['discipline'] ?? ''), 'discipline_id' => (int)($p['discipline_id'] ?? 0), 'months' => [], 'projects' => [], 'activities' => [], 'internal' => [], 'absent' => [], 'tot' => $z(), 'sources' => ['ts' => 0.0, 'fsr' => 0.0, 'rs' => 0.0], 'dup' => 0.0, 'training' => 0.0];
    for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
        $date = date('Y-m-d', $d); $m = substr($date, 0, 7); if (!isset($R['months'][$m])) $R['months'][$m] = $z();
        $day = wc_day($cal, $date); $cap = $day['workday'] && !($hire && $date < $hire) && !($left && $date > $left) ? (float)$day['normal'] : 0.0;
        $entries = $grid[$uid][$date] ?? []; $lines = $ts[$uid][$date] ?? [];
        $abs = 0.0; $int = 0.0; $plannedWork = false;
        $nWork = count(array_filter($entries, fn($x) => $x['kind'] === 'work')); $nOff = count($entries) - $nWork;
        foreach ($entries as $e) {
            $h = $e['hours'] !== null ? (float)$e['hours'] : ($cap > 0 ? $cap / max(1, $nOff ?: 1) : 0.0);
            if (in_array($e['kind'], UT_ABSENT, true)) { $abs += $h; $k = !empty($e['leave_type_id']) && function_exists('hr_type') && ($ht = hr_type((int)$e['leave_type_id'])) ? $ht['name'] : t('pl.k_' . $e['kind']); $R['absent'][$k] = ($R['absent'][$k] ?? 0.0) + $h; }
            elseif (in_array($e['kind'], UT_INTERNAL, true)) { $int += $h; $k = t('pl.k_' . $e['kind']); $R['internal'][$k] = ($R['internal'][$k] ?? 0.0) + $h; }
            elseif ($e['kind'] === 'work') $plannedWork = true;
        }
        if (!empty($trn[$uid][$date]) && !array_filter($entries, fn($x) => $x['kind'] === 'training')) { $th = (float)$trn[$uid][$date]; $int += $th; $k = t('pl.k_training'); $R['internal'][$k] = ($R['internal'][$k] ?? 0.0) + $th; $R['training'] += $th; }   // R97-316: attended training not on the planning
        $proj = 0.0; $pend = 0.0;
        foreach ($lines as $l) {
            $h = (float)$l['hours']; $src = (string)($l['src'] ?? 'ts'); $R['dup'] += (float)($l['dup'] ?? 0); if ($h <= 0) continue;
            $proj += $h; if ($l['status'] === 'submitted') $pend += $h; $R['sources'][$src] = ($R['sources'][$src] ?? 0.0) + $h;
            $pk = (int)$l['project_id']; if (!isset($R['projects'][$pk])) $R['projects'][$pk] = ['id' => $pk, 'code' => (string)($l['project_code'] ?? ''), 'name' => (string)($l['project_name'] ?? ''), 'hours' => 0.0, 'days' => []];
            $R['projects'][$pk]['hours'] += $h; $R['projects'][$pk]['days'][$date] = true;
            if ($src === 'ts') { $ak = (string)($l['activity'] ?: '-'); $R['activities'][$ak] = ($R['activities'][$ak] ?? 0.0) + $h; }
        }
        $abs = min($abs, $cap); $int = min($int, max(0.0, $cap - $abs - $proj));   // the timesheet (actual) wins over a planned office / warehouse day
        $avail = max(0.0, $cap - $abs - $int); $idle = max(0.0, $avail - $proj); $ot = max(0.0, $proj - $avail);
        foreach ([&$R['months'][$m], &$R['tot']] as &$T) {
            $T['cap'] += $cap; $T['project'] += $proj; $T['internal'] += $int; $T['absent'] += $abs; $T['idle'] += $idle; $T['overtime'] += $ot; $T['pending'] += $pend;
            if ($cap > 0) { $T['days']++; if ($idle >= $cap - 0.01 && $abs <= 0 && $int <= 0) $T['idle_days']++; if ($plannedWork && $proj <= 0 && $abs < $cap) $T['missing_days']++; }
        } unset($T);
    }
    foreach ($R['projects'] as &$pr) { $pr['days'] = count($pr['days']); } unset($pr);
    uasort($R['projects'], fn($a, $b) => $b['hours'] <=> $a['hours']); arsort($R['activities']); arsort($R['internal']); arsort($R['absent']);
    return $R;
}
/** Utilization % of a bucket: project hours over the hours available for projects (capacity − absence − internal). */
function ut_pct(array $T): ?int { $av = $T['cap'] - $T['absent'] - $T['internal']; return $av > 0 ? (int) round(min($T['project'], $av) / $av * 100) : null; }
function ut_idle_pct(array $T): ?int { return $T['cap'] > 0 ? (int) round($T['idle'] / $T['cap'] * 100) : null; }
function ut_tone(?int $pct): string { if ($pct === null) return 'grey'; return $pct >= 80 ? 'green' : ($pct >= 60 ? 'amber' : 'red'); }

/** Team report: every visible person (optionally one discipline) over the period, with the totals only. */
function ut_team(string $from, string $to, ?int $did = null, bool $techOnly = false): array {
    $people = ut_people(); if ($did !== null) $people = array_values(array_filter($people, fn($p) => (int)($p['discipline_id'] ?? 0) === $did));
    if ($techOnly && function_exists('hr_technical_user_ids') && ($tech = hr_technical_user_ids()) !== null) $people = array_values(array_filter($people, fn($p) => in_array((int)$p['id'], $tech, true)));
    if (!$people) return [];
    $grid = pl_grid($from, $to); $ts = ut_work_hours($from, $to); $trn = ut_training_hours($from, $to);
    $out = []; foreach ($people as $p) { $r = ut_user($p, $from, $to, $grid, $ts, $trn); unset($r['months'], $r['activities'], $r['internal'], $r['absent']); $r['n_projects'] = count($r['projects']); unset($r['projects']); $out[] = $r; }
    return $out;
}
/** Period from the request: year (default this year), or from / to. */
function ut_period(): array {
    $y = (int)($_GET['year'] ?? 0); $f = (string)($_GET['from'] ?? ''); $t = (string)($_GET['to'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) && $t >= $f && strtotime($t) - strtotime($f) <= 400 * 86400) return [$f, $t, 0];
    if ($y < 2020 || $y > 2100) $y = (int) date('Y');
    return [$y . '-01-01', $y === (int) date('Y') ? date('Y-m-d') : $y . '-12-31', $y];
}
