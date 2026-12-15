<?php
/**
 * CRM, part 5 — personal data of contacts, the Monday list for Sales, a reminder to the customer on an open offer.   GAS-CP-R97-407
 *
 *   Personal data   (GDPR) a list of the people we hold and have had nothing to do with for a set number of months; the copy of everything
 *                   the portal holds about one person, as a file (right of access); the erasure of a person: the personal fields are
 *                   emptied in every table, the business records stay without the name (right to erasure). Copy and erasure only by the
 *                   roles that may export people (CEO, COO, General Manager, Developer); each one is written in a register that holds no
 *                   personal data.
 *   Monday list     once a week every person of Sales receives by e-mail, and as one notice, what waits for him: follow-ups due,
 *                   opportunities without a next action, offers sent and not answered, low answers of customers, events and terms that end.
 *   Reminder        on an offer sent and not answered, the message to the customer is prepared in the e-mail card of the offer and sent by
 *                   the person, never by the portal on its own; sending it counts as a contact with the customer.
 */

const CRM_REMIND_DAYS = 7;    // an offer may be reminded when it was sent at least so many days ago
const CRM_REMIND_LANGS = ['en', 'el', 'it'];

function crm_gdpr_has(): bool { static $h = null; if ($h === null) { try { $h = crm_has() && (bool) scalar("SHOW TABLES LIKE 'crm_gdpr_log'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** Copy and erasure: the same roles that may export lists of people. */
function crm_gdpr_can(): bool { return crm_can() && function_exists('export_people_can') && export_people_can(); }
function crm_retention_months(): int { return max(12, min(120, (int) cp_setting('crm_retention_months', '36'))); }

/** People held with no sign of life for the retention period: not a portal user, not touched, no activity, no newsletter opened, no questionnaire,
 *  no open opportunity, and no offer to their organisation in the period. */
function crm_gdpr_stale(int $limit = 200, int $offset = 0, bool $count = false): array|int {
    if (!crm_gdpr_has()) return $count ? 0 : []; $m = crm_retention_months();
    $w = "ct.user_id IS NULL AND ct.full_name NOT LIKE 'Erased person #%' AND ct.created_at < NOW() - INTERVAL {$m} MONTH AND COALESCE(ct.updated_at, ct.created_at) < NOW() - INTERVAL {$m} MONTH
        AND NOT EXISTS (SELECT 1 FROM crm_acts a WHERE a.contact_id = ct.id AND a.act_at >= NOW() - INTERVAL {$m} MONTH)
        AND NOT EXISTS (SELECT 1 FROM crm_opps o WHERE o.contact_id = ct.id AND (o.status = 'open' OR o.created_at >= NOW() - INTERVAL {$m} MONTH))
        AND NOT EXISTS (SELECT 1 FROM nl_sends s WHERE s.contact_id = ct.id AND COALESCE(s.clicked_at, s.opened_at) >= NOW() - INTERVAL {$m} MONTH)
        AND NOT EXISTS (SELECT 1 FROM contact_notes n WHERE n.contact_id = ct.id AND n.created_at >= NOW() - INTERVAL {$m} MONTH)
        AND NOT EXISTS (SELECT 1 FROM offers f JOIN projects p ON p.id = f.project_id JOIN companies co ON co.customer_id = p.customer_id WHERE co.id = ct.company_id AND f.created_at >= NOW() - INTERVAL {$m} MONTH)";
    $w .= ct_lock_sql('ct');   // R97-409
    if ($count) return (int) scalar("SELECT COUNT(*) FROM contacts ct WHERE {$w}");
    return all("SELECT ct.id, ct.full_name, ct.email, ct.position, ct.company_id, COALESCE(co.name, ct.company) AS company_name, ct.created_at, COALESCE(ct.updated_at, ct.created_at) AS touched FROM contacts ct LEFT JOIN companies co ON co.id = ct.company_id WHERE {$w} ORDER BY touched, ct.id LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset));
}
/** The tables that hold something about a person, and how many rows each holds. */
function crm_gdpr_counts(int $cid): array {
    $o = []; foreach (['contact_notes' => 'contact_id', 'contact_companies' => 'contact_id', 'contact_vessels' => 'contact_id', 'sp_contacts' => 'contact_id', 'equipment_contacts' => 'contact_id', 'ct_greetings' => 'contact_id', 'crm_contact_history' => 'contact_id', 'crm_acts' => 'contact_id', 'crm_opps' => 'contact_id', 'crm_surveys' => 'contact_id', 'nl_sends' => 'contact_id', 'nl_subs' => 'contact_id', 'web_inquiries' => 'contact_id'] as $t => $c) { try { $n = (int) scalar("SELECT COUNT(*) FROM {$t} WHERE {$c} = ?", [$cid]); if ($n) $o[$t] = $n; } catch (Throwable $e) {} }
    return $o;
}
function crm_gdpr_log(int $cid, string $kind, array $counts): void { $u = current_user(); q('INSERT INTO crm_gdpr_log (contact_id, kind, ref, counts, by_id, by_name) VALUES (?,?,?,?,?,?)', [$cid, $kind, crm_text($_POST['ref'] ?? '', 200), json_encode($counts), (int)($u['id'] ?? 0), mb_substr((string)($u['full_name'] ?? ''), 0, 120)]); }
function crm_gdpr_register(int $limit = 100): array { return crm_gdpr_has() ? all('SELECT * FROM crm_gdpr_log ORDER BY id DESC LIMIT ' . max(1, $limit)) : []; }

/** Everything the portal holds about one person, as an array (the file given to the person on a request of access). */
function crm_gdpr_data(int $cid): array {
    $c = ct_lock_hidden($cid) ? null : one('SELECT ct.*, co.name AS organisation FROM contacts ct LEFT JOIN companies co ON co.id = ct.company_id WHERE ct.id = ?', [$cid]); if (!$c) throw new RuntimeException(t('err.notfound'));
    $get = function (string $sql) use ($cid): array { try { return all($sql, [$cid]); } catch (Throwable $e) { return []; } };
    foreach (['created_by', 'owner_id', 'no_greet_by', 'user_id'] as $k) unset($c[$k]);
    return ['prepared_on' => date('Y-m-d H:i'), 'controller' => 'Golden A/S — Sistimata Ischyos ATEE, Kiou 5, 18756 Keratsini, Greece', 'person' => $c,
        'organisations' => $get('SELECT co.name AS organisation, cc.position, cc.created_at FROM contact_companies cc JOIN companies co ON co.id = cc.company_id WHERE cc.contact_id = ?'),
        'vessels' => $get('SELECT v.name AS vessel, cv.role FROM contact_vessels cv JOIN vessels v ON v.id = cv.vessel_id WHERE cv.contact_id = ?'),
        'career_history' => $get('SELECT company_name, position, date_from, date_to, note FROM crm_contact_history WHERE contact_id = ? ORDER BY id'),
        'notes' => $get('SELECT created_at, body FROM contact_notes WHERE contact_id = ? ORDER BY id'),
        'activities' => $get('SELECT act_at, kind, subject, body FROM crm_acts WHERE contact_id = ? ORDER BY id'),
        'opportunities' => $get('SELECT opp_no, title, status, created_at FROM crm_opps WHERE contact_id = ? ORDER BY id'),
        'questionnaires' => $get('SELECT s.created_at, s.mailed_at, s.answered_at, s.score, s.nps, s.comment, s.contact_me FROM crm_surveys s WHERE s.contact_id = ? ORDER BY s.id'),
        'questionnaire_answers' => $get('SELECT x.label AS question, x.val_num AS value, x.val_text AS statement FROM crm_survey_answers x JOIN crm_surveys s ON s.id = x.survey_id WHERE s.contact_id = ? ORDER BY x.id'),
        'newsletters' => $get('SELECT i.subject, s.email, s.sent_at, s.opened_at, s.clicked_at, s.unsub_at FROM nl_sends s JOIN nl_issues i ON i.id = s.issue_id WHERE s.contact_id = ? ORDER BY s.id'),
        'subscriptions' => $get('SELECT email, kind, topics, lang, status, created_at, confirmed_at, unsub_at FROM nl_subs WHERE contact_id = ?'),
        'greetings_sent' => $get('SELECT kind, yr, subject, sent_at FROM ct_greetings WHERE contact_id = ? ORDER BY id'),
        'website_enquiries' => $get('SELECT ref, created_at, subject, message FROM web_inquiries WHERE contact_id = ? ORDER BY id')];
}
/** Sends the copy as a JSON file and stops. The download is written in the export log and in the register of the CRM. */
function crm_gdpr_export(int $cid): void {
    if (!crm_gdpr_can()) { if (function_exists('export_log')) export_log('contact-data', 0, false); throw new RuntimeException(t('ex.only_mgmt')); }
    $d = crm_gdpr_data($cid); crm_gdpr_log($cid, 'export', crm_gdpr_counts($cid)); if (function_exists('export_log')) export_log('contact-data', 1);
    if (defined('CP_TICK')) return;   // bench runner: no output
    while (ob_get_level()) ob_end_clean(); header('Content-Type: application/json; charset=utf-8'); header('Content-Disposition: attachment; filename="personal-data-' . $cid . '-' . date('Ymd') . '.json"'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
    echo json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
/** Erases a person: personal fields emptied everywhere, links removed, business records kept without the name. Cannot be undone. Returns the counts. */
function crm_gdpr_erase(int $cid): array {
    if (!crm_gdpr_can()) throw new RuntimeException(t('ex.only_mgmt')); if (!crm_gdpr_has()) throw new RuntimeException(t('err.notfound'));
    $c = ct_lock_hidden($cid) ? null : one('SELECT id, user_id, full_name FROM contacts WHERE id = ?', [$cid]); if (!$c) throw new RuntimeException(t('err.notfound'));
    if ((int)$c['user_id']) throw new RuntimeException(t('crm.gd_is_user'));   // a person with a portal account: the account is handled first, in Users
    if (trim((string)($_POST['confirm'] ?? '')) !== (string)$cid) throw new RuntimeException(t('crm.gd_confirm_bad'));
    $n = crm_gdpr_counts($cid); $gone = 'erased-' . $cid . '@invalid.example'; $pdo = db(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    $try = function (string $sql, array $a) { try { q($sql, $a); } catch (Throwable $e) { error_log('[crm] erase: ' . $e->getMessage()); } };
    try {
        q("UPDATE contacts SET full_name = ?, email = NULL, phone = NULL, mobile = NULL, position = NULL, birthday = NULL, nameday_md = NULL, interests = NULL, channels = NULL, subscriptions = NULL, is_active = 0, needs_review = 0 WHERE id = ?", ['Erased person #' . $cid, $cid]);
        $try('UPDATE contacts SET greet_name = NULL, no_greet = 1, no_greet_why = NULL, company = NULL, company_id = NULL, brands = \'\', owner_id = NULL WHERE id = ?', [$cid]);
        foreach (['contact_notes', 'contact_companies', 'contact_vessels', 'sp_contacts', 'equipment_contacts', 'ct_greetings', 'crm_contact_history'] as $t) $try("DELETE FROM {$t} WHERE contact_id = ?", [$cid]);
        $try('UPDATE crm_acts SET contact_id = NULL WHERE contact_id = ?', [$cid]); $try('UPDATE crm_opps SET contact_id = NULL WHERE contact_id = ?', [$cid]);
        $try("UPDATE crm_surveys SET to_name = 'Erased person', to_email = ?, ip = NULL, comment = NULL, contact_id = NULL WHERE contact_id = ?", [$gone, $cid]);
        $try("DELETE x FROM crm_survey_answers x JOIN crm_surveys s ON s.id = x.survey_id WHERE s.to_email = ? AND x.qtype = 'text'", [$gone]);   // statements are free text: removed; the marks stay for the averages
        $try('UPDATE nl_sends SET email = ?, name = NULL, contact_id = NULL WHERE contact_id = ?', [$gone, $cid]);
        $try('DELETE FROM nl_subs WHERE contact_id = ? AND unsub_at IS NULL', [$cid]); $try('UPDATE nl_subs SET name = NULL, company = NULL, ip = NULL, contact_id = NULL WHERE contact_id = ?', [$cid]);   // an unsubscription is kept, so the address is never written to again
        $try("UPDATE web_inquiries SET name = 'Erased person', email = ?, phone = NULL, ip = NULL, message = '', contact_id = NULL WHERE contact_id = ?", [$gone, $cid]);
        crm_gdpr_log($cid, 'erase', $n);
        if ($own) $pdo->commit();
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    return $n;
}

/* ================================================================== the Monday list of Sales */
function crm_weekly_people(): array {
    $ids = function_exists('pp_managers') ? pp_managers() : [];
    try { $ids = array_merge($ids, array_map('intval', array_column(all("SELECT id FROM customer_users WHERE is_active = 1 AND role IN ('staff','admin') AND can_sales = 1"), 'id')), array_map('intval', array_column(all("SELECT DISTINCT owner_id AS id FROM crm_opps WHERE status = 'open' AND owner_id IS NOT NULL"), 'id'))); } catch (Throwable $e) {}
    $ids = array_values(array_unique(array_filter($ids))); if (!$ids) return [];
    return all('SELECT id, email, full_name, locale FROM customer_users WHERE is_active = 1 AND id IN (' . implode(',', $ids) . ')');
}
/** Subject, text and number of lines for one person; null when nothing waits for him. Written in his language. */
function crm_weekly_build(array $u): ?array {
    $uid = (int)$u['id']; $lg = function_exists('locale_valid') && locale_valid((string)($u['locale'] ?? '')) ? (string)$u['locale'] : 'en'; $T = fn(string $k, array $v = []) => t_in($k, $lg, $v);
    $base = function_exists('nl_base') ? nl_base() : ''; $link = fn(string $p, array $q = []) => ($base !== '' ? $base . '/' : '') . url($p, $q); $L = []; $n = 0;
    $sec = function (string $title, array $rows) use (&$L, &$n): void { if (!$rows) return; $L[] = mb_strtoupper($title) . ' — ' . count($rows); foreach (array_slice($rows, 0, 12) as $r) $L[] = '  • ' . $r; if (count($rows) > 12) $L[] = '  … +' . (count($rows) - 12); $L[] = ''; $n += count($rows); };
    $d = fn(?string $x) => $x ? fmt_date(substr($x, 0, 10)) : '—';
    try { $sec($T('crm.wk_followups'), array_map(fn($r) => $d($r['due_at']) . ' — ' . $r['subject'] . ($r['company_name'] ? ' — ' . $r['company_name'] : ''), all("SELECT a.due_at, a.subject, co.name AS company_name FROM crm_acts a LEFT JOIN companies co ON co.id = a.company_id WHERE a.due_at IS NOT NULL AND a.done_at IS NULL AND COALESCE(a.due_user_id, a.user_id) = ? AND a.due_at < CURDATE() + INTERVAL 8 DAY ORDER BY a.due_at LIMIT 60", [$uid]))); } catch (Throwable $e) { error_log('[crm] weekly: ' . $e->getMessage()); }
    try { $sec($T('crm.wk_opp_actions'), array_map(fn($r) => $r['opp_no'] . ' — ' . $r['title'] . ' — ' . ($r['next_action_at'] ? $d($r['next_action_at']) : $T('crm.wk_no_action')), all("SELECT opp_no, title, next_action_at FROM crm_opps WHERE status = 'open' AND owner_id = ? AND (next_action_at IS NULL OR next_action_at < CURDATE() + INTERVAL 8 DAY) ORDER BY (next_action_at IS NULL), next_action_at LIMIT 60", [$uid]))); } catch (Throwable $e) { error_log('[crm] weekly: ' . $e->getMessage()); }
    try { $sec($T('crm.wk_offers'), array_map(fn($r) => $r['offer_no'] . ' ' . $r['revision'] . ' — ' . $r['title'] . ' — ' . $T('crm.wk_sent_ago', ['n' => (int)$r['days']]) . ' — ' . $link('offer', ['id' => (int)$r['id'], 'remind' => 1]), all("SELECT f.id, f.offer_no, f.revision, f.title, DATEDIFF(CURDATE(), DATE(f.sent_at)) AS days FROM offers f WHERE f.status = 'sent' AND f.sent_at IS NOT NULL AND f.sent_at < NOW() - INTERVAL 14 DAY AND (f.last_contact_at IS NULL OR f.last_contact_at < CURDATE() - INTERVAL 14 DAY) AND COALESCE(f.next_action_user_id, f.created_by) = ? ORDER BY f.sent_at LIMIT 60", [$uid]))); } catch (Throwable $e) { error_log('[crm] weekly: ' . $e->getMessage()); }
    try { if (function_exists('crm_sat_has') && crm_sat_has()) $sec($T('crm.wk_low'), array_map(fn($r) => $r['to_name'] . ($r['company_name'] ? ' — ' . $r['company_name'] : '') . ' — ' . $d($r['answered_at']), all("SELECT s.to_name, s.answered_at, co.name AS company_name FROM crm_surveys s LEFT JOIN companies co ON co.id = s.company_id LEFT JOIN crm_accounts a ON a.company_id = s.company_id WHERE s.answered_at IS NOT NULL AND s.reviewed_at IS NULL AND (s.low = 1 OR s.contact_me = 1) AND (s.created_by = ? OR a.owner_id = ?) ORDER BY s.answered_at LIMIT 30", [$uid, $uid]))); } catch (Throwable $e) { error_log('[crm] weekly: ' . $e->getMessage()); }
    try { if (function_exists('crm_ev_has') && crm_ev_has()) $sec($T('crm.wk_events'), array_map(fn($r) => $d($r['date_from']) . ' — ' . $r['name'] . ($r['place'] ? ' — ' . $r['place'] : ''), all("SELECT name, place, date_from FROM crm_events WHERE status = 'planned' AND owner_id = ? AND date_from BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY ORDER BY date_from", [$uid]))); } catch (Throwable $e) { error_log('[crm] weekly: ' . $e->getMessage()); }
    try { if (function_exists('crm_terms_has') && crm_terms_has()) $sec($T('crm.wk_terms'), array_map(fn($r) => $d($r['valid_to']) . ' — ' . $r['company_name'] . ' — ' . $r['title'], all("SELECT tm.title, tm.valid_to, co.name AS company_name FROM crm_terms tm JOIN companies co ON co.id = tm.company_id LEFT JOIN crm_accounts a ON a.company_id = tm.company_id WHERE tm.valid_to BETWEEN CURDATE() AND CURDATE() + INTERVAL 60 DAY AND (a.owner_id = ? OR tm.created_by = ?) ORDER BY tm.valid_to", [$uid, $uid]))); } catch (Throwable $e) { error_log('[crm] weekly: ' . $e->getMessage()); }
    if (!$n) return null;
    array_unshift($L, $T('crm.wk_intro', ['name' => (string)$u['full_name']]), ''); $L[] = $T('crm.wk_foot', ['link' => $link('crm', ['tab' => 'acts', 'mine' => 1])]);
    return [$T('crm.wk_subject', ['n' => $n]), implode("\n", $L), $n];
}
/** Called by the daily house-keeping: once a week (first run on or after Monday). $force sends now. Returns a short log text. */
function crm_weekly(bool $force = false): string {
    if (!crm_has()) return 'crm list off'; $wk = date('o-W'); if (!$force && cp_setting('crm_weekly', '') === $wk) return 'crm list done';
    if (!$force && cp_setting('crm_weekly_on', '1') !== '1') return 'crm list switched off';
    cp_setting_set('crm_weekly', $wk); $sent = 0; $told = 0; $people = crm_weekly_people();
    foreach ($people as $u) { $m = crm_weekly_build($u); if (!$m) continue;
        try { if (function_exists('cp_mail') && cp_mail((string)$u['email'], $m[0], $m[1])) $sent++; } catch (Throwable $e) { error_log('[crm_weekly] ' . $e->getMessage()); }
        if (function_exists('nf_push')) { try { nf_push([(int)$u['id']], 'of:followup', 'crmwk:' . $wk . ':' . (int)$u['id'], $m[0], t_in('crm.wk_nf', function_exists('locale_valid') && locale_valid((string)($u['locale'] ?? '')) ? (string)$u['locale'] : 'en'), url('crm', ['tab' => 'acts', 'mine' => 1]), null, null); $told++; } catch (Throwable $e) {} } }
    return 'crm list mail ' . $sent . ', notices ' . $told . ' of ' . count($people);
}

/* ================================================================== reminder to the customer on an offer sent and not answered */
/** May this offer be reminded now? Sent, still valid, at least CRM_REMIND_DAYS since it was sent and since the last contact. */
function crm_offer_can_remind(array $o): bool {
    if (($o['status'] ?? '') !== 'sent' || empty($o['sent_at'])) return false; $lim = date('Y-m-d', strtotime('-' . CRM_REMIND_DAYS . ' days'));
    if (substr((string)$o['sent_at'], 0, 10) > $lim) return false; if (!empty($o['last_contact_at']) && substr((string)$o['last_contact_at'], 0, 10) > $lim) return false;
    return true;
}
function crm_offer_reminder_text(array $o, string $lg = 'en'): array {
    if (!in_array($lg, CRM_REMIND_LANGS, true)) $lg = 'en'; $u = current_user(); $no = trim($o['offer_no'] . ' ' . ($o['revision'] ?? ''));
    $valid = !empty($o['valid_until']) && $o['valid_until'] >= date('Y-m-d') ? t_in('crm.rm_valid', $lg, ['d' => fmt_date((string)$o['valid_until'])]) : '';
    return ['subject' => t_in('crm.rm_subject', $lg, ['no' => $no, 'v' => (string)($o['vessel'] ?? '')]),
            'body' => t_in('crm.rm_body', $lg, ['no' => $no, 'title' => rt_plain((string)$o['title']), 'd' => fmt_date(substr((string)$o['sent_at'], 0, 10)), 'valid' => $valid, 'user' => (string)($u['full_name'] ?? 'Golden A/S')])];
}
/** Called by the e-mail card after the reminder left: the offer counts as contacted today and the message is written on the timeline of the account. */
function crm_offer_reminded(int $offerId, string $how): void {
    $o = one('SELECT f.id, f.offer_no, f.revision, f.vessel_id, p.customer_id FROM offers f JOIN projects p ON p.id = f.project_id WHERE f.id = ?', [$offerId]); if (!$o || !crm_can()) return;
    q('UPDATE offers SET last_contact_at = CURDATE() WHERE id = ?', [$offerId]);
    try { if (function_exists('of_event')) of_event($offerId, 'edited', t('crm.rm_logged')); } catch (Throwable $e) {}
    $co = (int) scalar('SELECT id FROM companies WHERE customer_id = ? ORDER BY id LIMIT 1', [(int)$o['customer_id']]);
    try { crm_act_insert(['kind' => 'email', 'subject' => t('crm.rm_act', ['no' => trim($o['offer_no'] . ' ' . $o['revision'])]), 'body' => t('crm.rm_how_' . (in_array($how, ['sent', 'outlook', 'file'], true) ? $how : 'file')), 'act_at' => crm_now_db(), 'company_id' => $co ?: null, 'vessel_id' => (int)$o['vessel_id'] ?: null]); } catch (Throwable $e) { error_log('[crm] reminder: ' . $e->getMessage()); }
}

/* ================================================================== settings of this part, actions */
function crm_settings_cards(): array { return ['_crm_set_more.php']; }
function crm_handle_action_e(string $action): bool {
    if (!in_array($action, ['crm_gdpr_export', 'crm_gdpr_erase', 'crm_set_more'], true)) return false;
    $id = (int)($_POST['id'] ?? 0);
    switch ($action) {
        case 'crm_gdpr_export': crm_require(); crm_gdpr_export($id); return true;
        case 'crm_gdpr_erase':  crm_require(); $n = crm_gdpr_erase($id); flash('good', t('crm.gd_erased', ['n' => array_sum($n)])); redirect('crm', ['tab' => 'privacy', '_r' => uniqid()], '#gd-reg');
        case 'crm_set_more':    if (!crm_manage()) throw new RuntimeException(t('err.noaccess')); cp_setting_set('crm_weekly_on', !empty($_POST['weekly_on']) ? '1' : '0'); cp_setting_set('crm_retention_months', (string) max(12, min(120, (int)($_POST['retention'] ?? 36)))); flash('good', t('crm.saved')); redirect('crm', ['tab' => 'settings', '_r' => uniqid()]);
    }
    return true;
}
