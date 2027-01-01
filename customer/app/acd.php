<?php
/**
 * Accounting documents for acceptance by e-mail.   GAS-CP-R97-341
 * A statement of account, a proforma invoice, an invoice or a credit note is sent to the customer with a personal link
 * (the same link, 6-digit code and reminders as a service report — app/dl.php, document kind 'acd'); the customer accepts
 * it or disputes it with a remark. The document is kept exactly as it was sent, with its state, the decision, the history
 * and the follow-up of Accounting. Who: the people of Collections (accounting, sales, management) — col_can().
 */
const ACD_KINDS = ['soa', 'proforma', 'invoice', 'credit', 'ssoa'];   // ssoa = the statement of a supplier's account, sent to the supplier
const ACD_STATES = ['awaiting', 'accepted', 'disputed', 'withdrawn'];
const ACD_TONE = ['awaiting' => 'gold', 'accepted' => 'green', 'disputed' => 'bad', 'withdrawn' => 'mute'];

function acd_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'acd_docs'"); } catch (Throwable $e) { $h = false; } } return $h; }
function acd_can(): bool { return acd_has() && function_exists('col_can') && col_can(); }
function require_acd(): array { $u = require_staff(); if (!acd_can()) { http_response_code(403); exit(t('err.noaccess')); } return $u; }
function acd_kind_label(string $k, ?string $lang = null): string { $key = ['soa' => 'soa.doc_title', 'proforma' => 'pi.k_proforma', 'invoice' => 'pi.k_invoice', 'credit' => 'cn.one', 'ssoa' => 'acd.k_ssoa'][$k] ?? 'soa.doc_title'; return $lang ? t_in($key, $lang) : t($key); }
function acd_pill(string $s): string { return pill(ACD_TONE[$s] ?? 'mute', t('acd.s_' . $s)); }
const ACD_COLS = 'd.id, d.kind, d.ref_id, d.doc_no, d.title, d.customer_id, d.customer_name, d.vessel, d.project_id, d.amount, d.currency, d.as_of, d.params, d.status, d.created_by, d.created_name, d.created_at, d.decided_at, d.decided_name, d.decided_role, d.decided_email, d.decided_ip, d.remark, d.fu_next, d.fu_note, d.fu_by, d.fu_at';
function acd_load(int $id): ?array { return acd_has() && $id > 0 ? (one('SELECT ' . ACD_COLS . ' FROM acd_docs d WHERE d.id = ?', [$id]) ?: null) : null; }
function acd_pdf(int $id): ?string { $b = acd_has() ? scalar('SELECT pdf FROM acd_docs WHERE id = ?', [$id]) : null; return is_string($b) && $b !== '' ? $b : null; }
function acd_log(int $id, string $event, ?string $note = null): void { $u = current_user(); q('INSERT INTO acd_log (doc_id, event, note, user_id, user_name) VALUES (?,?,?,?,?)', [$id, $event, $note !== null && $note !== '' ? mb_substr($note, 0, 500) : null, (int)($u['id'] ?? 0) ?: null, (string)($u['full_name'] ?? '')]); }
function acd_log_of(int $id): array { return all('SELECT * FROM acd_log WHERE doc_id = ? ORDER BY id DESC LIMIT 100', [$id]); }

/* ------------------------------------------------------------------ making the document */
function acd_insert(array $d, string $pdf): int {
    $u = current_user(); if (strlen($pdf) < 100 || strlen($pdf) > 12 * 1024 * 1024) throw new RuntimeException(t('acd.e_pdf'));
    $st = db()->prepare('INSERT INTO acd_docs (kind, ref_id, doc_no, title, customer_id, customer_name, vessel, project_id, amount, currency, as_of, params, pdf, created_by, created_name) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $vals = [$d['kind'], $d['ref_id'] ?? null, mb_substr((string)$d['doc_no'], 0, 80), mb_substr((string)$d['title'], 0, 200), (int)($d['customer_id'] ?? 0) ?: null, mb_substr((string)($d['customer_name'] ?? ''), 0, 200) ?: null, mb_substr((string)($d['vessel'] ?? ''), 0, 200) ?: null, (int)($d['project_id'] ?? 0) ?: null, $d['amount'] ?? null, (string)($d['currency'] ?? 'EUR') ?: 'EUR', $d['as_of'] ?? null, $d['params'] ?? null, $pdf, (int)$u['id'], (string)$u['full_name']];
    foreach ($vals as $i => $v) $st->bindValue($i + 1, $v, $i === 12 ? PDO::PARAM_LOB : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
    $st->execute(); $id = (int) db()->lastInsertId(); acd_log($id, 'created'); return $id;
}
/** The statement as prepared on Collections (same parameters as its PDF), kept as it is now. */
function acd_new_soa(array $vessels, string $asOf, string $from, int $party): int {
    require_acd(); $D = col_statement($vessels, $asOf, $from, $party ?: null); if (!$D) throw new RuntimeException(t('acd.e_soa'));
    if ($D['totals']['n'] < 1) throw new RuntimeException(t('soa.nothing'));
    $names = implode(', ', array_map(fn($v) => (string)$v['name'], $D['vessels']));
    return acd_insert(['kind' => 'soa', 'doc_no' => $D['doc_no'], 'title' => t('acd.soa_title', ['d' => fmt_date($D['as_of']), 'o' => col_money((float)$D['totals']['open'], (string)$D['cur'])]), 'customer_id' => $D['customer_id'], 'customer_name' => $D['customer_name'], 'vessel' => $names, 'project_id' => $D['project_id'],
        'amount' => round((float)$D['totals']['open'], 2), 'currency' => $D['cur'], 'as_of' => $D['as_of'], 'params' => json_encode(['v' => array_map(fn($v) => (int)$v['id'], $D['vessels']), 'from' => $D['from'], 'party' => $party ?: null])], col_statement_pdf($D));
}
/** The statement of a supplier's account as Payables shows it (supplier, period), kept as it is now — for the supplier to confirm the balance. */
function acd_new_ssoa(int $supplierId, ?string $from, ?string $to): int {
    require_acd(); if (!function_exists('si_can') || !si_can()) throw new RuntimeException(t('err.noaccess'));
    $D = si_statement_doc($supplierId, $from, $to); if (!$D || !$D['ST']['rows']) throw new RuntimeException(t('acd.e_ssoa'));
    return acd_insert(['kind' => 'ssoa', 'ref_id' => $supplierId, 'doc_no' => $D['doc_no'], 'title' => t('acd.ssoa_title', ['d' => fmt_date((string)$D['ST']['to']), 'o' => col_money((float)$D['ST']['balance'], (string)$D['cur'])]), 'customer_name' => (string)$D['S']['name'], 'amount' => round((float)$D['ST']['balance'], 2), 'currency' => (string)$D['cur'], 'as_of' => (string)$D['ST']['to'], 'params' => json_encode(['supplier' => $supplierId, 'from' => $D['ST']['from']])], si_statement_pdf($D));
}
/** The record of a proforma / invoice / credit note: the one still awaiting an answer, else a new one with the document as it stands. */
function acd_for_pi(int $piId): int {
    require_acd(); $r = one(COL_SELECT . ' WHERE pi.id = ?', [$piId]); if (!$r) throw new RuntimeException(t('err.notfound'));
    if (in_array((string)$r['status'], ['draft', 'cancelled'], true)) throw new RuntimeException(t('acd.e_draft'));
    $kind = $r['kind'] === 'credit' ? 'credit' : ($r['kind'] === 'invoice' ? 'invoice' : 'proforma');
    $open = (int) scalar("SELECT id FROM acd_docs WHERE kind = ? AND ref_id = ? AND status = 'awaiting' ORDER BY id DESC LIMIT 1", [$kind, $piId]); if ($open) return $open;
    $fid = (int) scalar('SELECT file_id FROM proformas WHERE id = ?', [$piId]); $pdf = $fid ? cp_file_bytes($fid) : null;
    if ($pdf === null) { $full = pi_get($piId); if (!$full) throw new RuntimeException(t('err.notfound')); $pdf = pi_render_pdf($full); }
    $works = trim((string)($r['sub_name'] ?? '')) ?: (string)$r['project_name'];
    return acd_insert(['kind' => $kind, 'ref_id' => $piId, 'doc_no' => (string)$r['pi_no'], 'title' => trim($works . ' · ' . (string)$r['title'], ' ·'), 'customer_id' => (int)$r['customer_id'], 'customer_name' => (string)(($r['party_name'] ?? '') ?: $r['customer_name']), 'vessel' => (string)$r['vessel'], 'project_id' => (int)$r['project_id'], 'amount' => round((float)$r['gross'], 2), 'currency' => (string)$r['currency']], $pdf);
}

/* ------------------------------------------------------------------ lists */
/** Filters: status, kind, q (number, customer, vessel, title), fu = due (follow-up date reached, or awaiting over 7 days without one). */
function acd_list(array $f = []): array {
    if (!acd_can()) return []; $w = ['1 = 1']; $a = [];
    if (in_array($f['status'] ?? '', ACD_STATES, true)) { $w[] = 'd.status = ?'; $a[] = $f['status']; }
    if (in_array($f['kind'] ?? '', ACD_KINDS, true)) { $w[] = 'd.kind = ?'; $a[] = $f['kind']; }
    if (($f['fu'] ?? '') === 'due') $w[] = "d.status IN ('awaiting','disputed') AND ((d.fu_next IS NOT NULL AND d.fu_next <= CURDATE()) OR (d.fu_next IS NULL AND d.created_at < NOW() - INTERVAL 7 DAY))";
    $q = trim((string)($f['q'] ?? '')); if ($q !== '') { $w[] = '(d.doc_no LIKE ? OR d.customer_name LIKE ? OR d.vessel LIKE ? OR d.title LIKE ?)'; $l = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%'; array_push($a, $l, $l, $l, $l); }
    return all('SELECT ' . ACD_COLS . ", (SELECT CONCAT(l.email, '|', l.created_at, '|', COALESCE(l.used_at, ''), '|', COALESCE(l.cancelled_at, ''), '|', l.expires_at) FROM doc_links l WHERE l.doc = 'acd' AND l.doc_id = d.id ORDER BY l.id DESC LIMIT 1) AS last_link,
        (SELECT COUNT(*) FROM doc_links l WHERE l.doc = 'acd' AND l.doc_id = d.id) AS n_links
        FROM acd_docs d WHERE " . implode(' AND ', $w) . " ORDER BY FIELD(d.status, 'disputed', 'awaiting', 'accepted', 'withdrawn'), d.id DESC LIMIT 2000", $a);
}
function acd_counts(): array {
    $c = ['awaiting' => 0, 'accepted' => 0, 'disputed' => 0, 'withdrawn' => 0, 'due' => 0, 'unsent' => 0]; if (!acd_can()) return $c;
    foreach (all('SELECT status, COUNT(*) n FROM acd_docs GROUP BY status') as $r) if (isset($c[$r['status']])) $c[$r['status']] = (int)$r['n'];
    $c['due'] = (int) scalar("SELECT COUNT(*) FROM acd_docs d WHERE d.status IN ('awaiting','disputed') AND ((d.fu_next IS NOT NULL AND d.fu_next <= CURDATE()) OR (d.fu_next IS NULL AND d.created_at < NOW() - INTERVAL 7 DAY))");
    $c['unsent'] = (int) scalar("SELECT COUNT(*) FROM acd_docs d WHERE d.status = 'awaiting' AND NOT EXISTS (SELECT 1 FROM doc_links l WHERE l.doc = 'acd' AND l.doc_id = d.id AND l.cancelled_at IS NULL AND l.expires_at > NOW())");
    return $c;
}
/** What the list says about the mail of a document: [tone, text]. */
function acd_link_state(array $r): array {
    if (empty($r['last_link'])) return ['bad', t('acd.l_none')];
    [$mail, $sent, $used, $canc, $exp] = array_pad(explode('|', (string)$r['last_link']), 5, '');
    if ($used !== '') return ['green', t('acd.l_answered', ['e' => $mail])];
    if ($r['status'] !== 'awaiting') return ['mute', $mail];
    if ($canc !== '') return ['bad', t('acd.l_cancelled', ['e' => $mail])];
    if (strtotime($exp) < time()) return ['bad', t('acd.l_expired', ['e' => $mail, 'd' => fmt_date($exp)])];
    return ['gold', t('acd.l_sent', ['e' => $mail, 'd' => fmt_date($sent)])];
}
function acd_people(): array { try { return array_map('intval', array_column(all("SELECT id FROM customer_users WHERE is_active = 1 AND role <> 'customer' AND (is_accounting = 1 OR can_accounting = 1)"), 'id')); } catch (Throwable $e) { return []; } }

/* ------------------------------------------------------------------ recipients and sending */
/** Every e-mail of the company for this document — the accounting department first and ticked. [['name','email','role','on'], …] */
function acd_recipients(array $d): array {
    if ($d['kind'] === 'ssoa') {   // a supplier: the contacts of the company, its accounting department ticked
        $out = []; $seen = [];
        foreach (all("SELECT full_name, email, position, category FROM contacts WHERE company_id = ? AND is_active = 1" . ct_lock_sql('contacts') . " AND email LIKE '%_@_%._%' ORDER BY (category = 'accounting'" . (function_exists('ct_cats_has') && ct_cats_has() ? " OR FIND_IN_SET('accounting', categories)" : '') . ") DESC, full_name LIMIT 80", [(int)$d['ref_id']]) as $c) { $e = strtolower(trim((string)$c['email'])); if (isset($seen[$e]) || !filter_var($e, FILTER_VALIDATE_EMAIL)) continue; $seen[$e] = 1; $isAcc = $c['category'] === 'accounting'; $out[] = ['name' => (string)$c['full_name'], 'email' => $e, 'role' => $isAcc ? t('ct.cat_accounting') : (string)($c['position'] ?: (ct_categories()[$c['category']] ?? '')), 'on' => $isAcc]; }
        try { $m = strtolower(trim((string) scalar('SELECT email FROM companies WHERE id = ?', [(int)$d['ref_id']]))); if ($m !== '' && !isset($seen[$m]) && filter_var($m, FILTER_VALIDATE_EMAIL)) $out[] = ['name' => (string)$d['customer_name'], 'email' => $m, 'role' => t('acd.company_mail'), 'on' => false]; } catch (Throwable $e) {}
        return $out;
    }
    $vid = 0; if ($d['kind'] !== 'soa' && $d['ref_id']) $vid = (int) scalar('SELECT vessel_id FROM proformas WHERE id = ?', [(int)$d['ref_id']]);
    elseif ($d['kind'] === 'soa') { $p = json_decode((string)$d['params'], true) ?: []; if (count((array)($p['v'] ?? [])) === 1) $vid = (int)$p['v'][0]; }
    $people = em_people($vid ?: null, (int)$d['customer_id'] ?: null, [], [], true);
    $acc = $d['customer_id'] ? array_map(fn($e) => strtolower(trim((string)$e)), array_column(all("SELECT email FROM contacts WHERE customer_id = ? AND is_active = 1 AND (category = 'accounting'" . (function_exists('ct_cats_has') && ct_cats_has() ? " OR FIND_IN_SET('accounting', categories)" : '') . ")", [(int)$d['customer_id']]), 'email')) : [];
    foreach ($people as &$p) $p['on'] = in_array($p['email'], $acc, true); unset($p);   // only the accounting department is ticked; nobody when the company has no accounting address
    usort($people, fn($a, $b) => [$b['on'], $a['name']] <=> [$a['on'], $b['name']]);
    return $people;
}
/** Sends the link to each ticked address (one link per address; an address that already holds a valid link is left alone). */
function acd_send_from_post(): array {
    require_acd(); $id = (int)($_POST['id'] ?? 0); $d = acd_load($id); if (!$d) throw new RuntimeException(t('err.notfound'));
    if ($d['status'] !== 'awaiting') throw new RuntimeException(t('dl.not_open'));
    $names = []; foreach (acd_recipients($d) as $p) $names[$p['email']] = $p['name'];
    $to = []; foreach ((array)($_POST['to'] ?? []) as $e) { $e = strtolower(trim((string)$e)); if (isset($names[$e])) $to[$e] = $names[$e]; }   // ticked addresses must be of the list
    $x = strtolower(trim((string)($_POST['email'] ?? ''))); if ($x !== '') { if (!filter_var($x, FILTER_VALIDATE_EMAIL)) throw new RuntimeException(t('dl.bad_email')); $to[$x] = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120); }
    if (!$to) throw new RuntimeException(t('acd.e_to')); if (count($to) > 8) throw new RuntimeException(t('acd.e_many'));
    $cc = function_exists('dl_cc_parse') ? dl_cc_parse((string)($_POST['cc'] ?? ''), array_keys($to)) : []; $ccLink = 0;   // R97-347: copies for information, sent once with the first link that leaves
    $ok = []; $no = [];
    foreach ($to as $e => $n) { try { [$lid_] = dl_create('acd', $id, $e, (string)$n); $ok[] = $e; if (!$ccLink) $ccLink = (int)$lid_; } catch (RuntimeException $ex) { $no[] = $e . ': ' . $ex->getMessage(); } }
    if ($ccLink && $cc) dl_cc_from_post($ccLink, 'acd', $id, $cc);
    return [$id, $ok, $no];
}

/* ------------------------------------------------------------------ decision (from the link) and actions of Accounting */
/** Called by dl_decide(): 1 when the document was awaiting and is now decided. */
function acd_decided(int $id, string $decision, string $name, string $role, string $email, string $remark, string $ip): int {
    if (!in_array($decision, ['accepted', 'disputed'], true)) throw new RuntimeException(t('err.notfound'));
    $n = q("UPDATE acd_docs SET status = ?, decided_at = NOW(), decided_name = ?, decided_role = ?, decided_email = ?, decided_ip = ?, remark = ? WHERE id = ? AND status = 'awaiting'", [$decision, mb_substr($name, 0, 160), mb_substr($role, 0, 80) ?: null, mb_substr($email, 0, 190), mb_substr($ip, 0, 45), $remark !== '' ? $remark : null, $id])->rowCount();
    if (!$n) return 0;
    q('INSERT INTO acd_log (doc_id, event, note, user_id, user_name) VALUES (?,?,?,?,?)', [$id, $decision, mb_substr(trim($name . ($role !== '' ? ', ' . $role : '') . ' · ' . $email . ($remark !== '' ? ' — ' . $remark : '')), 0, 500), null, mb_substr($name, 0, 160)]);
    $d = acd_load($id);
    if ($d && function_exists('nf_push')) { try { $to = array_values(array_diff(acd_people(), [(int)$d['created_by']])); if ($to) nf_push($to, 'acd', 'acd:' . $id . ':' . $decision, t('acd.nf_' . $decision, ['k' => acd_kind_label((string)$d['kind']), 'no' => (string)$d['doc_no']]), trim((string)$d['customer_name'] . ' · ' . $name . ($remark !== '' ? ' — ' . $remark : '')), url('acd_doc', ['id' => $id]), null, mb_substr($name, 0, 120)); } catch (Throwable $e) {} }
    return 1;
}
function acd_followup_from_post(): int {
    require_acd(); $id = (int)($_POST['id'] ?? 0); $d = acd_load($id); if (!$d) throw new RuntimeException(t('err.notfound'));
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 500); $next = (string)($_POST['next'] ?? ''); $next = preg_match('/^\d{4}-\d{2}-\d{2}$/', $next) ? $next : null;
    if ($note === '' && $next === null && empty($_POST['done'])) throw new RuntimeException(t('acd.e_fu'));
    $u = current_user();
    if (!empty($_POST['done'])) { q('UPDATE acd_docs SET fu_next = NULL, fu_note = ?, fu_by = ?, fu_at = NOW() WHERE id = ?', [$note ?: $d['fu_note'], (string)$u['full_name'], $id]); acd_log($id, 'fu_done', $note); }
    else { q('UPDATE acd_docs SET fu_next = ?, fu_note = ?, fu_by = ?, fu_at = NOW() WHERE id = ?', [$next, $note ?: null, (string)$u['full_name'], $id]); acd_log($id, 'followup', trim($note . ($next ? ' → ' . fmt_date($next) : ''))); }
    return $id;
}
function acd_withdraw_from_post(): int {
    require_acd(); $id = (int)($_POST['id'] ?? 0); $d = acd_load($id); if (!$d) throw new RuntimeException(t('err.notfound'));
    if (!in_array($d['status'], ['awaiting', 'disputed'], true)) throw new RuntimeException(t('hr.req_closed'));
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 500); if ($note === '') throw new RuntimeException(t('acd.e_reason'));
    q("UPDATE acd_docs SET status = 'withdrawn', fu_next = NULL WHERE id = ?", [$id]);
    q("UPDATE doc_links SET cancelled_at = NOW(), cancel_note = 'staff' WHERE doc = 'acd' AND doc_id = ? AND used_at IS NULL AND cancelled_at IS NULL", [$id]);
    acd_log($id, 'withdrawn', $note); return $id;
}
function acd_handle_action(string $action): bool {
    if (!str_starts_with($action, 'acd_')) return false;
    if (!acd_can()) throw new RuntimeException(t('err.noaccess'));
    if ($action === 'acd_new_soa') { $id = acd_new_soa((array)($_POST['v'] ?? []), (string)($_POST['asof'] ?? ''), (string)($_POST['from'] ?? ''), (int)($_POST['party'] ?? 0)); flash('good', t('acd.made')); redirect('acd_doc', ['id' => $id], '#dl'); }
    if ($action === 'acd_new_ssoa') { $f0 = (string)($_POST['from'] ?? ''); $t0 = (string)($_POST['to'] ?? ''); $id = acd_new_ssoa((int)($_POST['supplier_id'] ?? 0), preg_match('/^\d{4}-\d{2}-\d{2}$/', $f0) ? $f0 : null, preg_match('/^\d{4}-\d{2}-\d{2}$/', $t0) ? $t0 : null); flash('good', t('acd.made')); redirect('acd_doc', ['id' => $id], '#dl'); }
    if ($action === 'acd_new_pi') { $id = acd_for_pi((int)($_POST['pi'] ?? 0)); redirect('acd_doc', ['id' => $id], '#dl'); }
    if ($action === 'acd_send') { [$id, $ok, $no] = acd_send_from_post(); if ($ok) flash('good', t('acd.sent', ['e' => implode(', ', $ok)])); if ($no) flash('bad', implode(' · ', $no)); redirect('acd_doc', ['id' => $id, '_r' => uniqid()], '#dl'); }
    if ($action === 'acd_followup') { $id = acd_followup_from_post(); flash('good', t('acd.fu_saved')); redirect('acd_doc', ['id' => $id], '#fu'); }
    if ($action === 'acd_withdraw') { $id = acd_withdraw_from_post(); flash('good', t('acd.withdrawn')); redirect('acd_doc', ['id' => $id]); }
    throw new RuntimeException(t('err.noaccess'));
}
