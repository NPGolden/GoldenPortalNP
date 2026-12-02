<?php
/**
 * HR — onboarding and leaving checklist across departments.   GAS-CP-R97-321 (v1.294.0)
 *
 * One checklist per new person, started when the employment offer is accepted (or by HR on the card): lines for HR, IT, the CEO,
 * the Warehouse, QHSE, the head of the department and the employee, taken from the templates of «Everybody» plus those of the
 * discipline, each with a due date counted from the first day. Every department sees and ticks its own lines; lines the portal
 * can read from its own data tick themselves. The same engine runs in reverse when a person leaves (kind «off»).
 *   hr_ob_tpl (templates) · hr_ob_runs (one checklist of one person) · hr_ob_lines
 * A department sees the name, the discipline and the first day of the person and its own lines — nothing else of the card.
 * Clothing sizes (hr_people.size_*) are shown to HR, the Warehouse and QHSE only. Nothing of this module is sent to the assistant.
 */
declare(strict_types=1);

const HRO_DEPTS = ['hr', 'it', 'ceo', 'wh', 'qhse', 'head', 'emp'];
const HRO_KINDS = ['on', 'off'];
const HRO_AUTO  = ['on'  => ['employment', 'account', 'jd_assigned', 'jd_ack', 'training', 'weeks', 'planning', 'eq_it', 'eq_clothes', 'eq_tools', 'eq_ppe', 'eq_accept'],
                   'off' => ['end', 'account_closed', 'eq_it_back', 'eq_wh_back', 'eq_ppe_back', 'eq_return']];
const HRO_SIZE_RE = '/^[\p{L}\p{N} .,\/-]{0,12}$/u';

function hro_has(): bool { static $h = null; if ($h === null) { try { $h = function_exists('hr2_has') && hr2_has() && (bool) scalar("SHOW TABLES LIKE 'hr_ob_runs'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** HR, the owner and the General Manager start, change and follow every checklist. */
function hro_manage(): bool { return hro_has() && is_staff() && function_exists('hr_can') && hr_can(); }
function hro_me(): int { return (int)(current_user()['id'] ?? 0); }
function hro_dept_label(string $d): string { return t('hro.d_' . $d); }
function hro_dept_icon(string $d): string { return ['hr' => '👥', 'it' => '💻', 'ceo' => '🏛', 'wh' => '📦', 'qhse' => '🦺', 'head' => '🧭', 'emp' => '🙋'][$d] ?? '•'; }

/** A person read fresh (the cached list of people may be older than a card made in this request). */
function hro_person(int $pid): ?array {
    try { return one('SELECT p.*, cu.full_name AS account_name, cu.is_active AS account_active, d.name AS department FROM hr_people p LEFT JOIN customer_users cu ON cu.id = p.user_id LEFT JOIN disciplines d ON d.id = p.department_id WHERE p.id = ?', [$pid]) ?: null; } catch (Throwable $e) { return null; }
}
/** Head of department of a person (R97-322): the personal manager of the account when one is set (Settings › Portal accounts), otherwise the manager of the discipline (Settings › Disciplines) — the same rule as for timesheets. */
function hro_head_uid(int $pid, int $disc): int {
    try { $m = (int) scalar('SELECT cu.manager_user_id FROM hr_people p JOIN customer_users cu ON cu.id = p.user_id WHERE p.id = ?', [$pid]); if ($m) return $m; return $disc ? (int) scalar('SELECT manager_user_id FROM disciplines WHERE id = ?', [$disc]) : 0; } catch (Throwable $e) { return 0; }
}
/** The accounts that receive and may tick the lines of a department, for one checklist. */
function hro_dept_uids(string $dept, array $run): array {
    $ids = [];
    try {
        if ($dept === 'hr') $ids = array_column(all("SELECT cu.id FROM customer_users cu JOIN staff_roles r ON r.id = cu.staff_role_id WHERE r.scope = 'hr' AND cu.is_active = 1"), 'id');
        elseif ($dept === 'it') $ids = function_exists('ism_team') ? ism_team() : [];
        elseif ($dept === 'ceo') $ids = function_exists('hr_owner_ids') ? hr_owner_ids() : [];
        elseif ($dept === 'wh') $ids = array_column(all("SELECT id FROM customer_users WHERE can_warehouse = 1 AND is_active = 1 AND role IN ('staff','admin')"), 'id');
        elseif ($dept === 'qhse') $ids = array_merge(function_exists('qh_team') ? qh_team() : [], array_column(all("SELECT cu.id FROM customer_users cu JOIN staff_roles r ON r.id = cu.staff_role_id WHERE cu.is_active = 1 AND LOWER(r.name) LIKE '%qhse%'"), 'id'));
        elseif ($dept === 'head') { $h = hro_head_uid((int)($run['person_id'] ?? 0), (int)($run['discipline_id'] ?? 0)); if ($h) $ids = [$h]; }
        elseif ($dept === 'emp') { $u = (int) scalar('SELECT user_id FROM hr_people WHERE id = ?', [(int)($run['person_id'] ?? 0)]); if ($u) $ids = [$u]; }
    } catch (Throwable $e) { $ids = []; }
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); if (!$ids) return [];
    try { return array_map('intval', array_column(all('SELECT id FROM customer_users WHERE is_active = 1 AND id IN (' . implode(',', $ids) . ')'), 'id')); } catch (Throwable $e) { return []; }
}
/** The departments the signed-in person belongs to, whatever the checklist (head and employee depend on the checklist and are tested per line). */
function hro_my_depts(): array {
    static $c = null; if ($c !== null) return $c; $c = []; if (!hro_has() || !is_staff()) return $c; $me = hro_me();
    foreach (['hr', 'it', 'ceo', 'wh', 'qhse'] as $d) if (in_array($me, hro_dept_uids($d, []), true)) $c[] = $d;
    return $c;
}
function hro_line_mine(array $l): bool {
    $me = hro_me(); if (!$me) return false; if (in_array($l['dept'], hro_my_depts(), true)) return true; if ($l['dept'] === 'hr' && hro_manage()) return true;
    if ($l['dept'] === 'head') return hro_head_uid((int)$l['person_id'], (int)$l['discipline_id']) === $me;
    if ($l['dept'] === 'emp') return (int) scalar('SELECT user_id FROM hr_people WHERE id = ?', [(int)$l['person_id']]) === $me;
    return false;
}

/* ------------------------------------------------------------------ templates */
function hro_tpls(string $kind = 'on', ?int $disc = null, bool $activeOnly = false): array {
    if (!hro_has()) return []; $w = 't.kind = ?'; $a = [$kind]; if ($disc !== null) { $w .= ' AND t.discipline_id = ?'; $a[] = $disc; } if ($activeOnly) $w .= ' AND t.is_active = 1';
    return all("SELECT t.*, d.name AS discipline FROM hr_ob_tpl t LEFT JOIN disciplines d ON d.id = t.discipline_id WHERE {$w} ORDER BY t.discipline_id > 0, d.name, FIELD(t.dept,'hr','it','ceo','wh','qhse','head','emp'), t.sort_order, t.id", $a);
}
function hro_tpl_save_from_post(): void {
    if (!hro_manage()) throw new RuntimeException(t('err.noaccess'));
    $id = (int)($_POST['tpl_id'] ?? 0); $kind = in_array($_POST['kind'] ?? '', HRO_KINDS, true) ? (string)$_POST['kind'] : 'on'; $dept = (string)($_POST['dept'] ?? '');
    $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200); if ($title === '' || !in_array($dept, HRO_DEPTS, true)) throw new RuntimeException(t('hro.e_line'));
    $auto = (string)($_POST['auto_key'] ?? ''); if (!in_array($auto, HRO_AUTO[$kind], true)) $auto = '';
    $v = [$kind, max(0, (int)($_POST['discipline_id'] ?? 0)), $dept, $title, max(-90, min(180, (int)($_POST['due_days'] ?? 0))), $auto ?: null, empty($_POST['for_ext']) ? 0 : 1, (int)($_POST['sort_order'] ?? 0), empty($_POST['is_active']) && $id ? 0 : 1];
    if ($id) q('UPDATE hr_ob_tpl SET kind = ?, discipline_id = ?, dept = ?, title = ?, due_days = ?, auto_key = ?, for_ext = ?, sort_order = ?, is_active = ? WHERE id = ?', array_merge($v, [$id]));
    else { if (!$v[7]) $v[7] = 10 + (int) scalar('SELECT COALESCE(MAX(sort_order), 0) FROM hr_ob_tpl WHERE kind = ? AND dept = ?', [$kind, $dept]); q('INSERT INTO hr_ob_tpl (kind, discipline_id, dept, title, due_days, auto_key, for_ext, sort_order, is_active) VALUES (?,?,?,?,?,?,?,?,?)', $v); }
}
function hro_tpl_delete_from_post(): void { if (!hro_manage()) throw new RuntimeException(t('err.noaccess')); q('DELETE FROM hr_ob_tpl WHERE id = ?', [(int)($_POST['tpl_id'] ?? 0)]); }

/* ------------------------------------------------------------------ checklists */
function hro_run(int $id): ?array {
    if (!hro_has()) return null;
    return one('SELECT r.*, p.name_en, p.user_id, p.size_top, p.size_trousers, p.size_shoes, d.name AS discipline, sb.full_name AS started_name FROM hr_ob_runs r JOIN hr_people p ON p.id = r.person_id LEFT JOIN disciplines d ON d.id = r.discipline_id LEFT JOIN customer_users sb ON sb.id = r.started_by WHERE r.id = ?', [$id]) ?: null;
}
function hro_open_run(int $pid, string $kind): ?array { if (!hro_has()) return null; $id = (int) scalar("SELECT id FROM hr_ob_runs WHERE person_id = ? AND kind = ? AND status = 'open' ORDER BY id DESC LIMIT 1", [$pid, $kind]); return $id ? hro_run($id) : null; }
function hro_last_run(int $pid, string $kind): ?array { if (!hro_has()) return null; $id = (int) scalar("SELECT id FROM hr_ob_runs WHERE person_id = ? AND kind = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [$pid, $kind]); return $id ? hro_run($id) : null; }
function hro_lines(int $runId): array { return all("SELECT l.*, cu.full_name AS done_name FROM hr_ob_lines l LEFT JOIN customer_users cu ON cu.id = l.done_by WHERE l.run_id = ? ORDER BY FIELD(l.dept,'hr','it','ceo','wh','qhse','head','emp'), l.sort_order, l.id", [$runId]); }
function hro_progress(array $lines): array { $a = array_filter($lines, fn($l) => $l['status'] !== 'na'); $d = count(array_filter($a, fn($l) => $l['status'] === 'done')); $late = count(array_filter($a, fn($l) => $l['status'] === 'todo' && $l['due_date'] && $l['due_date'] < date('Y-m-d'))); return ['done' => $d, 'total' => count($a), 'late' => $late, 'complete' => $a && $d === count($a)]; }
/** A date moved by working days (Mon–Fri): the due dates of a checklist are counted in working days. */
function hro_shift(string $day, int $n): string { $t = strtotime($day); $step = $n < 0 ? -1 : 1; for ($i = abs($n); $i > 0;) { $t += $step * 86400; if ((int)date('N', $t) < 6) $i--; } return date('Y-m-d', $t); }

/** Start a checklist. One open checklist per person and kind. Returns the id (0 when one is open already). */
function hro_start(int $pid, string $kind, int $disc, string $day, bool $ext, string $source = 'hr'): int {
    if (!hro_has() || !in_array($kind, HRO_KINDS, true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) throw new RuntimeException(t('pl.bad_dates'));
    $p = hro_person($pid); if (!$p) throw new RuntimeException(t('err.notfound')); if (hro_open_run($pid, $kind)) return 0;
    $rows = array_values(array_filter(hro_tpls($kind, null, true), fn($t) => ((int)$t['discipline_id'] === 0 || (int)$t['discipline_id'] === $disc) && (!$ext || (int)$t['for_ext'] === 1)));
    if (!$rows) throw new RuntimeException(t('hro.e_no_tpl'));
    q('INSERT INTO hr_ob_runs (person_id, kind, discipline_id, first_day, is_ext, source, started_by) VALUES (?,?,?,?,?,?,?)', [$pid, $kind, $disc, $day, $ext ? 1 : 0, $source, hro_me() ?: null]); $rid = (int) db()->lastInsertId();
    foreach ($rows as $i => $t) q('INSERT INTO hr_ob_lines (run_id, dept, title, due_date, auto_key, sort_order) VALUES (?,?,?,?,?,?)', [$rid, (string)$t['dept'], (string)$t['title'], hro_shift($day, (int)$t['due_days']), $t['auto_key'] ?: null, ($i + 1) * 10]);
    if (function_exists('hr_audit')) { try { hr_audit($pid, 'onboarding', t('hro.k_' . $kind), null, fmt_date($day) . ' · ' . count($rows) . ' ' . t('hro.lines'), $source); } catch (Throwable $e) {} }
    hro_refresh($rid); hro_notify_start($rid);
    return $rid;
}
/** Tell every department that has open lines, once per checklist. Counts and the name only. */
function hro_notify_start(int $rid): void {
    if (!function_exists('nf_push')) return; $r = hro_run($rid); if (!$r) return; $by = []; foreach (hro_lines($rid) as $l) if ($l['status'] === 'todo') $by[$l['dept']] = ($by[$l['dept']] ?? 0) + 1;
    $me = hro_me() ?: null; $meName = $me ? (string)(current_user()['full_name'] ?? '') : null;
    foreach ($by as $dept => $n) { $to = hro_dept_uids($dept, $r); if (!$to) continue;
        try { nf_push($to, 'hro', 'hro:start:' . $rid . ':' . $dept, hro_dept_icon($dept) . ' ' . t('hro.nf_start_' . $r['kind'], ['u' => (string)$r['name_en'], 'd' => fmt_date((string)$r['first_day'])]), t('hro.nf_lines', ['n' => $n, 'dept' => hro_dept_label($dept)]), url('hr_onboarding', ['tab' => 'mine']), $me, $meName); } catch (Throwable $e) {} }
}
/** What the portal can read by itself about a person, per automatic key (true = done). */
function hro_auto_state(array $r): array {
    $pid = (int)$r['person_id']; $p = hro_person($pid) ?: []; $uid = (int)($p['user_id'] ?? 0); $S = [];
    $cnt = function (array $cats, array $st) use ($pid): int { try { return (int) scalar('SELECT COUNT(*) FROM hr_eq_items WHERE person_id = ? AND category IN (' . implode(',', array_fill(0, count($cats), '?')) . ') AND status IN (' . implode(',', array_fill(0, count($st), '?')) . ')', array_merge([$pid], $cats, $st)); } catch (Throwable $e) { return 0; } };
    $given = fn(array $cats) => $cnt($cats, ['held']) > 0 && $cnt($cats, ['draft', 'pending']) === 0; $back = fn(array $cats) => $cnt($cats, ['draft', 'pending', 'held', 'missing']) === 0;
    $all = ['instrument', 'tool', 'it', 'phone', 'clothes', 'ppe', 'access', 'vehicle', 'docs', 'other']; $try = function (callable $f): bool { try { return (bool) $f(); } catch (Throwable $e) { return false; } };
    if ($r['kind'] === 'on') {
        $S['employment'] = $try(fn() => scalar("SELECT COUNT(*) FROM hr_employments WHERE person_id = ? AND kind IN ('hire','rehire')", [$pid]));
        $S['account'] = $uid > 0 && !empty($p['account_active']);
        $S['jd_assigned'] = (int)($p['jd_id'] ?? 0) > 0;
        $S['jd_ack'] = (int)($p['jd_id'] ?? 0) > 0 && $try(fn() => scalar('SELECT COUNT(*) FROM hr_jd_acks WHERE jd_id = ? AND person_id = ?', [(int)$p['jd_id'], $pid]));
        $S['training'] = $try(fn() => scalar("SELECT COUNT(*) FROM hr_training_members m JOIN hr_trainings tr ON tr.id = m.training_id WHERE m.person_id = ? AND tr.kind = 'introductory' AND m.status IN ('applied','approved','attended')", [$pid]));
        $S['weeks'] = $uid > 0 && $try(fn() => scalar('SELECT COUNT(*) FROM soc_onboard WHERE user_id = ?', [$uid]));
        $S['planning'] = $uid > 0 && $try(fn() => scalar('SELECT COUNT(*) FROM plan_entries WHERE user_id = ? AND plan_date >= ?', [$uid, (string)$r['first_day']]));
        $S['eq_it'] = $given(['it', 'phone']); $S['eq_clothes'] = $given(['clothes']); $S['eq_tools'] = $given(['tool', 'instrument']); $S['eq_ppe'] = $given(['ppe']); $S['eq_accept'] = $given($all);
    } else {
        $S['end'] = $try(fn() => scalar("SELECT COUNT(*) FROM hr_employments WHERE person_id = ? AND kind = 'end'", [$pid]));
        $S['account_closed'] = !$uid || empty($p['account_active']);
        $S['eq_it_back'] = $back(['it', 'phone']); $S['eq_wh_back'] = $back(['tool', 'instrument', 'clothes']); $S['eq_ppe_back'] = $back(['ppe']); $S['eq_return'] = $back($all);
    }
    return $S;
}
/** Tick the lines the portal can read; close the checklist when nothing is left. Returns the number of lines ticked now. */
function hro_refresh(int $rid): int {
    $r = hro_run($rid); if (!$r || $r['status'] !== 'open') return 0; $S = null; $n = 0;
    foreach (hro_lines($rid) as $l) { if ($l['status'] !== 'todo' || !$l['auto_key']) continue; $S = $S ?? hro_auto_state($r);
        if (!empty($S[$l['auto_key']])) $n += q("UPDATE hr_ob_lines SET status = 'done', done_at = NOW(), done_auto = 1 WHERE id = ? AND status = 'todo'", [(int)$l['id']])->rowCount(); }
    hro_close_if_done($rid); return $n;
}
function hro_close_if_done(int $rid): void {
    $pr = hro_progress(hro_lines($rid)); if (!$pr['complete']) return;
    if (!q("UPDATE hr_ob_runs SET status = 'done', finished_at = NOW() WHERE id = ? AND status = 'open'", [$rid])->rowCount()) return;
    $r = hro_run($rid); if ($r && function_exists('nf_push')) { try { nf_push(hro_dept_uids('hr', $r), 'hro', 'hro:done:' . $rid, '✅ ' . t('hro.nf_done_' . $r['kind'], ['u' => (string)$r['name_en']]), null, url('hr_onboarding', ['run' => $rid]), null, null); } catch (Throwable $e) {} }
}
/** A line with its checklist, or null. */
function hro_line(int $id): ?array { return one('SELECT l.*, r.person_id, r.discipline_id, r.kind, r.status AS run_status, r.first_day FROM hr_ob_lines l JOIN hr_ob_runs r ON r.id = l.run_id WHERE l.id = ?', [$id]) ?: null; }
/** Tick, untick or mark «does not apply». The department ticks its own lines; HR may tick for a department with a note. POST line_id, to (done | todo | na), note. */
function hro_tick_from_post(): int {
    $l = hro_line((int)($_POST['line_id'] ?? 0)); if (!$l || !hro_has()) throw new RuntimeException(t('err.notfound')); if ($l['run_status'] !== 'open') throw new RuntimeException(t('hro.e_closed'));
    $to = (string)($_POST['to'] ?? 'done'); if (!in_array($to, ['done', 'todo', 'na'], true)) throw new RuntimeException(t('err.notfound'));
    $mine = hro_line_mine($l); $hr = hro_manage(); if (!$mine && !$hr) throw new RuntimeException(t('err.noaccess'));
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 300); $byHr = !$mine && $hr ? 1 : 0;
    if ($to === 'na' && !$hr) throw new RuntimeException(t('err.noaccess'));
    if ($byHr && $to !== 'todo' && $note === '') throw new RuntimeException(t('hro.e_note'));
    if ($to === 'todo') q("UPDATE hr_ob_lines SET status = 'todo', done_by = NULL, done_at = NULL, done_auto = 0, by_hr = 0, done_note = NULL WHERE id = ?", [(int)$l['id']]);
    else q('UPDATE hr_ob_lines SET status = ?, done_by = ?, done_at = NOW(), done_auto = 0, by_hr = ?, done_note = ? WHERE id = ?', [$to, hro_me(), $byHr, $note ?: null, (int)$l['id']]);
    hro_close_if_done((int)$l['run_id']); return (int)$l['run_id'];
}
/** HR adds a line to one checklist. POST run_id, dept, title, due_date. */
function hro_line_add_from_post(): int {
    if (!hro_manage()) throw new RuntimeException(t('err.noaccess')); $r = hro_run((int)($_POST['run_id'] ?? 0)); if (!$r || $r['status'] !== 'open') throw new RuntimeException(t('hro.e_closed'));
    $dept = (string)($_POST['dept'] ?? ''); $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200); $due = (string)($_POST['due_date'] ?? ''); if ($title === '' || !in_array($dept, HRO_DEPTS, true)) throw new RuntimeException(t('hro.e_line'));
    q('INSERT INTO hr_ob_lines (run_id, dept, title, due_date, sort_order) VALUES (?,?,?,?,?)', [(int)$r['id'], $dept, $title, preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) ? $due : (string)$r['first_day'], 10 + (int) scalar('SELECT COALESCE(MAX(sort_order), 0) FROM hr_ob_lines WHERE run_id = ?', [(int)$r['id']])]);
    $to = hro_dept_uids($dept, $r); if ($to && function_exists('nf_push')) { try { nf_push($to, 'hro', 'hro:line:' . db()->lastInsertId(), hro_dept_icon($dept) . ' ' . t('hro.nf_start_' . $r['kind'], ['u' => (string)$r['name_en'], 'd' => fmt_date((string)$r['first_day'])]), $title, url('hr_onboarding', ['tab' => 'mine']), hro_me(), (string)(current_user()['full_name'] ?? '')); } catch (Throwable $e) {} }
    return (int)$r['id'];
}
/** HR changes the first day (the open lines move with it), cancels or reopens a checklist. POST run_id, op (day | cancel | reopen), first_day. */
function hro_run_op_from_post(): int {
    if (!hro_manage()) throw new RuntimeException(t('err.noaccess')); $r = hro_run((int)($_POST['run_id'] ?? 0)); if (!$r) throw new RuntimeException(t('err.notfound')); $op = (string)($_POST['op'] ?? ''); $rid = (int)$r['id'];
    if ($op === 'cancel' && $r['status'] === 'open') q("UPDATE hr_ob_runs SET status = 'cancelled', finished_at = NOW() WHERE id = ?", [$rid]);
    elseif ($op === 'reopen' && $r['status'] !== 'open' && !hro_open_run((int)$r['person_id'], (string)$r['kind'])) q("UPDATE hr_ob_runs SET status = 'open', finished_at = NULL WHERE id = ?", [$rid]);
    elseif ($op === 'day' && $r['status'] === 'open') { $d = (string)($_POST['first_day'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) throw new RuntimeException(t('pl.bad_dates'));
        $delta = (int) round((strtotime($d) - strtotime((string)$r['first_day'])) / 86400); if ($delta) { q('UPDATE hr_ob_runs SET first_day = ? WHERE id = ?', [$d, $rid]); q("UPDATE hr_ob_lines SET due_date = DATE_ADD(due_date, INTERVAL ? DAY), reminded_at = NULL WHERE run_id = ? AND status = 'todo' AND due_date IS NOT NULL", [$delta, $rid]); } }
    else throw new RuntimeException(t('err.notfound'));
    return $rid;
}
/** Clothing sizes of a person: HR, the Warehouse and QHSE. POST person_id, size_top, size_trousers, size_shoes. */
function hro_sizes_can(): bool { return hro_manage() || (bool) array_intersect(['wh', 'qhse'], hro_my_depts()); }
function hro_sizes_clean(array $in): array { $o = []; foreach (['size_top', 'size_trousers', 'size_shoes'] as $k) { $v = mb_substr(trim((string)($in[$k] ?? '')), 0, 12); $o[$k] = $v !== '' && preg_match(HRO_SIZE_RE, $v) ? $v : null; } return $o; }
function hro_sizes_from_post(): void { if (!hro_has() || !hro_sizes_can()) throw new RuntimeException(t('err.noaccess')); $pid = (int)($_POST['person_id'] ?? 0); if (!hro_manage() && !hro_open_run($pid, 'on')) throw new RuntimeException(t('err.noaccess'));   // Warehouse and QHSE: only for a person with an open onboarding checklist
    $s = hro_sizes_clean($_POST); q('UPDATE hr_people SET size_top = ?, size_trousers = ?, size_shoes = ? WHERE id = ?', [$s['size_top'], $s['size_trousers'], $s['size_shoes'], (int)($_POST['person_id'] ?? 0)]); }

/* ------------------------------------------------------------------ lists */
/** Checklists for HR: open first, then the last closed ones. Each with its lines' progress per department. */
function hro_runs(string $kind = '', bool $openOnly = true): array {
    if (!hro_manage()) return []; $w = $openOnly ? "r.status = 'open'" : "r.status <> 'cancelled'"; $a = []; if (in_array($kind, HRO_KINDS, true)) { $w .= ' AND r.kind = ?'; $a[] = $kind; }
    $rows = all("SELECT r.*, p.name_en, d.name AS discipline FROM hr_ob_runs r JOIN hr_people p ON p.id = r.person_id LEFT JOIN disciplines d ON d.id = r.discipline_id WHERE {$w} ORDER BY r.status = 'open' DESC, r.first_day DESC, r.id DESC LIMIT 300", $a); if (!$rows) return [];
    $L = []; foreach (all('SELECT run_id, dept, status, due_date FROM hr_ob_lines WHERE run_id IN (' . implode(',', array_map(fn($r) => (int)$r['id'], $rows)) . ')') as $l) $L[(int)$l['run_id']][] = $l;
    foreach ($rows as &$r) { $ls = $L[(int)$r['id']] ?? []; $r['pr'] = hro_progress($ls); $r['by'] = []; foreach (HRO_DEPTS as $d) { $x = array_values(array_filter($ls, fn($l) => $l['dept'] === $d)); if ($x) $r['by'][$d] = hro_progress($x); } } unset($r);
    return $rows;
}
/** The open lines of the signed-in person: of the departments he belongs to, of the disciplines he heads, and his own. */
function hro_my_lines(bool $openOnly = true): array {
    if (!hro_has() || !is_staff()) return []; $me = hro_me(); $w = []; $a = [];
    $d = hro_my_depts(); if ($d) { $w[] = 'l.dept IN (' . implode(',', array_fill(0, count($d), '?')) . ')'; $a = array_merge($a, $d); }
    $w[] = "(l.dept = 'head' AND COALESCE(NULLIF(pu.manager_user_id, 0), dd.manager_user_id) = ?)"; $a[] = $me; $w[] = "(l.dept = 'emp' AND p.user_id = ?)"; $a[] = $me;
    return all("SELECT l.*, r.person_id, r.kind, r.first_day, r.discipline_id, p.name_en, p.size_top, p.size_trousers, p.size_shoes, dd.name AS discipline FROM hr_ob_lines l JOIN hr_ob_runs r ON r.id = l.run_id JOIN hr_people p ON p.id = r.person_id LEFT JOIN customer_users pu ON pu.id = p.user_id LEFT JOIN disciplines dd ON dd.id = r.discipline_id
                WHERE r.status = 'open' AND " . ($openOnly ? "l.status = 'todo' AND " : '') . '(' . implode(' OR ', $w) . ") ORDER BY l.due_date IS NULL, l.due_date, r.id, l.sort_order LIMIT 500", $a);
}
function hro_my_count(): int { static $n = null; if ($n === null) { try { $n = count(hro_my_lines()); } catch (Throwable $e) { $n = 0; } } return $n; }

/* ------------------------------------------------------------------ automatic start and daily job */
/** The employment offer was accepted: the employee card is made if it does not exist, and the onboarding checklist starts. Never stops the acceptance. */
function hro_from_offer(int $offerId): int {
    try {
        if (!hro_has()) return 0; $o = one('SELECT o.id, o.application_id, o.start_date, o.jd_id, a.name, a.email, a.hired_person_id, a.vacancy_id, v.department_id FROM rc_offers o JOIN rc_applications a ON a.id = o.application_id LEFT JOIN rc_vacancies v ON v.id = a.vacancy_id WHERE o.id = ?', [$offerId]); if (!$o) return 0;
        $pid = (int)$o['hired_person_id']; $disc = (int)($o['department_id'] ?? 0); $day = $o['start_date'] ? (string)$o['start_date'] : hro_shift(date('Y-m-d'), 10);
        if (!$pid) { q('INSERT INTO hr_people (name_en, is_technical, hire_date, department_id) VALUES (?, 1, ?, ?)', [(string)($o['name'] ?: $o['email']), $day, $disc ?: null]); $pid = (int) db()->lastInsertId();
            q('UPDATE rc_applications SET hired_person_id = ? WHERE id = ?', [$pid, (int)$o['application_id']]); if (function_exists('rcr_log')) rcr_log('person_created', ['application_id' => (int)$o['application_id']], 'hr_people #' . $pid . ' — offer accepted');
            if (function_exists('rcr_cv_to_person')) { try { rcr_cv_to_person((int)$o['application_id']); } catch (Throwable $e) {} } }
        if (!$disc) $disc = (int) scalar('SELECT department_id FROM hr_people WHERE id = ?', [$pid]);
        $s = $GLOBALS['hro_offer_sizes'] ?? null; if (is_array($s) && array_filter($s)) q('UPDATE hr_people SET size_top = COALESCE(?, size_top), size_trousers = COALESCE(?, size_trousers), size_shoes = COALESCE(?, size_shoes) WHERE id = ?', [$s['size_top'], $s['size_trousers'], $s['size_shoes'], $pid]);
        return hro_start($pid, 'on', $disc, $day, false, 'offer');
    } catch (Throwable $e) { error_log('[hro] offer ' . $offerId . ': ' . $e->getMessage()); return 0; }
}
/** The end of an employment was recorded: the leaving checklist starts. */
function hro_from_end(int $pid, string $lastDay): int {
    try { if (!hro_has()) return 0; $p = hro_person($pid); if (!$p) return 0; return hro_start($pid, 'off', (int)($p['department_id'] ?? 0), $lastDay, function_exists('hr_is_contractor') && hr_is_contractor($p), 'end'); } catch (Throwable $e) { error_log('[hro] end ' . $pid . ': ' . $e->getMessage()); return 0; }
}
/** Daily: lines read again; a line that passed its date is told once to its department and once to HR. */
function hro_sweep(): int {
    if (!hro_has()) return 0; $n = 0; $today = date('Y-m-d');
    foreach (all("SELECT id FROM hr_ob_runs WHERE status = 'open'") as $r) $n += hro_refresh((int)$r['id']);
    if (!function_exists('nf_push')) return $n; $late = [];
    foreach (all("SELECT l.id, l.run_id, l.dept, l.title, l.due_date FROM hr_ob_lines l JOIN hr_ob_runs r ON r.id = l.run_id WHERE r.status = 'open' AND l.status = 'todo' AND l.due_date < ? AND l.reminded_at IS NULL", [$today]) as $l) $late[(int)$l['run_id']][$l['dept']][] = $l;
    foreach ($late as $rid => $byDept) { $r = hro_run($rid); if (!$r) continue; $tot = 0;
        foreach ($byDept as $dept => $ls) { $tot += count($ls); $to = hro_dept_uids($dept, $r);
            if ($to) { try { nf_push($to, 'hro', 'hro:late:' . $rid . ':' . $dept . ':' . $today, '⏰ ' . t('hro.nf_late', ['n' => count($ls), 'u' => (string)$r['name_en']]), hro_dept_label($dept) . ' · ' . fmt_date((string)$r['first_day']), url('hr_onboarding', ['tab' => 'mine']), null, null); } catch (Throwable $e) {} }
            q('UPDATE hr_ob_lines SET reminded_at = NOW() WHERE id IN (' . implode(',', array_map(fn($l) => (int)$l['id'], $ls)) . ')'); $n += count($ls); }
        try { nf_push(hro_dept_uids('hr', $r), 'hro', 'hro:latehr:' . $rid . ':' . $today, '⏰ ' . t('hro.nf_late_hr', ['n' => $tot, 'u' => (string)$r['name_en']]), implode(' · ', array_map('hro_dept_label', array_keys($byDept))), url('hr_onboarding', ['run' => $rid]), null, null); } catch (Throwable $e) {} }
    return $n;
}

/* ------------------------------------------------------------------ actions */
function hro_handle_action(string $action): bool {
    if (!str_starts_with($action, 'hro_') || !hro_has()) return false;
    $back = fn(array $q = [], string $h = '') => redirect('hr_onboarding', $q + ['_r' => uniqid()], $h);
    switch ($action) {
        case 'hro_start': { if (!hro_manage()) throw new RuntimeException(t('err.noaccess')); $pid = (int)($_POST['person_id'] ?? 0); $kind = in_array($_POST['kind'] ?? '', HRO_KINDS, true) ? (string)$_POST['kind'] : 'on';
            $rid = hro_start($pid, $kind, (int)($_POST['discipline_id'] ?? 0), (string)($_POST['first_day'] ?? ''), !empty($_POST['is_ext']), 'hr'); if (!$rid) { $o = hro_open_run($pid, $kind); flash('warn', t('hro.e_open')); $back(['run' => (int)($o['id'] ?? 0)]); } flash('good', t('hro.started')); $back(['run' => $rid]); }
        case 'hro_tick': { $rid = hro_tick_from_post(); flash('good', t('sys.saved')); if (($_POST['from'] ?? '') === 'mine') $back(['tab' => 'mine']); $back(['run' => $rid]); }
        case 'hro_line_add': { $rid = hro_line_add_from_post(); flash('good', t('sys.saved')); $back(['run' => $rid]); }
        case 'hro_run_op': { $rid = hro_run_op_from_post(); flash('good', t('sys.saved')); $back(['run' => $rid]); }
        case 'hro_refresh': { if (!hro_manage()) throw new RuntimeException(t('err.noaccess')); $rid = (int)($_POST['run_id'] ?? 0); $n = hro_refresh($rid); flash('good', t('hro.refreshed', ['n' => $n])); $back(['run' => $rid]); }
        case 'hro_sizes': { hro_sizes_from_post(); flash('good', t('sys.saved')); if (($_POST['from'] ?? '') === 'mine') $back(['tab' => 'mine']); $back(['run' => (int)($_POST['run_id'] ?? 0)]); }
        case 'hro_tpl_save': { hro_tpl_save_from_post(); flash('good', t('sys.saved')); $back(['tab' => 'tpl', 'kind' => (string)($_POST['kind'] ?? 'on')], '#tpl'); }
        case 'hro_tpl_delete': { hro_tpl_delete_from_post(); flash('good', t('hro.deleted')); $back(['tab' => 'tpl', 'kind' => (string)($_POST['kind'] ?? 'on')], '#tpl'); }
    }
    return false;
}
