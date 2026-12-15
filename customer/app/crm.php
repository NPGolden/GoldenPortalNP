<?php
/**
 * CRM — the customer seen as an account.   GAS-CP-R97-403
 *
 *   Opportunities  work that is expected but has no offer yet: who, which vessel, estimated value, expected date, stage, owner and
 *                  next action. When the offer is made the opportunity is linked to it and the offer pipeline (app/pipe.php) takes over —
 *                  the value is then counted there, never twice.
 *   Activities     calls, meetings, visits, e-mails and notes, hung on an organisation, a person, a vessel, an opportunity or an offer,
 *                  with an optional follow-up date. One timeline per organisation / person / vessel reads them together with the
 *                  notes of the people, the follow-up log of the offers and the service tickets.
 *   Accounts       one page per organisation: people, vessels, opportunities, offers, projects, tickets, service reports, agreements,
 *                  subscriptions, account owner and class (A / B / C), last contact.
 *
 * Who: the staff who may see the pipeline (commercial figures visible, not a limited role). Managers of the CRM — administrators,
 * the management and the accounts with the Sales module — may change any record; everybody else his own.
 */

const CRM_STAGES     = ['new', 'contacted', 'qualified', 'proposal'];
const CRM_STAGE_PROB = ['new' => 2, 'contacted' => 5, 'qualified' => 10, 'proposal' => 12];
const CRM_STAGE_DAYS = ['new' => 7, 'contacted' => 21, 'qualified' => 30, 'proposal' => 21];   // expected days in a stage before it is marked as waiting too long
const CRM_SOURCES    = ['website', 'customer', 'referral', 'event', 'newsletter', 'yard', 'service', 'cold', 'other'];
const CRM_ACT_KINDS  = ['call', 'meeting', 'visit', 'email', 'video', 'note'];
const CRM_ACTIONS    = ['call', 'email', 'meeting', 'visit', 'survey', 'budget', 'offer'];
const CRM_TIERS      = ['A', 'B', 'C'];
const CRM_LOST       = ['price', 'timing', 'competitor', 'scope', 'no_answer', 'no_budget', 'other'];
const CRM_PER_PAGE   = 50;

function crm_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'crm_opps'") && (bool) scalar("SHOW TABLES LIKE 'crm_acts'"); } catch (Throwable $e) { $h = false; } } return $h; }
function crm_me(): int { return (int)(current_user()['id'] ?? 0); }
/** A limited staff role (employee, IT, HR, external accountant) never opens the CRM. The assistant of the management does, with full rights (R97-409). */
/** R97-409: a private (locked) contact is not named on an opportunity, and an activity with one is not shown, to those who may not see it. */
function crm_sel(string $sql): string { $l = function_exists('ct_lock_sql') ? ct_lock_sql('ct') : ''; return $l === '' ? $sql : str_replace([' ON ct.id = o.contact_id', ' ON ct.id = a.contact_id'], [' ON ct.id = o.contact_id' . $l, ' ON ct.id = a.contact_id' . $l], $sql); }
function crm_act_lock(): string { return (function_exists('ct_lock_sql') && ct_lock_sql('ct') !== '') ? ' AND (a.contact_id IS NULL OR NOT EXISTS (SELECT 1 FROM contacts lk WHERE lk.id = a.contact_id AND lk.is_locked = 1))' : ''; }
function crm_pa(): bool { return function_exists('pa_only') && pa_only(); }
function crm_limited(): bool {
    foreach (['emp_only', 'hr_only', 'it_only'] as $fn) if (function_exists($fn) && $fn()) return true;
    try { if (function_exists('staff_role_info') && (string)(staff_role_info()['scope'] ?? '') === 'payx') return true; } catch (Throwable $e) {}
    return false;
}
function crm_can(): bool { static $v = null; if ($v === null) $v = crm_has() && is_staff() && !crm_limited() && (crm_pa() || (function_exists('of_visible') && of_visible())); return $v; }
/** Managers of the CRM: administrators, the management and the accounts with the Sales module. */
function crm_manage(): bool {
    static $v = null; if ($v !== null) return $v; if (!crm_can()) return $v = false;
    if (is_cp_admin() || (function_exists('mgmt_can') && mgmt_can()) || crm_pa()) return $v = true;
    $u = current_user(); return $v = !empty($u['can_sales']) || !empty($u['can_management']);
}
function crm_require(): void { if (!crm_can()) throw new RuntimeException(t('err.noaccess')); }
function crm_date(?string $d): ?string { $d = trim((string)$d); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false ? $d : null; }
function crm_text(?string $s, int $max): ?string { $s = trim(str_replace("\r\n", "\n", (string)$s)); return $s === '' ? null : mb_substr($s, 0, $max); }
function crm_amount(?string $s): ?float { $s = trim((string)$s); if ($s === '') return null; $v = function_exists('of_parse_amount') ? (float) of_parse_amount($s) : (float) str_replace(',', '.', $s); return max(0.0, min(999999999.0, $v)); }
/** A moment typed in the company's zone (Y-m-d H:i:s) as the database keeps it; fmt_datetime() turns it back. */
function crm_to_db(string $local): string { try { return (new DateTime($local, new DateTimeZone(tz_app())))->setTimezone(new DateTimeZone(tz_db()))->format('Y-m-d H:i:s'); } catch (Throwable $e) { return $local; } }
function crm_now_db(): string { return crm_to_db(date('Y-m-d H:i:s')); }
function crm_stage_label(string $s): string { return in_array($s, CRM_STAGES, true) ? t('crm.st_' . $s) : $s; }
function crm_source_label(string $s): string { return in_array($s, CRM_SOURCES, true) ? t('crm.src_' . $s) : $s; }
function crm_kind_label(string $k): string { return in_array($k, CRM_ACT_KINDS, true) ? t('crm.k_' . $k) : $k; }
function crm_kind_icon(string $k): string { return ['call' => '📞', 'meeting' => '🤝', 'visit' => '🚶', 'email' => '✉', 'video' => '💻', 'note' => '📝', 'offer' => '€', 'ticket' => '🎫', 'opp' => '🎯', 'cnote' => '📝'][$k] ?? '•'; }
function crm_action_label(string $k): string { return in_array($k, CRM_ACTIONS, true) ? t('crm.na_' . $k) : $k; }
function crm_lost_label(string $k): string { return in_array($k, CRM_LOST, true) ? t('crm.lr_' . $k) : $k; }
function crm_status_pill(array $o): string {
    $s = (string)$o['status'];
    if ($s === 'open') return pill(['new' => 'mute', 'contacted' => 'blue', 'qualified' => 'gold', 'proposal' => 'navy'][$o['stage']] ?? 'mute', crm_stage_label((string)$o['stage']));
    return pill(['converted' => 'green', 'lost' => 'red', 'dropped' => 'mute'][$s] ?? 'mute', t('crm.s_' . $s));
}
/** Probability per stage: the defaults, or the values saved by a manager (CRM › Settings). */
function crm_stage_prob(): array {
    static $c = null; if ($c !== null) return $c; $c = CRM_STAGE_PROB;
    $s = json_decode((string) cp_setting('crm_stage_prob', ''), true);
    if (is_array($s)) foreach ($c as $k => $d) if (isset($s[$k])) $c[$k] = max(0, min(100, (int)$s[$k]));
    return $c;
}
function crm_number(): string {
    $base = 'OPP-' . date('Y') . '-'; $n = (int) scalar('SELECT COUNT(*) FROM crm_opps WHERE opp_no LIKE ?', [$base . '%']) + 1;
    while (scalar('SELECT COUNT(*) FROM crm_opps WHERE opp_no = ?', [sprintf('%s%04d', $base, $n)])) $n++;
    return sprintf('%s%04d', $base, $n);
}
function crm_staff_name(?int $id): string { static $m = null; if ($m === null) { $m = []; foreach (function_exists('mt_staff') ? mt_staff() : [] as $x) $m[(int)$x['id']] = (string)$x['name']; } if (!$id) return ''; if (!isset($m[$id])) { try { $m[$id] = (string) scalar('SELECT full_name FROM customer_users WHERE id = ?', [$id]); } catch (Throwable $e) { $m[$id] = ''; } } return $m[$id]; }
function crm_is_staff_id(int $id): bool { return $id > 0 && (bool) scalar("SELECT COUNT(*) FROM customer_users WHERE id = ? AND role IN ('staff','admin') AND is_active = 1", [$id]); }

/* ================================================================== opportunities */
function crm_opp_event(int $id, string $event, ?string $note = null): void {
    $u = current_user();
    q('INSERT INTO crm_opp_events (opp_id, event, note, user_id, user_name) VALUES (?,?,?,?,?)', [$id, mb_substr($event, 0, 30), $note !== null ? mb_substr($note, 0, 6000) : null, (int)($u['id'] ?? 0) ?: null, (string)($u['full_name'] ?? 'portal')]);
}
const CRM_OPP_SELECT = "SELECT o.*, co.name AS company_name, v.name AS vessel, ct.full_name AS contact_name, ct.email AS contact_email, ow.full_name AS owner_name, f.offer_no, f.revision AS offer_rev, f.status AS offer_status, f.amount AS offer_amount, f.currency AS offer_currency
    FROM crm_opps o LEFT JOIN companies co ON co.id = o.company_id LEFT JOIN vessels v ON v.id = o.vessel_id LEFT JOIN contacts ct ON ct.id = o.contact_id LEFT JOIN customer_users ow ON ow.id = o.owner_id LEFT JOIN offers f ON f.id = o.offer_id";
/** The computed fields of a row: probability, weighted value, days in the stage, overdue next action. */
function crm_opp_decorate(array $o): array {
    $today = date('Y-m-d'); $P = crm_stage_prob();
    $o['prob'] = $o['status'] === 'open' ? (int)($P[$o['stage']] ?? 0) : 0;
    $o['weighted'] = round((float)($o['est_value'] ?? 0) * $o['prob'] / 100, 2);
    $o['days_in_stage'] = (int) floor((strtotime($today) - strtotime((string)($o['stage_at'] ?: substr((string)$o['created_at'], 0, 10)))) / 86400);
    $o['stage_late'] = $o['status'] === 'open' && $o['days_in_stage'] > (CRM_STAGE_DAYS[$o['stage']] ?? 30);
    $o['overdue'] = $o['status'] === 'open' && !empty($o['next_action_at']) ? (int) floor((strtotime($today) - strtotime((string)$o['next_action_at'])) / 86400) : null;
    $o['close_passed'] = $o['status'] === 'open' && !empty($o['expected_close']) && $o['expected_close'] < $today;
    return $o;
}
function crm_opp_load(int $id): ?array {
    if (!crm_has() || $id <= 0) return null; $o = one(crm_sel(CRM_OPP_SELECT) . ' WHERE o.id = ?', [$id]); if (!$o) return null;
    $o = crm_opp_decorate($o); $o['events'] = all('SELECT * FROM crm_opp_events WHERE opp_id = ? ORDER BY id DESC', [$id]); return $o;
}
function crm_opp_can_edit(array $o): bool { return crm_can() && (crm_manage() || (int)$o['owner_id'] === crm_me() || (int)$o['created_by'] === crm_me()); }
/** $f: status = open (default) | converted | lost | dropped | all · stage · owner · company · vessel · source · q · due = late | none | week. */
function crm_opp_where(array $f): array {
    $w = ['1 = 1']; $a = []; $st = (string)($f['status'] ?? 'open');
    if (in_array($st, ['open', 'converted', 'lost', 'dropped'], true)) { $w[] = 'o.status = ?'; $a[] = $st; }
    if (!empty($f['stage']) && in_array($f['stage'], CRM_STAGES, true)) { $w[] = 'o.stage = ?'; $a[] = $f['stage']; }
    if (!empty($f['source']) && in_array($f['source'], CRM_SOURCES, true)) { $w[] = 'o.source = ?'; $a[] = $f['source']; }
    foreach (['owner' => 'o.owner_id', 'company' => 'o.company_id', 'vessel' => 'o.vessel_id', 'contact' => 'o.contact_id'] as $k => $col) if (!empty($f[$k])) { $w[] = $col . ' = ?'; $a[] = (int)$f[$k]; }
    if (!empty($f['event']) && function_exists('crm_ev_has')) { $w[] = "o.source = 'event' AND o.source_ref = ?"; $a[] = 'EV:' . (int)$f['event']; }
    $due = (string)($f['due'] ?? '');
    if ($due === 'late') $w[] = 'o.next_action_at IS NOT NULL AND o.next_action_at < CURDATE()'; elseif ($due === 'none') $w[] = 'o.next_action_at IS NULL'; elseif ($due === 'week') $w[] = 'o.next_action_at IS NOT NULL AND o.next_action_at <= CURDATE() + INTERVAL 7 DAY';
    $q = trim((string)($f['q'] ?? '')); if ($q !== '') { $w[] = '(o.opp_no LIKE ? OR o.title LIKE ? OR co.name LIKE ? OR v.name LIKE ? OR ct.full_name LIKE ?)'; $l = '%' . $q . '%'; array_push($a, $l, $l, $l, $l, $l); }
    return [implode(' AND ', $w), $a];
}
function crm_opps(array $f = [], int $limit = 0, int $offset = 0): array {
    if (!crm_has()) return []; [$w, $a] = crm_opp_where($f);
    $rows = all(crm_sel(CRM_OPP_SELECT) . " WHERE {$w} ORDER BY o.status = 'open' DESC, o.next_action_at IS NULL, o.next_action_at, o.expected_close IS NULL, o.expected_close, o.id DESC" . ($limit ? ' LIMIT ' . (int)$limit . ' OFFSET ' . max(0, (int)$offset) : ''), $a);
    return array_map('crm_opp_decorate', $rows);
}
function crm_opps_count(array $f = []): int { if (!crm_has()) return 0; [$w, $a] = crm_opp_where($f); return (int) scalar(crm_sel('SELECT COUNT(*) FROM crm_opps o LEFT JOIN companies co ON co.id = o.company_id LEFT JOIN vessels v ON v.id = o.vessel_id LEFT JOIN contacts ct ON ct.id = o.contact_id WHERE ') . $w, $a); }
/** Totals of the open opportunities (optionally of one owner) for the figures on top of the page and on the pipeline. */
function crm_stats(int $owner = 0): array {
    $S = ['n' => 0, 'value' => 0.0, 'weighted' => 0.0, 'overdue' => 0, 'none' => 0, 'stuck' => 0, 'close_passed' => 0, 'by_stage' => []];
    foreach (CRM_STAGES as $s) $S['by_stage'][$s] = ['n' => 0, 'value' => 0.0];
    foreach (crm_opps(['status' => 'open'] + ($owner ? ['owner' => $owner] : [])) as $o) {
        $S['n']++; $S['value'] += (float)$o['est_value']; $S['weighted'] += $o['weighted'];
        if ($o['overdue'] !== null && $o['overdue'] > 0) $S['overdue']++; if (empty($o['next_action_at'])) $S['none']++; if ($o['stage_late']) $S['stuck']++; if ($o['close_passed']) $S['close_passed']++;
        if (isset($S['by_stage'][$o['stage']])) { $S['by_stage'][$o['stage']]['n']++; $S['by_stage'][$o['stage']]['value'] += (float)$o['est_value']; }
    }
    return $S;
}
/** The organisation and its billing customer; a person brings his organisation when none is given. */
function crm_links_from_post(): array {
    $co = (int)($_POST['company_id'] ?? 0); $ve = (int)($_POST['vessel_id'] ?? 0); $ct = (int)($_POST['contact_id'] ?? 0);
    if ($co && !scalar('SELECT COUNT(*) FROM companies WHERE id = ?', [$co])) $co = 0;
    if ($ve && !scalar('SELECT COUNT(*) FROM vessels WHERE id = ?', [$ve])) $ve = 0;
    if ($ct) { $c = (function_exists('ct_lock_hidden') && ct_lock_hidden($ct)) ? null : one('SELECT id, company_id FROM contacts WHERE id = ?', [$ct]); if (!$c) $ct = 0; elseif (!$co && (int)$c['company_id']) $co = (int)$c['company_id']; }
    $cu = $co ? (int) scalar('SELECT customer_id FROM companies WHERE id = ?', [$co]) : 0;
    if (!$cu && $ve) $cu = (int) scalar('SELECT customer_id FROM vessels WHERE id = ?', [$ve]);
    return ['company_id' => $co ?: null, 'vessel_id' => $ve ?: null, 'contact_id' => $ct ?: null, 'customer_id' => $cu ?: null];
}
function crm_opp_save_from_post(int $id = 0): int {
    crm_require(); $old = $id ? crm_opp_load($id) : null;
    if ($id && (!$old || !crm_opp_can_edit($old))) throw new RuntimeException(t('err.noaccess'));
    $title = crm_text($_POST['title'] ?? '', 200); if ($title === null) throw new RuntimeException(t('crm.need_title'));
    $L = crm_links_from_post(); if (!$L['company_id'] && !$L['vessel_id']) throw new RuntimeException(t('crm.need_party'));
    $src = in_array($_POST['source'] ?? '', CRM_SOURCES, true) ? (string)$_POST['source'] : 'other';
    $owner = (int)($_POST['owner_id'] ?? 0); if (!$owner || !crm_is_staff_id($owner)) $owner = $old ? (int)$old['owner_id'] : crm_me();
    if ($old && $owner !== (int)$old['owner_id'] && !crm_manage() && (int)$old['owner_id'] !== crm_me()) $owner = (int)$old['owner_id'];
    $cur = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)($_POST['currency'] ?? 'EUR'))) ?: 'EUR'; if (strlen($cur) !== 3) $cur = 'EUR';
    $branch = function_exists('br_has') && br_has() ? ((int)($_POST['branch_id'] ?? 0) ?: (int)br_default()['id']) : null; if ($branch && !isset(br_all()[$branch])) $branch = (int)br_default()['id'];
    $vals = [$title, crm_text($_POST['description'] ?? '', 8000), $L['company_id'], $L['customer_id'], $L['vessel_id'], $L['contact_id'], $src, crm_amount($_POST['est_value'] ?? ''), $cur, crm_date($_POST['expected_close'] ?? ''), $owner, $branch];
    if ($id) {
        q('UPDATE crm_opps SET title = ?, description = ?, company_id = ?, customer_id = ?, vessel_id = ?, contact_id = ?, source = ?, est_value = ?, currency = ?, expected_close = ?, owner_id = ?, branch_id = ? WHERE id = ?', array_merge($vals, [$id]));
        $ch = []; if ((float)$old['est_value'] !== (float)($vals[7] ?? 0)) $ch[] = t('crm.f_value') . ': ' . number_format((float)$old['est_value'], 0, '.', ',') . ' → ' . number_format((float)($vals[7] ?? 0), 0, '.', ',');
        if ((string)$old['expected_close'] !== (string)$vals[9]) $ch[] = t('crm.f_close') . ': ' . ($old['expected_close'] ? fmt_date($old['expected_close']) : '—') . ' → ' . ($vals[9] ? fmt_date($vals[9]) : '—');
        if ((int)$old['owner_id'] !== $owner) { $ch[] = t('crm.f_owner') . ': ' . crm_staff_name((int)$old['owner_id']) . ' → ' . crm_staff_name($owner); crm_tell_owner($id, $owner, $title); }
        crm_opp_event($id, 'edited', $ch ? implode(' · ', $ch) : null); return $id;
    }
    $stage = in_array($_POST['stage'] ?? '', CRM_STAGES, true) ? (string)$_POST['stage'] : 'new';
    $ref = crm_text($_POST['source_ref'] ?? '', 60);
    q('INSERT INTO crm_opps (opp_no, title, description, company_id, customer_id, vessel_id, contact_id, source, est_value, currency, expected_close, owner_id, branch_id, source_ref, stage, stage_at, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,CURDATE(),?)', array_merge([crm_number()], $vals, [$ref, $stage, crm_me()]));
    $id = (int) db()->lastInsertId(); crm_opp_event($id, 'created', crm_source_label($src) . ($ref ? ' · ' . $ref : ''));
    $nt = (string)($_POST['next_action_type'] ?? ''); $nd = crm_date($_POST['next_action_at'] ?? '');
    if (in_array($nt, CRM_ACTIONS, true) && $nd) crm_opp_action_set($id, $nt, $nd, crm_text($_POST['next_action_note'] ?? '', 2000), true);
    if ($owner !== crm_me()) crm_tell_owner($id, $owner, $title);
    return $id;
}
function crm_tell_owner(int $id, int $owner, string $title): void {
    if (!$owner || $owner === crm_me() || !function_exists('nf_push')) return; $u = current_user();
    try { nf_push([$owner], 'of:opp', 'crmo:' . $id . ':own:' . $owner, t('crm.nf_assigned'), $title, url('crm_opp', ['id' => $id]), (int)$u['id'], (string)$u['full_name']); } catch (Throwable $e) {}
}
function crm_opp_editable(int $id): array { $o = crm_opp_load($id); if (!$o) throw new RuntimeException(t('err.notfound')); if (!crm_opp_can_edit($o)) throw new RuntimeException(t('err.noaccess')); return $o; }
function crm_opp_stage(int $id, string $stage): void {
    $o = crm_opp_editable($id); if ($o['status'] !== 'open' || !in_array($stage, CRM_STAGES, true)) throw new RuntimeException(t('crm.not_open'));
    if ($stage === $o['stage']) return;
    q('UPDATE crm_opps SET stage = ?, stage_at = CURDATE() WHERE id = ?', [$stage, $id]); crm_opp_event($id, 'stage', crm_stage_label((string)$o['stage']) . ' → ' . crm_stage_label($stage));
}
function crm_opp_action_set(int $id, ?string $type, ?string $date, ?string $note, bool $silent = false): void {
    $type = in_array((string)$type, CRM_ACTIONS, true) ? $type : null; $date = crm_date($date);
    if ($type && !$date) throw new RuntimeException(t('pp.need_date'));
    q('UPDATE crm_opps SET next_action_type = ?, next_action_at = ?, next_action_note = ? WHERE id = ?', [$type, $type ? $date : null, $type ? $note : null, $id]);
    if (!$silent && $type) crm_opp_event($id, 'followup_set', crm_action_label($type) . ' · ' . fmt_date($date) . ($note ? ' — ' . $note : ''));
}
/** The planned action was done: the outcome goes to the log and to the activities of the organisation; the next action may be set at once. */
function crm_opp_action_done_from_post(int $id): void {
    $o = crm_opp_editable($id); if ($o['status'] !== 'open') throw new RuntimeException(t('crm.not_open'));
    $out = crm_text($_POST['outcome'] ?? '', 6000); if ($out === null) throw new RuntimeException(t('crm.need_outcome'));
    $kind = (string)$o['next_action_type']; crm_opp_event($id, 'followup_done', ($kind ? crm_action_label($kind) . ' · ' : '') . $out);
    $ak = in_array($kind, ['call', 'email', 'meeting', 'visit'], true) ? $kind : ($kind === 'survey' ? 'visit' : 'note');
    crm_act_insert(['kind' => $ak, 'subject' => ($kind ? crm_action_label($kind) . ' — ' : '') . $o['title'], 'body' => $out, 'company_id' => $o['company_id'], 'contact_id' => $o['contact_id'], 'vessel_id' => $o['vessel_id'], 'opp_id' => $id]);
    q('UPDATE crm_opps SET next_action_type = NULL, next_action_at = NULL, next_action_note = NULL, last_contact_at = CURDATE() WHERE id = ?', [$id]);
    $nt = (string)($_POST['next_action_type'] ?? ''); $nd = crm_date($_POST['next_action_at'] ?? '');
    if (in_array($nt, CRM_ACTIONS, true) && $nd) crm_opp_action_set($id, $nt, $nd, crm_text($_POST['next_action_note'] ?? '', 2000));
}
/** Lost (with a reason) or dropped (not a real opportunity, a double). */
function crm_opp_close_from_post(int $id): void {
    $o = crm_opp_editable($id); if ($o['status'] !== 'open') throw new RuntimeException(t('crm.not_open'));
    $how = ($_POST['how'] ?? '') === 'dropped' ? 'dropped' : 'lost'; $why = in_array($_POST['lost_reason'] ?? '', CRM_LOST, true) ? (string)$_POST['lost_reason'] : null; $note = crm_text($_POST['lost_note'] ?? '', 600);
    if ($how === 'lost' && !$why) throw new RuntimeException(t('crm.need_reason'));
    if ($how === 'dropped' && $note === null) throw new RuntimeException(t('crm.need_note'));
    $comp = function_exists('crm_cmp_has') && crm_cmp_has() ? ((int)($_POST['competitor_id'] ?? 0) ?: null) : null;
    q('UPDATE crm_opps SET status = ?, lost_reason = ?, lost_note = ?, closed_at = NOW(), next_action_type = NULL, next_action_at = NULL, next_action_note = NULL WHERE id = ?', [$how, $how === 'lost' ? $why : null, $note, $id]);
    if ($comp && scalar('SELECT COUNT(*) FROM crm_competitors WHERE id = ?', [$comp])) q('UPDATE crm_opps SET competitor_id = ? WHERE id = ?', [$comp, $id]);
    crm_opp_event($id, $how, ($why ? crm_lost_label($why) : '') . ($note ? ($why ? ' — ' : '') . $note : ''));
}
function crm_opp_reopen(int $id): void {
    $o = crm_opp_editable($id); if ($o['status'] === 'open') return;
    q("UPDATE crm_opps SET status = 'open', lost_reason = NULL, lost_note = NULL, closed_at = NULL, offer_id = NULL, stage_at = CURDATE() WHERE id = ?", [$id]); crm_opp_event($id, 'reopened');
}
/** The offer was made: the opportunity is linked to it and leaves the list of open opportunities — the offer pipeline follows it from here. */
function crm_opp_convert(int $id, int $offerId): void {
    $o = crm_opp_editable($id); if ($o['status'] !== 'open') throw new RuntimeException(t('crm.not_open'));
    $f = $offerId ? one('SELECT id, offer_no, revision, project_id FROM offers WHERE id = ?', [$offerId]) : null; if (!$f) throw new RuntimeException(t('crm.need_offer'));
    q("UPDATE crm_opps SET status = 'converted', offer_id = ?, project_id = ?, closed_at = NOW(), next_action_type = NULL, next_action_at = NULL, next_action_note = NULL WHERE id = ?", [(int)$f['id'], (int)$f['project_id'] ?: null, $id]);
    crm_opp_event($id, 'converted', trim($f['offer_no'] . ' ' . $f['revision']));
    try { if (function_exists('of_event')) of_event((int)$f['id'], 'note', t('crm.ev_from_opp', ['n' => $o['opp_no']])); } catch (Throwable $e) {}
}
/** Offers proposed for the link: the open and recent ones of the same vessel or customer first; a number or title typed narrows them. */
function crm_offer_choices(array $o, string $q = ''): array {
    $w = ["f.status <> 'cancelled'"]; $a = []; $q = trim($q);
    if ($q !== '') { $w[] = '(f.offer_no LIKE ? OR f.title LIKE ?)'; array_push($a, '%' . $q . '%', '%' . $q . '%'); }
    else {
        $or = [];
        if (!empty($o['vessel_id'])) { $or[] = 'COALESCE(f.vessel_id, p.vessel_id) = ?'; $a[] = (int)$o['vessel_id']; }
        if (!empty($o['customer_id'])) { $or[] = 'p.customer_id = ?'; $a[] = (int)$o['customer_id']; }
        if (!$or) return [];
        $w[] = '(' . implode(' OR ', $or) . ')';
    }
    return all('SELECT f.id, f.offer_no, f.revision, f.title, f.status, f.amount, f.currency, f.sent_at, v.name AS vessel FROM offers f JOIN projects p ON p.id = f.project_id LEFT JOIN vessels v ON v.id = COALESCE(f.vessel_id, p.vessel_id) WHERE ' . implode(' AND ', $w) . ' ORDER BY f.id DESC LIMIT 40', $a);
}
function crm_opp_delete(int $id): void {
    if (!crm_manage()) throw new RuntimeException(t('err.noaccess')); $o = crm_opp_load($id); if (!$o) throw new RuntimeException(t('err.notfound'));
    if ($o['status'] === 'converted') throw new RuntimeException(t('crm.del_converted'));
    q('UPDATE crm_acts SET opp_id = NULL WHERE opp_id = ?', [$id]); q('DELETE FROM crm_opp_events WHERE opp_id = ?', [$id]); q('DELETE FROM crm_opps WHERE id = ?', [$id]);
    error_log('[crm] opportunity ' . $o['opp_no'] . ' deleted by user ' . crm_me());
}
/** An opportunity from an enquiry of the website: the person and the organisation of the enquiry when they are known in Contacts. */
function crm_opp_from_inquiry(int $inqId): int {
    crm_require(); if (!function_exists('web_inquiry')) throw new RuntimeException(t('err.notfound'));
    $q = one('SELECT * FROM web_inquiries WHERE id = ?', [$inqId]); if (!$q) throw new RuntimeException(t('err.notfound'));
    $dup = (int) scalar('SELECT id FROM crm_opps WHERE source = ? AND source_ref = ? LIMIT 1', ['website', (string)$q['ref']]); if ($dup) return $dup;
    $ct = (int)($q['contact_id'] ?? 0); if (!$ct && !empty($q['email'])) $ct = (int) scalar('SELECT id FROM contacts WHERE email = ? ORDER BY is_active DESC, id LIMIT 1', [(string)$q['email']]);
    $co = $ct ? (int) scalar('SELECT company_id FROM contacts WHERE id = ?', [$ct]) : 0;
    if (!$co && trim((string)$q['company']) !== '') $co = (int) scalar('SELECT id FROM companies WHERE name = ? LIMIT 1', [trim((string)$q['company'])]);
    $ve = trim((string)$q['vessel']) !== '' ? (int) scalar('SELECT id FROM vessels WHERE name = ? AND merged_into IS NULL LIMIT 1', [trim((string)$q['vessel'])]) : 0;
    if (!$co && !$ve) throw new RuntimeException(t('crm.inq_need_contact'));
    $cu = $co ? (int) scalar('SELECT customer_id FROM companies WHERE id = ?', [$co]) : 0;
    $title = mb_substr(trim((string)($q['subject'] ?: $q['name'])), 0, 200) ?: (string)$q['ref'];
    q('INSERT INTO crm_opps (opp_no, title, description, company_id, customer_id, vessel_id, contact_id, source, source_ref, stage, stage_at, owner_id, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,CURDATE(),?,?)', [crm_number(), $title, mb_substr((string)$q['message'], 0, 8000) ?: null, $co ?: null, $cu ?: null, $ve ?: null, $ct ?: null, 'website', (string)$q['ref'], 'new', crm_me(), crm_me()]);
    $id = (int) db()->lastInsertId(); crm_opp_event($id, 'created', crm_source_label('website') . ' · ' . $q['ref']);
    return $id;
}

/* ================================================================== activities */
function crm_act_insert(array $x): int {
    $u = current_user(); $at = (string)($x['act_at'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $at)) $at = date('Y-m-d H:i:s'); $day = substr($at, 0, 10); $at = crm_to_db($at);   // typed in the company's zone, kept in the database zone
    q('INSERT INTO crm_acts (kind, subject, body, act_at, company_id, contact_id, vessel_id, opp_id, offer_id, due_at, due_user_id, user_id, user_name) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [in_array($x['kind'] ?? '', CRM_ACT_KINDS, true) ? $x['kind'] : 'note', mb_substr((string)($x['subject'] ?? ''), 0, 200), $x['body'] ?? null, $at, ($x['company_id'] ?? null) ?: null, ($x['contact_id'] ?? null) ?: null, ($x['vessel_id'] ?? null) ?: null, ($x['opp_id'] ?? null) ?: null, ($x['offer_id'] ?? null) ?: null, $x['due_at'] ?? null, ($x['due_user_id'] ?? null) ?: null, (int)($u['id'] ?? 0) ?: null, (string)($u['full_name'] ?? 'portal')]);
    $id = (int) db()->lastInsertId();
    if (!empty($x['opp_id'])) { try { q('UPDATE crm_opps SET last_contact_at = ? WHERE id = ? AND (last_contact_at IS NULL OR last_contact_at < ?)', [$day, (int)$x['opp_id'], $day]); } catch (Throwable $e) {} }
    if (!empty($x['offer_id'])) { try { q('UPDATE offers SET last_contact_at = ? WHERE id = ? AND (last_contact_at IS NULL OR last_contact_at < ?)', [$day, (int)$x['offer_id'], $day]); } catch (Throwable $e) {} }
    return $id;
}
function crm_act_save_from_post(): int {
    crm_require(); $kind = in_array($_POST['kind'] ?? '', CRM_ACT_KINDS, true) ? (string)$_POST['kind'] : 'note';
    $subject = crm_text($_POST['subject'] ?? '', 200); $body = crm_text($_POST['body'] ?? '', 8000);
    if ($subject === null && $body === null) throw new RuntimeException(t('crm.need_text')); if ($subject === null) $subject = mb_substr((string) strtok($body, "\n"), 0, 120);
    $L = crm_links_from_post(); $opp = (int)($_POST['opp_id'] ?? 0); $off = (int)($_POST['offer_id'] ?? 0);
    if ($opp) { $o = one('SELECT company_id, vessel_id, contact_id FROM crm_opps WHERE id = ?', [$opp]); if (!$o) $opp = 0; else foreach (['company_id', 'vessel_id'] as $k) if (!$L[$k] && $o[$k]) $L[$k] = (int)$o[$k]; }
    if ($off && !scalar('SELECT COUNT(*) FROM offers WHERE id = ?', [$off])) $off = 0;
    if (!$L['company_id'] && !$L['contact_id'] && !$L['vessel_id'] && !$opp && !$off) throw new RuntimeException(t('crm.need_link'));
    $d = crm_date($_POST['act_date'] ?? '') ?: date('Y-m-d'); if ($d > date('Y-m-d', strtotime('+1 day'))) throw new RuntimeException(t('crm.act_future'));
    $tm = preg_match('/^\d{2}:\d{2}$/', (string)($_POST['act_time'] ?? '')) ? (string)$_POST['act_time'] : date('H:i');
    $due = crm_date($_POST['due_at'] ?? ''); $dueU = (int)($_POST['due_user_id'] ?? 0); if ($due && (!$dueU || !crm_is_staff_id($dueU))) $dueU = crm_me();
    $id = crm_act_insert(['kind' => $kind, 'subject' => $subject, 'body' => $body, 'act_at' => $d . ' ' . $tm . ':00', 'company_id' => $L['company_id'], 'contact_id' => $L['contact_id'], 'vessel_id' => $L['vessel_id'], 'opp_id' => $opp, 'offer_id' => $off, 'due_at' => $due, 'due_user_id' => $due ? $dueU : null]);
    if ($due && $dueU !== crm_me() && function_exists('nf_push')) { $u = current_user(); try { nf_push([$dueU], 'of:opp', 'crma:' . $id, t('crm.nf_followup_given', ['d' => fmt_date($due)]), $subject, url('crm', ['tab' => 'acts', 'mine' => 1]), (int)$u['id'], (string)$u['full_name']); } catch (Throwable $e) {} }
    return $id;
}
function crm_act_get(int $id): ?array { return $id > 0 ? one('SELECT * FROM crm_acts WHERE id = ?', [$id]) : null; }
function crm_act_can_edit(array $a): bool { return crm_can() && (crm_manage() || (int)$a['user_id'] === crm_me() || (int)$a['due_user_id'] === crm_me()); }
function crm_act_done(int $id): void { $a = crm_act_get($id); if (!$a) throw new RuntimeException(t('err.notfound')); if (!crm_act_can_edit($a)) throw new RuntimeException(t('err.noaccess')); q('UPDATE crm_acts SET done_at = NOW() WHERE id = ? AND due_at IS NOT NULL AND done_at IS NULL', [$id]); }
function crm_act_delete(int $id): void { $a = crm_act_get($id); if (!$a) throw new RuntimeException(t('err.notfound')); if (!(crm_manage() || (int)$a['user_id'] === crm_me())) throw new RuntimeException(t('err.noaccess')); q('DELETE FROM crm_acts WHERE id = ?', [$id]); }
const CRM_ACT_SELECT = 'SELECT a.*, co.name AS company_name, ct.full_name AS contact_name, v.name AS vessel, o.opp_no, du.full_name AS due_name FROM crm_acts a LEFT JOIN companies co ON co.id = a.company_id LEFT JOIN contacts ct ON ct.id = a.contact_id LEFT JOIN vessels v ON v.id = a.vessel_id LEFT JOIN crm_opps o ON o.id = a.opp_id LEFT JOIN customer_users du ON du.id = a.due_user_id';
/** $f: user · kind · from · to · q · open (follow-ups not done) · mine (follow-ups given to me). */
function crm_act_where(array $f): array {
    $w = ['1 = 1']; $a = [];
    if (!empty($f['user'])) { $w[] = 'a.user_id = ?'; $a[] = (int)$f['user']; }
    if (!empty($f['kind']) && in_array($f['kind'], CRM_ACT_KINDS, true)) { $w[] = 'a.kind = ?'; $a[] = $f['kind']; }
    if ($d = crm_date($f['from'] ?? '')) { $w[] = 'a.act_at >= ?'; $a[] = crm_to_db($d . ' 00:00:00'); } if ($d = crm_date($f['to'] ?? '')) { $w[] = 'a.act_at <= ?'; $a[] = crm_to_db($d . ' 23:59:59'); }
    foreach (['company' => 'a.company_id', 'contact' => 'a.contact_id', 'vessel' => 'a.vessel_id', 'opp' => 'a.opp_id'] as $k => $col) if (!empty($f[$k])) { $w[] = $col . ' = ?'; $a[] = (int)$f[$k]; }
    if (!empty($f['open'])) $w[] = 'a.due_at IS NOT NULL AND a.done_at IS NULL';
    if (!empty($f['mine'])) { $w[] = 'a.due_at IS NOT NULL AND a.done_at IS NULL AND a.due_user_id = ?'; $a[] = crm_me(); }
    $q = trim((string)($f['q'] ?? '')); if ($q !== '') { $w[] = '(a.subject LIKE ? OR a.body LIKE ? OR co.name LIKE ? OR ct.full_name LIKE ? OR v.name LIKE ?)'; $l = '%' . $q . '%'; array_push($a, $l, $l, $l, $l, $l); }
    return [implode(' AND ', $w) . crm_act_lock(), $a];
}
function crm_acts(array $f = [], int $limit = CRM_PER_PAGE, int $offset = 0): array { if (!crm_has()) return []; [$w, $a] = crm_act_where($f); return all(crm_sel(CRM_ACT_SELECT) . " WHERE {$w} ORDER BY " . (!empty($f['open']) || !empty($f['mine']) ? 'a.due_at, a.id' : 'a.act_at DESC, a.id DESC') . ' LIMIT ' . max(1, (int)$limit) . ' OFFSET ' . max(0, (int)$offset), $a); }
function crm_acts_count(array $f = []): int { if (!crm_has()) return 0; [$w, $a] = crm_act_where($f); return (int) scalar(crm_sel('SELECT COUNT(*) FROM crm_acts a LEFT JOIN companies co ON co.id = a.company_id LEFT JOIN contacts ct ON ct.id = a.contact_id LEFT JOIN vessels v ON v.id = a.vessel_id WHERE ') . $w, $a); }
/** The number beside «CRM» in the menu: my follow-ups and my next actions that are due. Kept two minutes per person; an action of the CRM forgets it. */
function crm_my_followups(): int {
    static $n = null; if ($n !== null) return $n; $me = crm_me(); $k = 'crmfu:' . $me;
    $c = function_exists('cache_get') ? cache_get($k) : null; if (is_int($c)) return $n = $c;
    try { $n = crm_has() ? (int) scalar('SELECT COUNT(*) FROM crm_acts WHERE due_at IS NOT NULL AND done_at IS NULL AND due_user_id = ? AND due_at <= CURDATE()', [$me]) + (int) scalar("SELECT COUNT(*) FROM crm_opps WHERE status = 'open' AND owner_id = ? AND next_action_at IS NOT NULL AND next_action_at <= CURDATE()", [$me]) : 0; } catch (Throwable $e) { $n = 0; }
    if (function_exists('cache_set')) cache_set($k, $n, 120); return $n;
}

/* ================================================================== accounts */
/** What belongs to an organisation: its billing customer, its vessels (owned now, related by a role, or of its customer) and its people. */
function crm_account_scope(int $coId): ?array {
    static $c = []; if (isset($c[$coId])) return $c[$coId];
    $co = function_exists('co_load') ? co_load($coId) : one('SELECT * FROM companies WHERE id = ?', [$coId]); if (!$co) return null;
    $cu = (int)($co['customer_id'] ?? 0); $v = [];
    if ($cu) foreach (all('SELECT id FROM vessels WHERE customer_id = ? AND merged_into IS NULL', [$cu]) as $r) $v[(int)$r['id']] = 'customer';
    try { foreach (all('SELECT vessel_id, role FROM vessel_companies WHERE company_id = ?', [$coId]) as $r) $v[(int)$r['vessel_id']] = (string)$r['role']; } catch (Throwable $e) {}
    try { if (function_exists('vo_has') && vo_has()) foreach (all('SELECT vessel_id FROM vessel_owners WHERE company_id = ? AND date_to IS NULL', [$coId]) as $r) $v[(int)$r['vessel_id']] = 'owner'; } catch (Throwable $e) {}
    $people = function_exists('co_people') ? co_people($coId, false) : [];
    return $c[$coId] = ['company' => $co, 'customer_id' => $cu, 'vessels' => $v, 'vessel_ids' => array_keys($v), 'people' => $people, 'contact_ids' => array_map('intval', array_column($people, 'id'))];
}
/** SQL condition "this row belongs to the account" for a table that carries a customer and / or a vessel. Returns [sql, args] or null when the account has neither. */
function crm_scope_sql(array $S, string $custCol, string $vesselCol): ?array {
    $or = []; $a = [];
    if ($S['customer_id'] && $custCol !== '') { $or[] = $custCol . ' = ?'; $a[] = $S['customer_id']; }
    if ($S['vessel_ids'] && $vesselCol !== '') $or[] = $vesselCol . ' IN (' . implode(',', array_map('intval', $S['vessel_ids'])) . ')';
    return $or ? ['(' . implode(' OR ', $or) . ')', $a] : null;
}
function crm_account_row(int $coId): array { try { return one('SELECT a.*, u.full_name AS owner_name FROM crm_accounts a LEFT JOIN customer_users u ON u.id = a.owner_id WHERE a.company_id = ?', [$coId]) ?: []; } catch (Throwable $e) { return []; } }
function crm_account_save_from_post(int $coId): void {
    if (!crm_manage()) throw new RuntimeException(t('err.noaccess')); if (!scalar('SELECT COUNT(*) FROM companies WHERE id = ?', [$coId])) throw new RuntimeException(t('err.notfound'));
    $owner = (int)($_POST['owner_id'] ?? 0); if ($owner && !crm_is_staff_id($owner)) $owner = 0; $tier = in_array($_POST['tier'] ?? '', CRM_TIERS, true) ? (string)$_POST['tier'] : null;
    $old = crm_account_row($coId);
    q('INSERT INTO crm_accounts (company_id, owner_id, tier, note, updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE owner_id = VALUES(owner_id), tier = VALUES(tier), note = VALUES(note), updated_by = VALUES(updated_by)', [$coId, $owner ?: null, $tier, crm_text($_POST['note'] ?? '', 600), crm_me()]);
    if ($owner && $owner !== (int)($old['owner_id'] ?? 0) && $owner !== crm_me() && function_exists('nf_push')) { $u = current_user(); try { nf_push([$owner], 'of:opp', 'crmacc:' . $coId . ':' . $owner, t('crm.nf_account'), (string) scalar('SELECT name FROM companies WHERE id = ?', [$coId]), url('crm_account', ['id' => $coId]), (int)$u['id'], (string)$u['full_name']); } catch (Throwable $e) {} }
}
/** Everything the account page shows. Amounts only for those who see commercial figures (crm_can() already asks for it). */
function crm_account(int $coId): ?array {
    $S = crm_account_scope($coId); if (!$S) return null; $A = $S + ['acc' => crm_account_row($coId)]; $today = date('Y-m-d');
    $A['vessel_rows'] = $S['vessel_ids'] ? all('SELECT id, name, yard, flag, is_active FROM vessels WHERE id IN (' . implode(',', $S['vessel_ids']) . ') ORDER BY name') : [];
    $A['opps'] = crm_opps(['status' => 'all', 'company' => $coId]);
    $sc = crm_scope_sql($S, 'p.customer_id', 'COALESCE(f.vessel_id, p.vessel_id)');
    $A['offers'] = $sc ? all("SELECT f.id, f.offer_no, f.revision, f.title, f.status, f.amount, f.currency, f.sent_at, f.valid_until, f.next_action_at, f.next_action_type, f.last_contact_at, f.decided_at, f.status_at, v.name AS vessel FROM offers f JOIN projects p ON p.id = f.project_id LEFT JOIN vessels v ON v.id = COALESCE(f.vessel_id, p.vessel_id) WHERE {$sc[0]} ORDER BY f.id DESC LIMIT 200", $sc[1]) : [];
    $sc = crm_scope_sql($S, 'p.customer_id', 'p.vessel_id');
    $A['projects'] = $sc ? all("SELECT p.id, p.project_code, p.name, p.status, p.deadline, v.name AS vessel, pm.full_name AS pm_name FROM projects p LEFT JOIN vessels v ON v.id = p.vessel_id LEFT JOIN customer_users pm ON pm.id = p.pm_user_id WHERE {$sc[0]} ORDER BY p.id DESC LIMIT 100", $sc[1]) : [];
    $sc = crm_scope_sql($S, 't.customer_id', 't.vessel_id');
    try { $A['tickets'] = $sc ? all("SELECT t.id, t.ticket_no, t.title, t.status, t.priority, t.created_at, v.name AS vessel FROM tickets t LEFT JOIN vessels v ON v.id = t.vessel_id WHERE {$sc[0]} AND COALESCE(t.dept, '') = '' ORDER BY t.id DESC LIMIT 60", $sc[1]) : []; } catch (Throwable $e) { $A['tickets'] = []; }
    $sc = crm_scope_sql($S, 'p.customer_id', 'p.vessel_id');
    try { $A['reports'] = $sc ? all("SELECT r.id, r.report_no, r.report_date, r.status, r.vessel_name FROM fsr_reports r JOIN projects p ON p.id = r.project_id WHERE {$sc[0]} ORDER BY r.report_date DESC, r.id DESC LIMIT 25", $sc[1]) : []; } catch (Throwable $e) { $A['reports'] = []; }
    try { $sc = crm_scope_sql($S, 'c.customer_id', 'c.vessel_id'); $A['subs'] = $sc && function_exists('rs_has') && rs_has() ? all("SELECT c.id, c.contract_no, c.title, c.product, c.status, c.end_date, v.name AS vessel FROM rs_contracts c LEFT JOIN vessels v ON v.id = c.vessel_id WHERE {$sc[0]} ORDER BY c.end_date DESC LIMIT 60", $sc[1]) : []; } catch (Throwable $e) { $A['subs'] = []; }
    try { $A['agreements'] = $S['vessel_ids'] && function_exists('eqs_can') && eqs_can() ? all('SELECT p.id, p.title, p.status, p.start_date, p.end_date, e.id AS equipment_id, e.serial_no, e.maker, v.name AS vessel FROM eq_svc_plans p JOIN equipment e ON e.id = p.equipment_id LEFT JOIN vessels v ON v.id = e.vessel_id WHERE e.vessel_id IN (' . implode(',', $S['vessel_ids']) . ') ORDER BY p.status, p.end_date LIMIT 60') : []; } catch (Throwable $e) { $A['agreements'] = []; }
    // figures
    $K = ['offers_open' => 0, 'offers_open_v' => 0.0, 'won12' => 0, 'won12_v' => 0.0, 'lost12' => 0, 'opps_open' => 0, 'opps_open_v' => 0.0, 'tickets_open' => 0, 'projects_open' => 0, 'last_contact' => null, 'next_action' => null];
    $y = date('Y-m-d', strtotime('-12 months'));
    foreach ($A['offers'] as $f) { $b = function_exists('of_status_behaves') ? of_status_behaves((string)$f['status']) : 'open'; $dec = $f['decided_at'] ? substr((string)$f['decided_at'], 0, 10) : (string)$f['status_at'];
        if ($b === 'open' && $f['status'] !== 'draft') { $K['offers_open']++; $K['offers_open_v'] += (float)$f['amount']; if ($f['next_action_at'] && (!$K['next_action'] || $f['next_action_at'] < $K['next_action'])) $K['next_action'] = (string)$f['next_action_at']; }
        elseif (in_array($b, ['approved', 'closed_won'], true) && $dec >= $y) { $K['won12']++; $K['won12_v'] += (float)$f['amount']; } elseif ($b === 'closed_lost' && $dec >= $y) $K['lost12']++;
        if ($f['last_contact_at'] && (!$K['last_contact'] || $f['last_contact_at'] > $K['last_contact'])) $K['last_contact'] = (string)$f['last_contact_at']; }
    foreach ($A['opps'] as $o) if ($o['status'] === 'open') { $K['opps_open']++; $K['opps_open_v'] += (float)$o['est_value']; if ($o['next_action_at'] && (!$K['next_action'] || $o['next_action_at'] < $K['next_action'])) $K['next_action'] = (string)$o['next_action_at']; }
    foreach ($A['tickets'] as $tk) if (!in_array($tk['status'], ['resolved', 'closed'], true)) $K['tickets_open']++;
    foreach ($A['projects'] as $p) if (!in_array(strtolower((string)$p['status']), ['completed', 'closed', 'cancelled', 'finished'], true)) $K['projects_open']++;
    $la = (string) scalar('SELECT MAX(act_at) FROM crm_acts WHERE company_id = ?' . ($S['contact_ids'] ? ' OR contact_id IN (' . implode(',', $S['contact_ids']) . ')' : ''), [$coId]);
    if ($la && (!$K['last_contact'] || substr($la, 0, 10) > $K['last_contact'])) $K['last_contact'] = substr($la, 0, 10);
    $nd = (string) scalar('SELECT MIN(due_at) FROM crm_acts WHERE company_id = ? AND due_at IS NOT NULL AND done_at IS NULL', [$coId]); if ($nd && (!$K['next_action'] || $nd < $K['next_action'])) $K['next_action'] = $nd;
    $K['quiet_days'] = $K['last_contact'] ? (int) floor((strtotime($today) - strtotime($K['last_contact'])) / 86400) : null;
    $A['K'] = $K; return $A;
}
/** The list of accounts: organisations that are customers, or have an opportunity, an activity or an account owner.
 *  $f: q · owner · tier · quiet (days without contact) · open (1 = with open offers or opportunities) · all (1 = every organisation). */
function crm_accounts(array $f = [], int $limit = CRM_PER_PAGE, int $offset = 0, ?int &$total = null): array {
    if (!crm_has() || !function_exists('co_has') || !co_has()) { $total = 0; return []; }
    $w = ['co.is_active = 1']; $a = [];
    if (empty($f['all'])) $w[] = '(co.customer_id IS NOT NULL OR a.company_id IS NOT NULL OR EXISTS (SELECT 1 FROM crm_opps o WHERE o.company_id = co.id) OR EXISTS (SELECT 1 FROM crm_acts x WHERE x.company_id = co.id))';
    $q = trim((string)($f['q'] ?? '')); if ($q !== '') { $w[] = '(co.name LIKE ? OR co.country LIKE ? OR co.city LIKE ?)'; $l = '%' . $q . '%'; array_push($a, $l, $l, $l); }
    if (!empty($f['owner'])) { if ($f['owner'] === 'none') $w[] = 'a.owner_id IS NULL'; else { $w[] = 'a.owner_id = ?'; $a[] = (int)$f['owner']; } }
    if (!empty($f['tier'])) { if ($f['tier'] === 'none') $w[] = 'a.tier IS NULL'; elseif (in_array($f['tier'], CRM_TIERS, true)) { $w[] = 'a.tier = ?'; $a[] = $f['tier']; } }
    $last = "GREATEST(COALESCE((SELECT MAX(DATE(x.act_at)) FROM crm_acts x WHERE x.company_id = co.id), '1970-01-01'), COALESCE((SELECT MAX(f.last_contact_at) FROM offers f JOIN projects p ON p.id = f.project_id WHERE co.customer_id IS NOT NULL AND p.customer_id = co.customer_id), '1970-01-01'), COALESCE((SELECT MAX(o.last_contact_at) FROM crm_opps o WHERE o.company_id = co.id), '1970-01-01'))";
    $openV = "(SELECT COALESCE(SUM(f.amount), 0) FROM offers f JOIN projects p ON p.id = f.project_id WHERE co.customer_id IS NOT NULL AND p.customer_id = co.customer_id AND f.status IN ('" . implode("','", array_map(fn($s) => preg_replace('/[^a-z0-9_]/', '', $s), function_exists('pp_open_statuses') ? pp_open_statuses() : ['sent'])) . "'))";
    $oppN = "(SELECT COUNT(*) FROM crm_opps o WHERE o.company_id = co.id AND o.status = 'open')";
    $ow = []; if (!empty($f['quiet'])) $ow[] = '(z.last_contact IS NULL OR z.last_contact < CURDATE() - INTERVAL ' . max(1, min(3650, (int)$f['quiet'])) . ' DAY)'; if (!empty($f['open'])) $ow[] = '(z.open_value > 0 OR z.opp_n > 0)';
    $sql = "FROM companies co LEFT JOIN crm_accounts a ON a.company_id = co.id LEFT JOIN customer_users u ON u.id = a.owner_id WHERE " . implode(' AND ', $w);
    $inner = "SELECT co.id, co.name, co.kind, co.roles, co.is_supplier, co.customer_id, co.country, co.city, a.owner_id, a.tier, u.full_name AS owner_name, NULLIF({$last}, '1970-01-01') AS last_contact, {$openV} AS open_value, {$oppN} AS opp_n {$sql}";
    $outer = "FROM ({$inner}) z" . ($ow ? ' WHERE ' . implode(' AND ', $ow) : '');   // the computed columns are filtered outside the derived table (standard SQL)
    $total = (int) scalar('SELECT COUNT(*) ' . $outer, $a);
    return all('SELECT z.* ' . $outer . ' ORDER BY (z.tier IS NULL), z.tier, z.name LIMIT ' . max(1, (int)$limit) . ' OFFSET ' . max(0, (int)$offset), $a);
}

/* ================================================================== timeline */
/** One list, newest first, of what happened with an organisation, a person or a vessel: activities, notes of the people, the follow-up
 *  of offers and opportunities, service tickets opened. $ctx: ['company' => id] | ['contact' => id] | ['vessel' => id] | ['opp' => id]. */
function crm_timeline(array $ctx, int $limit = 80): array {
    if (!crm_has()) return []; $out = []; $S = null; $ctIds = []; $vIds = []; $coId = (int)($ctx['company'] ?? 0); $cu = 0;
    if ($coId) { $S = crm_account_scope($coId); if (!$S) return []; $ctIds = $S['contact_ids']; $vIds = $S['vessel_ids']; $cu = (int)$S['customer_id']; }
    elseif (!empty($ctx['contact'])) $ctIds = [(int)$ctx['contact']]; elseif (!empty($ctx['vessel'])) $vIds = [(int)$ctx['vessel']];
    $oppId = (int)($ctx['opp'] ?? 0);
    // activities
    $w = []; $a = [];
    if ($oppId) { $w[] = 'a.opp_id = ?'; $a[] = $oppId; }
    else { if ($coId) { $w[] = 'a.company_id = ?'; $a[] = $coId; } if ($ctIds) $w[] = 'a.contact_id IN (' . implode(',', $ctIds) . ')'; if ($vIds && !$coId) $w[] = 'a.vessel_id IN (' . implode(',', $vIds) . ')'; }
    if ($w) foreach (all(crm_sel(CRM_ACT_SELECT) . ' WHERE (' . implode(' OR ', $w) . ')' . crm_act_lock() . ' ORDER BY a.act_at DESC, a.id DESC LIMIT ' . (int)$limit, $a) as $r)
        $out[] = ['at' => (string)$r['act_at'], 'type' => 'act', 'kind' => (string)$r['kind'], 'title' => (string)$r['subject'], 'body' => (string)$r['body'], 'who' => (string)$r['user_name'], 'id' => (int)$r['id'], 'user_id' => (int)$r['user_id'], 'due_at' => $r['due_at'], 'done_at' => $r['done_at'], 'due_name' => (string)$r['due_name'], 'due_user_id' => (int)$r['due_user_id'],
                  'ctx' => array_filter(['contact' => $r['contact_name'], 'vessel' => $r['vessel'], 'opp' => $r['opp_no'], 'company' => $coId ? null : $r['company_name']]), 'url' => $r['opp_id'] ? url('crm_opp', ['id' => (int)$r['opp_id']]) : null];
    if ($oppId) { usort($out, fn($x, $y) => strcmp($y['at'], $x['at'])); return $out; }
    // notes written on the people
    if ($ctIds) { try { foreach (all('SELECT n.id, n.body, n.created_at, n.contact_id, ct.full_name, u.full_name AS author FROM contact_notes n JOIN contacts ct ON ct.id = n.contact_id' . ct_lock_sql('ct') . ' LEFT JOIN customer_users u ON u.id = n.author_id WHERE n.contact_id IN (' . implode(',', $ctIds) . ') ORDER BY n.id DESC LIMIT ' . (int)$limit) as $r)
        $out[] = ['at' => (string)$r['created_at'], 'type' => 'cnote', 'kind' => 'cnote', 'title' => t('crm.tl_cnote'), 'body' => (string)$r['body'], 'who' => (string)$r['author'], 'ctx' => ['contact' => $r['full_name']], 'url' => url('contact', ['id' => (int)$r['contact_id']])]; } catch (Throwable $e) {} }
    // follow-up of the offers of the account / vessel
    $sc = $S ? crm_scope_sql($S, 'p.customer_id', 'COALESCE(f.vessel_id, p.vessel_id)') : ($vIds ? ['COALESCE(f.vessel_id, p.vessel_id) IN (' . implode(',', $vIds) . ')', []] : null);
    if ($sc) { try { foreach (all("SELECT e.event, e.note, e.user_name, e.created_at, f.id AS offer_id, f.offer_no, f.revision FROM offer_events e JOIN offers f ON f.id = e.offer_id JOIN projects p ON p.id = f.project_id WHERE {$sc[0]} AND (e.event IN ('followup_done','sent','approved','rejected','signal_on') OR e.event LIKE 'status\\_%') ORDER BY e.id DESC LIMIT " . (int)$limit, $sc[1]) as $r)
        $out[] = ['at' => (string)$r['created_at'], 'type' => 'offer', 'kind' => 'offer', 'title' => trim($r['offer_no'] . ' ' . $r['revision']) . ' — ' . crm_offer_event_label((string)$r['event']), 'body' => (string)$r['note'], 'who' => (string)$r['user_name'], 'ctx' => [], 'url' => url('offer', ['id' => (int)$r['offer_id']]) . '#followup']; } catch (Throwable $e) {} }
    // opportunities
    $w = []; $a = []; if ($coId) { $w[] = 'o.company_id = ?'; $a[] = $coId; } elseif ($ctIds) $w[] = 'o.contact_id IN (' . implode(',', $ctIds) . ')'; elseif ($vIds) $w[] = 'o.vessel_id IN (' . implode(',', $vIds) . ')';
    if ($w) foreach (all("SELECT e.event, e.note, e.user_name, e.created_at, o.id AS opp_id, o.opp_no, o.title FROM crm_opp_events e JOIN crm_opps o ON o.id = e.opp_id WHERE (" . implode(' OR ', $w) . ") AND e.event IN ('created','stage','converted','lost','dropped','reopened') ORDER BY e.id DESC LIMIT " . (int)$limit, $a) as $r)
        $out[] = ['at' => (string)$r['created_at'], 'type' => 'opp', 'kind' => 'opp', 'title' => $r['opp_no'] . ' — ' . t('crm.ev_' . $r['event']) . ' · ' . $r['title'], 'body' => (string)$r['note'], 'who' => (string)$r['user_name'], 'ctx' => [], 'url' => url('crm_opp', ['id' => (int)$r['opp_id']])];
    // service tickets opened
    $sc = $S ? crm_scope_sql($S, 't.customer_id', 't.vessel_id') : ($vIds ? ['t.vessel_id IN (' . implode(',', $vIds) . ')', []] : null);
    if ($sc) { try { foreach (all("SELECT t.id, t.ticket_no, t.title, t.created_at, t.created_name FROM tickets t WHERE {$sc[0]} AND COALESCE(t.dept, '') = '' ORDER BY t.id DESC LIMIT 30", $sc[1]) as $r)
        $out[] = ['at' => (string)$r['created_at'], 'type' => 'ticket', 'kind' => 'ticket', 'title' => $r['ticket_no'] . ' — ' . $r['title'], 'body' => '', 'who' => (string)$r['created_name'], 'ctx' => [], 'url' => url('ticket', ['id' => (int)$r['id']])]; } catch (Throwable $e) {} }
    usort($out, fn($x, $y) => strcmp($y['at'], $x['at'])); return array_slice($out, 0, $limit);
}
function crm_offer_event_label(string $ev): string {
    if ($ev === 'followup_done') return t('crm.oe_followup'); if ($ev === 'signal_on') return t('crm.oe_signal'); if (in_array($ev, ['sent', 'approved', 'rejected'], true)) return function_exists('of_status_label') ? of_status_label($ev) : $ev;
    return str_starts_with($ev, 'status_') && function_exists('of_status_label') ? of_status_label(substr($ev, 7)) : $ev;
}

/* ================================================================== daily job (called from hk_tick) */
function crm_daily(): string {
    if (!crm_has() || !function_exists('nf_push')) return 'crm off'; $today = date('Y-m-d'); $n = ['opp' => 0, 'esc' => 0, 'act' => 0];
    $mgr = function_exists('pp_managers') ? pp_managers() : [];
    foreach (all("SELECT * FROM crm_opps WHERE status = 'open' AND next_action_at IS NOT NULL AND next_action_at <= ?", [$today]) as $o) {
        $late = (int) floor((strtotime($today) - strtotime((string)$o['next_action_at'])) / 86400); $to = (int)$o['owner_id'] ? [(int)$o['owner_id']] : [];
        if ($late >= 3 && $late % 7 === 3) { $to = array_values(array_unique(array_merge($to, $mgr))); $n['esc']++; }   // the managers hear on the 3rd day late and then once a week
        elseif ($late > 0 && $late % 7 !== 0) continue;                                                                 // the owner: on the day, then once a week
        if ($to) { nf_push($to, 'of:followup', 'crmo:' . (int)$o['id'] . ':' . $today, ($late > 0 ? t('pp.nf_overdue', ['d' => $late]) : t('pp.nf_due')) . ' — ' . $o['opp_no'], crm_action_label((string)$o['next_action_type']) . ' · ' . $o['title'], url('crm_opp', ['id' => (int)$o['id']]), null, null); $n['opp']++; }
    }
    foreach (all('SELECT * FROM crm_acts WHERE due_at IS NOT NULL AND done_at IS NULL AND due_at <= ? AND due_user_id IS NOT NULL', [$today]) as $a) {
        $late = (int) floor((strtotime($today) - strtotime((string)$a['due_at'])) / 86400); if ($late > 0 && $late % 7 !== 0) continue;
        nf_push([(int)$a['due_user_id']], 'of:followup', 'crma:' . (int)$a['id'] . ':' . $today, ($late > 0 ? t('pp.nf_overdue', ['d' => $late]) : t('pp.nf_due')) . ' — ' . t('crm.nf_act'), (string)$a['subject'], url('crm', ['tab' => 'acts', 'mine' => 1]), null, null); $n['act']++;
    }
    return 'crm opp ' . $n['opp'] . ' escalated ' . $n['esc'] . ' follow-ups ' . $n['act'];
}

/** The tabs that the later parts of the module add to the CRM page: [key => [icon, text key]]. A part whose tables are not there yet adds nothing. */
function crm_extra_tabs(): array {
    $t = [];
    if (function_exists('crm_cmp_has') && crm_cmp_has()) { $t['winloss'] = ['⚖', 'crm.tab_winloss']; $t['targets'] = ['🏁', 'crm.tab_targets']; }
    if (function_exists('crm_sat_has') && crm_sat_has()) { $t['satisfaction'] = ['⭐', 'crm.tab_sat']; $t['complaints'] = ['📣', 'crm.tab_cpl']; }
    if (function_exists('crm_ev_has') && crm_ev_has()) { $t['events'] = ['🎪', 'crm.tab_events']; $t['ideas'] = ['💡', 'crm.tab_ideas']; }
    if (function_exists('crm_gdpr_has') && crm_gdpr_has() && crm_manage()) $t['privacy'] = ['🔒', 'crm.tab_privacy'];
    return $t;
}

/* ================================================================== actions */
/** Where to go back after an action: the page named by the form (one of the CRM pages or the pages that carry the CRM card), else the CRM. */
function crm_back(string $hash = ''): void {
    $b = (string)($_POST['back'] ?? ''); $id = (int)($_POST['back_id'] ?? 0);
    $ok = ['crm_account' => 'id', 'crm_opp' => 'id', 'contact' => 'id', 'vessel' => 'id', 'offer' => 'id'];
    if (isset($ok[$b]) && $id) redirect($b, ['id' => $id, '_r' => uniqid()] + ($b === 'vessel' ? ['tab' => 'history'] : []), $hash ?: '#crm-tl');
    $tab = preg_replace('/[^a-z]/', '', (string)($_POST['back_tab'] ?? '')); redirect('crm', array_filter(['tab' => $tab]) + ['_r' => uniqid()], $hash); exit;
}
function crm_handle_action(string $action): bool {
    if (!str_starts_with($action, 'crm_')) return false;
    if (!crm_can()) throw new RuntimeException(t('err.noaccess'));
    if (function_exists('cache_forget')) cache_forget('crmfu:' . crm_me());
    foreach (['crm_handle_action_b', 'crm_handle_action_c', 'crm_handle_action_d', 'crm_handle_action_e'] as $fn) if (function_exists($fn) && $fn($action)) return true;   // later parts of the module
    $id = (int)($_POST['id'] ?? 0);
    switch ($action) {
        case 'crm_opp_save':   $new = !$id; $id = crm_opp_save_from_post($id); flash('good', $new ? t('crm.opp_created', ['n' => (string) scalar('SELECT opp_no FROM crm_opps WHERE id = ?', [$id])]) : t('crm.saved')); redirect('crm_opp', ['id' => $id, '_r' => uniqid()]);
        case 'crm_opp_stage':  crm_opp_stage($id, (string)($_POST['stage'] ?? '')); flash('good', t('crm.saved')); redirect('crm_opp', ['id' => $id, '_r' => uniqid()]);
        case 'crm_opp_action': crm_opp_editable($id); crm_opp_action_set($id, (string)($_POST['next_action_type'] ?? ''), (string)($_POST['next_action_at'] ?? ''), crm_text($_POST['next_action_note'] ?? '', 2000)); flash('good', t('crm.saved')); redirect('crm_opp', ['id' => $id, '_r' => uniqid()], '#followup');
        case 'crm_opp_done':   crm_opp_action_done_from_post($id); flash('good', t('crm.done_ok')); redirect('crm_opp', ['id' => $id, '_r' => uniqid()], '#followup');
        case 'crm_opp_close':  crm_opp_close_from_post($id); flash('good', t('crm.closed_ok')); redirect('crm_opp', ['id' => $id, '_r' => uniqid()]);
        case 'crm_opp_reopen': crm_opp_reopen($id); flash('good', t('crm.reopened_ok')); redirect('crm_opp', ['id' => $id, '_r' => uniqid()]);
        case 'crm_opp_convert': crm_opp_convert($id, (int)($_POST['offer_id'] ?? 0)); flash('good', t('crm.converted_ok')); redirect('crm_opp', ['id' => $id, '_r' => uniqid()]);
        case 'crm_opp_delete': crm_opp_delete($id); flash('good', t('crm.deleted_ok')); redirect('crm', ['_r' => uniqid()]);
        case 'crm_opp_inquiry': $oid = crm_opp_from_inquiry((int)($_POST['inquiry_id'] ?? 0)); flash('good', t('crm.opp_created', ['n' => (string) scalar('SELECT opp_no FROM crm_opps WHERE id = ?', [$oid])])); redirect('crm_opp', ['id' => $oid, '_r' => uniqid()]);
        case 'crm_act_save':   crm_act_save_from_post(); flash('good', t('crm.act_saved')); crm_back();
        case 'crm_act_done':   crm_act_done($id); flash('good', t('crm.done_ok')); crm_back();
        case 'crm_act_delete': crm_act_delete($id); flash('good', t('crm.deleted_ok')); crm_back();
        case 'crm_account_save': crm_account_save_from_post($id); flash('good', t('crm.saved')); redirect('crm_account', ['id' => $id, '_r' => uniqid()]);
        case 'crm_settings':   if (!crm_manage()) throw new RuntimeException(t('err.noaccess')); $o = []; foreach (CRM_STAGES as $s) $o[$s] = max(0, min(100, (int)($_POST['prob_' . $s] ?? CRM_STAGE_PROB[$s]))); cp_setting_set('crm_stage_prob', json_encode($o)); flash('good', t('crm.saved')); redirect('crm', ['tab' => 'settings', '_r' => uniqid()]);
    }
    throw new RuntimeException(t('err.noaccess'));
}
