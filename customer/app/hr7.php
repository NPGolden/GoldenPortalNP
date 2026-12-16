<?php
/** R64-001 · personal data for HR / Owner only · Owner out of the rankings · who is online · evaluation auto-metrics (training, attendance)
 *  · evaluation policy · targets for departments and individuals.   GAS-CP-R64-001 */
declare(strict_types=1);

/* ------------------------------------------------------------------ access */
/** Personal and payroll data: HR (scope hr) and Owner (scope owner) only — plain administrators do not see them. */
/** R76-005: the personnel file (documents on the card, employment-event documents) — HR and Owner only; administrators never. */
function hr_files_can(): bool { return hr_personal_can(); }
function hr_personal_can(): bool { return is_staff() && ((function_exists('hr_only') && hr_only()) || (function_exists('hr_owner') && hr_owner())); }
/** Accounts with the Owner scope — kept out of the activity rankings, the most-active lists and the winner of the month. */
function hr_owner_ids(): array { static $c = null; if ($c === null) { try { $c = array_map('intval', array_column(all("SELECT cu.id FROM customer_users cu JOIN staff_roles r ON r.id = cu.staff_role_id WHERE r.scope = 'owner' OR LOWER(TRIM(r.name)) IN ('ceo','coo')"), 'id')); } catch (Throwable $e) { $c = []; } } return $c; }   // R77-015: the CEO role counts as Owner (rankings, winner, HR)
function hr_targets_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'hr_targets'"); } catch (Throwable $e) { $h = false; } } return $h; }

/* ------------------------------------------------------------------ who is online */
/** Online staff with the start of their current session (last successful sign-in) and the uptime. */
function online_detail(): array { return function_exists('cache_remember') ? cache_remember('online_detail', 60, 'online_detail_compute') : online_detail_compute(); }   // R69-002
function online_detail_compute(): array {
    $out = []; $on = online_users(); $L = [];
    if ($on) { try { foreach (all("SELECT user_id, MAX(created_at) s, TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) d FROM login_log WHERE user_id IN (" . implode(',', array_map(fn($o) => (int)$o['id'], $on)) . ") AND outcome = 'success' GROUP BY user_id") as $r) $L[(int)$r['user_id']] = $r; } catch (Throwable $e) {} }   // R97-147: one statement for everybody online
    foreach ($on as $o) {
        $r = $L[(int)$o['id']] ?? null; $since = $r['s'] ?? null; $up = $r['d'] ?? null;
        $o['since'] = $since; $o['uptime'] = $since ? max(0, (int)$up) : null; $out[] = $o;   // computed by the database clock, so the PHP / MySQL time-zone offset cannot creep in
    }
    return $out;
}
function fmt_uptime(?int $s): string { if ($s === null) return '—'; $h = intdiv($s, 3600); $m = intdiv($s % 3600, 60); return $h ? $h . ' h ' . sprintf('%02d', $m) . ' min' : $m . ' min'; }

/* ------------------------------------------------------------------ evaluation auto-metrics */
/** Training participation of a year, ranked among the active staff: ['score' => 1..5, 'attended', 'hours', 'rank', 'of']. */
function hr_eval_training_auto(int $pid, int $year): array {
    $out = ['score' => 3, 'attended' => 0, 'hours' => 0.0, 'rank' => null, 'of' => 0];
    if (!function_exists('hr_tr_has') || !hr_tr_has()) return $out;
    $rows = all('SELECT m.person_id, COUNT(*) n, COALESCE(SUM(tr.hours), 0) h FROM hr_training_members m JOIN hr_trainings tr ON tr.id = m.training_id JOIN hr_people p ON p.id = m.person_id WHERE m.status = "attended" AND p.is_active = 1 AND YEAR(COALESCE(tr.date_from, tr.created_at)) = ? GROUP BY m.person_id', [$year]);
    $active = count(array_filter(hr_people(false), fn($p) => $p['is_active'])); $out['of'] = $active;
    $pts = []; foreach ($rows as $r) $pts[(int)$r['person_id']] = (int)$r['n'] * 10 + (float)$r['h'];
    if (!$pts) return $out;                                                   // nobody trained this year — neutral
    $mine = $pts[$pid] ?? 0.0; $out['attended'] = (int)(array_column($rows, 'n', 'person_id')[$pid] ?? 0); $out['hours'] = (float)(array_column($rows, 'h', 'person_id')[$pid] ?? 0);
    if ($mine <= 0) { $out['score'] = 1; $out['rank'] = null; return $out; }
    $better = count(array_filter($pts, fn($v) => $v > $mine)); $out['rank'] = $better + 1; $pct = $active > 0 ? $better / $active : 0;
    $out['score'] = $pct < 0.2 ? 5 : ($pct < 0.4 ? 4 : ($pct < 0.7 ? 3 : 2));
    return $out;
}
/** Attendance consistency of a year: early leaves / late arrivals (hours), unplanned absences (days), sick days (shown, not scored), last-moment requests (asked less than 2 days ahead). */
function hr_eval_attendance_auto(int $pid, int $year): array {
    $out = ['score' => 5, 'early_h' => 0.0, 'absent_d' => 0.0, 'sick_d' => 0.0, 'late_req' => 0, 'req' => 0, 'io' => null];
    if (!function_exists('hr2_has') || !hr2_has()) return $out; $y0 = "$year-01-01"; $y1 = "$year-12-31";
    $r = one('SELECT COALESCE(SUM(CASE WHEN t.code = "EARLY" THEN r.hours END), 0) eh, COALESCE(SUM(CASE WHEN t.code IN ("UNP","ABS") THEN r.days END), 0) ad, COALESCE(SUM(CASE WHEN t.kind = "sick" THEN r.days END), 0) sd FROM hr_requests r JOIN hr_leave_types t ON t.id = r.type_id WHERE r.person_id = ? AND r.status = "approved" AND r.date_from BETWEEN ? AND ?', [$pid, $y0, $y1]) ?: [];
    $out['early_h'] = (float)($r['eh'] ?? 0); $out['absent_d'] = (float)($r['ad'] ?? 0); $out['sick_d'] = (float)($r['sd'] ?? 0);
    $l = one('SELECT COUNT(*) n, SUM(DATEDIFF(r.date_from, DATE(r.created_at)) < 2) late FROM hr_requests r JOIN hr_leave_types t ON t.id = r.type_id WHERE r.person_id = ? AND r.status IN ("approved","pending_pd","pending_mgr","pending_hr") AND t.unit = "day" AND t.hr_only = 0 AND t.kind = "leave" AND r.period_id IS NULL AND r.created_by = COALESCE(r.user_id, -1) AND r.date_from BETWEEN ? AND ?', [$pid, $y0, $y1]) ?: [];
    $out['req'] = (int)($l['n'] ?? 0); $out['late_req'] = (int)($l['late'] ?? 0);
    $pen = (int) floor($out['early_h'] / 16) + (int) floor($out['absent_d'] / 3) + (int) floor($out['late_req'] / 3);
    $out['io'] = null;   // R97-193: consistency of In / Out is part of the computed grade
    try { if (function_exists('io_year_figures') && ($pp = hr_person($pid)) && ($io = io_year_figures((int)($pp['user_id'] ?? 0), $year, $pid))) { $out['io'] = $io; $pen += (int)$io['pen']; } } catch (Throwable $e) { $out['io'] = null; }
    $out['score'] = max(1, 5 - $pen);
    return $out;
}
/** Both auto criteria for the evaluation form and the employee's page. */
function hr_eval_auto(int $pid, int $year): array { return ['training_auto' => hr_eval_training_auto($pid, $year), 'attendance_auto' => hr_eval_attendance_auto($pid, $year)]; }
function hr_eval_auto_text(string $key, array $a): string {
    if ($key === 'training_auto') return t('hr.ea_training_txt', ['n' => $a['attended'], 'h' => rtrim(rtrim(number_format((float)$a['hours'], 1, '.', ''), '0'), '.'), 'r' => $a['rank'] !== null ? $a['rank'] . ' / ' . $a['of'] : '—']);
    return t('hr.ea_attendance_txt', ['e' => rtrim(rtrim(number_format((float)$a['early_h'], 1, '.', ''), '0'), '.'), 'a' => rtrim(rtrim(number_format((float)$a['absent_d'], 1, '.', ''), '0'), '.'), 's' => rtrim(rtrim(number_format((float)$a['sick_d'], 1, '.', ''), '0'), '.'), 'l' => $a['late_req'], 'n' => $a['req']]);
}
/** The policy note HR writes (shown to every employee under "How we evaluate you"). */
function hr_eval_policy(): string { return (string)(cp_setting('hr_eval_policy') ?? ''); }

/* ------------------------------------------------------------------ targets */
const HR_TG_STATUS = ['open', 'on_track', 'at_risk', 'achieved', 'missed', 'cancelled'];
function hr_tg_pill(string $s): string { return pill(['open' => 'mute', 'on_track' => 'green', 'at_risk' => 'gold', 'achieved' => 'navy', 'missed' => 'bad', 'cancelled' => 'mute'][$s] ?? 'mute', t('hr.tg_s_' . $s)); }
/** May the current user manage targets: HR / Owner / admin for everything; a manager for his discipline(s) and his people. */
function hr_tg_can_manage(?array $tg = null): bool {
    if (!is_staff() || !hr_targets_has()) return false; if (hr_can()) return true; $me = (int)(current_user()['id'] ?? 0); if (!function_exists('hr_is_manager') || !hr_is_manager()) return false;
    if ($tg === null) return true;
    if ($tg['scope'] === 'company') return false;
    if ($tg['scope'] === 'department') return (bool) scalar('SELECT COUNT(*) FROM disciplines WHERE id = ? AND manager_user_id = ?', [(int)$tg['department_id'], $me]);
    $p = hr_person((int)$tg['person_id']); return $p && (int)(hr_manager_of($p) ?? 0) === $me;
}
function hr_targets(array $f = []): array {
    if (!hr_targets_has()) return []; $w = ['1=1']; $b = [];
    if (!empty($f['year'])) { $w[] = 't.year = ?'; $b[] = (int)$f['year']; }
    if (!empty($f['scope'])) { $w[] = 't.scope = ?'; $b[] = $f['scope']; }
    if (!empty($f['department_id'])) { $w[] = 't.department_id = ?'; $b[] = (int)$f['department_id']; }
    if (!empty($f['person_id'])) { $w[] = 't.person_id = ?'; $b[] = (int)$f['person_id']; }
    if (!empty($f['status'])) { $w[] = 't.status = ?'; $b[] = $f['status']; }
    return all('SELECT t.*, d.name AS department, p.name_en AS person, cu.full_name AS creator FROM hr_targets t LEFT JOIN disciplines d ON d.id = t.department_id LEFT JOIN hr_people p ON p.id = t.person_id LEFT JOIN customer_users cu ON cu.id = t.created_by WHERE ' . implode(' AND ', $w) . ' ORDER BY t.year DESC, FIELD(t.scope,"company","department","person"), d.name, p.name_en, t.due_date, t.id', $b);
}
function hr_target(int $id): ?array { return hr_targets_has() ? one('SELECT * FROM hr_targets WHERE id = ?', [$id]) : null; }
/** Targets a person sees on My leave: company, his department, his own. */
function hr_targets_for(array $p, int $year): array {
    if (!hr_targets_has()) return []; return all('SELECT t.*, d.name AS department FROM hr_targets t LEFT JOIN disciplines d ON d.id = t.department_id WHERE t.year = ? AND t.status <> "cancelled" AND (t.scope = "company" OR (t.scope = "department" AND t.department_id = ?) OR (t.scope = "person" AND t.person_id = ?)) ORDER BY FIELD(t.scope,"person","department","company"), t.due_date, t.id', [$year, (int)($p['department_id'] ?? 0), (int)$p['id']]);
}
function hr_target_save_from_post(): int {
    $id = (int)($_POST['id'] ?? 0); $cur = $id ? hr_target($id) : null; if ($id && !$cur) throw new RuntimeException(t('err.notfound'));
    $scope = in_array($_POST['scope'] ?? '', ['company', 'department', 'person'], true) ? $_POST['scope'] : 'department';
    $dept = $scope === 'department' ? ((int)($_POST['department_id'] ?? 0) ?: null) : null; $pid = $scope === 'person' ? ((int)($_POST['person_id'] ?? 0) ?: null) : null;
    if ($scope === 'department' && !$dept) throw new RuntimeException(t('hr.tg_need_dept')); if ($scope === 'person' && !$pid) throw new RuntimeException(t('hr.tg_need_person'));
    $draft = ['scope' => $scope, 'department_id' => $dept, 'person_id' => $pid]; if (!hr_tg_can_manage($draft) || ($cur && !hr_tg_can_manage($cur))) throw new RuntimeException(t('err.noaccess'));
    $s = fn(string $k, int $max) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max) ?: null; $title = $s('title', 160); if (!$title) throw new RuntimeException(t('hr.tg_need_title'));
    $year = (int)($_POST['year'] ?? date('Y')); if ($year < 2000 || $year > 2100) $year = (int) date('Y');
    $due = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['due_date'] ?? '')) ? $_POST['due_date'] : null; $w = min(5, max(1, (int)($_POST['weight'] ?? 1)));
    $prog = min(100, max(0, (int)($_POST['progress'] ?? ($cur['progress'] ?? 0)))); $status = in_array($_POST['status'] ?? '', HR_TG_STATUS, true) ? $_POST['status'] : ($cur['status'] ?? 'open');
    $v = [$year, $scope, $dept, $pid, $title, $s('description', 4000), $s('measure', 160), $s('target_value', 60), $s('unit', 20), $w, $due, $prog, $status, $s('result_note', 4000)];
    if ($cur) { q('UPDATE hr_targets SET year = ?, scope = ?, department_id = ?, person_id = ?, title = ?, description = ?, measure = ?, target_value = ?, unit = ?, weight = ?, due_date = ?, progress = ?, status = ?, result_note = ? WHERE id = ?', [...$v, $id]); }
    else { q('INSERT INTO hr_targets (year, scope, department_id, person_id, title, description, measure, target_value, unit, weight, due_date, progress, status, result_note, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$v, (int)(current_user()['id'] ?? 0) ?: null]); $id = (int) db()->lastInsertId(); }
    if (!$cur || (int)$cur['progress'] !== $prog || $cur['status'] !== $status) q('INSERT INTO hr_target_log (target_id, user_id, progress, status, note) VALUES (?,?,?,?,?)', [$id, (int)(current_user()['id'] ?? 0) ?: null, $prog, $status, $cur ? null : t('hr.tg_created')]);
    // notify the people concerned when a target is created
    if (!$cur && function_exists('nf_push')) { $to = []; if ($scope === 'person') { $p = hr_person($pid); if ($p && !empty($p['user_id'])) $to[] = (int)$p['user_id']; } elseif ($scope === 'department') { $to = array_map(fn($p) => (int)$p['user_id'], array_filter(hr_people(false), fn($p) => $p['is_active'] && (int)($p['department_id'] ?? 0) === $dept && !empty($p['user_id']))); } else { $to = array_map(fn($p) => (int)$p['user_id'], array_filter(hr_people(false), fn($p) => $p['is_active'] && !empty($p['user_id']))); }
        if ($to) nf_push(array_values(array_unique($to)), 'hrtg:new', 'hrtg:' . $id, t('hr.nf_tg_new', ['t' => $title, 'y' => $year]), $s('description', 4000), url('my_leave') . '#hr-targets', (int)(current_user()['id'] ?? 0) ?: null, (string)(current_user()['full_name'] ?? '')); }
    return $id;
}
/** Progress update by the person himself (own targets only) or by whoever manages the target. */
function hr_target_progress(int $id): void {
    $tg = hr_target($id); if (!$tg) throw new RuntimeException(t('err.notfound')); $me = (int)(current_user()['id'] ?? 0);
    $own = $tg['scope'] === 'person' && ($p = hr_person((int)$tg['person_id'])) && (int)($p['user_id'] ?? 0) === $me;
    if (!$own && !hr_tg_can_manage($tg)) throw new RuntimeException(t('err.noaccess'));
    $prog = min(100, max(0, (int)($_POST['progress'] ?? $tg['progress']))); $status = in_array($_POST['status'] ?? '', HR_TG_STATUS, true) ? $_POST['status'] : $tg['status'];
    if ($own && !hr_tg_can_manage($tg) && !in_array($status, ['open', 'on_track', 'at_risk'], true)) $status = $tg['status'];   // achieved / missed is the manager's word
    q('UPDATE hr_targets SET progress = ?, status = ? WHERE id = ?', [$prog, $status, $id]);
    q('INSERT INTO hr_target_log (target_id, user_id, progress, status, note) VALUES (?,?,?,?,?)', [$id, $me ?: null, $prog, $status, mb_substr(trim((string)($_POST['note'] ?? '')), 0, 600) ?: null]);
}
function hr_target_delete(int $id): void { $tg = hr_target($id); if (!$tg || !hr_tg_can_manage($tg)) throw new RuntimeException(t('err.noaccess')); q('DELETE FROM hr_target_log WHERE target_id = ?', [$id]); q('DELETE FROM hr_targets WHERE id = ?', [$id]); }
function hr_target_log(int $id): array { return hr_targets_has() ? all('SELECT l.*, cu.full_name FROM hr_target_log l LEFT JOIN customer_users cu ON cu.id = l.user_id WHERE l.target_id = ? ORDER BY l.id DESC', [$id]) : []; }
/** Achievement of a person's targets in a year (own + department), for the evaluation panel: ['n', 'achieved', 'avg_progress']. */
function hr_targets_summary(array $p, int $year): array { $t = hr_targets_for($p, $year); $n = count($t); return ['n' => $n, 'achieved' => count(array_filter($t, fn($x) => $x['status'] === 'achieved')), 'avg' => $n ? (int) round(array_sum(array_column($t, 'progress')) / $n) : 0, 'rows' => $t]; }
/** Progress bar HTML. */
function hr_tg_bar(int $pct, string $status): string { $c = $status === 'achieved' ? '#2E7D32' : ($status === 'missed' ? '#B23B3B' : ($status === 'at_risk' ? '#C9A227' : '#1F3A5F')); return '<div style="height:6px;background:rgba(127,127,127,.18);border-radius:3px;overflow:hidden;min-width:80px;"><div style="width:' . max(0, min(100, $pct)) . '%;height:100%;background:' . $c . ';"></div></div>'; }

/* ------------------------------------------------------------------ R64-002 · assistant on evaluations and targets */
/** Facts about a person for the assistant (never personal / payroll data): job, service, trainings, computed metrics, targets, last evaluation, activity rank. */
function hr_eval_ai_context(int $pid, int $year): string {
    $p = hr_person($pid); if (!$p) return ''; $L = [];
    $L[] = 'Employee: ' . $p['name_en'] . ' · ' . ($p['job_title'] ?: '—') . ' · department ' . ($p['department'] ?? '—') . ' · hired ' . ($p['hire_date'] ? fmt_date($p['hire_date']) : '—') . ' · year under evaluation ' . $year;
    if (function_exists('hr_person_trainings')) { $tr = array_filter(hr_person_trainings($pid), fn($m) => (int) substr((string)($m['date_from'] ?? ''), 0, 4) === $year); $L[] = 'Trainings ' . $year . ': ' . ($tr ? implode('; ', array_map(fn($m) => $m['title'] . ' (' . t('hr.tm_' . $m['status']) . ($m['score'] ? ', ' . $m['score'] : '') . ($m['cert_no'] ? ', cert ' . $m['cert_no'] : '') . ')', $tr)) : 'none'); }
    foreach (hr_eval_auto($pid, $year) as $k => $a) $L[] = t('hr.ec_' . $k) . ' (computed ' . $a['score'] . '/5): ' . hr_eval_auto_text($k, $a);
    if (hr_targets_has()) { $tg = hr_targets_for($p, $year); $L[] = 'Targets ' . $year . ': ' . ($tg ? implode('; ', array_map(fn($t) => '[' . t('hr.tg_sc_' . $t['scope']) . '] ' . $t['title'] . ' — ' . ($t['measure'] ?: '') . ($t['target_value'] ? ' → ' . $t['target_value'] . ' ' . $t['unit'] : '') . ' · ' . (int)$t['progress'] . ' % · ' . t('hr.tg_s_' . $t['status']) . ($t['result_note'] ? ' · ' . $t['result_note'] : ''), $tg)) : 'none'); }
    if (function_exists('hr_evaluation')) { $prev = hr_evaluation($pid, $year - 1); if ($prev) $L[] = 'Previous evaluation ' . ($year - 1) . ': overall ' . $prev['overall'] . '/5 · scores ' . json_encode(array_filter($prev['sc'], fn($k) => !str_starts_with((string) $k, 'as_'), ARRAY_FILTER_USE_KEY))   /* R97-063: assessment results are never sent to the assistant */ . ($prev['improvements'] ? ' · areas to improve: ' . $prev['improvements'] : '') . ($prev['goals'] ? ' · goals set: ' . $prev['goals'] : '') . ($prev['training_needs'] ? ' · training needs: ' . $prev['training_needs'] : ''); }
    if (function_exists('act_top') && !empty($p['user_id'])) { $top = act_top("$year-01-01", "$year-12-31", 200); foreach ($top as $i => $r) if ((int)$r['uid'] === (int)$p['user_id']) { $L[] = 'Portal activity ' . $year . ': rank ' . ($i + 1) . ' of ' . count($top) . ' · score ' . $r['score'] . ' · timesheet hours ' . $r['hours'] . ' · ' . implode(', ', array_map(fn($k, $v) => t($k) . ' ' . $v, array_keys($r['parts']), $r['parts'])); break; } }
    try { if (function_exists('soc_has') && soc_has()) { $k = (int) scalar('SELECT COUNT(*) FROM soc_kudos WHERE to_user_id = ? AND YEAR(created_at) = ?', [(int)($p['user_id'] ?? 0), $year]); $L[] = 'Kudos received ' . $year . ': ' . $k; } } catch (Throwable $e) {}
    if (hr_eval_policy() !== '') $L[] = 'Company evaluation note: ' . hr_eval_policy();
    return implode("\n", $L);
}
function hr_eval_ai_fields(?array $cur): array {
    $f = []; $opt = []; for ($i = 1; $i <= 5; $i++) $opt[] = ['value' => (string)$i, 'label' => (string)$i];
    foreach (HR_EVAL_CRITERIA as $c) $f[] = ['name' => 'sc_' . $c, 'label' => t('hr.ec_' . $c) . ' — ' . t('hr.ecd_' . $c), 'type' => 'select', 'options' => $opt, 'value' => (string)($cur['sc'][$c] ?? '')];
    foreach (['strengths', 'improvements', 'goals', 'training_needs', 'comments'] as $k) $f[] = ['name' => $k, 'label' => t('hr.ev_' . $k), 'type' => 'textarea', 'value' => (string)($cur[$k] ?? '')];
    return $f;
}
/** Draft the evaluation (scores + texts) from the facts; the suggestion is kept in the session and pre-fills the form. */
function hr_eval_ai_draft(int $pid, int $year, string $brief): array {
    $p = hr_person($pid); if (!$p) throw new RuntimeException(t('err.notfound')); $isMgr = (int)(hr_manager_of($p) ?? 0) === (int)(current_user()['id'] ?? 0); if (!hr_can() && !$isMgr) throw new RuntimeException(t('err.noaccess'));
    $cur = function_exists('hr_evaluation') ? hr_evaluation($pid, $year) : null;
    $prompt = ($brief !== '' ? $brief . "\n" : '') . "Draft the annual evaluation of this employee from the facts below. Score each criterion 1–5 (3 = meets expectations; use 5 only for documented outstanding facts; when the facts say nothing about a criterion, propose 3 and say so in notes). Write strengths, areas to improve, goals for next year (3 SMART goals) and training needs in short sentences, British English, no names of other colleagues.\n" . hr_eval_ai_context($pid, $year);
    $r = ai_run('fill', ['title' => t('hr.ev_form') . ' · ' . $p['name_en'] . ' · ' . $year, 'headline' => t('hr.ev_how_lede'), 'fields' => hr_eval_ai_fields($cur)], $prompt, null, 'hr_eval');
    if ($r['ok']) { $sc = []; foreach (HR_EVAL_CRITERIA as $c) { $v = (int)($r['fields']['sc_' . $c] ?? 0); if ($v >= 1 && $v <= 5) $sc[$c] = $v; } $_SESSION['hr_ev_ai'][$pid . '-' . $year] = ['sc' => $sc, 'texts' => array_intersect_key($r['fields'], array_flip(['strengths', 'improvements', 'goals', 'training_needs', 'comments'])), 'notes' => (string)($r['notes'] ?? ''), 'at' => time()]; }
    return $r;
}
/** Free question about the person's year (manager / HR). */
function hr_eval_ai_ask(int $pid, int $year, string $q): array {
    $p = hr_person($pid); if (!$p) throw new RuntimeException(t('err.notfound')); $isMgr = (int)(hr_manager_of($p) ?? 0) === (int)(current_user()['id'] ?? 0); if (!hr_can() && !$isMgr) throw new RuntimeException(t('err.noaccess'));
    return ai_run('ask', ['title' => t('hr.ev_form') . ' · ' . $p['name_en'] . ' · ' . $year, 'headline' => hr_eval_ai_context($pid, $year)], $q, null, 'hr_eval');
}
/** Propose targets for a department or a person; parsed into rows the page can add with one click. */
function hr_targets_ai_suggest(string $scope, int $deptId, int $pid, int $year, string $brief): array {
    $draft = ['scope' => $scope, 'department_id' => $deptId ?: null, 'person_id' => $pid ?: null]; if (!hr_tg_can_manage($draft)) throw new RuntimeException(t('err.noaccess'));
    $L = []; $who = t('hr.tg_sc_company');
    if ($scope === 'department') { $d = null; foreach (hr_departments(false) as $x) if ((int)$x['id'] === $deptId) $d = $x; $who = 'department ' . ($d['name'] ?? $deptId); $pp = array_values(array_filter(hr_people(false), fn($p) => $p['is_active'] && (int)($p['department_id'] ?? 0) === $deptId)); $L[] = 'Department: ' . ($d['name'] ?? '—') . ' · head ' . ($d['head_name'] ?? '—') . ' · ' . count($pp) . ' people: ' . implode(', ', array_map(fn($p) => $p['name_en'] . ($p['job_title'] ? ' (' . $p['job_title'] . ')' : ''), array_slice($pp, 0, 40))); }
    elseif ($scope === 'person') { $who = 'person'; $L[] = hr_eval_ai_context($pid, $year - 1); $L[] = hr_eval_ai_context($pid, $year); }
    $prevT = hr_targets(['year' => $year - 1] + ($scope === 'department' ? ['department_id' => $deptId] : ($scope === 'person' ? ['person_id' => $pid] : ['scope' => 'company'])));
    if ($prevT) $L[] = 'Targets of ' . ($year - 1) . ' and their result: ' . implode('; ', array_map(fn($t) => $t['title'] . ' (' . (int)$t['progress'] . ' %, ' . t('hr.tg_s_' . $t['status']) . ($t['result_note'] ? ', ' . $t['result_note'] : '') . ')', $prevT));
    $curT = hr_targets(['year' => $year] + ($scope === 'department' ? ['department_id' => $deptId] : ($scope === 'person' ? ['person_id' => $pid] : ['scope' => 'company'])));
    if ($curT) $L[] = 'Targets already set for ' . $year . ' (do not repeat): ' . implode('; ', array_column($curT, 'title'));
    if (hr_eval_policy() !== '') $L[] = 'Company evaluation note: ' . hr_eval_policy();
    $prompt = ($brief !== '' ? $brief . "\n" : '') . "Propose 4 to 6 SMART targets for {$year} for this {$who} of a marine electrical / automation / navigation integrator (projects on superyachts and ships, service, engineering, production, sales). Each target measurable, with a due date inside {$year}, weight 1–5. Answer ONLY a JSON object {\"targets\": [{\"title\": \"…\", \"measure\": \"how it is measured\", \"target_value\": \"…\", \"unit\": \"…\", \"due_date\": \"yyyy-mm-dd\", \"weight\": 3, \"description\": \"one or two sentences\"}, …]}.\n" . implode("\n", $L);
    $r = ai_run('ask', ['title' => t('hr.targets') . ' · ' . $year, 'headline' => $who], $prompt, null, 'hr_targets');
    if ($r['ok']) { $j = ai_json($r['text']); $rows = []; foreach ((array)($j['targets'] ?? []) as $t) { if (!is_array($t) || trim((string)($t['title'] ?? '')) === '') continue; $rows[] = ['title' => mb_substr(trim((string)$t['title']), 0, 160), 'measure' => mb_substr(trim((string)($t['measure'] ?? '')), 0, 160), 'target_value' => mb_substr(trim((string)($t['target_value'] ?? '')), 0, 60), 'unit' => mb_substr(trim((string)($t['unit'] ?? '')), 0, 20), 'due_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($t['due_date'] ?? '')) ? $t['due_date'] : '', 'weight' => min(5, max(1, (int)($t['weight'] ?? 3))), 'description' => mb_substr(trim((string)($t['description'] ?? '')), 0, 4000)]; } $r['rows'] = $rows; }
    return $r;
}

/* ------------------------------------------------------------------ R64-005 · delete a portal account that never did anything */
/** Records that keep an account alive: [label => count]. Only an account with none can be deleted; otherwise deactivate. */
function cu_account_refs(int $uid): array {
    $checks = [
        'tickets' => 'SELECT COUNT(*) FROM tickets WHERE created_by = ? OR assigned_to = ?', 'ticket comments' => 'SELECT COUNT(*) FROM ticket_comments WHERE user_id = ? OR 0 = ?',
        'timesheets' => 'SELECT COUNT(*) FROM timesheets WHERE user_id = ? OR 0 = ?', 'planning' => 'SELECT COUNT(*) FROM plan_entries WHERE user_id = ? OR created_by = ?',
        'offers' => 'SELECT COUNT(*) FROM offers WHERE created_by = ? OR 0 = ?', 'service reports' => 'SELECT COUNT(*) FROM fsr_reports WHERE created_by = ? OR submitted_by = ?',
        'inspection reports' => 'SELECT COUNT(*) FROM isr_reports WHERE created_by = ? OR submitted_by = ?', 'production orders' => 'SELECT COUNT(*) FROM production_orders WHERE created_by = ? OR manager_user_id = ?',
        'employee card' => 'SELECT COUNT(*) FROM hr_people WHERE user_id = ? OR 0 = ?', 'HR requests' => 'SELECT COUNT(*) FROM hr_requests WHERE user_id = ? OR created_by = ?',
        'approvals' => 'SELECT COUNT(*) FROM hr_requests WHERE manager_user_id = ? OR hr_user_id = ?', 'manages people' => 'SELECT COUNT(*) FROM customer_users WHERE manager_user_id = ? OR 0 = ?',
        'manages disciplines' => 'SELECT COUNT(*) FROM disciplines WHERE manager_user_id = ? OR 0 = ?', 'portal requests' => 'SELECT COUNT(*) FROM cp_requests WHERE user_id = ? OR 0 = ?',
        'Q&A' => 'SELECT COUNT(*) FROM kb_questions WHERE author_id = ? OR 0 = ?', 'Q&A answers' => 'SELECT COUNT(*) FROM kb_answers WHERE author_id = ? OR 0 = ?',
        'equipment' => 'SELECT COUNT(*) FROM equipment WHERE created_by = ? OR 0 = ?', 'accounting' => 'SELECT COUNT(*) FROM acc_reports WHERE created_by = ? OR 0 = ?',
        'community' => 'SELECT COUNT(*) FROM soc_posts WHERE user_id = ? OR 0 = ?', 'kudos' => 'SELECT COUNT(*) FROM soc_kudos WHERE from_user_id = ? OR to_user_id = ?',
        'sign-ins' => "SELECT COUNT(*) FROM login_log WHERE user_id = ? AND outcome = 'success' AND 0 = ?",
    ];
    $out = []; foreach ($checks as $k => $sql) { try { $n = (int) scalar($sql, [$uid, $uid]); if ($n) $out[$k] = $n; } catch (Throwable $e) {} }
    return $out;
}
/** R97-423: the same places as cu_account_refs(), as [table, column] — used only to answer «has this account any record?» for all the accounts of a list page
 *  in one statement. Keep in step with cu_account_refs(); the deletion itself is still decided by cu_account_refs() (cu_account_delete()). */
const CU_REF_PLACES = [
    ['tickets', 'created_by'], ['tickets', 'assigned_to'], ['ticket_comments', 'user_id'], ['timesheets', 'user_id'], ['plan_entries', 'user_id'], ['plan_entries', 'created_by'],
    ['offers', 'created_by'], ['fsr_reports', 'created_by'], ['fsr_reports', 'submitted_by'], ['isr_reports', 'created_by'], ['isr_reports', 'submitted_by'],
    ['production_orders', 'created_by'], ['production_orders', 'manager_user_id'], ['hr_people', 'user_id'], ['hr_requests', 'user_id'], ['hr_requests', 'created_by'],
    ['hr_requests', 'manager_user_id'], ['hr_requests', 'hr_user_id'], ['customer_users', 'manager_user_id'], ['disciplines', 'manager_user_id'], ['cp_requests', 'user_id'],
    ['kb_questions', 'author_id'], ['kb_answers', 'author_id'], ['equipment', 'created_by'], ['acc_reports', 'created_by'], ['soc_posts', 'user_id'], ['soc_kudos', 'from_user_id'], ['soc_kudos', 'to_user_id'],
];
function cu_account_refs_prime(array $uids): void {
    $ids = array_values(array_unique(array_filter(array_map('intval', $uids)))); if (!$ids) return; $in = implode(',', $ids); $parts = [];
    foreach (CU_REF_PLACES as [$tb, $col]) $parts[] = "SELECT {$col} AS u FROM {$tb} WHERE {$col} IN ({$in})";
    try { $has = array_fill_keys($ids, false); foreach (all(implode(' UNION ', $parts)) as $r) $has[(int)$r['u']] = true; foreach ($has as $i => $v) $GLOBALS['cu_refs_any'][$i] = $v; }
    catch (Throwable $e) { /* a module of the list is not installed on this portal: each account is asked as before */ }
}
/** Has the account any record that keeps it alive? From the batch of the page when primed, else cu_account_refs(). */
function cu_account_has_refs(int $uid): bool { return isset($GLOBALS['cu_refs_any'][$uid]) ? (bool)$GLOBALS['cu_refs_any'][$uid] : (bool) cu_account_refs($uid); }
/** Delete an account that has no history at all (created by mistake); everything else is deactivated, never deleted. */
function cu_account_delete(int $uid): void {
    $me = require_mgmt(); if ($uid === (int)$me['id']) throw new RuntimeException(t('err.noaccess'));   // R78-001
    $u = one('SELECT id, email, full_name FROM customer_users WHERE id = ?', [$uid]); if (!$u) throw new RuntimeException(t('err.notfound'));
    $refs = cu_account_refs($uid); if ($refs) throw new RuntimeException(t('au.delete_refs', ['l' => implode(', ', array_map(fn($k, $n) => $k . ' ' . $n, array_keys($refs), $refs))]));
    foreach (['notifications' => 'user_id', 'mob_devices' => 'user_id', 'mob_refresh_tokens' => 'user_id', 'login_log' => 'user_id', 'ai_log' => 'user_id', 'sales_targets' => 'user_id', 'hr_entitlements' => 'user_id'] as $t => $c) { try { q("DELETE FROM `$t` WHERE `$c` = ?", [$uid]); } catch (Throwable $e) {} }
    q('DELETE FROM customer_users WHERE id = ?', [$uid]);
    try { if (function_exists('login_log')) login_log((int)$me['id'], 'deleted:' . $u['email'], 'logout'); } catch (Throwable $e) {}
}

/* ------------------------------------------------------------------ R64-007 · merge two disciplines (duplicates from imports) */
/** Move everything that points at discipline $from to $into, then delete $from: employee cards, portal accounts, targets, leave periods / trainings targeted by discipline, planning import rows, engineering map, rates stay with $into. */
function disc_merge(int $from, int $into): array {
    require_cp_admin(); if ($from <= 0 || $into <= 0 || $from === $into) throw new RuntimeException(t('disc.merge_same'));
    $a = one('SELECT * FROM disciplines WHERE id = ?', [$from]); $b = one('SELECT * FROM disciplines WHERE id = ?', [$into]); if (!$a || !$b) throw new RuntimeException(t('err.notfound'));
    db()->beginTransaction();
    try {
        $people = 0; $accounts = 0;
        try { $people = (int) q('UPDATE hr_people SET department_id = ? WHERE department_id = ?', [$into, $from])->rowCount(); } catch (Throwable $e) {}
        $accounts = (int) q('UPDATE customer_users SET discipline_id = ? WHERE discipline_id = ?', [$into, $from])->rowCount();
        foreach (['hr_targets' => 'department_id', 'sp_team' => 'discipline_id', 'eng_sections_map' => 'discipline_id', 'timesheets' => 'discipline_id', 'plan_entries' => 'discipline_id', 'tasks' => 'discipline_id'] as $t => $c) { try { q("UPDATE `$t` SET `$c` = ? WHERE `$c` = ?", [$into, $from]); } catch (Throwable $e) {} }
        foreach (['hr_leave_periods', 'hr_trainings'] as $t) { try { foreach (all("SELECT id, target_ids FROM `$t` WHERE target = 'disciplines' AND FIND_IN_SET(?, target_ids)", [$from]) as $r) { $ids = array_unique(array_map(fn($x) => (int)$x === $from ? $into : (int)$x, array_filter(explode(',', (string)$r['target_ids'])))); q("UPDATE `$t` SET target_ids = ? WHERE id = ?", [implode(',', $ids), (int)$r['id']]); } } catch (Throwable $e) {} }
        if (empty($b['manager_user_id']) && !empty($a['manager_user_id'])) q('UPDATE disciplines SET manager_user_id = ? WHERE id = ?', [(int)$a['manager_user_id'], $into]);
        q('DELETE FROM disciplines WHERE id = ?', [$from]);
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    try { if (function_exists('hr_audit')) hr_audit(0, 'discipline', 'merge', $a['name'], $b['name'], null); } catch (Throwable $e) {}
    return ['people' => $people, 'accounts' => $accounts, 'into' => $b['name'], 'from' => $a['name']];
}
/** Loose department match for imports: case-insensitive, accents and the words department / dept / τμήμα ignored. */
function disc_norm(string $s): string { $s = mb_strtolower(trim($s)); $s = strtr($s, ['ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ώ' => 'ω', 'ϊ' => 'ι', 'ϋ' => 'υ']); $s = preg_replace('/\b(department|dept\.?|τμήμα|τμημα|section|group)\b/u', '', $s); return trim(preg_replace('/[\s\-_\/]+/u', ' ', (string)$s)); }

