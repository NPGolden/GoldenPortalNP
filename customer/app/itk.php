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
    $cat = isset(itk_categories()[$_POST['category'] ?? '']) ? (string)$_POST['category'] : 'other'; $pri = array_key_exists($_POST['priority'] ?? '', tk_priorities()) ? (string)$_POST['priority'] : 'normal';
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
    if ($action === 'itk_update') { $id = itk_update_from_post(); flash('good', t('ism.saved')); redirect('it_help', ['id' => $id, '_r' => uniqid()]); }
    throw new RuntimeException(t('err.noaccess'));
}
