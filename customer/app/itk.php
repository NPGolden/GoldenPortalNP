<?php
/**
 * IT tickets — the personnel open tickets for IT matters; the IT department works on them.   GAS-CP-R97-328
 *
 * They live in the tickets table with dept = 'it' and have no vessel, customer or project. The pages of the service
 * tickets (Tickets, a ticket) show only dept = '' — an IT ticket is never listed there and a service ticket is never
 * listed here. Who sees an IT ticket: the person who opened it, the IT department (staff role scope "it"), the project
 * managers, the management and the administrators. Who works on it (status, assignment, internal notes): the IT
 * department and the administrators.
 */

function itk_has(): bool { static $h = null; if ($h === null) { try { $h = function_exists('tk_has') && tk_has() && (bool) scalar("SHOW COLUMNS FROM tickets LIKE 'dept'"); } catch (Throwable $e) { $h = false; } } return $h; }
function itk_me(): int { return (int)(current_user()['id'] ?? 0); }
/** R97-390 — the people of the IT department: a staff role with scope "it", or an IT position — a staff role or a discipline ticked in Settings › Procurement for the
 *  purchases of the IT department (by name, e.g. the discipline «IT», until that list is saved). A colleague of IT who keeps a general role is found by his discipline. */
function it_dept_ids(): array {
    static $c = null; if ($c !== null) return $c; $c = [];
    try { $c = array_map('intval', array_column(all("SELECT cu.id FROM customer_users cu JOIN staff_roles r ON r.id = cu.staff_role_id WHERE cu.is_active = 1 AND cu.role = 'staff' AND r.scope = 'it'"), 'id')); } catch (Throwable $e) {}
    try { if (function_exists('it_buy_positions')) { $A = it_buy_positions(); $w = []; if ($A['roles']) $w[] = 'staff_role_id IN (' . implode(',', array_map('intval', $A['roles'])) . ')'; if ($A['disc']) $w[] = 'discipline_id IN (' . implode(',', array_map('intval', $A['disc'])) . ')';
            if ($w) $c = array_merge($c, array_map('intval', array_column(all("SELECT id FROM customer_users WHERE is_active = 1 AND role = 'staff' AND (" . implode(' OR ', $w) . ')'), 'id'))); } } catch (Throwable $e) {}
    return $c = array_values(array_unique($c));
}
/** Active accounts that work on the IT tickets: the people of the IT department. */
function itk_team_ids(): array { return it_dept_ids(); }
function itk_team(): array { $ids = itk_team_ids(); return $ids ? all('SELECT id, full_name FROM customer_users WHERE id IN (' . implode(',', $ids) . ') ORDER BY full_name') : []; }
/** May work on IT tickets: the IT department and the administrators. */
function itk_agent(): bool { return is_staff() && (is_cp_admin() || in_array(itk_me(), itk_team_ids(), true)); }
/** Sees the tickets of every department: administrators, management and project managers (role named Project Manager, or PM of a project). */
function tk_sees_all(): bool {
    static $v = null; if ($v !== null) return $v; if (!is_staff()) return $v = false;
    if (is_cp_admin() || (function_exists('mgmt_can') && mgmt_can())) return $v = true;
    if (function_exists('emp_only') && emp_only()) return $v = false; if (function_exists('hr_only') && hr_only()) return $v = false; if (function_exists('pa_only') && pa_only()) return $v = false;
    try { return $v = (function_exists('cp_role_name') && str_contains(cp_role_name(), 'project manager')) || (bool) scalar('SELECT 1 FROM projects WHERE pm_user_id = ? LIMIT 1', [itk_me()]); } catch (Throwable $e) { return $v = false; }
}
function itk_sees_all(): bool { return itk_agent() || tk_sees_all(); }
function itk_can_see(array $t): bool { return is_staff() && ($t['dept'] ?? '') === 'it' && (itk_sees_all() || (int)$t['created_by'] === itk_me()); }
function itk_categories(): array { $o = []; foreach (['hardware', 'software', 'account', 'email', 'network', 'phone', 'printer', 'other'] as $k) $o[$k] = t('itk.c_' . $k); return $o; }
/** The IT category is kept at the start of the description line "[category]" — the tickets table keeps its own list for service tickets. */
function itk_cat_of(array $t): string { return preg_match('/^\[([a-z]+)\]/', (string)$t['description'], $m) && isset(itk_categories()[$m[1]]) ? $m[1] : 'other'; }
function itk_desc(array $t): string { return (string) preg_replace('/^\[[a-z]+\]\s*/', '', (string)$t['description']); }
function itk_number(): string { $base = 'IT-' . date('Y') . '-'; $n = (int) scalar('SELECT COUNT(*) FROM tickets WHERE ticket_no LIKE ?', [$base . '%']) + 1; while (scalar('SELECT COUNT(*) FROM tickets WHERE ticket_no = ?', [sprintf('%s%04d', $base, $n)])) $n++; return sprintf('%s%04d', $base, $n); }

function itk_load(int $id): ?array {
    if (!itk_has() || !$id) return null; $t = one("SELECT t.*, a.full_name AS assignee FROM tickets t LEFT JOIN customer_users a ON a.id = t.assigned_to WHERE t.id = ? AND t.dept = 'it'", [$id]);
    if (!$t || !itk_can_see($t)) return null;
    $t['comments'] = all('SELECT * FROM ticket_comments WHERE ticket_id = ? AND deleted_at IS NULL' . (itk_agent() || tk_sees_all() ? '' : " AND visibility = 'external'") . ' ORDER BY id', [$id]);
    $t['files'] = all('SELECT * FROM ticket_files WHERE ticket_id = ? ORDER BY id', [$id]);
    $t['events'] = all('SELECT * FROM ticket_events WHERE ticket_id = ? ORDER BY id', [$id]);
    return $t;
}
/** $f: view = open | closed | all, mine = 1, assigned = id | 'none', cat, q. */
function itk_list(array $f = []): array {
    if (!itk_has() || !is_staff()) return []; $w = ["t.dept = 'it'"]; $a = [];
    if (!itk_sees_all() || !empty($f['mine'])) { $w[] = 't.created_by = ?'; $a[] = itk_me(); }
    $v = (string)($f['view'] ?? 'open'); if ($v === 'open') $w[] = "t.status IN ('open','in_progress','waiting_customer')"; elseif ($v === 'closed') $w[] = "t.status IN ('resolved','closed')";
    if (($f['assigned'] ?? '') === 'none') $w[] = 't.assigned_to IS NULL'; elseif ((int)($f['assigned'] ?? 0)) { $w[] = 't.assigned_to = ?'; $a[] = (int)$f['assigned']; }
    if (!empty($f['cat']) && isset(itk_categories()[$f['cat']])) { $w[] = 't.description LIKE ?'; $a[] = '[' . $f['cat'] . ']%'; }
    if (($qq = trim((string)($f['q'] ?? ''))) !== '') { $w[] = '(t.ticket_no LIKE ? OR t.title LIKE ? OR t.created_name LIKE ?)'; $l = '%' . $qq . '%'; array_push($a, $l, $l, $l); }
    return all('SELECT t.*, a.full_name AS assignee, (SELECT COUNT(*) FROM ticket_comments x WHERE x.ticket_id = t.id AND x.deleted_at IS NULL' . (itk_sees_all() ? '' : " AND x.visibility = 'external'") . ") AS n_comments FROM tickets t LEFT JOIN customer_users a ON a.id = t.assigned_to WHERE " . implode(' AND ', $w) . " ORDER BY FIELD(t.status,'open','in_progress','waiting_customer','resolved','closed'), FIELD(t.priority,'urgent','high','normal','low'), t.created_at DESC LIMIT 2000", $a);
}
/** For the menu: open IT tickets — for the IT department all of them, for anybody else the own ones waiting for an answer. */
function itk_open_count(): int { static $n = null; if ($n === null) { try { $n = !itk_has() || !is_staff() ? 0 : (itk_agent() ? (int) scalar("SELECT COUNT(*) FROM tickets WHERE dept = 'it' AND status IN ('open','in_progress')") : (int) scalar("SELECT COUNT(*) FROM tickets WHERE dept = 'it' AND created_by = ? AND status = 'waiting_customer'", [itk_me()])); } catch (Throwable $e) { $n = 0; } } return $n; }

function itk_new_from_post(): int {
    if (!itk_has() || !is_staff()) throw new RuntimeException(t('err.noaccess')); $u = current_user();
    $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 160); $desc = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 7900); if ($title === '' || $desc === '') throw new RuntimeException(t('itk.e_new'));
    $cat = isset(itk_categories()[$_POST['category'] ?? '']) ? (string)$_POST['category'] : 'other'; $pri = itk_agent() && array_key_exists($_POST['priority'] ?? '', tk_priorities()) ? (string)$_POST['priority'] : 'normal';   // R97-402: the priority is set by the IT department, not by the person who asks
    q("INSERT INTO tickets (ticket_no, dept, title, description, category, priority, created_side, created_by, created_name) VALUES (?, 'it', ?, ?, 'other', ?, 'golden', ?, ?)", [itk_number(), $title, '[' . $cat . '] ' . $desc, $pri, (int)$u['id'], (string)$u['full_name']]);
    $id = (int) db()->lastInsertId(); tk_event($id, 'created'); tk_store_uploads($id, null); return $id;
}
function itk_comment_from_post(): int {
    $id = (int)($_POST['id'] ?? 0); $t = itk_load($id); if (!$t) throw new RuntimeException(t('err.notfound')); $u = current_user();
    $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 8000); if ($body === '') throw new RuntimeException(t('oa.comment_req'));
    if ($t['status'] === 'closed') throw new RuntimeException(t('itk.e_closed'));
    $vis = itk_agent() && !empty($_POST['internal']) ? 'internal' : 'external'; $mine = (int)$t['created_by'] === (int)$u['id'];
    q('INSERT INTO ticket_comments (ticket_id, parent_id, user_id, author, side, visibility, body, ip) VALUES (?,NULL,?,?,?,?,?,?)', [$id, (int)$u['id'], (string)$u['full_name'], $mine && !itk_agent() ? 'customer' : 'golden', $vis, $body, tk_ip()]);
    $cid = (int) db()->lastInsertId(); tk_store_uploads($id, $cid);
    if ($mine && !itk_agent() && in_array($t['status'], ['waiting_customer', 'resolved'], true)) { q("UPDATE tickets SET status = 'in_progress', resolved_at = NULL WHERE id = ?", [$id]); tk_event($id, 'customer_replied'); }   // the person answers: the work goes on
    return $id;
}
/** Status and assignment by the IT department; the person who opened the ticket may close a resolved one or open it again. */
function itk_update_from_post(): int {
    $id = (int)($_POST['id'] ?? 0); $t = itk_load($id); if (!$t) throw new RuntimeException(t('err.notfound')); $u = current_user(); $agent = itk_agent(); $mine = (int)$t['created_by'] === (int)$u['id'];
    $st = (string)($_POST['status'] ?? ''); $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 4000);
    if ($st !== '' && $st !== $t['status']) {
        if (!in_array($st, tk_statuses(), true)) throw new RuntimeException(t('err.notfound'));
        if (!$agent && !($mine && (($t['status'] === 'resolved' && in_array($st, ['closed', 'open'], true)) || ($t['status'] === 'closed' && $st === 'open')))) throw new RuntimeException(t('err.noaccess'));
        if ($st === 'resolved') q("UPDATE tickets SET status = 'resolved', resolution = ?, resolved_at = NOW(), resolved_name = ? WHERE id = ?", [$note !== '' ? $note : $t['resolution'], (string)$u['full_name'], $id]);
        elseif ($st === 'closed') q("UPDATE tickets SET status = 'closed', closed_at = NOW() WHERE id = ?", [$id]);
        else q('UPDATE tickets SET status = ?, resolved_at = NULL, closed_at = NULL WHERE id = ?', [$st, $id]);
        tk_event($id, 'status_' . $st, $note !== '' ? $note : null);
    }
    /* R97-413: a note typed in the work form is never lost. With «Resolved» it is the solution the person reads (also when the ticket is already resolved and only the text is corrected);
       in every other case it is kept in the conversation as an internal note of the IT department. Before, a note saved without a change of status disappeared. */
    if ($agent && $note !== '') { $now = (string) scalar('SELECT status FROM tickets WHERE id = ?', [$id]);
        if ($now === 'resolved') { if ($st === '' || $st === $t['status']) { q('UPDATE tickets SET resolution = ? WHERE id = ?', [$note, $id]); tk_event($id, 'solution', $note); } }
        else q('INSERT INTO ticket_comments (ticket_id, parent_id, user_id, author, side, visibility, body, ip) VALUES (?,NULL,?,?,?,?,?,?)', [$id, (int)$u['id'], (string)$u['full_name'], 'golden', 'internal', $note, tk_ip()]); }
    /* R97-402: the priority is set by the IT department (the operator of the ticket); the change is written in the history and the person who opened the ticket is told */
    $np = (string)($_POST['priority'] ?? ''); if ($np !== '' && $np !== (string)$t['priority']) { if (!$agent) throw new RuntimeException(t('itk.e_priority')); $P = tk_priorities(); if (!isset($P[$np])) throw new RuntimeException(t('err.notfound'));
        q('UPDATE tickets SET priority = ? WHERE id = ?', [$np, $id]); tk_event($id, 'priority', ($P[$t['priority']] ?? (string)$t['priority']) . ' → ' . $P[$np]); if (function_exists('cache_set')) cache_set('itk_dash', null, 1); }
    if ($agent && array_key_exists('assigned_to', $_POST)) { $to = (int)$_POST['assigned_to']; $ok = $to && (in_array($to, itk_team_ids(), true) || (bool) scalar("SELECT 1 FROM customer_users WHERE id = ? AND role = 'admin' AND is_active = 1", [$to]));
        if ($to !== (int)$t['assigned_to'] && ($ok || !$to)) { $nm = $to ? (string) scalar('SELECT full_name FROM customer_users WHERE id = ?', [$to]) : null; q("UPDATE tickets SET assigned_to = ?, assigned_name = ?, status = IF(status = 'open' AND ? IS NOT NULL, 'in_progress', status) WHERE id = ?", [$to ?: null, $nm, $to ?: null, $id]); tk_event($id, $to ? 'assigned' : 'unassigned', $nm); } }
    return $id;
}
function itk_file_send(int $fid): void {
    $f = itk_has() && is_staff() ? one("SELECT f.* FROM ticket_files f JOIN tickets t ON t.id = f.ticket_id WHERE f.id = ? AND t.dept = 'it'", [$fid]) : null; $t = $f ? itk_load((int)$f['ticket_id']) : null;
    if (!$t) { http_response_code(404); exit; }
    if ($f['comment_id'] && !itk_sees_all() && !scalar("SELECT 1 FROM ticket_comments WHERE id = ? AND visibility = 'external'", [(int)$f['comment_id']])) { http_response_code(404); exit; }   // a file of an internal note
    $p = cp_storage() . '/' . $f['stored_name']; if (!is_file($p)) { http_response_code(404); exit; } while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', (string)$f['original_name']) . '"'); header('Content-Length: ' . filesize($p)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); readfile($p); exit;
}
function itk_handle_action(string $action): bool {
    if (!str_starts_with($action, 'itk_')) return false;
    if (!itk_has() || !is_staff()) throw new RuntimeException(t('err.noaccess'));
    if ($action === 'itk_new') { $id = itk_new_from_post(); flash('good', t('itk.new_ok', ['c' => (string) scalar('SELECT ticket_no FROM tickets WHERE id = ?', [$id])])); redirect('it_help', ['id' => $id]); }
    if ($action === 'itk_comment') { $id = itk_comment_from_post(); flash('good', t('itk.comment_ok')); redirect('it_help', ['id' => $id, '_r' => uniqid()], '#thread'); }
    if ($action === 'itk_sla_save') { itk_sla_save_from_post(); if (function_exists('cache_set')) cache_set('itk_dash', null, 1); flash('good', t('ism.saved')); redirect('it_help', ['view' => 'stats', '_r' => uniqid()]); }   // R97-394
    if ($action === 'itk_update') { $id = itk_update_from_post(); flash('good', t('ism.saved')); redirect('it_help', ['id' => $id, '_r' => uniqid()]); }
    throw new RuntimeException(t('err.noaccess'));
}

/* ------------------------------------------------------------------ R97-394: response time of the IT department · urgent tickets pushed every 24 h */
/** Targets in working hours per priority: [first response, resolution]. Saved by an administrator or the IT department on the statistics page. */
const ITK_SLA_DEF = ['urgent' => [1, 8], 'high' => [4, 16], 'normal' => [8, 40], 'low' => [16, 80]];
const ITK_RESP_EVENTS = ['assigned', 'status_in_progress', 'status_waiting_customer', 'status_resolved', 'status_closed'];
function itk_sla(): array {
    $s = json_decode((string) cp_setting('itk_sla', ''), true); $o = ITK_SLA_DEF;
    if (is_array($s)) foreach ($o as $k => $d) if (isset($s[$k][0], $s[$k][1])) $o[$k] = [max(0.25, min(999, (float)$s[$k][0])), max(0.25, min(9999, (float)$s[$k][1]))];
    return $o;
}
function itk_stats_can(): bool { return is_staff() && (itk_agent() || (function_exists('mgmt_can') && mgmt_can())); }
/** R97-397: the targets are set only by the CEO and the General Manager (the role of that name, or the Owner role of the CEO) — not by the IT department that is measured against them, nor by an administrator. */
function itk_sla_can(): bool { if (!is_staff() || !function_exists('cp_role_name')) return false; $r = cp_role_name(); return in_array($r, ['ceo', 'general manager'], true) || ($r !== 'coo' && function_exists('hr_owner') && hr_owner()); }
function itk_sla_save_from_post(): void {
    if (!itk_sla_can()) throw new RuntimeException(t('err.noaccess')); $o = []; $old = itk_sla();
    foreach (ITK_SLA_DEF as $k => $d) { $a = (float) str_replace(',', '.', (string)($_POST['resp_' . $k] ?? $d[0])); $b = (float) str_replace(',', '.', (string)($_POST['res_' . $k] ?? $d[1])); if ($a <= 0 || $b <= 0 || $b < $a) throw new RuntimeException(t('itk.sla_bad')); $o[$k] = [round(min(999, $a), 2), round(min(9999, $b), 2)]; }
    cp_setting_set('itk_sla', json_encode($o));
    if ($o != $old && function_exists('nf_push')) { try { $u = current_user(); $ch = []; foreach ($o as $k => $v) if ($v != $old[$k]) $ch[] = (tk_priorities()[$k] ?? $k) . ': ' . $old[$k][0] . ' / ' . $old[$k][1] . ' → ' . $v[0] . ' / ' . $v[1] . ' h'; nf_push(itk_team_ids(), 'tk:sla', 'itk:sla:' . date('YmdHi'), t('itk.sla_nf'), implode("\n", $ch), url('it_help', ['view' => 'stats']), (int)$u['id'], (string)$u['full_name']); } catch (Throwable $e) {} }   /* the IT department is told the new targets */
}
/** Calendar whose working hours measure the response time: the head office (GR), else the first active one. */
function itk_cal(): string { static $c = null; if ($c === null) { $c = 'GR'; try { if (function_exists('wc_has') && wc_has()) { $all = wc_calendars(true); if ($all && !isset($all['GR'])) $c = (string) array_key_first($all); } } catch (Throwable $e) {} } return $c; }
/** Working minutes between two stored moments (Monday – Friday inside the working hours of the calendar, holidays out). */
function itk_work_min(?string $from, ?string $to): ?int {
    $a = tz_local($from); $b = tz_local($to); if (!$a || !$b) return null; if ($b <= $a) return 0; $cal = itk_cal(); $min = 0; $d = (clone $a)->setTime(0, 0); $guard = 0; static $win = [];
    while ($d <= $b && $guard++ < 800) { $day = $d->format('Y-m-d');
        if (!isset($win[$day])) { $w = null; try { $x = function_exists('wc_day') ? wc_day($cal, $day) : null; if ($x === null) $w = (int)$d->format('N') < 6 ? ['09:00:00', '17:00:00'] : null; elseif ($x['workday']) $w = [!empty($x['rule']['start_time']) ? (string)$x['rule']['start_time'] : '09:00:00', !empty($x['rule']['end_time']) ? (string)$x['rule']['end_time'] : '17:00:00']; } catch (Throwable $e) { $w = (int)$d->format('N') < 6 ? ['09:00:00', '17:00:00'] : null; } $win[$day] = $w; }
        if ($win[$day]) { $s = new DateTime($day . ' ' . $win[$day][0], $a->getTimezone()); $e = new DateTime($day . ' ' . $win[$day][1], $a->getTimezone()); $lo = max($s, $a); $hi = min($e, $b); if ($hi > $lo) $min += (int) round(($hi->getTimestamp() - $lo->getTimestamp()) / 60); }
        $d->modify('+1 day'); }
    return $min;
}
/** "3 h 20 min" / "2 d 4 h" (a working day = 8 h) / "25 min". */
function itk_dur(?float $min): string { if ($min === null) return '—'; $m = (int) round($min); if ($m < 60) return $m . ' min'; $h = intdiv($m, 60); $r = $m % 60; if ($h < 16) return $h . ' h' . ($r ? ' ' . $r . ' min' : ''); return intdiv($h, 8) . ' d' . ($h % 8 ? ' ' . ($h % 8) . ' h' : ''); }
/**
 * Figures of the IT tickets opened in a period ($days back from now, $offset days earlier for the comparison).
 * First response = the first answer, assignment or change of status by somebody other than the person who opened it; tickets opened by the IT department itself are left out of the response figures.
 * Resolution = until «resolved» (or closed when it was never marked resolved). Both in working time.
 */
function itk_stats(int $days = 30, int $offset = 0): array {
    $z = ['days' => $days, 'n' => 0, 'open' => 0, 'urgent_open' => 0, 'waiting' => 0, 'waiting_oldest' => null, 'resp_n' => 0, 'resp_avg' => null, 'resp_ok' => null, 'res_n' => 0, 'res_avg' => null, 'res_ok' => null, 'by_pri' => [], 'by_agent' => [], 'late_open' => 0];
    if (!itk_has()) return $z; $sla = itk_sla(); $team = itk_team_ids(); $now = gmdate('Y-m-d H:i:s');
    $to = date('Y-m-d H:i:s', strtotime("-$offset days")); $from = date('Y-m-d H:i:s', strtotime('-' . ($offset + $days) . ' days'));
    $rows = all("SELECT id, priority, status, created_at, created_by, assigned_to, assigned_name, resolved_at, resolved_name, closed_at, NOW() AS db_now FROM tickets WHERE dept = 'it' AND created_at >= (NOW() - INTERVAL ? DAY) AND created_at < (NOW() - INTERVAL ? DAY) ORDER BY id LIMIT 5000", [$offset + $days, $offset]);
    if (!$offset) { $o = one("SELECT SUM(status IN ('open','in_progress','waiting_customer')) o, SUM(status IN ('open','in_progress','waiting_customer') AND priority = 'urgent') u FROM tickets WHERE dept = 'it'"); $z['open'] = (int)($o['o'] ?? 0); $z['urgent_open'] = (int)($o['u'] ?? 0); }
    if (!$rows) return $z; $ids = array_map('intval', array_column($rows, 'id')); $in = implode(',', $ids); $first = [];
    foreach (all("SELECT ticket_id, user_id, author AS name, created_at FROM ticket_comments WHERE ticket_id IN ($in) AND deleted_at IS NULL AND visibility = 'external' UNION ALL SELECT ticket_id, user_id, user_name AS name, created_at FROM ticket_events WHERE ticket_id IN ($in) AND event IN ('" . implode("','", ITK_RESP_EVENTS) . "') ORDER BY created_at") as $c) { $tid = (int)$c['ticket_id']; if (!isset($first[$tid])) $first[$tid] = []; $first[$tid][] = $c; }
    $rs = $rr = 0; $rsOk = $rrOk = 0; $P = []; $A = []; $names = [];
    foreach ($rows as $t) { $z['n']++; $id = (int)$t['id']; $pri = (string)$t['priority']; $tg = $sla[$pri] ?? $sla['normal']; $P[$pri] ??= ['n' => 0, 'resp_n' => 0, 'resp_sum' => 0, 'resp_ok' => 0, 'res_n' => 0, 'res_sum' => 0, 'res_ok' => 0, 'open' => 0]; $P[$pri]['n']++;
        $isOpen = in_array($t['status'], ['open', 'in_progress', 'waiting_customer'], true); if ($isOpen) $P[$pri]['open']++;
        $own = in_array((int)$t['created_by'], $team, true); $f = null; foreach ($first[$id] ?? [] as $c) if ((int)$c['user_id'] && (int)$c['user_id'] !== (int)$t['created_by']) { $f = $c; break; }
        if (!$own) {
            if ($f) { $m = itk_work_min((string)$t['created_at'], (string)$f['created_at']); $ok = $m <= $tg[0] * 60; $z['resp_n']++; $rs += $m; $rsOk += $ok ? 1 : 0; $P[$pri]['resp_n']++; $P[$pri]['resp_sum'] += $m; $P[$pri]['resp_ok'] += $ok ? 1 : 0;
                $u = (int)$f['user_id']; $names[$u] = (string)$f['name']; $A[$u] ??= ['resp_n' => 0, 'resp_sum' => 0, 'resp_ok' => 0, 'res_n' => 0, 'res_sum' => 0]; $A[$u]['resp_n']++; $A[$u]['resp_sum'] += $m; $A[$u]['resp_ok'] += $ok ? 1 : 0; }
            elseif ($isOpen) { $z['waiting']++; if ($z['waiting_oldest'] === null || $t['created_at'] < $z['waiting_oldest']) $z['waiting_oldest'] = (string)$t['created_at']; if (itk_work_min((string)$t['created_at'], (string)$t['db_now']) > $tg[0] * 60) $z['late_open']++; }
        }
        $end = $t['resolved_at'] ?: (in_array($t['status'], ['resolved', 'closed'], true) ? $t['closed_at'] : null);
        if ($end) { $m = itk_work_min((string)$t['created_at'], (string)$end); $ok = $m <= $tg[1] * 60; $z['res_n']++; $rr += $m; $rrOk += $ok ? 1 : 0; $P[$pri]['res_n']++; $P[$pri]['res_sum'] += $m; $P[$pri]['res_ok'] += $ok ? 1 : 0;
            $u = (int)$t['assigned_to']; if ($u) { $names[$u] ??= (string)$t['assigned_name']; $A[$u] ??= ['resp_n' => 0, 'resp_sum' => 0, 'resp_ok' => 0, 'res_n' => 0, 'res_sum' => 0]; $A[$u]['res_n']++; $A[$u]['res_sum'] += $m; } }
    }
    if ($z['resp_n']) { $z['resp_avg'] = $rs / $z['resp_n']; $z['resp_ok'] = (int) round(100 * $rsOk / $z['resp_n']); }
    if ($z['res_n']) { $z['res_avg'] = $rr / $z['res_n']; $z['res_ok'] = (int) round(100 * $rrOk / $z['res_n']); }
    foreach (array_keys(ITK_SLA_DEF) as $k) if (isset($P[$k])) { $x = $P[$k]; $z['by_pri'][$k] = ['n' => $x['n'], 'open' => $x['open'], 'resp_n' => $x['resp_n'], 'resp_avg' => $x['resp_n'] ? $x['resp_sum'] / $x['resp_n'] : null, 'resp_ok' => $x['resp_n'] ? (int) round(100 * $x['resp_ok'] / $x['resp_n']) : null, 'res_n' => $x['res_n'], 'res_avg' => $x['res_n'] ? $x['res_sum'] / $x['res_n'] : null, 'res_ok' => $x['res_n'] ? (int) round(100 * $x['res_ok'] / $x['res_n']) : null, 'target' => $sla[$k]]; }
    foreach ($A as $u => $x) $z['by_agent'][$u] = ['name' => $names[$u] ?? ('#' . $u), 'resp_n' => $x['resp_n'], 'resp_avg' => $x['resp_n'] ? $x['resp_sum'] / $x['resp_n'] : null, 'resp_ok' => $x['resp_n'] ? (int) round(100 * $x['resp_ok'] / $x['resp_n']) : null, 'res_n' => $x['res_n'], 'res_avg' => $x['res_n'] ? $x['res_sum'] / $x['res_n'] : null];
    uasort($z['by_agent'], fn($a, $b) => ($b['resp_n'] + $b['res_n']) <=> ($a['resp_n'] + $a['res_n']));
    return $z;
}
/** The figures of the dashboard card, kept two minutes. */
function itk_dash(): array { $v = function_exists('cache_get') ? cache_get('itk_dash') : null; if (is_array($v)) return $v; $v = ['now' => itk_stats(30, 0), 'prev' => itk_stats(30, 30)]; if (function_exists('cache_set')) cache_set('itk_dash', $v, 120); return $v; }
/** Urgent IT tickets that are not resolved: every 24 hours the IT department is told again (bell and phone) until the ticket is resolved or closed. Called by the clock job; looks at most every 10 minutes. */
function itk_urgent_tick(bool $force = false): int {
    if (!itk_has() || !function_exists('nf_push')) return 0; if (!$force && strtotime((string) cp_setting('itk_urg_at', '2000-01-01')) > time() - 600) return 0; cp_setting_set('itk_urg_at', date('Y-m-d H:i:s'));
    $team = itk_team_ids(); if (!$team) return 0; $n = 0;
    foreach (all("SELECT t.id, t.ticket_no, t.title, t.created_at, t.assigned_name, TIMESTAMPDIFF(HOUR, t.created_at, NOW()) AS age_h FROM tickets t
                  WHERE t.dept = 'it' AND t.priority = 'urgent' AND t.status IN ('open','in_progress','waiting_customer') AND t.created_at <= NOW() - INTERVAL 24 HOUR
                    AND NOT EXISTS (SELECT 1 FROM ticket_events e WHERE e.ticket_id = t.id AND e.event = 'urgent_remind' AND e.created_at > NOW() - INTERVAL 24 HOUR) ORDER BY t.id LIMIT 50") as $t) {
        $d = max(1, intdiv((int)$t['age_h'], 24));
        nf_push($team, 'tk:urgent', 'tk:' . (int)$t['id'] . ':urgent', t('itk.urg_nf', ['no' => (string)$t['ticket_no'], 'd' => $d]), (string)$t['title'] . ($t['assigned_name'] ? ' · ' . $t['assigned_name'] : ''), url('it_help', ['id' => (int)$t['id']]), null, null);
        q("INSERT INTO ticket_events (ticket_id, event, user_id, user_name, note, ip) VALUES (?, 'urgent_remind', NULL, NULL, ?, NULL)", [(int)$t['id'], t('itk.urg_ev', ['n' => count($team), 'd' => $d])]); $n++;
    }
    return $n;
}
