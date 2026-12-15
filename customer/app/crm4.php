<?php
/**
 * CRM, part 4 — events, suggestions, agreed terms, history of people and of vessel management.   GAS-CP-R97-406
 *
 *   Events        boat shows, conferences, shipyard visits: dates, place, owner; the opportunities opened at the event (source «event»)
 *                 and the meetings recorded there.
 *   Suggestions   accounts and units that nobody is watching: customers gone quiet, key accounts without contact, equipment out of
 *                 warranty soon or old, readers of the newsletter who clicked. One press opens an opportunity; a suggestion can be put aside.
 *   Agreed terms  what was agreed with a customer — rates, discounts, payment terms, framework agreements — with validity dates, on the
 *                 page of the account.
 *   History       where a person worked before (kept when his organisation or position changes) and who managed a vessel before
 *                 (kept when a related organisation is removed or its role changes).
 */

const CRM_EV_KINDS   = ['boat_show', 'conference', 'yard_visit', 'customer_day', 'other'];
const CRM_EV_STATUS  = ['planned', 'done', 'cancelled'];
const CRM_TERM_KINDS = ['rate', 'discount', 'payment', 'framework', 'warranty', 'other'];
const CRM_IDEA_KINDS = ['dormant', 'quiet_key', 'warranty', 'old_unit', 'reader'];

function crm_ev_has(): bool { static $h = null; if ($h === null) { try { $h = crm_has() && (bool) scalar("SHOW TABLES LIKE 'crm_events'") && (bool) scalar("SHOW COLUMNS FROM crm_acts LIKE 'event_id'"); } catch (Throwable $e) { $h = false; } } return $h; }
function crm_terms_has(): bool { static $h = null; if ($h === null) { try { $h = crm_has() && (bool) scalar("SHOW TABLES LIKE 'crm_terms'"); } catch (Throwable $e) { $h = false; } } return $h; }
function crm_hist_has(): bool { static $h = null; if ($h === null) { try { $h = crm_has() && (bool) scalar("SHOW TABLES LIKE 'crm_contact_history'") && (bool) scalar("SHOW TABLES LIKE 'crm_vessel_roles'"); } catch (Throwable $e) { $h = false; } } return $h; }

/* ================================================================== events */
function crm_ev_get(int $id): ?array { return $id > 0 && crm_ev_has() ? one('SELECT e.*, u.full_name AS owner_name FROM crm_events e LEFT JOIN customer_users u ON u.id = e.owner_id WHERE e.id = ?', [$id]) : null; }
function crm_ev_can_edit(array $e): bool { return crm_can() && (crm_manage() || (int)$e['owner_id'] === crm_me() || (int)$e['created_by'] === crm_me()); }
/** $f: when = upcoming | past | all · year · q. With the number of opportunities, their value and the meetings recorded. */
function crm_events(array $f = []): array {
    if (!crm_ev_has()) return []; $w = ['1 = 1']; $a = []; $when = (string)($f['when'] ?? 'all');
    if ($when === 'upcoming') $w[] = "e.date_to >= CURDATE() AND e.status <> 'cancelled'"; elseif ($when === 'past') $w[] = 'e.date_to < CURDATE()';
    if (!empty($f['year']) && preg_match('/^20\d{2}$/', (string)$f['year'])) { $w[] = 'YEAR(e.date_from) = ?'; $a[] = (int)$f['year']; }
    $q = trim((string)($f['q'] ?? '')); if ($q !== '') { $w[] = '(e.name LIKE ? OR e.place LIKE ? OR e.country LIKE ?)'; $l = '%' . $q . '%'; array_push($a, $l, $l, $l); }
    return all("SELECT e.*, u.full_name AS owner_name, (SELECT COUNT(*) FROM crm_opps o WHERE o.source = 'event' AND o.source_ref = CONCAT('EV:', e.id)) AS opp_n, (SELECT COALESCE(SUM(o.est_value), 0) FROM crm_opps o WHERE o.source = 'event' AND o.source_ref = CONCAT('EV:', e.id)) AS opp_v,
        (SELECT COUNT(*) FROM crm_opps o WHERE o.source = 'event' AND o.source_ref = CONCAT('EV:', e.id) AND o.status = 'converted') AS opp_conv, (SELECT COUNT(*) FROM crm_acts x WHERE x.event_id = e.id) AS act_n
        FROM crm_events e LEFT JOIN customer_users u ON u.id = e.owner_id WHERE " . implode(' AND ', $w) . ' ORDER BY (e.date_to >= CURDATE()) DESC, CASE WHEN e.date_to >= CURDATE() THEN e.date_from END, e.date_from DESC LIMIT 300', $a);
}
function crm_ev_save_from_post(int $id = 0): int {
    crm_require(); $old = $id ? crm_ev_get($id) : null; if ($id && (!$old || !crm_ev_can_edit($old))) throw new RuntimeException(t('err.noaccess'));
    $name = crm_text($_POST['name'] ?? '', 200); if ($name === null) throw new RuntimeException(t('crm.evt_need_name'));
    $from = crm_date($_POST['date_from'] ?? ''); $to = crm_date($_POST['date_to'] ?? '') ?: $from; if (!$from) throw new RuntimeException(t('crm.evt_need_date')); if ($to < $from) $to = $from;
    $kind = in_array($_POST['kind'] ?? '', CRM_EV_KINDS, true) ? (string)$_POST['kind'] : 'other'; $st = in_array($_POST['status'] ?? '', CRM_EV_STATUS, true) ? (string)$_POST['status'] : 'planned';
    $owner = (int)($_POST['owner_id'] ?? 0); if (!$owner || !crm_is_staff_id($owner)) $owner = $old ? (int)$old['owner_id'] : crm_me();
    $v = [$name, $kind, crm_text($_POST['place'] ?? '', 160), crm_text($_POST['country'] ?? '', 80), $from, $to, $owner, $st, crm_text($_POST['notes'] ?? '', 8000)];
    if ($id) { q('UPDATE crm_events SET name = ?, kind = ?, place = ?, country = ?, date_from = ?, date_to = ?, owner_id = ?, status = ?, notes = ? WHERE id = ?', array_merge($v, [$id])); return $id; }
    q('INSERT INTO crm_events (name, kind, place, country, date_from, date_to, owner_id, status, notes, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)', array_merge($v, [crm_me()])); return (int) db()->lastInsertId();
}
function crm_ev_delete(int $id): void {
    $e = crm_ev_get($id); if (!$e) throw new RuntimeException(t('err.notfound')); if (!crm_manage()) throw new RuntimeException(t('err.noaccess'));
    q("UPDATE crm_opps SET source_ref = NULL WHERE source = 'event' AND source_ref = ?", ['EV:' . $id]); q('UPDATE crm_acts SET event_id = NULL WHERE event_id = ?', [$id]); q('DELETE FROM crm_events WHERE id = ?', [$id]);
}
/** A person met at the event: the meeting is written on the timeline of the person and of his organisation; with a title an opportunity is opened too. */
function crm_ev_met_from_post(int $evId): array {
    crm_require(); $e = crm_ev_get($evId); if (!$e) throw new RuntimeException(t('err.notfound'));
    $L = crm_links_from_post(); if (!$L['contact_id'] && !$L['company_id']) throw new RuntimeException(t('crm.evt_need_person'));
    $notes = crm_text($_POST['notes'] ?? '', 8000); $d = (string)$e['date_from'] <= date('Y-m-d') ? min(date('Y-m-d'), (string)$e['date_to']) : date('Y-m-d');
    $aid = crm_act_insert(['kind' => 'meeting', 'subject' => t('crm.evt_met_subject', ['e' => (string)$e['name']]), 'body' => $notes, 'act_at' => $d . ' ' . date('H:i:s'), 'company_id' => $L['company_id'], 'contact_id' => $L['contact_id'], 'vessel_id' => $L['vessel_id']]);
    q('UPDATE crm_acts SET event_id = ? WHERE id = ?', [$evId, $aid]); $oid = 0;
    $title = crm_text($_POST['opp_title'] ?? '', 200);
    if ($title !== null) { if (!$L['company_id'] && !$L['vessel_id']) throw new RuntimeException(t('crm.need_party'));
        q('INSERT INTO crm_opps (opp_no, title, description, company_id, customer_id, vessel_id, contact_id, source, source_ref, stage, stage_at, est_value, owner_id, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,CURDATE(),?,?,?)', [crm_number(), $title, $notes, $L['company_id'], $L['customer_id'], $L['vessel_id'], $L['contact_id'], 'event', 'EV:' . $evId, 'new', crm_amount($_POST['est_value'] ?? ''), crm_me(), crm_me()]);
        $oid = (int) db()->lastInsertId(); crm_opp_event($oid, 'created', crm_source_label('event') . ' · ' . $e['name']); q('UPDATE crm_acts SET opp_id = ? WHERE id = ?', [$oid, $aid]); }
    return [$aid, $oid];
}

/* ================================================================== agreed terms of a customer */
function crm_terms(int $coId, bool $validOnly = false): array { if (!crm_terms_has()) return []; return all('SELECT tm.*, u.full_name AS by_name FROM crm_terms tm LEFT JOIN customer_users u ON u.id = COALESCE(tm.updated_by, tm.created_by) WHERE tm.company_id = ?' . ($validOnly ? ' AND (tm.valid_to IS NULL OR tm.valid_to >= CURDATE()) AND (tm.valid_from IS NULL OR tm.valid_from <= CURDATE())' : '') . ' ORDER BY (tm.valid_to IS NOT NULL AND tm.valid_to < CURDATE()), tm.kind, tm.id DESC', [$coId]); }
function crm_term_state(array $tm): string { $d = date('Y-m-d'); if ($tm['valid_to'] && $tm['valid_to'] < $d) return 'ended'; if ($tm['valid_from'] && $tm['valid_from'] > $d) return 'future'; return $tm['valid_to'] && $tm['valid_to'] <= date('Y-m-d', strtotime('+60 days')) ? 'ending' : 'valid'; }
function crm_term_save_from_post(int $id = 0): int {
    if (!crm_manage()) throw new RuntimeException(t('err.noaccess')); if (!crm_terms_has()) throw new RuntimeException(t('err.notfound'));
    $old = $id ? one('SELECT * FROM crm_terms WHERE id = ?', [$id]) : null; if ($id && !$old) throw new RuntimeException(t('err.notfound'));
    $co = $old ? (int)$old['company_id'] : (int)($_POST['company_id'] ?? 0); if (!$co || !scalar('SELECT COUNT(*) FROM companies WHERE id = ?', [$co])) throw new RuntimeException(t('err.notfound'));
    $title = crm_text($_POST['title'] ?? '', 200); if ($title === null) throw new RuntimeException(t('crm.need_title'));
    $kind = in_array($_POST['kind'] ?? '', CRM_TERM_KINDS, true) ? (string)$_POST['kind'] : 'other'; $vf = crm_date($_POST['valid_from'] ?? ''); $vt = crm_date($_POST['valid_to'] ?? ''); if ($vf && $vt && $vt < $vf) throw new RuntimeException(t('crm.tm_dates'));
    $v = [$kind, $title, crm_text($_POST['value'] ?? '', 120), crm_text($_POST['details'] ?? '', 6000), $vf, $vt, crm_text($_POST['doc_ref'] ?? '', 120)];
    if ($id) { q('UPDATE crm_terms SET kind = ?, title = ?, value = ?, details = ?, valid_from = ?, valid_to = ?, doc_ref = ?, updated_by = ?, told_end = NULL WHERE id = ?', array_merge($v, [crm_me(), $id])); return $co; }
    q('INSERT INTO crm_terms (kind, title, value, details, valid_from, valid_to, doc_ref, company_id, created_by) VALUES (?,?,?,?,?,?,?,?,?)', array_merge($v, [$co, crm_me()])); return $co;
}
function crm_term_delete(int $id): int { if (!crm_manage()) throw new RuntimeException(t('err.noaccess')); $co = (int) scalar('SELECT company_id FROM crm_terms WHERE id = ?', [$id]); if (!$co) throw new RuntimeException(t('err.notfound')); q('DELETE FROM crm_terms WHERE id = ?', [$id]); return $co; }
/** The terms in force for the customer of an offer or project — a short line for the people who price (Offers). */
function crm_terms_for_customer(int $customerId): array { if (!$customerId || !crm_terms_has()) return []; $co = (int) scalar('SELECT id FROM companies WHERE customer_id = ? ORDER BY id LIMIT 1', [$customerId]); return $co ? array_map(fn($x) => $x + ['company_id' => $co], crm_terms($co, true)) : []; }

/* ================================================================== history of a person and of the management of a vessel */
/** Where the person is now, compared with the last line of his history: a change of organisation or of position closes the old line and opens a new one. */
function crm_ct_track(int $contactId): void {
    if (!crm_hist_has() || $contactId <= 0) return;
    try {
        $c = one('SELECT ct.id, ct.company_id, ct.position, co.name AS company_name, ct.company FROM contacts ct LEFT JOIN companies co ON co.id = ct.company_id WHERE ct.id = ?', [$contactId]); if (!$c) return;
        $coName = (string)($c['company_name'] ?: $c['company']); $cur = one('SELECT * FROM crm_contact_history WHERE contact_id = ? AND date_to IS NULL ORDER BY id DESC LIMIT 1', [$contactId]);
        if ($cur && (int)$cur['company_id'] === (int)$c['company_id'] && (string)$cur['position'] === (string)$c['position'] && (string)$cur['company_name'] === $coName) return;
        if ($cur) q('UPDATE crm_contact_history SET date_to = CURDATE() WHERE id = ?', [(int)$cur['id']]);
        if (!(int)$c['company_id'] && $coName === '' && (string)$c['position'] === '') return;
        q('INSERT INTO crm_contact_history (contact_id, company_id, company_name, position, date_from, source, created_by) VALUES (?,?,?,?,?,?,?)', [$contactId, (int)$c['company_id'] ?: null, mb_substr($coName, 0, 160), mb_substr((string)$c['position'], 0, 120), $cur ? date('Y-m-d') : null, 'auto', crm_me() ?: null]);
    } catch (Throwable $e) { error_log('[crm] contact history: ' . $e->getMessage()); }
}
function crm_ct_history(int $contactId): array { if (!crm_hist_has()) return []; return all('SELECT h.*, co.name AS co_now FROM crm_contact_history h LEFT JOIN companies co ON co.id = h.company_id WHERE h.contact_id = ? ORDER BY (h.date_to IS NULL) DESC, COALESCE(h.date_to, h.date_from) DESC, h.id DESC', [$contactId]); }
/** A line of the past typed by hand (where he worked before we knew him). */
function crm_ct_history_add_from_post(int $contactId): void {
    crm_require(); if (!crm_hist_has() || ct_lock_hidden($contactId) || !scalar('SELECT COUNT(*) FROM contacts WHERE id = ?', [$contactId])) throw new RuntimeException(t('err.notfound'));
    $co = (int)($_POST['hist_company_id'] ?? 0); $name = $co ? (string) scalar('SELECT name FROM companies WHERE id = ?', [$co]) : (string) crm_text($_POST['hist_company'] ?? '', 160); if ($name === '') throw new RuntimeException(t('crm.hi_need_org'));
    $f = crm_date($_POST['date_from'] ?? ''); $t_ = crm_date($_POST['date_to'] ?? ''); if (!$t_) throw new RuntimeException(t('crm.hi_need_to')); if ($f && $f > $t_) throw new RuntimeException(t('crm.tm_dates'));
    q('INSERT INTO crm_contact_history (contact_id, company_id, company_name, position, date_from, date_to, note, source, created_by) VALUES (?,?,?,?,?,?,?,?,?)', [$contactId, $co ?: null, mb_substr($name, 0, 160), (string) crm_text($_POST['position'] ?? '', 120), $f, $t_, crm_text($_POST['note'] ?? '', 255), 'manual', crm_me()]);
}
function crm_ct_history_delete(int $id): int { if (!crm_manage()) throw new RuntimeException(t('err.noaccess')); $c = (int) scalar('SELECT contact_id FROM crm_contact_history WHERE id = ?', [$id]); if (!$c) throw new RuntimeException(t('err.notfound')); q('DELETE FROM crm_contact_history WHERE id = ?', [$id]); return $c; }
/** People who worked for the organisation before (their history has a closed line there). */
function crm_co_former_people(int $coId): array { if (!crm_hist_has()) return []; return all('SELECT h.contact_id, h.position, h.date_from, h.date_to, ct.full_name, co.name AS now_company FROM crm_contact_history h JOIN contacts ct ON ct.id = h.contact_id' . ct_lock_sql('ct') . ' LEFT JOIN companies co ON co.id = ct.company_id WHERE h.company_id = ? AND h.date_to IS NOT NULL AND COALESCE(ct.company_id, 0) <> ? ORDER BY h.date_to DESC LIMIT 40', [$coId, $coId]); }
/** Called before a related organisation of a vessel is removed, or its role changed: the relation is kept as a closed line. */
function crm_vessel_role_keep(int $relId, ?string $newRole = null): void {
    if (!crm_hist_has() || $relId <= 0) return;
    try { $r = one('SELECT vc.*, co.name AS company_name FROM vessel_companies vc LEFT JOIN companies co ON co.id = vc.company_id WHERE vc.id = ?', [$relId]); if (!$r || !(int)$r['company_id']) return; if ($newRole !== null && $newRole === (string)$r['role']) return;
        $from = (string) scalar('SELECT MAX(date_to) FROM crm_vessel_roles WHERE vessel_id = ? AND company_id = ?', [(int)$r['vessel_id'], (int)$r['company_id']]) ?: substr((string)$r['created_at'], 0, 10);
        q('INSERT INTO crm_vessel_roles (vessel_id, company_id, company_name, role, date_from, date_to, note, created_by) VALUES (?,?,?,?,?,CURDATE(),?,?)', [(int)$r['vessel_id'], (int)$r['company_id'], mb_substr((string)$r['company_name'], 0, 160), (string)$r['role'], $from ?: null, $r['note'], crm_me() ?: null]);
    } catch (Throwable $e) { error_log('[crm] vessel role history: ' . $e->getMessage()); }
}
function crm_vessel_roles_past(int $vesselId): array { if (!crm_hist_has()) return []; return all('SELECT * FROM crm_vessel_roles WHERE vessel_id = ? ORDER BY date_to DESC, id DESC LIMIT 60', [$vesselId]); }

/* ================================================================== suggestions */
function crm_idea_hidden(): array { static $c = null; if ($c === null) { $c = []; try { foreach (all('SELECT kind, ref_id FROM crm_idea_dismiss WHERE until >= CURDATE()') as $r) $c[$r['kind'] . ':' . (int)$r['ref_id']] = true; } catch (Throwable $e) {} } return $c; }
function crm_idea_dismiss(string $kind, int $ref, int $days = 180): void {
    crm_require(); if (!in_array($kind, CRM_IDEA_KINDS, true) || $ref <= 0) throw new RuntimeException(t('err.notfound'));
    q('INSERT INTO crm_idea_dismiss (kind, ref_id, user_id, until) VALUES (?,?,?, CURDATE() + INTERVAL ' . max(30, min(730, $days)) . ' DAY) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), until = VALUES(until)', [$kind, $ref, crm_me()]);
}
/** The suggestions, by kind: [kind => rows]. Every row: ref (id used to put it aside), title, sub, company_id, vessel_id, opp (title proposed for the opportunity), src (its source). At most $max per kind. */
function crm_ideas(int $max = 40): array {
    $H = crm_idea_hidden(); $out = array_fill_keys(CRM_IDEA_KINDS, []); if (!crm_ev_has()) return $out;
    $busy = "(EXISTS (SELECT 1 FROM crm_opps o WHERE o.company_id = co.id AND o.status = 'open') OR EXISTS (SELECT 1 FROM offers f JOIN projects p ON p.id = f.project_id WHERE p.customer_id = co.customer_id AND f.created_at >= NOW() - INTERVAL 12 MONTH))";
    $add = function (string $k, array $row) use (&$out, $H, $max): void { if (isset($H[$k . ':' . (int)$row['ref']]) || count($out[$k]) >= $max) return; $out[$k][] = $row; };
    // customers with business in the past and nothing in the last twelve months (no offer, no opportunity, no activity)
    try { foreach (all("SELECT co.id, co.name, MAX(f.status_at) AS last_won, COUNT(*) AS n FROM companies co JOIN projects p ON p.customer_id = co.customer_id JOIN offers f ON f.project_id = p.id WHERE co.is_active = 1 AND co.customer_id IS NOT NULL AND f.status IN ('approved','in_progress','to_be_invoiced','finished')
            AND NOT {$busy} AND NOT EXISTS (SELECT 1 FROM crm_acts x WHERE x.company_id = co.id AND x.act_at >= NOW() - INTERVAL 12 MONTH) GROUP BY co.id, co.name HAVING MAX(f.status_at) < CURDATE() - INTERVAL 12 MONTH ORDER BY last_won DESC LIMIT 120") as $r)
        $add('dormant', ['ref' => (int)$r['id'], 'title' => (string)$r['name'], 'sub' => t('crm.id_dormant_sub', ['n' => (int)$r['n'], 'd' => fmt_date((string)$r['last_won'])]), 'company_id' => (int)$r['id'], 'vessel_id' => 0, 'opp' => t('crm.id_dormant_opp'), 'src' => 'customer']); } catch (Throwable $e) { error_log('[crm] suggestions: ' . $e->getMessage()); }
    // key and regular accounts (class A, B) without a contact for more than 90 days
    try { foreach (all("SELECT co.id, co.name, a.tier, u.full_name AS owner_name, (SELECT MAX(x.act_at) FROM crm_acts x WHERE x.company_id = co.id) AS last_act FROM crm_accounts a JOIN companies co ON co.id = a.company_id LEFT JOIN customer_users u ON u.id = a.owner_id WHERE a.tier IN ('A','B') AND co.is_active = 1
            AND NOT EXISTS (SELECT 1 FROM crm_acts x WHERE x.company_id = co.id AND x.act_at >= NOW() - INTERVAL 90 DAY) AND NOT EXISTS (SELECT 1 FROM offers f JOIN projects p ON p.id = f.project_id WHERE p.customer_id = co.customer_id AND f.last_contact_at >= CURDATE() - INTERVAL 90 DAY) ORDER BY a.tier, co.name LIMIT 120") as $r)
        $add('quiet_key', ['ref' => (int)$r['id'], 'title' => (string)$r['name'] . ' · ' . t('crm.tier') . ' ' . $r['tier'], 'sub' => ($r['last_act'] ? t('crm.last_contact', ['d' => fmt_date(substr((string)$r['last_act'], 0, 10))]) : t('crm.acc_never')) . ($r['owner_name'] ? ' · ' . $r['owner_name'] : ''), 'company_id' => (int)$r['id'], 'vessel_id' => 0, 'opp' => '', 'src' => 'customer']); } catch (Throwable $e) { error_log('[crm] suggestions: ' . $e->getMessage()); }
    // units whose warranty ends within 90 days and that have no service agreement
    try { foreach (all("SELECT e.id, e.serial_no, e.maker, e.family, e.warranty_until, e.vessel_id, v.name AS vessel, (SELECT co.id FROM companies co WHERE co.customer_id = v.customer_id ORDER BY co.id LIMIT 1) AS company_id FROM equipment e LEFT JOIN vessels v ON v.id = e.vessel_id WHERE COALESCE(e.retired, 0) = 0 AND e.warranty_until BETWEEN CURDATE() AND CURDATE() + INTERVAL 90 DAY
            AND NOT EXISTS (SELECT 1 FROM eq_svc_plans p WHERE p.equipment_id = e.id AND p.status IN ('offered','active')) ORDER BY e.warranty_until LIMIT 120") as $r)
        $add('warranty', ['ref' => (int)$r['id'], 'title' => trim($r['maker'] . ' ' . $r['family']) . ' · ' . $r['serial_no'], 'sub' => ($r['vessel'] ? '⚓ ' . $r['vessel'] . ' · ' : '') . t('crm.id_warranty_sub', ['d' => fmt_date((string)$r['warranty_until'])]), 'company_id' => (int)$r['company_id'], 'vessel_id' => (int)$r['vessel_id'], 'opp' => t('crm.id_warranty_opp', ['u' => trim($r['maker'] . ' ' . $r['family'])]), 'src' => 'service', 'url' => url('equipment_view', ['id' => (int)$r['id']])]); } catch (Throwable $e) { error_log('[crm] suggestions: ' . $e->getMessage()); }
    // units sold by us ten years ago or more, still in service, on a vessel with no open opportunity
    try { foreach (all("SELECT e.id, e.serial_no, e.maker, e.family, e.date_sold, e.vessel_id, v.name AS vessel, (SELECT co.id FROM companies co WHERE co.customer_id = v.customer_id ORDER BY co.id LIMIT 1) AS company_id FROM equipment e JOIN vessels v ON v.id = e.vessel_id WHERE COALESCE(e.retired, 0) = 0 AND e.date_sold IS NOT NULL AND e.date_sold <= CURDATE() - INTERVAL 10 YEAR
            AND NOT EXISTS (SELECT 1 FROM crm_opps o WHERE o.vessel_id = e.vessel_id AND o.status = 'open') ORDER BY e.date_sold LIMIT 120") as $r)
        $add('old_unit', ['ref' => (int)$r['id'], 'title' => trim($r['maker'] . ' ' . $r['family']) . ' · ' . $r['serial_no'], 'sub' => '⚓ ' . $r['vessel'] . ' · ' . t('crm.id_old_sub', ['d' => fmt_date((string)$r['date_sold'])]), 'company_id' => (int)$r['company_id'], 'vessel_id' => (int)$r['vessel_id'], 'opp' => t('crm.id_old_opp', ['u' => trim($r['maker'] . ' ' . $r['family'])]), 'src' => 'service', 'url' => url('equipment_view', ['id' => (int)$r['id']])]); } catch (Throwable $e) { error_log('[crm] suggestions: ' . $e->getMessage()); }
    // people who clicked a link of a newsletter in the last 60 days and whose organisation has no open opportunity
    try { foreach (all("SELECT s.contact_id, ct.full_name, ct.company_id, co.name AS company_name, MAX(s.clicked_at) AS last_click, SUM(s.clicks) AS clicks, MAX(i.subject) AS subject FROM nl_sends s JOIN contacts ct ON ct.id = s.contact_id" . ct_lock_sql('ct') . " JOIN nl_issues i ON i.id = s.issue_id LEFT JOIN companies co ON co.id = ct.company_id
            WHERE s.clicked_at >= NOW() - INTERVAL 60 DAY AND s.contact_id IS NOT NULL AND ct.is_active = 1 AND COALESCE(i.dept, '') IN ('', 'sales') AND NOT EXISTS (SELECT 1 FROM crm_opps o WHERE o.status = 'open' AND (o.contact_id = ct.id OR (ct.company_id IS NOT NULL AND o.company_id = ct.company_id))) GROUP BY s.contact_id, ct.full_name, ct.company_id, co.name ORDER BY last_click DESC LIMIT 120") as $r)
        $add('reader', ['ref' => (int)$r['contact_id'], 'title' => (string)$r['full_name'] . ($r['company_name'] ? ' · ' . $r['company_name'] : ''), 'sub' => t('crm.id_reader_sub', ['n' => (int)$r['clicks'], 'd' => fmt_date(substr((string)$r['last_click'], 0, 10)), 's' => mb_substr((string)$r['subject'], 0, 60)]), 'company_id' => (int)$r['company_id'], 'vessel_id' => 0, 'contact_id' => (int)$r['contact_id'], 'opp' => '', 'src' => 'newsletter', 'url' => url('contact', ['id' => (int)$r['contact_id']])]); } catch (Throwable $e) { error_log('[crm] suggestions: ' . $e->getMessage()); }
    return $out;
}
function crm_ideas_count(): int { static $n = null; if ($n === null) { $k = 'crmideas'; $c = function_exists('cache_get') ? cache_get($k) : null; if (is_int($c)) return $n = $c; $n = 0; foreach (crm_ideas(40) as $rows) $n += count($rows); if (function_exists('cache_set')) cache_set($k, $n, 900); } return $n; }

/* ================================================================== daily job of this part: terms that end, events that start */
function crm_daily_d(): string {
    $n = ['terms' => 0, 'events' => 0, 'hist' => 0]; if (!function_exists('nf_push')) return 'crm4 off';
    if (crm_terms_has()) { try { foreach (all('SELECT tm.*, co.name AS company_name, a.owner_id FROM crm_terms tm JOIN companies co ON co.id = tm.company_id LEFT JOIN crm_accounts a ON a.company_id = tm.company_id WHERE tm.valid_to IS NOT NULL AND tm.valid_to BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY AND tm.told_end IS NULL') as $tm) {
        $to = array_values(array_unique(array_filter([(int)$tm['owner_id'], (int)$tm['created_by']]))); if ($to) nf_push($to, 'of:opp', 'crmtm:' . (int)$tm['id'] . ':' . $tm['valid_to'], t('crm.tm_nf_end', ['d' => fmt_date((string)$tm['valid_to'])]), $tm['company_name'] . ' — ' . $tm['title'], url('crm_account', ['id' => (int)$tm['company_id']]) . '#acc-terms', null, null);
        q('UPDATE crm_terms SET told_end = CURDATE() WHERE id = ?', [(int)$tm['id']]); $n['terms']++; } } catch (Throwable $e) {} }
    if (crm_ev_has()) { try { foreach (all("SELECT * FROM crm_events WHERE status = 'planned' AND date_from = CURDATE() + INTERVAL 7 DAY AND owner_id IS NOT NULL") as $e) { nf_push([(int)$e['owner_id']], 'of:opp', 'crmev:' . (int)$e['id'] . ':7', t('crm.evt_nf_soon', ['d' => fmt_date((string)$e['date_from'])]), (string)$e['name'] . ($e['place'] ? ' — ' . $e['place'] : ''), url('crm', ['tab' => 'events', 'id' => (int)$e['id']]), null, null); $n['events']++; } } catch (Throwable $e) {} }
    if (crm_hist_has()) { try { foreach (all('SELECT id FROM contacts WHERE updated_at >= NOW() - INTERVAL 2 DAY ORDER BY updated_at DESC LIMIT 400') as $c) { crm_ct_track((int)$c['id']); $n['hist']++; } } catch (Throwable $e) {} }   // imports and edits that did not pass through the form
    return 'crm4 terms ' . $n['terms'] . ' events ' . $n['events'] . ' people checked ' . $n['hist'];
}

/* ================================================================== actions of this part */
function crm_handle_action_d(string $action): bool {
    if (!in_array($action, ['crm_ev_save', 'crm_ev_delete', 'crm_ev_met', 'crm_term_save', 'crm_term_delete', 'crm_hist_add', 'crm_hist_delete', 'crm_idea_dismiss'], true)) return false;
    $id = (int)($_POST['id'] ?? 0);
    switch ($action) {
        case 'crm_ev_save':    $id = crm_ev_save_from_post($id); flash('good', t('crm.saved')); redirect('crm', ['tab' => 'events', 'id' => $id, '_r' => uniqid()], '#ev-one');
        case 'crm_ev_delete':  crm_ev_delete($id); flash('good', t('crm.deleted_ok')); redirect('crm', ['tab' => 'events', '_r' => uniqid()]);
        case 'crm_ev_met':     [, $oid] = crm_ev_met_from_post($id); flash('good', $oid ? t('crm.evt_met_ok_opp', ['n' => (string) scalar('SELECT opp_no FROM crm_opps WHERE id = ?', [$oid])]) : t('crm.act_saved')); redirect('crm', ['tab' => 'events', 'id' => $id, '_r' => uniqid()], '#ev-one');
        case 'crm_term_save':  $co = crm_term_save_from_post($id); flash('good', t('crm.saved')); redirect('crm_account', ['id' => $co, '_r' => uniqid()], '#acc-terms');
        case 'crm_term_delete': $co = crm_term_delete($id); flash('good', t('crm.deleted_ok')); redirect('crm_account', ['id' => $co, '_r' => uniqid()], '#acc-terms');
        case 'crm_hist_add':   crm_ct_history_add_from_post($id); flash('good', t('crm.saved')); redirect('contact', ['id' => $id, '_r' => uniqid()], '#crm-hist');
        case 'crm_hist_delete': $c = crm_ct_history_delete($id); flash('good', t('crm.deleted_ok')); redirect('contact', ['id' => $c, '_r' => uniqid()], '#crm-hist');
        case 'crm_idea_dismiss': crm_idea_dismiss((string)($_POST['kind'] ?? ''), (int)($_POST['ref'] ?? 0)); if (function_exists('cache_set')) cache_set('crmideas', null, 1); flash('good', t('crm.id_dismissed')); redirect('crm', ['tab' => 'ideas', '_r' => uniqid()]);
    }
    return true;
}
