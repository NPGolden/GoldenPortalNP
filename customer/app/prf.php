<?php
/**
 * GAS-CP-R97-343 — where a requisition stands, seen from the list; quotations asked from the requisition; follow-up of the suppliers asked.
 *
 *   flow of a requisition : created → submitted → approved → from stock → quotations → ordered → received → issued
 *                           (drawn by hrf_html(), the same row of circles as the purchase orders)
 *   stage                 : the step a requisition waits in — the filter of the list
 *   RFQ from a requisition: the lines still to buy go into ONE request for quotation, addressed to the suppliers chosen
 *   follow-up             : per supplier asked — sent, answer expected by, days waiting, reminders; the operator records the reminder and the answer
 */
declare(strict_types=1);

const PRF_STAGES = ['approve', 'buy', 'answers', 'award', 'deliver', 'issue', 'done'];
const PRF_REPLY_DAYS = 5;   // an answer is expected this many days after the RFQ was sent, unless another date is set

function prf_has(): bool { static $h = null; if ($h === null) { try { $h = function_exists('prq_has') && prq_has() && function_exists('po_has') && po_has(); } catch (Throwable $e) { $h = false; } } return $h; }
function prf_follow_has(): bool { static $h = null; if ($h === null) { try { $h = function_exists('rfo_has') && rfo_has() && (bool) scalar("SHOW COLUMNS FROM po_rfq_suppliers LIKE 'reply_by'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** The day an answer of a supplier is expected: the date set, else the day sent + PRF_REPLY_DAYS. */
function prf_reply_due(array $rs): ?string { if (!empty($rs['reply_by'])) return (string)$rs['reply_by']; return !empty($rs['sent_at']) ? date('Y-m-d', strtotime(substr((string)$rs['sent_at'], 0, 10) . ' +' . PRF_REPLY_DAYS . ' days')) : null; }

/** What the flows of a set of requisitions need, read in four statements. [requisition id => data] */
function prf_flow_data(array $ids): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); $D = []; if (!$ids || !prf_has()) return $D; $in = implode(',', $ids); $today = date('Y-m-d');
    foreach ($ids as $i) $D[$i] = ['n' => 0, 'stock' => 0, 'tb' => 0, 'bought' => 0, 'recv' => 0, 'issued' => 0, 'rfqs' => [], 'sup' => 0, 'sent' => 0, 'answered' => 0, 'declined' => 0, 'rfq_late' => false, 'rfq_wait' => null, 'awarded' => false, 'rfq_draft' => false, 'pos' => [], 'po_late' => false, 'po_exp' => null, 'po_draft' => 0];
    try {
        foreach (all("SELECT request_id, COUNT(*) AS n, SUM(qty_reserved > 0.0005 OR (qty_issued > 0.0005 AND qty_ordered <= 0.0005 AND qty_received <= 0.0005)) AS st,
                             SUM(status IN ('to_buy','ordered') AND qty - qty_reserved - qty_ordered > 0.0005) AS tb, SUM(qty_ordered > 0.0005 OR qty_received > 0.0005) AS b,
                             SUM(qty_received > 0.0005 AND qty_received >= LEAST(qty, GREATEST(qty_ordered, 0.0005)) - 0.0005) AS rc, SUM(qty_issued >= qty - 0.0005) AS iss
                      FROM pr_lines WHERE request_id IN ($in) AND status <> 'cancelled' GROUP BY request_id") as $r) { $i = (int)$r['request_id']; $D[$i]['n'] = (int)$r['n']; $D[$i]['stock'] = (int)$r['st']; $D[$i]['tb'] = (int)$r['tb']; $D[$i]['bought'] = (int)$r['b']; $D[$i]['recv'] = (int)$r['rc']; $D[$i]['issued'] = (int)$r['iss']; }
        $rfq = [];
        foreach (all("SELECT DISTINCT l.request_id, o.id, o.kind, o.po_no, o.status, o.sent_at, COALESCE(o.expected_date, o.delivery_date) AS exp FROM po_orders o JOIN po_lines pl ON pl.order_id = o.id JOIN pr_lines l ON l.id = pl.pr_line_id WHERE l.request_id IN ($in) AND o.status <> 'cancelled' ORDER BY o.id") as $r) { $i = (int)$r['request_id'];
            if ($r['kind'] === 'rfq') { $D[$i]['rfqs'][] = ['id' => (int)$r['id'], 'no' => $r['po_no'], 'status' => $r['status']]; $rfq[(int)$r['id']][] = $i; if (in_array($r['status'], ['awarded', 'closed'], true)) $D[$i]['awarded'] = true; if ($r['status'] === 'draft') $D[$i]['rfq_draft'] = true; }
            else { $D[$i]['pos'][] = ['id' => (int)$r['id'], 'no' => $r['po_no'], 'status' => $r['status']]; if ($r['status'] === 'draft') $D[$i]['po_draft']++;
                if (in_array($r['status'], PO_OPEN, true) && $r['exp']) { if ($r['exp'] < $today) $D[$i]['po_late'] = true; if ($D[$i]['po_exp'] === null || $r['exp'] > $D[$i]['po_exp']) $D[$i]['po_exp'] = $r['exp']; } }
        }
        if ($rfq && function_exists('rfo_has') && rfo_has()) { $fol = prf_follow_has();
            foreach (all('SELECT rs.rfq_id, rs.status, rs.sent_at' . ($fol ? ', rs.reply_by' : ', NULL AS reply_by') . ', o.status AS o_status FROM po_rfq_suppliers rs JOIN po_orders o ON o.id = rs.rfq_id WHERE rs.rfq_id IN (' . implode(',', array_keys($rfq)) . ')') as $s) foreach ($rfq[(int)$s['rfq_id']] as $i) {
                $D[$i]['sup']++; if ($s['status'] !== 'invited') $D[$i]['sent']++; if (in_array($s['status'], ['quoted', 'awarded', 'lost'], true)) $D[$i]['answered']++; if ($s['status'] === 'declined') $D[$i]['declined']++;
                if ($s['status'] === 'sent' && in_array($s['o_status'], ['sent', 'quoted'], true)) { $due = prf_reply_due($s); if ($due && $due < $today) $D[$i]['rfq_late'] = true; $w = (int) floor((strtotime($today) - strtotime(substr((string)$s['sent_at'], 0, 10))) / 86400); if ($D[$i]['rfq_wait'] === null || $w > $D[$i]['rfq_wait']) $D[$i]['rfq_wait'] = $w; }
            } }
    } catch (Throwable $e) { error_log('[prf] ' . $e->getMessage()); }
    return $D;
}
/** The flow of one requisition. Returns ['steps' => [key, label, state (done | run | todo | na | bad), note, url], 'stage' => one of PRF_STAGES or '', 'late' => bool]. No amounts. */
function prf_flow(array $r, ?array $d = null): array {
    $id = (int)$r['id']; $d = $d ?? (prf_flow_data([$id])[$id] ?? []); $st = (string)$r['status']; $self = url('requisition', ['id' => $id]); $today = date('Y-m-d');
    $S = []; $add = function (string $k, string $state, string $note = '', ?string $u = null) use (&$S, $self) { $S[] = ['key' => $k, 'label' => t('prf.s_' . $k), 'state' => $state, 'note' => $note, 'url' => $u ?? $self]; };
    $dt = fn($v) => $v ? fmt_date(substr((string)$v, 0, 10)) : ''; $dead = in_array($st, ['cancelled', 'rejected'], true); $off = fn(string $s) => $dead && $s !== 'done' ? 'na' : $s;
    $n = (int)($d['n'] ?? 0); $tb = (int)($d['tb'] ?? 0); $b = (int)($d['bought'] ?? 0); $rc = (int)($d['recv'] ?? 0); $iss = (int)($d['issued'] ?? 0); $closed = $st === 'closed';
    $appr = in_array($st, ['approved', 'closed'], true); $need = (string)($r['need_date'] ?? ''); $late = false; $stage = '';
    $add('created', 'done', $dt($r['created_at'] ?? null));
    $sub = $st !== 'draft' && !($st === 'cancelled' && empty($r['submitted_at'])); $add('submitted', $sub ? 'done' : $off('todo'), $dt($r['submitted_at'] ?? null));
    if ($st === 'rejected') $add('approved', 'bad', t('prq.s_rejected'));
    else $add('approved', $off($appr ? 'done' : ($sub ? 'run' : 'todo')), $appr ? trim($dt($r['approved_at'] ?? null) . ' ' . (string)($r['approved_name'] ?? '')) : ($st === 'mgmt' ? t('prf.n_mgmt') : ($st === 'submitted' ? t('prf.n_proc') : '')));
    if (in_array($st, ['submitted', 'mgmt'], true)) $stage = 'approve';
    $add('stock', $off(!$appr ? 'todo' : ((int)($d['stock'] ?? 0) > 0 ? 'done' : 'na')), (int)($d['stock'] ?? 0) > 0 ? t('prf.n_lines', ['n' => (int)$d['stock'], 'm' => $n]) : '');
    // quotations
    $rf = $d['rfqs'] ?? []; $sup = (int)($d['sup'] ?? 0); $ans = (int)($d['answered'] ?? 0); $dec = (int)($d['declined'] ?? 0); $ru = $rf ? url('purchase_order', ['id' => $rf[count($rf) - 1]['id']]) . '#rfo' : $self . '#prf';
    if (!$rf) $add('quoted', $off($appr && $tb > 0 && !$b ? 'todo' : 'na'), '', $ru);
    elseif (!empty($d['awarded']) && !array_filter($rf, fn($x) => in_array($x['status'], ['draft', 'sent', 'quoted'], true))) $add('quoted', 'done', t('prf.n_awarded'), $ru);
    elseif ($sup > 0 && $ans + $dec >= $sup && $ans > 0) { $add('quoted', $off('run'), t('prf.n_answers', ['n' => $ans, 'm' => $sup]) . ' · ' . t('prf.n_decide'), $ru); if ($appr) $stage = 'award'; }
    elseif ((int)($d['sent'] ?? 0) > 0) { $bad = !empty($d['rfq_late']); $late = $late || $bad; $add('quoted', $off($bad ? 'bad' : 'run'), t('prf.n_answers', ['n' => $ans, 'm' => $sup]) . ($d['rfq_wait'] !== null ? ' · ' . t('prf.n_wait', ['n' => (int)$d['rfq_wait']]) : ''), $ru); if ($appr) $stage = $ans > 0 ? 'award' : 'answers'; }
    else { $add('quoted', $off('todo'), t('prf.n_not_sent'), $ru); if ($appr) $stage = 'buy'; }
    // ordered
    $pos = $d['pos'] ?? []; $pu = $pos ? url('purchase_order', ['id' => $pos[count($pos) - 1]['id']]) : url('purchase_orders', ['tab' => 'tobuy']); $needLate = $need !== '' && $need < $today;
    if (!$appr) $add('ordered', $off('todo'), '', $pu);
    elseif ($tb + $b === 0) $add('ordered', 'na', '', $pu);
    elseif ($tb === 0) $add('ordered', 'done', t('prf.n_lines', ['n' => $b, 'm' => $b]) . ($pos ? ' · ' . implode(', ', array_slice(array_column($pos, 'no'), 0, 3)) : ''), $pu);
    else { $bad = $needLate && !$closed; $late = $late || $bad; $add('ordered', $closed ? 'na' : ($bad ? 'bad' : ($b > 0 || !empty($d['po_draft']) ? 'run' : 'todo')), t('prf.n_lines', ['n' => $b, 'm' => $tb + $b]) . (!empty($d['po_draft']) ? ' · ' . t('prf.n_po_draft', ['n' => (int)$d['po_draft']]) : '') . ($bad ? ' · ' . t('prf.n_need', ['d' => $dt($need)]) : ''), $pu); if (!$closed && $stage === '') $stage = 'buy'; }
    // received
    if (!$appr) $add('received', $off('todo'), '', $pu);
    elseif ($tb + $b === 0) $add('received', 'na', '', $pu);
    elseif ($b > 0 && $rc >= $b && $tb === 0) $add('received', 'done', t('prf.n_lines', ['n' => $rc, 'm' => $b]), $pu);
    else { $bad = !$closed && ($b > $rc) && (!empty($d['po_late']) || ($needLate && $b > 0)); $late = $late || $bad;
        $add('received', $closed ? 'na' : ($bad ? 'bad' : ($rc > 0 || $b > 0 ? 'run' : 'todo')), $b > 0 ? t('prf.n_lines', ['n' => $rc, 'm' => $tb + $b]) . (!empty($d['po_late']) ? ' · ' . t('prf.n_po_late') : (!empty($d['po_exp']) ? ' · ' . t('pof.n_exp', ['d' => $dt($d['po_exp'])]) : '')) : '', $pu);
        if (!$closed && $stage === '' && $b > $rc) $stage = 'deliver'; }
    // issued to the project
    if ($closed || ($n > 0 && $iss >= $n)) $add('issued', 'done', $n ? t('prf.n_lines', ['n' => $iss, 'm' => $n]) : '');
    else { $add('issued', $off(!$appr ? 'todo' : ($iss > 0 ? 'run' : 'todo')), $appr && $n ? t('prf.n_lines', ['n' => $iss, 'm' => $n]) : ''); if ($appr && $stage === '') $stage = 'issue'; }
    if ($closed || ($appr && $n > 0 && $iss >= $n)) $stage = 'done'; if ($dead || $st === 'draft') $stage = '';
    return ['steps' => $S, 'stage' => $stage, 'late' => $late && !$dead];
}
/** Flows of the rows of a list, keyed by requisition id. */
function prf_flows(array $rows): array { $D = prf_flow_data(array_column($rows, 'id')); $o = []; foreach ($rows as $r) $o[(int)$r['id']] = prf_flow($r, $D[(int)$r['id']] ?? []); return $o; }

/* ------------------------------------------------------------------ quotations asked from a requisition */
/** Lines of an approved requisition that are still to buy (the same rule as the «To buy» basket). */
function prf_open_lines(int $rid): array { return all("SELECT l.*, i.code AS item_code FROM pr_lines l JOIN pr_requests r ON r.id = l.request_id LEFT JOIN inv_items i ON i.id = l.item_id WHERE l.request_id = ? AND r.status = 'approved' AND l.status IN ('to_buy','ordered') AND l.qty - l.qty_reserved - l.qty_ordered > 0.0005 ORDER BY l.seq, l.id", [$rid]); }
/** The requests for quotation and the purchase orders that carry lines of this requisition. */
function prf_docs(int $rid): array {
    $o = ['rfq' => [], 'po' => []]; if (!prf_has()) return $o; if (po_it() && !it_sub_ok((int) scalar('SELECT subproject_id FROM pr_requests WHERE id = ?', [$rid]) ?: null)) return $o;
    foreach (all("SELECT DISTINCT o.id, o.kind, o.po_no, o.status, o.sent_at, o.subtotal, o.currency, o.supplier_id, co.name AS supplier, COALESCE(o.expected_date, o.delivery_date) AS exp, o.created_at, o.confirmed_at, o.supplier_ref, o.delivery_date, o.expected_date FROM po_orders o JOIN companies co ON co.id = o.supplier_id JOIN po_lines pl ON pl.order_id = o.id JOIN pr_lines l ON l.id = pl.pr_line_id WHERE l.request_id = ? ORDER BY o.id", [$rid]) as $r) $o[$r['kind'] === 'rfq' ? 'rfq' : 'po'][] = $r;
    foreach ($o['rfq'] as &$q) $q['sups'] = function_exists('rfo_suppliers') ? rfo_suppliers((int)$q['id']) : []; unset($q);
    return $o;
}
/** One RFQ with the open lines of the requisition (all, or those ticked), addressed to the suppliers chosen. Returns the id of the RFQ. */
function prf_rfq_from_post(): int {
    require_po_admin(); $rid = (int)($_POST['id'] ?? 0); $r = prq_load($rid); if (!$r || $r['status'] !== 'approved' || !prq_can_view($r) || !function_exists('rfo_has') || !rfo_has()) throw new RuntimeException(t('err.noaccess'));
    $sups = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['suppliers'] ?? []))))); if (!$sups) throw new RuntimeException(t('prf.e_supplier')); if (count($sups) > 8) throw new RuntimeException(t('prf.e_many'));
    $open = array_column(prf_open_lines($rid), 'id'); $want = array_filter(array_map('intval', (array)($_POST['pr_line'] ?? []))); $ids = $want ? array_values(array_intersect($open, $want)) : $open; if (!$ids) throw new RuntimeException(t('prf.e_lines'));
    foreach ($sups as $s) { $S = sup_load($s); if (!$S || !($S['kind'] === 'supplier' || !empty($S['is_supplier']))) throw new RuntimeException(t('po.need_supplier')); }
    $keep = $_POST; $pdo = db(); $pdo->beginTransaction();
    try {
        $_POST = ['id' => 0, 'kind' => 'rfq', 'supplier_id' => $sups[0], 'project_id' => (int)$r['project_id'], 'subproject_id' => (int)$r['subproject_id'], 'title' => (string)($r['title'] ?: $r['pr_no']), 'pr_line' => $ids, 'vat_pct' => '0'] + ($r['project_id'] ? ['purpose' => 'project'] : ['purpose' => 'stock']);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($r['need_date'] ?? ''))) $_POST['delivery_date'] = $r['need_date'];
        $oid = po_save_from_post(); $_POST = $keep; $o = po_load($oid); rfo_ensure($o);
        foreach (array_slice($sups, 1) as $s) rfo_add_supplier($oid, $s);
        prq_event($rid, 'rfq', (string)$o['po_no'] . ' · ' . t('prf.ev_rfq', ['n' => count($sups), 'm' => count($ids)]));
        $pdo->commit(); return $oid;
    } catch (Throwable $e) { $_POST = $keep; if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/* ------------------------------------------------------------------ follow-up of the suppliers asked */
/** Every supplier asked on a request for quotation, with what is waited for. $f: state (open | waiting | late | answered | declined | all), supplier_id, q. */
function prf_asked(array $f = []): array {
    if (!prf_has() || !function_exists('rfo_has') || !rfo_has() || !po_can()) return []; $fol = prf_follow_has(); $w = ["o.kind = 'rfq'", "o.status <> 'cancelled'"]; $a = [];
    $state = (string)($f['state'] ?? 'open');
    if ($state === 'open') $w[] = "o.status IN ('draft','sent','quoted') AND rs.status IN ('invited','sent','quoted')";
    elseif ($state === 'waiting' || $state === 'late') $w[] = "o.status IN ('sent','quoted') AND rs.status = 'sent'";
    elseif ($state === 'answered') $w[] = "rs.status IN ('quoted','awarded','lost')";
    elseif ($state === 'declined') $w[] = "rs.status = 'declined'";
    if (po_it()) $w[] = 'o.subproject_id IN (SELECT id FROM subprojects WHERE it_purchase = 1)';
    if (!empty($f['supplier_id'])) { $w[] = 'rs.supplier_id = ?'; $a[] = (int)$f['supplier_id']; }
    if (!empty($f['q'])) { $l = '%' . trim((string)$f['q']) . '%'; $w[] = '(o.po_no LIKE ? OR o.title LIKE ? OR co.name LIKE ? OR p.project_code LIKE ? OR EXISTS (SELECT 1 FROM po_lines pl JOIN pr_lines l ON l.id = pl.pr_line_id JOIN pr_requests r ON r.id = l.request_id WHERE pl.order_id = o.id AND r.pr_no LIKE ?))'; array_push($a, $l, $l, $l, $l, $l); }
    $rows = all("SELECT rs.id, rs.rfq_id, rs.supplier_id, rs.status, rs.sent_at, rs.sent_to, rs.quoted_at, rs.supplier_ref, rs.currency, rs.total, rs.note, " . ($fol ? 'rs.reply_by, rs.reminded_at, rs.reminders' : 'NULL AS reply_by, NULL AS reminded_at, 0 AS reminders') . ",
                        co.name AS supplier, o.po_no, o.title, o.status AS o_status, o.currency AS o_currency, o.project_id, p.project_code, p.name AS project_name,
                        (SELECT COUNT(*) FROM po_lines pl WHERE pl.order_id = o.id AND pl.status <> 'cancelled') AS n_lines,
                        (SELECT GROUP_CONCAT(DISTINCT CONCAT(r.id, ':', r.pr_no) ORDER BY r.id SEPARATOR '|') FROM po_lines pl JOIN pr_lines l ON l.id = pl.pr_line_id JOIN pr_requests r ON r.id = l.request_id WHERE pl.order_id = o.id) AS prs
                 FROM po_rfq_suppliers rs JOIN po_orders o ON o.id = rs.rfq_id JOIN companies co ON co.id = rs.supplier_id LEFT JOIN projects p ON p.id = o.project_id
                 WHERE " . implode(' AND ', $w) . ' ORDER BY (rs.status = \'sent\') DESC, rs.sent_at IS NULL, rs.sent_at, o.id DESC, rs.id', $a);
    $today = date('Y-m-d'); $out = [];
    foreach ($rows as $r) { $r['due'] = $r['status'] === 'sent' ? prf_reply_due($r) : null; $r['wait'] = $r['status'] === 'sent' && $r['sent_at'] ? (int) floor((strtotime($today) - strtotime(substr((string)$r['sent_at'], 0, 10))) / 86400) : null;
        $r['late'] = $r['due'] !== null && $r['due'] < $today && in_array($r['o_status'], ['sent', 'quoted'], true); if ($state === 'late' && !$r['late']) continue; $out[] = $r; }
    return $out;
}
function prf_asked_counts(): array { $c = ['waiting' => 0, 'late' => 0, 'to_send' => 0, 'to_decide' => 0]; foreach (prf_asked(['state' => 'open']) as $r) { if ($r['status'] === 'sent') { $c['waiting']++; if ($r['late']) $c['late']++; } elseif ($r['status'] === 'invited') $c['to_send']++; elseif ($r['status'] === 'quoted') $c['to_decide']++; } return $c; }
/** The operator records what was done with one supplier: the date an answer is expected, and / or a reminder (by phone or e-mail, made outside the portal). */
function prf_follow_from_post(): int {
    require_po_admin(); if (!prf_follow_has()) throw new RuntimeException(t('err.noaccess'));
    $rsId = (int)($_POST['rs_id'] ?? 0); $rs = one('SELECT rs.*, co.name AS supplier FROM po_rfq_suppliers rs JOIN companies co ON co.id = rs.supplier_id WHERE rs.id = ?', [$rsId]); $o = $rs ? po_load((int)$rs['rfq_id']) : null;
    if (!$rs || !$o || $o['kind'] !== 'rfq' || !in_array($o['status'], ['sent', 'quoted'], true) || $rs['status'] !== 'sent') throw new RuntimeException(t('err.noaccess'));
    $by = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['reply_by'] ?? '')) ? (string)$_POST['reply_by'] : null; $rem = !empty($_POST['reminded']); $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 200);
    if ($by !== null && ($by < date('Y-m-d', strtotime('-1 day')) || $by > date('Y-m-d', strtotime('+1 year')))) throw new RuntimeException(t('prf.e_date'));
    if ($by === null && !$rem) throw new RuntimeException(t('prf.e_nothing'));
    if ($by !== null) q('UPDATE po_rfq_suppliers SET reply_by = ? WHERE id = ?', [$by, $rsId]);
    if ($rem) { q('UPDATE po_rfq_suppliers SET reminded_at = NOW(), reminders = LEAST(reminders + 1, 200) WHERE id = ?', [$rsId]); po_event((int)$o['id'], 'remind', $rs['supplier'] . ($note !== '' ? ' · ' . $note : '') . ($by ? ' · ' . t('prf.c_due') . ' ' . fmt_date($by) : '')); }
    elseif ($by !== null) po_event((int)$o['id'], 'reply_by', $rs['supplier'] . ' · ' . fmt_date($by));
    return (int)$o['id'];
}
