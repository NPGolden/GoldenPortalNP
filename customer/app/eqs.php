<?php
/**
 * Equipment — service agreements (GAS-CP-R97-311, key r9am).
 * For a unit of the equipment register: the agreement of a repeated service (annual service by default) with its offer, the price of one
 * service and the free-of-charge manhours given per contract year; the visits it produces (due → planned → done / skipped, the next one is
 * made by itself); and the free manhours used. One register and one schedule for project managers, service and sales.
 * Golden A/S staff only. Prices and values are shown to those whose role may see financial data (of_visible()).
 */
const EQS_STATUS = ['offered', 'active', 'paused', 'ended', 'declined'];
const EQS_TONE = ['offered' => 'gold', 'active' => 'green', 'paused' => 'mute', 'ended' => 'mute', 'declined' => 'bad'];
const EQS_VTONE = ['due' => 'gold', 'planned' => 'navy', 'done' => 'green', 'skipped' => 'mute'];
const EQS_SOON_DAYS = 30;      // a visit is announced this many days before it is due
const EQS_END_DAYS = 60;       // an agreement that ends is announced this many days before

function eqs_has(): bool { static $h = null; if ($h === null) { try { $h = function_exists('eq_has') && eq_has() && (bool) scalar("SHOW TABLES LIKE 'eq_svc_plans'"); } catch (Throwable $e) { $h = false; } } return $h; }
function eqs_can(): bool { return eqs_has() && is_staff(); }
function eqs_money(): bool { return eqs_can() && (!function_exists('of_visible') || of_visible()); }
/** Who writes agreements, visits and hours: management, those who may see financial data (sales, accounting), and the project / service / technical managers. */
function eqs_can_edit(): bool {
    if (!eqs_can()) return false; if (is_cp_admin() || (function_exists('mgmt_can') && mgmt_can()) || eqs_money()) return true;
    return (bool) preg_match('/project manager|service manager|technical manager|sales/', function_exists('cp_role_name') ? cp_role_name() : '');
}
function eqs_pill(string $s): string { return pill(EQS_TONE[$s] ?? 'mute', t('eqs.st_' . $s)); }
function eqs_vpill(array $v): string { $late = in_array($v['status'], ['due', 'planned'], true) && (string)$v['due_date'] < date('Y-m-d'); return pill($late ? 'bad' : (EQS_VTONE[$v['status']] ?? 'mute'), t($late ? 'eqs.v_late' : 'eqs.v_' . $v['status'])); }
function eqs_d($v): ?string { $v = trim((string)$v); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)) ? $v : null; }
function eqs_txt($v, int $n): ?string { return mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', (string)$v)), 0, $n) ?: null; }
/** A number as typed: 1850 · 1850.50 · 1850,50 · 1,850.00 · 1.850,00 · 1 850,5. Null when it is not one. */
function eqs_num($v): ?float {
    $v = preg_replace('/[\s\x{00A0}]+/u', '', trim((string)$v)); if ($v === '') return null; $c = strrpos($v, ','); $d = strrpos($v, '.');
    if ($c !== false && $d !== false) $v = $c > $d ? str_replace(',', '.', str_replace('.', '', $v)) : str_replace(',', '', $v);
    elseif ($c !== false) $v = preg_match('/^\d{1,3}(,\d{3})+$/', $v) ? str_replace(',', '', $v) : str_replace(',', '.', $v);
    return is_numeric($v) && (float)$v >= 0 && (float)$v < 1e10 ? round((float)$v, 2) : null;
}
function eqs_staff(): array { return all("SELECT id, full_name FROM customer_users WHERE role IN ('staff','admin') AND is_active = 1 ORDER BY full_name"); }
function eqs_add_months(string $d, int $m): string { $x = new DateTime($d); $day = (int)$x->format('j'); $x->modify('first day of this month')->modify('+' . $m . ' month'); $x->setDate((int)$x->format('Y'), (int)$x->format('n'), min($day, (int)$x->format('t'))); return $x->format('Y-m-d'); }
/** The contract year that holds a day: [from, to] counted from the start of the agreement. */
function eqs_year(array $p, ?string $day = null): array {
    $day = $day ?: date('Y-m-d'); $from = (string)$p['start_date']; if ($day < $from) return [$from, date('Y-m-d', strtotime(eqs_add_months($from, 12) . ' -1 day'))];
    for ($i = 0; $i < 60; $i++) { $next = eqs_add_months((string)$p['start_date'], 12 * ($i + 1)); if ($day < $next) return [eqs_add_months((string)$p['start_date'], 12 * $i), date('Y-m-d', strtotime($next . ' -1 day'))]; }
    return [$from, $day];
}
/** The offer of the portal with this number (the latest revision), or null. */
function eqs_offer_find(string $no): ?array { $no = trim($no); if ($no === '' || !function_exists('of_has') || !of_has()) return null; try { return one('SELECT id, offer_no, revision, title, amount, currency, status, valid_until FROM offers WHERE offer_no = ? ORDER BY id DESC LIMIT 1', [$no]) ?: null; } catch (Throwable $e) { return null; } }

function eqs_plan(int $id): ?array { return eqs_has() ? (one('SELECT p.*, e.serial_no, e.maker, e.family, e.vessel_id, pm.full_name AS pm_name, su.full_name AS sales_name, o.offer_no AS o_no, o.status AS o_status, o.amount AS o_amount, o.valid_until AS o_valid
    FROM eq_svc_plans p JOIN equipment e ON e.id = p.equipment_id LEFT JOIN customer_users pm ON pm.id = p.pm_user_id LEFT JOIN customer_users su ON su.id = p.sales_user_id LEFT JOIN offers o ON o.id = p.offer_id WHERE p.id = ?', [$id]) ?: null) : null; }
function eqs_plans(int $eqId): array { return eqs_has() ? all('SELECT p.*, pm.full_name AS pm_name, su.full_name AS sales_name, o.offer_no AS o_no, o.status AS o_status, o.amount AS o_amount, o.valid_until AS o_valid
    FROM eq_svc_plans p LEFT JOIN customer_users pm ON pm.id = p.pm_user_id LEFT JOIN customer_users su ON su.id = p.sales_user_id LEFT JOIN offers o ON o.id = p.offer_id WHERE p.equipment_id = ? ORDER BY FIELD(p.status, \'active\', \'offered\', \'paused\', \'ended\', \'declined\'), p.id DESC', [$eqId]) : []; }
function eqs_visits(int $planId): array { return all('SELECT v.*, u.full_name AS engineer FROM eq_svc_visits v LEFT JOIN customer_users u ON u.id = v.engineer_id WHERE v.plan_id = ? ORDER BY v.due_date DESC, v.id DESC LIMIT 60', [$planId]); }
function eqs_hours(int $planId): array { return all('SELECT h.*, u.full_name AS by_name FROM eq_svc_hours h LEFT JOIN customer_users u ON u.id = h.user_id WHERE h.plan_id = ? ORDER BY h.work_date DESC, h.id DESC LIMIT 200', [$planId]); }
/** Free manhours of the running contract year: [given, used, left, from, to]. */
function eqs_free(array $p): array { [$a, $b] = eqs_year($p); $used = (float) scalar('SELECT COALESCE(SUM(hours), 0) FROM eq_svc_hours WHERE plan_id = ? AND work_date BETWEEN ? AND ?', [(int)$p['id'], $a, $b]); $g = (float)$p['free_hours']; return ['given' => $g, 'used' => $used, 'left' => round($g - $used, 1), 'from' => $a, 'to' => $b]; }
/** The open visit of an agreement (due or planned), or null. */
function eqs_open_visit(int $planId): ?array { return one("SELECT * FROM eq_svc_visits WHERE plan_id = ? AND status IN ('due','planned') ORDER BY due_date LIMIT 1", [$planId]) ?: null; }
/** An active agreement always has one open visit: the first on the day given, the following ones one interval after the last. */
function eqs_ensure_visit(array $p, ?string $due = null): ?int {
    if ($p['status'] !== 'active' || eqs_open_visit((int)$p['id'])) return null;
    if (!$due) { $last = one("SELECT due_date FROM eq_svc_visits WHERE plan_id = ? ORDER BY due_date DESC LIMIT 1", [(int)$p['id']]); $due = $last ? eqs_add_months((string)$last['due_date'], (int)$p['interval_months']) : (string)$p['start_date']; }
    if ($p['end_date'] && $due > (string)$p['end_date']) return null;
    q('INSERT INTO eq_svc_visits (plan_id, equipment_id, due_date, amount, offer_ref) VALUES (?,?,?,?,?)', [(int)$p['id'], (int)$p['equipment_id'], $due, $p['price'], $p['offer_ref']]); return (int) db()->lastInsertId();
}
function eqs_plan_save_from_post(): int {
    if (!eqs_can_edit()) throw new RuntimeException(t('err.noaccess')); $id = (int)($_POST['plan_id'] ?? 0); $old = $id ? eqs_plan($id) : null; if ($id && !$old) throw new RuntimeException(t('err.notfound'));
    $eq = $old ? (int)$old['equipment_id'] : (int)($_POST['equipment_id'] ?? 0); if (!eq_get($eq)) throw new RuntimeException(t('err.notfound'));
    $title = eqs_txt($_POST['title'] ?? '', 160) ?: t('eqs.def_title'); $iv = max(1, min(60, (int)($_POST['interval_months'] ?? 12)));
    $start = eqs_d($_POST['start_date'] ?? '') ?: throw new RuntimeException(t('eqs.e_start')); $end = eqs_d($_POST['end_date'] ?? ''); if ($end && $end < $start) throw new RuntimeException(t('eqs.e_end'));
    $st = in_array($_POST['status'] ?? '', EQS_STATUS, true) ? $_POST['status'] : 'offered'; $ref = eqs_txt($_POST['offer_ref'] ?? '', 80); $of = $ref ? eqs_offer_find($ref) : null;
    $price = eqs_money() ? eqs_num($_POST['price'] ?? '') : ($old['price'] ?? null); if (eqs_money() && $price === null && $of) $price = (float)$of['amount'];
    $fh = eqs_num($_POST['free_hours'] ?? '') ?? 0.0; if ($fh > 2000) throw new RuntimeException(t('eqs.e_hours'));
    $uid = fn(string $k) => ($x = (int)($_POST[$k] ?? 0)) && scalar("SELECT id FROM customer_users WHERE id = ? AND role IN ('staff','admin')", [$x]) ? $x : null;
    $a = [$title, $iv, $start, $end, $of ? (int)$of['id'] : null, $ref, $price, $fh, $st, $uid('pm_user_id'), $uid('sales_user_id'), eqs_txt($_POST['scope'] ?? '', 2000), eqs_txt($_POST['notes'] ?? '', 2000)];
    if ($id) q('UPDATE eq_svc_plans SET title = ?, interval_months = ?, start_date = ?, end_date = ?, offer_id = ?, offer_ref = ?, price = ?, free_hours = ?, status = ?, pm_user_id = ?, sales_user_id = ?, scope = ?, notes = ?, told_end = NULL WHERE id = ?', [...$a, $id]);
    else { q('INSERT INTO eq_svc_plans (title, interval_months, start_date, end_date, offer_id, offer_ref, price, free_hours, status, pm_user_id, sales_user_id, scope, notes, equipment_id, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$a, $eq, (int)(current_user()['id'] ?? 0) ?: null]); $id = (int) db()->lastInsertId(); }
    $p = eqs_plan($id); $first = eqs_d($_POST['first_due'] ?? '');
    if ($p['status'] === 'active') { $o = eqs_open_visit($id); if (!$o) eqs_ensure_visit($p, $first ?: null); elseif ($first && $o['status'] === 'due' && $first !== (string)$o['due_date']) q('UPDATE eq_svc_visits SET due_date = ?, told_soon = 0, told_late = 0 WHERE id = ?', [$first, (int)$o['id']]); }
    return $id;
}
function eqs_plan_delete(int $id): int { if (!eqs_can_edit() || !(is_cp_admin() || (function_exists('mgmt_can') && mgmt_can()))) throw new RuntimeException(t('err.noaccess')); $p = eqs_plan($id); if (!$p) throw new RuntimeException(t('err.notfound'));
    if (scalar("SELECT COUNT(*) FROM eq_svc_visits WHERE plan_id = ? AND status = 'done'", [$id]) || scalar('SELECT COUNT(*) FROM eq_svc_hours WHERE plan_id = ?', [$id])) throw new RuntimeException(t('eqs.e_delete'));
    q('DELETE FROM eq_svc_visits WHERE plan_id = ?', [$id]); q('DELETE FROM eq_svc_plans WHERE id = ?', [$id]); return (int)$p['equipment_id']; }
function eqs_visit(int $id): array { $v = eqs_has() ? one('SELECT * FROM eq_svc_visits WHERE id = ?', [$id]) : null; if (!$v) throw new RuntimeException(t('err.notfound')); return $v; }
/** One visit is planned, done, skipped or opened again. Returns the id of the unit. */
function eqs_visit_from_post(): int {
    if (!eqs_can_edit()) throw new RuntimeException(t('err.noaccess')); $v = eqs_visit((int)($_POST['visit_id'] ?? 0)); $p = eqs_plan((int)$v['plan_id']); $do = (string)($_POST['do'] ?? ''); $vid = (int)$v['id']; $me = current_user();
    $note = eqs_txt($_POST['note'] ?? '', 500); $ref = eqs_txt($_POST['offer_ref'] ?? '', 80); $amt = eqs_money() && isset($_POST['amount']) ? eqs_num($_POST['amount']) : $v['amount'];
    if ($do === 'plan') { if (!in_array($v['status'], ['due', 'planned'], true)) throw new RuntimeException(t('err.notfound'));
        $d = eqs_d($_POST['planned_date'] ?? '') ?: throw new RuntimeException(t('eqs.e_planned')); $eng = ($x = (int)($_POST['engineer_id'] ?? 0)) && scalar("SELECT id FROM customer_users WHERE id = ? AND role IN ('staff','admin') AND is_active = 1", [$x]) ? $x : null;
        q("UPDATE eq_svc_visits SET status = 'planned', planned_date = ?, engineer_id = ?, note = ?, offer_ref = ?, amount = ? WHERE id = ?", [$d, $eng, $note, $ref ?: $v['offer_ref'], $amt, $vid]);
        if ($eng && $eng !== (int)($me['id'] ?? 0) && function_exists('nf_push')) { try { nf_push([$eng], 'eqs', 'eqs:plan:' . $vid . ':' . $d, t('eqs.nf_planned', ['sn' => (string)$p['serial_no'], 'd' => fmt_date($d)]), (string)$p['title'] . ($note ? ' — ' . $note : ''), url('equipment_view', ['id' => (int)$p['equipment_id']]) . '#eqs', (int)$me['id'], (string)$me['full_name']); } catch (Throwable $e) {} }
    } elseif ($do === 'done' || $do === 'skip') { if (!in_array($v['status'], ['due', 'planned'], true)) throw new RuntimeException(t('err.notfound'));
        if ($do === 'done') { $d = eqs_d($_POST['done_date'] ?? '') ?: date('Y-m-d'); if ($d > date('Y-m-d')) throw new RuntimeException(t('eqs.e_done_future')); $rep = eqs_txt($_POST['report_no'] ?? '', 60);
            q("UPDATE eq_svc_visits SET status = 'done', done_date = ?, report_no = ?, note = ?, offer_ref = ?, amount = ? WHERE id = ?", [$d, $rep, $note, $ref ?: $v['offer_ref'], $amt, $vid]);
            if (!$rep) { try { q("INSERT INTO equipment_history (equipment_id, hist_date, kind, body, source, created_by) VALUES (?,?,?,?,?,?)", [(int)$p['equipment_id'], $d, 'maintenance', mb_substr((string)$p['title'] . ($note ? ' — ' . $note : ''), 0, 1000), 'manual', (int)($me['id'] ?? 0) ?: null]); } catch (Throwable $e) { error_log('[eqs] history: ' . $e->getMessage()); } }
        } else { if (!$note) throw new RuntimeException(t('eqs.e_skip_note')); q("UPDATE eq_svc_visits SET status = 'skipped', note = ? WHERE id = ?", [$note, $vid]); }
        eqs_ensure_visit(eqs_plan((int)$p['id']));
    } elseif ($do === 'reopen') { if (!in_array($v['status'], ['done', 'skipped'], true)) throw new RuntimeException(t('err.notfound')); $o = eqs_open_visit((int)$p['id']); if ($o && $o['status'] === 'due' && !$o['planned_date']) q('DELETE FROM eq_svc_visits WHERE id = ?', [(int)$o['id']]); elseif ($o) throw new RuntimeException(t('eqs.e_reopen'));
        q("UPDATE eq_svc_visits SET status = ?, done_date = NULL WHERE id = ?", [$v['planned_date'] ? 'planned' : 'due', $vid]);
    } elseif ($do === 'due') { if ($v['status'] !== 'due' && $v['status'] !== 'planned') throw new RuntimeException(t('err.notfound')); $d = eqs_d($_POST['due_date'] ?? '') ?: throw new RuntimeException(t('eqs.e_start')); q('UPDATE eq_svc_visits SET due_date = ?, told_soon = 0, told_late = 0 WHERE id = ?', [$d, $vid]);
    } else throw new RuntimeException(t('err.notfound'));
    return (int)$p['equipment_id'];
}
function eqs_hours_from_post(): int {
    if (!eqs_can_edit()) throw new RuntimeException(t('err.noaccess')); $p = eqs_plan((int)($_POST['plan_id'] ?? 0)); if (!$p) throw new RuntimeException(t('err.notfound'));
    if (!empty($_POST['delete_id'])) { q('DELETE FROM eq_svc_hours WHERE id = ? AND plan_id = ?', [(int)$_POST['delete_id'], (int)$p['id']]); return (int)$p['equipment_id']; }
    $d = eqs_d($_POST['work_date'] ?? '') ?: date('Y-m-d'); if ($d > date('Y-m-d')) throw new RuntimeException(t('eqs.e_done_future')); $h = eqs_num($_POST['hours'] ?? ''); if (!$h || $h > 500) throw new RuntimeException(t('eqs.e_hours'));
    q('INSERT INTO eq_svc_hours (plan_id, equipment_id, work_date, hours, note, report_no, user_id) VALUES (?,?,?,?,?,?,?)', [(int)$p['id'], (int)$p['equipment_id'], $d, round($h, 1), eqs_txt($_POST['note'] ?? '', 300), eqs_txt($_POST['report_no'] ?? '', 60), (int)(current_user()['id'] ?? 0) ?: null]);
    return (int)$p['equipment_id'];
}
/** The register: one line per agreement with its unit, vessel, customer, the open visit, the last service and the free manhours of the running contract year. */
function eqs_register(array $f = []): array {
    if (!eqs_can()) return []; $w = ['1 = 1']; $a = [];
    if (!empty($f['status']) && in_array($f['status'], EQS_STATUS, true)) { $w[] = 'p.status = ?'; $a[] = $f['status']; } elseif (($f['status'] ?? '') === '') $w[] = "p.status IN ('active','offered','paused')";
    if (!empty($f['maker'])) { $w[] = 'e.maker = ?'; $a[] = (string)$f['maker']; }
    if (!empty($f['pm'])) { $w[] = '(p.pm_user_id = ? OR p.sales_user_id = ?)'; array_push($a, (int)$f['pm'], (int)$f['pm']); }
    if (!empty($f['q'])) { $l = '%' . $f['q'] . '%'; $w[] = '(e.serial_no LIKE ? OR v.name LIKE ? OR c.name LIKE ? OR p.title LIKE ? OR p.offer_ref LIKE ? OR e.family LIKE ?)'; array_push($a, $l, $l, $l, $l, $l, $l); }
    $rows = all("SELECT p.*, e.serial_no, e.maker, e.family, e.model, e.site_name, e.vessel_id, v.name AS vessel, c.name AS customer, pm.full_name AS pm_name, su.full_name AS sales_name, o.status AS o_status, o.valid_until AS o_valid,
            ov.id AS v_id, ov.due_date AS v_due, ov.planned_date AS v_planned, ov.status AS v_status, eu.full_name AS v_engineer,
            (SELECT MAX(d.done_date) FROM eq_svc_visits d WHERE d.plan_id = p.id AND d.status = 'done') AS last_done
        FROM eq_svc_plans p JOIN equipment e ON e.id = p.equipment_id LEFT JOIN vessels v ON v.id = e.vessel_id LEFT JOIN customers c ON c.id = v.customer_id
        LEFT JOIN customer_users pm ON pm.id = p.pm_user_id LEFT JOIN customer_users su ON su.id = p.sales_user_id LEFT JOIN offers o ON o.id = p.offer_id
        LEFT JOIN eq_svc_visits ov ON ov.id = (SELECT x.id FROM eq_svc_visits x WHERE x.plan_id = p.id AND x.status IN ('due','planned') ORDER BY x.due_date LIMIT 1)
        LEFT JOIN customer_users eu ON eu.id = ov.engineer_id
        WHERE " . implode(' AND ', $w) . " ORDER BY (ov.due_date IS NULL), ov.due_date, e.serial_no LIMIT 2000", $a);
    $today = date('Y-m-d'); $win = (string)($f['due'] ?? '');
    foreach ($rows as $k => &$r) { $fr = eqs_free($r); $r['free'] = $fr; $r['late'] = $r['v_due'] && $r['v_due'] < $today; $r['days'] = $r['v_due'] ? (int) round((strtotime((string)$r['v_due']) - strtotime($today)) / 86400) : null;
        if ($win === 'late' && !$r['late']) unset($rows[$k]); elseif (ctype_digit($win) && ($r['days'] === null || $r['days'] > (int)$win)) unset($rows[$k]); elseif ($win === 'none' && $r['v_due']) unset($rows[$k]); } unset($r);
    return array_values($rows);
}
/** Figures of the register. */
function eqs_stats(): array {
    $o = ['active' => 0, 'offered' => 0, 'late' => 0, 'soon' => 0, 'value' => 0.0, 'offered_value' => 0.0, 'free_given' => 0.0, 'free_used' => 0.0, 'done_year' => 0, 'done_value' => 0.0]; if (!eqs_can()) return $o;
    foreach (eqs_register(['status' => '']) as $r) { if ($r['status'] === 'active') { $o['active']++; $o['value'] += (float)$r['price'] * 12 / max(1, (int)$r['interval_months']); $o['free_given'] += $r['free']['given']; $o['free_used'] += $r['free']['used']; if ($r['late']) $o['late']++; elseif ($r['days'] !== null && $r['days'] <= EQS_SOON_DAYS) $o['soon']++; }
        elseif ($r['status'] === 'offered') { $o['offered']++; $o['offered_value'] += (float)$r['price'] * 12 / max(1, (int)$r['interval_months']); } }
    $d = one("SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS v FROM eq_svc_visits WHERE status = 'done' AND done_date >= ?", [date('Y-01-01')]); $o['done_year'] = (int)$d['n']; $o['done_value'] = (float)$d['v'];
    return $o;
}
/** The visits of the coming months (and the late ones), for the schedule. */
function eqs_schedule(int $months = 12): array {
    if (!eqs_can()) return []; $to = eqs_add_months(date('Y-m-01'), $months);
    return all("SELECT x.*, p.title, p.status AS p_status, p.interval_months, e.serial_no, e.maker, e.family, v.name AS vessel, c.name AS customer, u.full_name AS engineer, pm.full_name AS pm_name
        FROM eq_svc_visits x JOIN eq_svc_plans p ON p.id = x.plan_id AND p.status = 'active' JOIN equipment e ON e.id = x.equipment_id LEFT JOIN vessels v ON v.id = e.vessel_id LEFT JOIN customers c ON c.id = v.customer_id
        LEFT JOIN customer_users u ON u.id = x.engineer_id LEFT JOIN customer_users pm ON pm.id = p.pm_user_id
        WHERE x.status IN ('due','planned') AND x.due_date < ? ORDER BY COALESCE(x.planned_date, x.due_date), e.serial_no LIMIT 1000", [$to]);
}
/** Services done per year with their value — the sales picture of the repeated work. */
function eqs_years(): array { return eqs_can() ? all("SELECT YEAR(done_date) AS y, COUNT(*) AS n, COALESCE(SUM(amount), 0) AS v FROM eq_svc_visits WHERE status = 'done' GROUP BY y ORDER BY y DESC LIMIT 8") : []; }
/** Once a day: a visit that comes due within EQS_SOON_DAYS, a visit that is late, an agreement that ends — the project manager and the sales person of the agreement are told once. */
function eqs_sweep(): int {
    if (!eqs_has() || !function_exists('nf_push') || (string) cp_setting('eqs_day', '') === date('Y-m-d')) return 0; cp_setting_set('eqs_day', date('Y-m-d')); $n = 0; $today = date('Y-m-d');
    $to = function (array $r): array { $ids = array_values(array_unique(array_filter([(int)$r['pm_user_id'], (int)$r['sales_user_id'], (int)($r['engineer_id'] ?? 0)]))); return $ids ?: array_filter([(int)$r['created_by']]); };
    $lg = fn(int $uid) => (string)(scalar('SELECT locale FROM customer_users WHERE id = ?', [$uid]) ?: 'en'); $tx = fn(string $k, int $uid, array $v) => function_exists('t_in') ? t_in($k, $lg($uid), $v) : t($k, $v);
    foreach (all("SELECT x.id, x.due_date, x.status, x.engineer_id, x.told_soon, x.told_late, p.title, p.pm_user_id, p.sales_user_id, p.created_by, p.equipment_id, e.serial_no, v.name AS vessel
        FROM eq_svc_visits x JOIN eq_svc_plans p ON p.id = x.plan_id AND p.status = 'active' JOIN equipment e ON e.id = x.equipment_id LEFT JOIN vessels v ON v.id = e.vessel_id
        WHERE x.status IN ('due','planned') AND ((x.told_soon = 0 AND x.due_date <= ? + INTERVAL " . EQS_SOON_DAYS . " DAY) OR (x.told_late = 0 AND x.due_date < ?)) LIMIT 300", [$today, $today]) as $r) {
        $late = (string)$r['due_date'] < $today; if ($late && $r['told_late']) continue; q('UPDATE eq_svc_visits SET told_soon = 1' . ($late ? ', told_late = 1' : '') . ' WHERE id = ?', [(int)$r['id']]);
        foreach ($to($r) as $uid) { try { nf_push([$uid], 'eqs', 'eqs:' . ($late ? 'late' : 'soon') . ':' . (int)$r['id'], $tx($late ? 'eqs.nf_late' : 'eqs.nf_soon', $uid, ['sn' => (string)$r['serial_no'], 'd' => fmt_date((string)$r['due_date'])]), trim((string)$r['title'] . ($r['vessel'] ? ' · ' . $r['vessel'] : '')), url('equipment_view', ['id' => (int)$r['equipment_id']]) . '#eqs', null, null); $n++; } catch (Throwable $e) {} } }
    foreach (all("SELECT p.id, p.title, p.end_date, p.pm_user_id, p.sales_user_id, p.created_by, p.equipment_id, e.serial_no FROM eq_svc_plans p JOIN equipment e ON e.id = p.equipment_id WHERE p.status = 'active' AND p.end_date IS NOT NULL AND p.told_end IS NULL AND p.end_date <= ? + INTERVAL " . EQS_END_DAYS . " DAY LIMIT 200", [$today]) as $r) {
        q('UPDATE eq_svc_plans SET told_end = ? WHERE id = ?', [$today, (int)$r['id']]);
        foreach ($to($r) as $uid) { try { nf_push([$uid], 'eqs', 'eqs:end:' . (int)$r['id'] . ':' . $r['end_date'], $tx('eqs.nf_end', $uid, ['sn' => (string)$r['serial_no'], 'd' => fmt_date((string)$r['end_date'])]), (string)$r['title'], url('equipment_view', ['id' => (int)$r['equipment_id']]) . '#eqs', null, null); $n++; } catch (Throwable $e) {} } }
    return $n;
}
function eqs_handle_action(string $action): bool {
    if (!in_array($action, ['eqs_plan_save', 'eqs_plan_delete', 'eqs_visit', 'eqs_hours'], true)) return false; require_staff();
    $back = function (int $eq, string $key) { flash('good', t($key)); redirect('equipment_view', ['id' => $eq, '_r' => uniqid()], '#eqs'); };
    try {
        if ($action === 'eqs_plan_save') { $id = eqs_plan_save_from_post(); $back((int) eqs_plan($id)['equipment_id'], 'eqs.saved'); }
        if ($action === 'eqs_plan_delete') $back(eqs_plan_delete((int)($_POST['plan_id'] ?? 0)), 'eqs.deleted');
        if ($action === 'eqs_visit') $back(eqs_visit_from_post(), 'eqs.visit_saved');
        if ($action === 'eqs_hours') $back(eqs_hours_from_post(), 'eqs.hours_saved');
    } catch (RuntimeException $e) { flash('bad', $e->getMessage()); $eq = (int)($_POST['equipment_id'] ?? 0); if ($eq) redirect('equipment_view', ['id' => $eq, '_r' => uniqid()], '#eqs'); redirect('eq_services'); }
    return true;
}
