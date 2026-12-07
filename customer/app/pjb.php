<?php
/**
 * GAS-CP-R97-344 — Project dashboard: one main project on one page.
 *
 *   board    : one row per sub-project, one column per subject — status, offer, requisitions, RFQ, purchase orders, production,
 *              open items, parts budget, labour budget, delivery and forecast. Each cell is «in order», «in progress», «needs attention»
 *              or «not applicable», and opens the list behind it, filtered to that project and sub-project.
 *   forecast : per sub-project its deadline plus the largest delay that can be seen today (a late order, a late answer to an RFQ,
 *              a requisition past its needed-by date, a production order past its planned end, the deadline itself passed);
 *              for the project the latest of these and of its own delivery date — or the date the project manager sets, with a reason.
 *   delays   : the causes found, with the document behind each, and the notes of the project manager.
 *
 * Staff only, within the projects the account may see. Budget cells only for accounts that see budgets (bg_can()). No amounts elsewhere.
 * Everything is read in grouped statements per project — nothing per cell.
 */
declare(strict_types=1);

function pjb_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'pj_forecast'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** The project, when this account may see it; null otherwise. */
function pjb_project(int $pid): ?array { if (!is_staff() || !$pid) return null; [$sc, $sa] = scope_sql('p'); return one("SELECT p.*, v.name AS vessel, c.name AS customer_name, u.full_name AS pm_name FROM projects p LEFT JOIN vessels v ON v.id = p.vessel_id LEFT JOIN customers c ON c.id = p.customer_id LEFT JOIN customer_users u ON u.id = p.pm_user_id WHERE p.id = ? AND {$sc}", array_merge([$pid], $sa)) ?: null; }
function pjb_can_edit(array $P): bool { $u = current_user(); return pjb_has() && is_staff() && (is_cp_admin() || (function_exists('mgmt_can') && mgmt_can()) || (int)($P['pm_user_id'] ?? 0) === (int)$u['id'] || (function_exists('xs_can_edit') && xs_can_edit((int)$P['id']))); }
/** Projects for the picker of the page: those in scope, active first. */
function pjb_projects(): array { if (!is_staff()) return []; [$sc, $sa] = scope_sql('p'); return all("SELECT p.id, p.project_code, p.name, p.status FROM projects p WHERE {$sc} AND p.status IN ('active','quoted','onhold','planned') ORDER BY p.status = 'active' DESC, p.project_code DESC LIMIT 600", $sa); }
/** Amounts per currency as one text: «12.345 EUR · 800 USD». */
function pjb_money(array $byCur): string { $o = []; foreach ($byCur as $c => $v) $o[] = number_format((float)$v, 0, ',', '.') . ' ' . $c; return implode(' · ', $o); }
function pjb_days(string $from, string $to): int { return (int) floor((strtotime($to) - strtotime($from)) / 86400); }
function pjb_cell(string $state, string $main, string $sub = '', string $url = ''): array { return ['state' => $state, 'main' => $main, 'sub' => $sub, 'url' => $url]; }
/* ---- R97-350: the dashboard by vessel (several projects, possibly of several companies) and the choice of the sub-projects shown ---- */
/** Vessels that have projects this account may see: id, name, how many projects and how many customers. */
function pjb_vessels(): array { if (!is_staff()) return []; [$sc, $sa] = scope_sql('p'); return all("SELECT v.id, v.name, COUNT(*) AS n, COUNT(DISTINCT p.customer_id) AS nc FROM projects p JOIN vessels v ON v.id = p.vessel_id WHERE {$sc} AND p.status <> 'cancelled' GROUP BY v.id, v.name ORDER BY v.name LIMIT 1500", $sa); }
/** The projects of a vessel this account may see, the running ones first — whoever the customer is. */
function pjb_vessel_projects(int $vid): array { if (!is_staff() || !$vid) return []; [$sc, $sa] = scope_sql('p'); return all("SELECT p.*, v.name AS vessel, c.name AS customer_name, u.full_name AS pm_name FROM projects p LEFT JOIN vessels v ON v.id = p.vessel_id LEFT JOIN customers c ON c.id = p.customer_id LEFT JOIN customer_users u ON u.id = p.pm_user_id WHERE p.vessel_id = ? AND {$sc} AND p.status <> 'cancelled' ORDER BY FIELD(p.status, 'active', 'onhold', 'planned', 'quoted') = 0, FIELD(p.status, 'active', 'onhold', 'planned', 'quoted'), p.project_code DESC LIMIT 60", array_merge([$vid], $sa)); }
/** What a row of the board is for the filter: 'done' (delivered), 'attention' (a red cell) or 'open'. The row of the documents without a sub-project is never 'done'. */
function pjb_row_kind(array $r): string { if ($r['sub'] && ($r['cells']['status']['state'] ?? '') === 'ok') return 'done'; foreach ($r['cells'] as $c) if ($c['state'] === 'bad') return 'attention'; return 'open'; }
/* R97-351: the rows are chosen by status, several at once. */
const PJB_ST = ['quoted', 'active', 'onhold', 'completed'];
/** The status of a row for the filter: 'completed' when delivered, otherwise the status of the sub-project (quoted, active, on hold); the row of the documents without a sub-project counts as active. */
function pjb_row_status(array $r): string { if (!$r['sub']) return 'active'; if (pjb_row_kind($r) === 'done') return 'completed'; $st = (string)$r['sub']['status']; return in_array($st, ['quoted', 'onhold'], true) ? $st : 'active'; }
/** What the address asks for: ['st' => statuses ticked, 'att' => only rows with a red cell, 'q' => words, 'keep' => the same for links, 'default' => bool]. Nothing ticked = every status but completed. The older &show= is still read. */
function pjb_filter(): array {
    $def = array_values(array_diff(PJB_ST, ['completed'])); $g = $_GET['st'] ?? null; $old = (string)($_GET['show'] ?? '');
    $st = is_array($g) ? array_values(array_intersect(PJB_ST, array_map('strval', array_filter($g, 'is_scalar')))) : ($old === 'all' ? PJB_ST : ($old === 'done' ? ['completed'] : []));
    if (!$st) $st = $def; $att = !empty($_GET['att']) || $old === 'attention'; $q = mb_substr(trim((string)(is_scalar($_GET['q'] ?? '') ? $_GET['q'] ?? '' : '')), 0, 60);
    $keep = []; if ($st !== $def) $keep['st'] = $st; if ($att) $keep['att'] = 1; if ($q !== '') $keep['q'] = $q;
    return ['st' => $st, 'att' => $att, 'q' => $q, 'keep' => $keep, 'default' => $st === $def && !$att && $q === ''];
}
/** The rows of a board that pass the filter. */
function pjb_rows_shown(array $rows, array $F): array {
    $q = mb_strtolower($F['q']);
    return array_values(array_filter($rows, function ($r) use ($F, $q) {
        if (!in_array(pjb_row_status($r), $F['st'], true)) return false; if ($F['att'] && pjb_row_kind($r) !== 'attention') return false;
        if ($q !== '') { $hay = mb_strtolower($r['sub'] ? $r['sub']['code'] . ' ' . $r['sub']['name'] : t('pjb.project_level')); foreach (preg_split('/\s+/', $q) as $w) if ($w !== '' && !str_contains($hay, $w)) return false; }
        return true; }));
}
/** How many rows a board has per status, with a red cell, and in all. */
function pjb_row_counts(array $rows): array { $c = array_fill_keys(PJB_ST, 0) + ['attention' => 0, 'all' => count($rows)]; foreach ($rows as $r) { $c[pjb_row_status($r)]++; if (pjb_row_kind($r) === 'attention') $c['attention']++; } return $c; }
/** A project counts as completed on the vessel page when it is closed, or when every sub-project is delivered. */
function pjb_project_done(array $P, array $D): bool { if (in_array((string)$P['status'], ['completed', 'closed', 'delivered', 'archived'], true)) return true; $subs = array_filter($D['rows'], fn($r) => $r['sub']); return $subs && !array_filter($D['rows'], fn($r) => pjb_row_kind($r) !== 'done'); }

/** The stage a sub-project is in: the first stage that applies and is not complete. */
function pjb_stage(array $s): array {
    $pct = overall_pct($s); if (!empty($s['completed_at']) || in_array($s['status'], ['completed', 'closed', 'delivered'], true) || $pct >= 100) return ['done', t('pjb.st_done'), 100];
    foreach (stage_defs() as $d) { $v = (int)($s[$d['col']] ?? 0); if ($v >= 0 && $v < 100) return [$pct > 0 ? 'run' : 'todo', t($d['key']), $pct]; }
    return ['run', t('pjb.st_open'), $pct];
}

/** Everything the dashboard of one project shows. */
function pjb_data(array $P): array {
    $pid = (int)$P['id']; $today = date('Y-m-d'); $dt = fn($v) => $v ? fmt_date(substr((string)$v, 0, 10)) : '—'; $withBudget = function_exists('bg_can') && bg_can();
    $subs = all("SELECT * FROM subprojects WHERE project_id = ? AND status <> 'cancelled' ORDER BY sort_order, code", [$pid]); $R = [];
    $blank = fn() => ['of' => [], 'pr' => [], 'rfq' => [], 'po' => [], 'pd' => [], 'iss' => ['n' => 0, 'over' => 0, 'next' => null], 'delays' => []];
    foreach ($subs as $s) $R[(int)$s['id']] = ['sub' => $s] + $blank(); $R[0] = ['sub' => null] + $blank();   // 0 = documents of the project without a sub-project
    $key = fn($sid) => isset($R[(int)$sid]) ? (int)$sid : 0; $cause = function (int $k, int $days, string $text, string $url) use (&$R) { if ($days > 0) $R[$k]['delays'][] = ['days' => $days, 'text' => $text, 'url' => $url]; };
    $lp = ['project' => $pid]; $po = function_exists('po_has') && po_has() && function_exists('po_can') && po_can();
    // offers
    if (function_exists('of_has') && of_has() && of_visible()) foreach (all('SELECT id, subproject_id, status, offer_no, sq_no, valid_until, amount, currency FROM offers WHERE project_id = ?', [$pid]) as $o) $R[$key($o['subproject_id'])]['of'][] = $o + ['b' => $o['status'] === 'draft' ? 'draft' : of_status_behaves((string)$o['status'])];
    // requisitions with their flow
    if (function_exists('prf_has') && prf_has() && function_exists('prq_can') && prq_can()) { $rq = all("SELECT r.* FROM pr_requests r WHERE r.project_id = ? AND r.status NOT IN ('draft','cancelled')", [$pid]); $FL = prf_flows($rq);
        foreach ($rq as $r) { $f = $FL[(int)$r['id']] ?? ['stage' => '', 'late' => false]; $k = $key($r['subproject_id']); $R[$k]['pr'][] = ['id' => (int)$r['id'], 'no' => $r['pr_no'], 'status' => $r['status'], 'stage' => $f['stage'], 'late' => $f['late']];
            if ($f['late'] && in_array($f['stage'], ['buy'], true) && !empty($r['need_date']) && $r['need_date'] < $today) $cause($k, pjb_days((string)$r['need_date'], $today), t('pjb.d_pr', ['no' => $r['pr_no'], 'd' => $dt($r['need_date'])]), url('requisition', ['id' => (int)$r['id']])); } }
    // requests for quotation and purchase orders
    if ($po) { $ids = [];
        foreach (all("SELECT o.id, o.kind, o.po_no, o.subproject_id, o.status, o.delivery_date, o.expected_date, co.name AS supplier FROM po_orders o JOIN companies co ON co.id = o.supplier_id WHERE o.project_id = ? AND o.status <> 'cancelled'" . (po_it() ? ' AND o.subproject_id IN (SELECT id FROM subprojects WHERE it_purchase = 1)' : ''), [$pid]) as $o) {
            $k = $key($o['subproject_id']); if ($o['kind'] === 'rfq') { $R[$k]['rfq'][(int)$o['id']] = $o + ['sup' => 0, 'ans' => 0, 'late' => 0, 'wait' => 0]; $ids[(int)$o['id']] = $k; continue; }
            $exp = $o['expected_date'] ?: $o['delivery_date']; $open = in_array($o['status'], PO_OPEN, true); $late = $open && $exp && $exp < $today; $slip = $open && $o['expected_date'] && $o['delivery_date'] && $o['expected_date'] > $o['delivery_date'];
            $R[$k]['po'][] = $o + ['late' => $late, 'open' => $open];
            if ($late) $cause($k, pjb_days((string)$exp, $today), t('pjb.d_po_late', ['no' => $o['po_no'], 's' => $o['supplier'], 'd' => $dt($exp)]), url('purchase_order', ['id' => (int)$o['id']]));
            elseif ($slip) $cause($k, pjb_days((string)$o['delivery_date'], (string)$o['expected_date']), t('pjb.d_po_slip', ['no' => $o['po_no'], 's' => $o['supplier'], 'a' => $dt($o['delivery_date']), 'b' => $dt($o['expected_date'])]), url('purchase_order', ['id' => (int)$o['id']]));
        }
        if ($ids && function_exists('rfo_has') && rfo_has()) { $fol = function_exists('prf_follow_has') && prf_follow_has();
            foreach (all('SELECT rs.rfq_id, rs.status, rs.sent_at' . ($fol ? ', rs.reply_by' : ', NULL AS reply_by') . ' FROM po_rfq_suppliers rs WHERE rs.rfq_id IN (' . implode(',', array_keys($ids)) . ')') as $s) { $q = &$R[$ids[(int)$s['rfq_id']]]['rfq'][(int)$s['rfq_id']]; $q['sup']++; if (in_array($s['status'], ['quoted', 'awarded', 'lost'], true)) $q['ans']++;
                if ($s['status'] === 'sent' && in_array($q['status'], ['sent', 'quoted'], true)) { $due = function_exists('prf_reply_due') ? prf_reply_due($s) : null; if ($due && $due < $today) { $q['late']++; $q['wait'] = max($q['wait'], pjb_days($due, $today)); } } unset($q); }
            foreach ($ids as $rid => $k) { $q = $R[$k]['rfq'][$rid]; if ($q['late']) $cause($k, (int)$q['wait'], t('pjb.d_rfq', ['no' => $q['po_no'], 'n' => $q['late'], 'm' => $q['sup']]), url('purchase_order', ['id' => $rid]) . '#rfo'); } }
    }
    // production orders
    if (function_exists('pd_has') && pd_has()) foreach (all("SELECT id, po_no, subproject_id, status, pct, planned_end, title FROM production_orders WHERE project_id = ? AND status <> 'cancelled'", [$pid]) as $o) { $k = $key($o['subproject_id']); $open = in_array($o['status'], ['design', 'production', 'fat'], true); $late = $open && $o['planned_end'] && $o['planned_end'] < $today; $R[$k]['pd'][] = $o + ['late' => $late, 'open' => in_array($o['status'], PD_OPEN, true)];
        if ($late) $cause($k, pjb_days((string)$o['planned_end'], $today), t('pjb.d_pd', ['no' => $o['po_no'], 'd' => $dt($o['planned_end'])]), url('production_order', ['id' => (int)$o['id']])); }
    // open items
    if (function_exists('iss_has') && iss_has()) foreach (all("SELECT i.subproject_id, COUNT(*) AS n, SUM(i.due_on IS NOT NULL AND i.due_on < ?) AS ov, MIN(CASE WHEN i.due_on >= ? THEN i.due_on END) AS nx, MIN(CASE WHEN i.due_on < ? THEN i.due_on END) AS oldest FROM sp_issues i WHERE i.project_id = ? AND i.status <> 'closed' AND " . iss_vis_sql() . ' GROUP BY i.subproject_id', [$today, $today, $today, $pid]) as $i) { $k = $key($i['subproject_id']); $R[$k]['iss']['n'] += (int)$i['n']; $R[$k]['iss']['over'] += (int)$i['ov']; if ($i['nx'] && (!$R[$k]['iss']['next'] || $i['nx'] < $R[$k]['iss']['next'])) $R[$k]['iss']['next'] = $i['nx'];
        if ((int)$i['ov'] > 0 && $i['oldest']) $R[$k]['delays'][] = ['days' => 0, 'risk' => true, 'text' => t('pjb.d_iss', ['n' => (int)$i['ov'], 'd' => $dt($i['oldest'])]), 'url' => $k ? url('subproject', ['id' => $k, 'tab' => 'issues']) : url('projects', ['project' => $pid])]; }
    if ($withBudget) bg_prime(array_column($subs, 'id'));
    // the board
    $rows = []; $tot = ['of' => [0, 0, 0], 'pr' => [0, 0], 'rfq' => [0, 0, 0], 'po' => [0, 0, 0], 'pd' => [0, 0], 'iss' => [0, 0], 'pb' => 0.0, 'pc' => 0.0, 'bh' => 0.0, 'ah' => 0.0, 'pct' => [], 'fc' => null, 'dl' => null, 'amt' => []]; $delays = [];
    foreach ($R as $k => $X) { $s = $X['sub']; if (!$s && !$X['of'] && !$X['pr'] && !$X['rfq'] && !$X['po'] && !$X['pd'] && !$X['iss']['n']) continue;
        $f2 = $s ? ['sub' => $k] : []; $c = [];
        // status
        if ($s) { [$st, $lab, $pct] = pjb_stage($s); $tot['pct'][] = $pct; $c['status'] = pjb_cell($st === 'done' ? 'ok' : ($st === 'todo' ? 'na' : 'run'), $lab, $pct . ' %', url('subproject', ['id' => $k])); } else { $st = 'run'; $c['status'] = pjb_cell('na', '—'); }
        // offer
        $n = count($X['of']); $ap = count(array_filter($X['of'], fn($o) => in_array($o['b'], ['approved', 'closed_won'], true))); $op = count(array_filter($X['of'], fn($o) => $o['b'] === 'open')); $dr = count(array_filter($X['of'], fn($o) => $o['b'] === 'draft')); $exp = count(array_filter($X['of'], fn($o) => $o['b'] === 'open' && $o['valid_until'] && $o['valid_until'] < $today));
        $live = $ap + $op + $dr; $tot['of'][0] += $ap; $tot['of'][1] += $live; $tot['of'][2] += $op; $ou = url('offers', $lp + $f2 + ['status' => '']);
        $c['offer'] = !$n || !$live ? pjb_cell('na', $n ? t('pjb.of_lost') : t('pjb.none'), '', $n ? $ou : '') : ($ap === $live ? pjb_cell('ok', t('pjb.of_accepted'), $live > 1 ? t('pjb.n_of_m', ['n' => $ap, 'm' => $live]) : (string)(($X['of'][0]['sq_no'] ?? '') ?: $X['of'][0]['offer_no']), $ou) : pjb_cell($exp ? 'bad' : 'run', $op ? t('pjb.of_waiting') : t('pjb.of_draft'), t('pjb.n_of_m', ['n' => $ap, 'm' => $live]) . ($exp ? ' · ' . t('pjb.of_expired', ['n' => $exp]) : ''), $ou));
        // R97-352: the offers behind the cell — their numbers and their amount (the offers not lost), shown in the cell and carried to the exports
        $oAmt = []; $oNos = []; foreach ($X['of'] as $o) if (in_array($o['b'], ['approved', 'closed_won', 'open', 'draft'], true)) { $cu = (string)($o['currency'] ?: 'EUR'); $oAmt[$cu] = ($oAmt[$cu] ?? 0.0) + (float)$o['amount']; $tot['amt'][$cu] = ($tot['amt'][$cu] ?? 0.0) + (float)$o['amount']; $oNos[] = (string)(($o['sq_no'] ?? '') ?: $o['offer_no']); }
        if ($oAmt) $c['offer']['sub'] = trim($c['offer']['sub'] . ' · ' . pjb_money($oAmt), ' ·');
        // requisitions
        $n = count($X['pr']); $done = count(array_filter($X['pr'], fn($r) => $r['stage'] === 'done' || $r['status'] === 'closed')); $lt = count(array_filter($X['pr'], fn($r) => $r['late'])); $wa = count(array_filter($X['pr'], fn($r) => $r['stage'] === 'approve')); $tot['pr'][0] += $n - $done; $tot['pr'][1] += $lt;
        $ru = url('requisitions', ['project_id' => $pid, 'status' => ''] + ($s ? ['subproject_id' => $k] : []));
        $c['pr'] = !$n ? pjb_cell('na', t('pjb.none')) : ($done === $n ? pjb_cell('ok', t('pjb.all_done'), (string)$n, $ru) : pjb_cell($lt ? 'bad' : 'run', t('pjb.n_open', ['n' => $n - $done]), $lt ? t('pjb.n_late', ['n' => $lt]) : ($wa ? t('pjb.pr_approve', ['n' => $wa]) : t('pjb.n_of_m_done', ['n' => $done, 'm' => $n])), $ru));
        // RFQ
        $n = count($X['rfq']); $aw = count(array_filter($X['rfq'], fn($q) => in_array($q['status'], ['awarded', 'closed'], true))); $lt = count(array_filter($X['rfq'], fn($q) => $q['late'] > 0)); $dec = count(array_filter($X['rfq'], fn($q) => in_array($q['status'], ['sent', 'quoted'], true) && $q['ans'] > 0)); $tot['rfq'][0] += $n; $tot['rfq'][1] += $lt; $tot['rfq'][2] += $n - $aw;
        $qu = $po ? url('purchase_orders', ['tab' => 'rfq', 'project_id' => $pid, 'status' => ''] + ($s ? ['subproject_id' => $k] : [])) : '';
        $c['rfq'] = !$n ? pjb_cell('na', t('pjb.none')) : ($aw === $n ? pjb_cell('ok', t('pjb.rfq_awarded'), t('pjb.n_of_m', ['n' => $aw, 'm' => $n]), $qu) : pjb_cell($lt ? 'bad' : 'run', $lt ? t('pjb.rfq_late') : ($dec ? t('pjb.rfq_decide') : t('pjb.rfq_waiting')), t('pjb.n_of_m_aw', ['n' => $aw, 'm' => $n]), $qu));
        // purchase orders
        $n = count($X['po']); $rc = count(array_filter($X['po'], fn($o) => in_array($o['status'], ['received', 'closed'], true))); $lt = count(array_filter($X['po'], fn($o) => $o['late'])); $dr = count(array_filter($X['po'], fn($o) => $o['status'] === 'draft')); $tot['po'][0] += $rc; $tot['po'][1] += $n; $tot['po'][2] += $lt;
        $pu = $po ? url('purchase_orders', ['tab' => 'po', 'project_id' => $pid, 'status' => ''] + ($s ? ['subproject_id' => $k] : [])) : '';
        $c['po'] = !$n ? pjb_cell('na', t('pjb.none')) : ($rc === $n ? pjb_cell('ok', t('pjb.n_of_m', ['n' => $rc, 'm' => $n]), t('pjb.po_received'), $pu) : pjb_cell($lt ? 'bad' : 'run', t('pjb.n_of_m', ['n' => $rc, 'm' => $n]), $lt ? t('pjb.n_late', ['n' => $lt]) : ($dr === $n - $rc ? t('pjb.po_draft') : t('pjb.po_way')), $pu));
        // production
        $n = count($X['pd']); $cl = count(array_filter($X['pd'], fn($o) => !$o['open'])); $lt = count(array_filter($X['pd'], fn($o) => $o['late'])); $tot['pd'][0] += $n - $cl; $tot['pd'][1] += $lt; $cur = null; foreach ($X['pd'] as $o) if ($o['open'] && (!$cur || array_search($o['status'], PD_STATUSES, true) < array_search($cur['status'], PD_STATUSES, true))) $cur = $o;
        $du = url('production', $lp + ($s ? ['subproject' => $k] : []) + ['status' => '']);
        $c['pd'] = !$n ? pjb_cell('na', t('pjb.none')) : (!$cur ? pjb_cell('ok', t('pjb.pd_closed'), (string)$n, $du) : pjb_cell($lt ? 'bad' : 'run', t('pd.s_' . $cur['status']) . ((int)$cur['pct'] > 0 ? ' ' . (int)$cur['pct'] . ' %' : ''), $lt ? t('pjb.n_late', ['n' => $lt]) : t('pjb.pd_orders', ['n' => $n - $cl]), $du));
        // open items
        $i = $X['iss']; $tot['iss'][0] += $i['n']; $tot['iss'][1] += $i['over']; $iu = $s ? url('subproject', ['id' => $k, 'tab' => 'issues']) : url('projects', ['project' => $pid]);
        $c['iss'] = !$i['n'] ? pjb_cell($s ? 'ok' : 'na', t('pjb.iss_none')) : pjb_cell($i['over'] ? 'bad' : 'run', t('pjb.iss_open', ['n' => $i['n']]), $i['over'] ? t('pjb.iss_over', ['n' => $i['over']]) : ($i['next'] ? t('pjb.iss_next', ['d' => $dt($i['next'])]) : t('pjb.iss_no_over')), $iu);
        // budgets
        if ($withBudget && $s) { $B = bg_calc($k, $s); $bu = url('subproject', ['id' => $k, 'tab' => 'budget']); $tot['pb'] += $B['parts_budget']; $tot['pc'] += $B['parts_committed']; $tot['bh'] += $B['budget_h']; $tot['ah'] += $B['actual_h']; $m0 = fn(float $v) => number_format($v, 0, ',', '.');
            $c['parts'] = $B['parts_budget'] <= 0 ? pjb_cell($B['parts_committed'] > 0 ? 'bad' : 'na', $B['parts_committed'] > 0 ? t('pjb.no_budget') : '—', $B['parts_committed'] > 0 ? $m0($B['parts_committed']) : '', $bu) : pjb_cell($B['parts_pct'] > 100 ? 'bad' : ($B['parts_pct'] >= 90 ? 'run' : 'ok'), $B['parts_pct'] . ' %', t('pjb.x_of_y', ['x' => $m0($B['parts_committed']), 'y' => $m0($B['parts_budget'])]), $bu);
            $c['labour'] = $B['budget_h'] <= 0 ? pjb_cell($B['actual_h'] > 0 ? 'bad' : 'na', $B['actual_h'] > 0 ? t('pjb.no_budget') : '—', $B['actual_h'] > 0 ? bg_h($B['actual_h']) . ' h' : '', $bu) : pjb_cell($B['hours_pct'] > 100 ? 'bad' : ($B['hours_pct'] >= 90 || in_array('hours_ahead', $B['flags'], true) ? 'run' : 'ok'), $B['hours_pct'] . ' %', t('pjb.x_of_y_h', ['x' => bg_h($B['actual_h']), 'y' => bg_h($B['budget_h'])]), $bu);
        } elseif ($withBudget) { $c['parts'] = pjb_cell('na', '—'); $c['labour'] = pjb_cell('na', '—'); }
        // delivery and forecast
        $dl = $s ? ($s['deadline'] ?: null) : null; $max = 0; foreach ($X['delays'] as $d) $max = max($max, (int)$d['days']); $done_ = $s && $st === 'done';
        if ($s && !$done_ && $dl && $dl < $today) { $over = pjb_days($dl, $today); if ($over > $max) { $max = $over; $X['delays'][] = ['days' => $over, 'text' => t('pjb.d_deadline', ['d' => $dt($dl)]), 'url' => url('subproject', ['id' => $k])]; } }
        $fc = $dl && !$done_ ? date('Y-m-d', strtotime($dl . ' +' . $max . ' days')) : $dl; if ($fc && !$done_ && $fc < $today) $fc = $today;
        if ($s) { if ($dl && ($tot['dl'] === null || $dl > $tot['dl'])) $tot['dl'] = $dl; if ($fc && !$done_ && ($tot['fc'] === null || $fc > $tot['fc'])) $tot['fc'] = $fc; }
        $c['delivery'] = !$s ? pjb_cell('na', '—') : ($done_ ? pjb_cell('ok', $dl ? $dt($dl) : t('pjb.st_done'), !empty($s['completed_at']) ? t('pjb.done_on', ['d' => $dt($s['completed_at'])]) : t('pjb.st_done'), url('subproject', ['id' => $k])) : (!$dl ? pjb_cell($max ? 'bad' : 'na', t('pjb.no_date'), $max ? t('pjb.plus_days', ['n' => $max]) : '', url('subproject', ['id' => $k])) : pjb_cell($max ? 'bad' : 'ok', $dt($dl), $max ? $dt($fc) . ' · ' . t('pjb.plus_days', ['n' => $max]) : t('pjb.on_time'), url('subproject', ['id' => $k]))));
        foreach ($X['delays'] as $d) $delays[] = $d + ['sub' => $s ? (string)$s['code'] : t('pjb.project_level'), 'sid' => $k];
        $rows[] = ['sid' => $k, 'sub' => $s, 'cells' => $c, 'delay' => $max, 'forecast' => $fc, 'deadline' => $dl, 'offer_nos' => $oNos, 'offer_amt' => $oAmt];
    }
    usort($delays, fn($a, $b) => [$b['days'], $a['sub']] <=> [$a['days'], $b['sub']]);
    // the project: delivery date, forecast (latest of the sub-projects and of its own date, or the date set by the project manager)
    $F = pjb_has() ? (one('SELECT * FROM pj_forecast WHERE project_id = ?', [$pid]) ?: null) : null; $deliv = ($P['deadline'] ?? null) ?: $tot['dl']; $auto = $tot['fc'] && $deliv ? max($tot['fc'], $deliv) : ($tot['fc'] ?: $deliv);
    $allDone = $rows && !array_filter($rows, fn($r) => $r['sub'] && $r['cells']['status']['state'] !== 'ok'); if ($allDone) $auto = $deliv;
    $fc = $F && $F['forecast_date'] ? (string)$F['forecast_date'] : $auto; $slip = $deliv && $fc ? pjb_days((string)$deliv, (string)$fc) : 0;
    $bad = 0; foreach ($rows as $r) foreach ($r['cells'] as $c) if ($c['state'] === 'bad') { $bad++; break; }
    $notes = pjb_has() ? all("SELECT d.*, s.code AS sub_code FROM pj_delays d LEFT JOIN subprojects s ON s.id = d.subproject_id WHERE d.project_id = ? AND d.status = 'open' ORDER BY d.id DESC", [$pid]) : [];
    return ['rows' => $rows, 'tot' => $tot, 'delays' => $delays, 'notes' => $notes, 'budget' => $withBudget, 'delivery' => $deliv, 'forecast' => $fc, 'auto' => $auto, 'manual' => $F && $F['forecast_date'] ? $F : null, 'slip' => $slip, 'bad_rows' => $bad,
            'progress' => $tot['pct'] ? (int) round(array_sum($tot['pct']) / count($tot['pct'])) : 0, 'subs' => $subs, 'po' => $po];
}
/** The row «whole project» of the board, from the totals. */
function pjb_total_cells(array $D, int $pid): array {
    $T = $D['tot']; $c = []; $n = fn(string $k, array $a = []) => t($k, $a); $po = $D['po'];
    $c['status'] = pjb_cell($D['progress'] >= 100 ? 'ok' : 'run', $D['progress'] . ' %', '', url('projects', ['project' => $pid]));
    $c['offer'] = !$T['of'][1] ? pjb_cell('na', $n('pjb.none')) : pjb_cell($T['of'][0] === $T['of'][1] ? 'ok' : 'run', $n('pjb.n_of_m', ['n' => $T['of'][0], 'm' => $T['of'][1]]), trim($n('pjb.of_accepted_l') . ($T['amt'] ? ' · ' . pjb_money($T['amt']) : '')), url('offers', ['project' => $pid, 'status' => '']));
    $c['pr'] = !$T['pr'][0] ? pjb_cell('ok', $n('pjb.all_done')) : pjb_cell($T['pr'][1] ? 'bad' : 'run', $n('pjb.n_open', ['n' => $T['pr'][0]]), $T['pr'][1] ? $n('pjb.n_late', ['n' => $T['pr'][1]]) : '', url('requisitions', ['project_id' => $pid, 'status' => 'open']));
    $c['rfq'] = !$T['rfq'][0] ? pjb_cell('na', $n('pjb.none')) : pjb_cell($T['rfq'][1] ? 'bad' : ($T['rfq'][2] ? 'run' : 'ok'), $n('pjb.rfq_n', ['n' => $T['rfq'][0]]), $T['rfq'][1] ? $n('pjb.n_late', ['n' => $T['rfq'][1]]) : ($T['rfq'][2] ? $n('pjb.n_open', ['n' => $T['rfq'][2]]) : $n('pjb.rfq_awarded')), $po ? url('purchase_orders', ['tab' => 'rfq', 'project_id' => $pid, 'status' => '']) : '');
    $c['po'] = !$T['po'][1] ? pjb_cell('na', $n('pjb.none')) : pjb_cell($T['po'][2] ? 'bad' : ($T['po'][0] === $T['po'][1] ? 'ok' : 'run'), $n('pjb.n_of_m', ['n' => $T['po'][0], 'm' => $T['po'][1]]), $T['po'][2] ? $n('pjb.n_late', ['n' => $T['po'][2]]) : $n('pjb.po_received'), $po ? url('purchase_orders', ['tab' => 'po', 'project_id' => $pid, 'status' => '']) : '');
    $c['pd'] = !$T['pd'][0] ? pjb_cell('na', $n('pjb.none')) : pjb_cell($T['pd'][1] ? 'bad' : 'run', $n('pjb.pd_orders', ['n' => $T['pd'][0]]), $T['pd'][1] ? $n('pjb.n_late', ['n' => $T['pd'][1]]) : '', url('production', ['project' => $pid, 'status' => 'open']));
    $c['iss'] = !$T['iss'][0] ? pjb_cell('ok', $n('pjb.iss_none')) : pjb_cell($T['iss'][1] ? 'bad' : 'run', $n('pjb.iss_open', ['n' => $T['iss'][0]]), $T['iss'][1] ? $n('pjb.iss_over', ['n' => $T['iss'][1]]) : $n('pjb.iss_no_over'), url('projects', ['project' => $pid]));
    if ($D['budget']) { $pp = $T['pb'] > 0 ? (int) round($T['pc'] / $T['pb'] * 100) : 0; $hp = $T['bh'] > 0 ? (int) round($T['ah'] / $T['bh'] * 100) : 0; $m0 = fn(float $v) => number_format($v, 0, ',', '.');
        $c['parts'] = $T['pb'] <= 0 ? pjb_cell('na', '—') : pjb_cell($pp > 100 ? 'bad' : ($pp >= 90 ? 'run' : 'ok'), $pp . ' %', $n('pjb.x_of_y', ['x' => $m0($T['pc']), 'y' => $m0($T['pb'])]));
        $c['labour'] = $T['bh'] <= 0 ? pjb_cell('na', '—') : pjb_cell($hp > 100 ? 'bad' : ($hp >= 90 ? 'run' : 'ok'), $hp . ' %', $n('pjb.x_of_y_h', ['x' => bg_h($T['ah']), 'y' => bg_h($T['bh'])])); }
    $c['delivery'] = !$D['delivery'] ? pjb_cell('na', $n('pjb.no_date')) : pjb_cell($D['slip'] > 0 ? 'bad' : 'ok', fmt_date($D['delivery']), $D['slip'] > 0 ? fmt_date($D['forecast']) . ' · ' . $n('pjb.plus_days', ['n' => $D['slip']]) : $n('pjb.on_time'), function_exists('xs_has') && xs_has() ? url('project_ms', ['project' => $pid]) : '');
    return $c;
}

/* ------------------------------------------------------------------ what the project manager sets */
function pjb_guard(int $pid): array { $P = pjb_project($pid); if (!$P || !pjb_can_edit($P)) throw new RuntimeException(t('err.noaccess')); return $P; }
/** The forecast delivery date set by hand (with the reason), or back to the calculated one. */
function pjb_forecast_from_post(): int {
    $pid = (int)($_POST['project_id'] ?? 0); $P = pjb_guard($pid); $u = current_user();
    if (!empty($_POST['auto'])) { q('DELETE FROM pj_forecast WHERE project_id = ?', [$pid]); return $pid; }
    $d = (string)($_POST['forecast_date'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || $d < '2015-01-01' || $d > date('Y-m-d', strtotime('+10 years'))) throw new RuntimeException(t('pjb.e_date'));
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 300); if ($note === '') throw new RuntimeException(t('pjb.e_reason'));
    q('INSERT INTO pj_forecast (project_id, forecast_date, note, set_by, set_name, set_at) VALUES (?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE forecast_date = VALUES(forecast_date), note = VALUES(note), set_by = VALUES(set_by), set_name = VALUES(set_name), set_at = NOW()', [$pid, $d, $note, (int)$u['id'], (string)$u['full_name']]);
    return $pid;
}
function pjb_delay_from_post(): int {
    $pid = (int)($_POST['project_id'] ?? 0); $P = pjb_guard($pid); $u = current_user();
    if (!empty($_POST['close_id'])) { q("UPDATE pj_delays SET status = 'closed', closed_by = ?, closed_at = NOW() WHERE id = ? AND project_id = ?", [(int)$u['id'], (int)$_POST['close_id'], $pid]); return $pid; }
    $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 400); if ($body === '') throw new RuntimeException(t('pjb.e_text'));
    $sid = (int)($_POST['subproject_id'] ?? 0); if ($sid && !scalar('SELECT 1 FROM subprojects WHERE id = ? AND project_id = ?', [$sid, $pid])) $sid = 0; $days = trim((string)($_POST['days'] ?? '')) === '' ? null : max(0, min(999, (int)$_POST['days']));
    if ((int) scalar("SELECT COUNT(*) FROM pj_delays WHERE project_id = ? AND status = 'open'", [$pid]) >= 40) throw new RuntimeException(t('pjb.e_many'));
    q('INSERT INTO pj_delays (project_id, subproject_id, days, body, created_by, created_name) VALUES (?,?,?,?,?,?)', [$pid, $sid ?: null, $days, $body, (int)$u['id'], (string)$u['full_name']]);
    return $pid;
}

/* ------------------------------------------------------------------ a list opened from the dashboard: only that project (and sub-project) */
/** The banner above a list that shows one project only: what is shown, a way back to the dashboard and a way to all projects. '' when no project is set. */
function pjb_scope_banner(int $pid, int $sid, string $allUrl): string {
    if (!$pid || !is_staff()) return ''; $P = pjb_project($pid); if (!$P) return ''; $s = $sid ? one('SELECT code, name FROM subprojects WHERE id = ? AND project_id = ?', [$sid, $pid]) : null;
    return '<div class="btn-row" style="margin-bottom:10px;padding:8px 12px;border:1px solid var(--gold,#C9A227);border-radius:10px;background:var(--card,#fff);"><span>' . tt('pjb.only') . ' <b>' . e($P['project_code'] . ' · ' . $P['name']) . '</b>' . ($s ? ' › <b>' . e($s['code'] . ' · ' . mb_strimwidth((string)$s['name'], 0, 70, '…')) . '</b>' : '') . '</span>'
         . '<a class="btn btn--ghost btn--sm" href="' . e(url('project_dash', ['project' => $pid])) . '">▦ ' . tt('pjb.title') . '</a><a class="btn btn--ghost btn--sm" href="' . e($allUrl) . '">✕ ' . tt('pjb.all_projects') . '</a></div>';
}
function pjb_scope_fields(array $kv): string { $h = ''; foreach ($kv as $k => $v) if ((int)$v) $h .= '<input type="hidden" name="' . e((string)$k) . '" value="' . (int)$v . '">'; return $h; }

