<?php
/**
 * CRM, part 3 — customer satisfaction and complaints.   GAS-CP-R97-405
 *
 *   Satisfaction   a short questionnaire asked from a person of the customer. Its QUESTIONS ARE KEPT IN A TABLE and are changed on the
 *                  page (CRM › Satisfaction › Questions): mark 1 – 5, score 0 – 10, yes / no, or a statement in free text; each in English,
 *                  Greek and Italian, for every questionnaire or only for one kind. A general remark can always be added. It is asked
 *                  after a service report, at the end of a project, or at any time. The person receives one personal link by e-mail — the
 *                  message is prepared in the e-mail card of the portal and sent by the member of staff, as every other message — and answers
 *                  on customer/survey.php without an account. The link is 40 random characters, only its SHA-256 is kept; it works once and
 *                  for 30 days. A low answer, or «please contact me», is told to the person who asked, the account owner and the managers.
 *   Complaints     are NOT a second register: the quality register «Customer complaints & feedback» of QHSE (ISO 9001, reg qcomplaint) stays
 *                  the only one. The CRM shows the complaints of an account and lets Sales and the project managers write a new one into
 *                  that register (QHSE is told and handles it there); complaint tickets of the service desk are listed beside them.
 */

const CRM_SAT_QTYPES = ['rate5', 'score10', 'yesno', 'text'];   // mark 1 – 5 · score 0 – 10 · yes / no · statement (free text)
const CRM_SAT_SCOPES = ['all', 'service', 'project', 'general'];
const CRM_SAT_QMAX   = 20;   // questions shown in one questionnaire
const CRM_SAT_KINDS = ['service', 'project', 'general'];
const CRM_SAT_LANGS = ['en', 'el', 'it'];
const CRM_SAT_DAYS  = 30;

function crm_sat_has(): bool { static $h = null; if ($h === null) { try { $h = crm_has() && (bool) scalar("SHOW TABLES LIKE 'crm_surveys'") && (bool) scalar("SHOW TABLES LIKE 'crm_survey_questions'"); } catch (Throwable $e) { $h = false; } } return $h; }
function crm_sat_hash(string $token): string { return hash('sha256', $token); }
function crm_sat_token(): string { $a = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz'; $s = ''; foreach (str_split(random_bytes(40)) as $c) $s .= $a[ord($c) % 62]; return $s; }
function crm_sat_url(string $token): string { return rtrim((string) cfg('app.base_url', ''), '/') . '/survey.php?t=' . $token; }
function crm_sat_state(array $s): string { if ($s['answered_at']) return 'answered'; if ($s['expires_at'] < crm_now_db()) return 'expired'; return $s['mailed_at'] ? 'sent' : 'draft'; }
function crm_sat_pill(array $s): string { $st = crm_sat_state($s); return pill(['answered' => 'green', 'sent' => 'gold', 'draft' => 'mute', 'expired' => 'bad'][$st], t('crm.sat_s_' . $st)); }
/** Average of the marks given (1 – 5), or null when none. */
function crm_sat_score(array $s): ?float { return ($s['score'] ?? null) !== null ? (float)$s['score'] : null; }
function crm_sat_low(array $s): bool { return !empty($s['low']) || !empty($s['contact_me']); }
function crm_sat_score_pill(?float $v): string { return $v === null ? '<span class="hint">—</span>' : pill($v >= 4 ? 'green' : ($v >= 3 ? 'gold' : 'bad'), number_format($v, 1, ',', '') . ' / 5'); }
const CRM_SAT_SELECT = 'SELECT s.*, co.name AS company_name, v.name AS vessel, p.project_code, r.report_no, u.full_name AS by_name FROM crm_surveys s LEFT JOIN companies co ON co.id = s.company_id LEFT JOIN vessels v ON v.id = s.vessel_id LEFT JOIN projects p ON p.id = s.project_id LEFT JOIN fsr_reports r ON r.id = s.fsr_id LEFT JOIN customer_users u ON u.id = s.created_by';
function crm_sat_get(int $id): ?array { return $id > 0 && crm_sat_has() ? one(CRM_SAT_SELECT . ' WHERE s.id = ?', [$id]) : null; }
function crm_sat_can_edit(array $s): bool { return crm_can() && (crm_manage() || (int)$s['created_by'] === crm_me()); }
/** $f: state = draft | sent | answered | expired | low · company · user · year · q. */
function crm_sat_where(array $f): array {
    $w = ['1 = 1']; $a = []; $now = crm_now_db();
    switch ((string)($f['state'] ?? '')) {
        case 'answered': $w[] = 's.answered_at IS NOT NULL'; break;
        case 'low':      $w[] = 's.answered_at IS NOT NULL AND (s.low = 1 OR s.contact_me = 1)'; break;
        case 'todo':     $w[] = 's.answered_at IS NOT NULL AND s.reviewed_at IS NULL AND (s.low = 1 OR s.contact_me = 1)'; break;
        case 'sent':     $w[] = 's.answered_at IS NULL AND s.mailed_at IS NOT NULL AND s.expires_at >= ?'; $a[] = $now; break;
        case 'draft':    $w[] = 's.answered_at IS NULL AND s.mailed_at IS NULL AND s.expires_at >= ?'; $a[] = $now; break;
        case 'expired':  $w[] = 's.answered_at IS NULL AND s.expires_at < ?'; $a[] = $now; break;
    }
    foreach (['company' => 's.company_id', 'user' => 's.created_by', 'vessel' => 's.vessel_id'] as $k => $col) if (!empty($f[$k])) { $w[] = $col . ' = ?'; $a[] = (int)$f[$k]; }
    if (!empty($f['year']) && preg_match('/^20\d{2}$/', (string)$f['year'])) { $w[] = 'YEAR(COALESCE(s.answered_at, s.created_at)) = ?'; $a[] = (int)$f['year']; }
    $q = trim((string)($f['q'] ?? '')); if ($q !== '') { $w[] = '(s.to_name LIKE ? OR s.to_email LIKE ? OR co.name LIKE ? OR v.name LIKE ? OR s.comment LIKE ?)'; $l = '%' . $q . '%'; array_push($a, $l, $l, $l, $l, $l); }
    return [implode(' AND ', $w), $a];
}
function crm_sat_list(array $f = [], int $limit = CRM_PER_PAGE, int $offset = 0): array { if (!crm_sat_has()) return []; [$w, $a] = crm_sat_where($f); return all(CRM_SAT_SELECT . " WHERE {$w} ORDER BY COALESCE(s.answered_at, s.created_at) DESC, s.id DESC LIMIT " . max(1, (int)$limit) . ' OFFSET ' . max(0, (int)$offset), $a); }
function crm_sat_count(array $f = []): int { if (!crm_sat_has()) return 0; [$w, $a] = crm_sat_where($f); return (int) scalar('SELECT COUNT(*) FROM crm_surveys s LEFT JOIN companies co ON co.id = s.company_id LEFT JOIN vessels v ON v.id = s.vessel_id WHERE ' . $w, $a); }
/** Figures over the answers of a set of questionnaires: number asked / answered, average per question and overall, recommendation index (promoters 9 – 10 minus detractors 0 – 6, in points). */
function crm_sat_stats(array $f = []): array {
    $S = ['asked' => 0, 'answered' => 0, 'avg' => null, 'q' => [], 'nps' => null, 'nps_n' => 0, 'low' => 0, 'rate' => null]; if (!crm_sat_has()) return $S; unset($f['state']); [$w, $a] = crm_sat_where($f);
    $r = one('SELECT COUNT(*) n, SUM(s.answered_at IS NOT NULL) ans, AVG(s.score) av, SUM(s.nps >= 9) pro, SUM(s.nps <= 6) det, SUM(s.nps IS NOT NULL) npsn FROM crm_surveys s LEFT JOIN companies co ON co.id = s.company_id LEFT JOIN vessels v ON v.id = s.vessel_id WHERE ' . $w . ' AND (s.mailed_at IS NOT NULL OR s.answered_at IS NOT NULL)', $a);
    $S['asked'] = (int)$r['n']; $S['answered'] = (int)$r['ans']; $S['rate'] = $S['asked'] ? $S['answered'] / $S['asked'] : null; $S['avg'] = $r['av'] !== null ? (float)$r['av'] : null;
    $S['nps_n'] = (int)$r['npsn']; $S['nps'] = $S['nps_n'] ? (int) round(((int)$r['pro'] - (int)$r['det']) / $S['nps_n'] * 100) : null;
    // per question: the average of the marks and scores, the share of «yes» — with the text of the question as it reads today (or as it was asked, if it was deleted since)
    $now = []; foreach (crm_satq_all() as $q_) $now[(int)$q_['id']] = $q_;
    foreach (all('SELECT x.question_id, x.qtype, MAX(x.label) AS label, AVG(x.val_num) AS av, COUNT(x.val_num) AS n FROM crm_survey_answers x JOIN crm_surveys s ON s.id = x.survey_id LEFT JOIN companies co ON co.id = s.company_id LEFT JOIN vessels v ON v.id = s.vessel_id WHERE ' . $w . ' AND x.val_num IS NOT NULL GROUP BY x.question_id, x.qtype', $a) as $x) {
        $q_ = $now[(int)$x['question_id']] ?? null; $S['q'][] = ['id' => (int)$x['question_id'], 'qtype' => (string)$x['qtype'], 'label' => $q_ ? crm_satq_text($q_, locale()) : (string)$x['label'], 'avg' => (float)$x['av'], 'n' => (int)$x['n'], 'sort' => $q_ ? (int)$q_['sort'] : 9999]; }
    usort($S['q'], fn($x, $y) => [$x['sort'], $x['id']] <=> [$y['sort'], $y['id']]);
    $S['low'] = crm_sat_count(['state' => 'todo'] + $f);
    return $S;
}

/* ---- the questions of the questionnaire: kept in a table, changed on the page ---- */
/** The first time, the six questions the questionnaire started with are written into the table (in English, Greek and Italian); after that only people change them. */
function crm_satq_seed(): void {
    if ((string) cp_setting('crm_satq_seeded', '') !== '') return; cp_setting_set('crm_satq_seeded', date('Y-m-d'));
    if ((int) scalar('SELECT COUNT(*) FROM crm_survey_questions')) return; $n = 0;
    foreach (['q1' => 'rate5', 'q2' => 'rate5', 'q3' => 'rate5', 'q4' => 'rate5', 'q5' => 'rate5', 'nps' => 'score10'] as $k => $ty)
        q('INSERT INTO crm_survey_questions (qtype, scope, text_en, text_el, text_it, sort, active, alert) VALUES (?,?,?,?,?,?,1,1)', [$ty, 'all', t_in('crm.svq_' . $k, 'en'), t_in('crm.svq_' . $k, 'el'), t_in('crm.svq_' . $k, 'it'), ++$n * 10]);
}
function crm_satq_all(bool $activeOnly = false): array { static $c = []; $k = (int)$activeOnly; if (!isset($c[$k])) { if (!crm_sat_has()) return []; crm_satq_seed(); $c[$k] = all('SELECT q.*, (SELECT COUNT(*) FROM crm_survey_answers x WHERE x.question_id = q.id) AS used FROM crm_survey_questions q' . ($activeOnly ? ' WHERE q.active = 1' : '') . ' ORDER BY q.sort, q.id'); } return $c[$k]; }
/** The questions a questionnaire of this kind shows, in their order. */
function crm_satq_for(string $kind): array { $o = []; foreach (crm_satq_all(true) as $q_) if ($q_['scope'] === 'all' || $q_['scope'] === $kind) $o[] = $q_; return array_slice($o, 0, CRM_SAT_QMAX); }
function crm_satq_text(array $q_, string $lg): string { $x = in_array($lg, CRM_SAT_LANGS, true) ? trim((string)$q_['text_' . $lg]) : ''; return $x !== '' ? $x : (string)$q_['text_en']; }
function crm_satq_save_from_post(int $id = 0): int {
    if (!crm_manage()) throw new RuntimeException(t('err.noaccess')); if (!crm_sat_has()) throw new RuntimeException(t('err.notfound'));
    $old = $id ? one('SELECT q.*, (SELECT COUNT(*) FROM crm_survey_answers x WHERE x.question_id = q.id) AS used FROM crm_survey_questions q WHERE q.id = ?', [$id]) : null; if ($id && !$old) throw new RuntimeException(t('err.notfound'));
    $tx = fn(string $k) => crm_text(trim(strip_tags((string)($_POST[$k] ?? ''))), 300);
    $en = $tx('text_en'); if ($en === null) throw new RuntimeException(t('crm.sq_need_text'));
    $ty = in_array($_POST['qtype'] ?? '', CRM_SAT_QTYPES, true) ? (string)$_POST['qtype'] : 'rate5'; if ($old && (int)$old['used'] && $ty !== $old['qtype']) throw new RuntimeException(t('crm.sq_type_fixed'));   // answers already given keep their meaning
    $sc = in_array($_POST['scope'] ?? '', CRM_SAT_SCOPES, true) ? (string)$_POST['scope'] : 'all'; $act = !empty($_POST['active']) ? 1 : 0;
    $v = [$ty, $sc, $en, $tx('text_el'), $tx('text_it'), max(0, min(9999, (int)($_POST['sort'] ?? 0))), $act, $ty !== 'text' && !empty($_POST['alert']) ? 1 : 0, crm_me()];
    if ($id) { q('UPDATE crm_survey_questions SET qtype = ?, scope = ?, text_en = ?, text_el = ?, text_it = ?, sort = ?, active = ?, alert = ?, updated_by = ? WHERE id = ?', array_merge($v, [$id])); return $id; }
    if ((int) scalar('SELECT COUNT(*) FROM crm_survey_questions') >= 60) throw new RuntimeException(t('crm.sq_too_many'));
    if (!$v[5]) $v[5] = (int) scalar('SELECT COALESCE(MAX(sort), 0) + 10 FROM crm_survey_questions');
    q('INSERT INTO crm_survey_questions (qtype, scope, text_en, text_el, text_it, sort, active, alert, updated_by) VALUES (?,?,?,?,?,?,?,?,?)', $v); return (int) db()->lastInsertId();
}
/** A question that was answered is switched off (its answers stay readable); one never answered is removed. Returns true when it was removed. */
function crm_satq_delete(int $id): bool {
    if (!crm_manage()) throw new RuntimeException(t('err.noaccess')); if (!scalar('SELECT COUNT(*) FROM crm_survey_questions WHERE id = ?', [$id])) throw new RuntimeException(t('err.notfound'));
    if ((int) scalar('SELECT COUNT(*) FROM crm_survey_answers WHERE question_id = ?', [$id])) { q('UPDATE crm_survey_questions SET active = 0, updated_by = ? WHERE id = ?', [crm_me(), $id]); return false; }
    q('DELETE FROM crm_survey_questions WHERE id = ?', [$id]); return true;
}
/** The answers of one questionnaire, in the order they were asked, with the text of the question as the person read it. */
function crm_sat_replies(int $surveyId): array { return crm_sat_has() ? all('SELECT * FROM crm_survey_answers WHERE survey_id = ? ORDER BY id', [$surveyId]) : []; }
/** A new questionnaire. Returns [id, token] — the token is shown once, in the message; only its hash is kept. */
function crm_sat_create_from_post(): array {
    crm_require(); if (!crm_sat_has()) throw new RuntimeException(t('err.notfound'));
    $kind = in_array($_POST['kind'] ?? '', CRM_SAT_KINDS, true) ? (string)$_POST['kind'] : 'general'; $L = crm_links_from_post();
    $fsr = (int)($_POST['fsr_id'] ?? 0); $prj = (int)($_POST['project_id'] ?? 0);
    if ($fsr) { $r = one('SELECT r.id, r.project_id, r.pic_name, r.pic_email, p.vessel_id, p.customer_id FROM fsr_reports r JOIN projects p ON p.id = r.project_id WHERE r.id = ?', [$fsr]); if (!$r) $fsr = 0; else { $kind = 'service'; $prj = (int)$r['project_id']; if (!$L['vessel_id']) $L['vessel_id'] = (int)$r['vessel_id'] ?: null; if (!$L['company_id'] && (int)$r['customer_id']) $L['company_id'] = (int) scalar('SELECT id FROM companies WHERE customer_id = ? ORDER BY id LIMIT 1', [(int)$r['customer_id']]) ?: null; } }
    if ($prj) { $p = one('SELECT id, vessel_id, customer_id FROM projects WHERE id = ?', [$prj]); if (!$p) $prj = 0; else { if (!$L['vessel_id']) $L['vessel_id'] = (int)$p['vessel_id'] ?: null; if (!$L['company_id'] && (int)$p['customer_id']) $L['company_id'] = (int) scalar('SELECT id FROM companies WHERE customer_id = ? ORDER BY id LIMIT 1', [(int)$p['customer_id']]) ?: null; } }
    $name = crm_text($_POST['to_name'] ?? '', 120); $email = strtolower(trim((string)($_POST['to_email'] ?? '')));
    if ($L['contact_id']) { $c = ct_lock_hidden((int)$L['contact_id']) ? null : one('SELECT full_name, email FROM contacts WHERE id = ?', [$L['contact_id']]); if ($c) { if ($name === null) $name = (string)$c['full_name']; if ($email === '') $email = strtolower(trim((string)$c['email'])); } }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) throw new RuntimeException(t('crm.sat_need_email'));
    if ($name === null) throw new RuntimeException(t('crm.sat_need_name'));
    if (!$L['company_id'] && !$L['vessel_id']) throw new RuntimeException(t('crm.need_party'));
    $open = (int) scalar('SELECT COUNT(*) FROM crm_surveys WHERE to_email = ? AND answered_at IS NULL AND expires_at >= ? AND created_at > ? - INTERVAL 14 DAY', [$email, crm_now_db(), crm_now_db()]);
    if ($open) throw new RuntimeException(t('crm.sat_open_exists'));
    $lang = in_array($_POST['lang'] ?? '', CRM_SAT_LANGS, true) ? (string)$_POST['lang'] : 'en'; $tok = crm_sat_token();
    q('INSERT INTO crm_surveys (token_hash, kind, fsr_id, project_id, company_id, vessel_id, contact_id, to_name, to_email, lang, subject, created_by, expires_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?, ? + INTERVAL ' . CRM_SAT_DAYS . ' DAY)',
      [crm_sat_hash($tok), $kind, $fsr ?: null, $prj ?: null, $L['company_id'], $L['vessel_id'], $L['contact_id'], $name, $email, $lang, crm_text($_POST['subject'] ?? '', 200), crm_me(), crm_now_db()]);
    $id = (int) db()->lastInsertId(); $_SESSION['crm_sat'][$id] = $tok; return [$id, $tok];
}
/** A new link for a questionnaire that was not answered: the old link stops working, the 30 days start again. */
function crm_sat_renew(int $id): string {
    $s = crm_sat_get($id); if (!$s) throw new RuntimeException(t('err.notfound')); if (!crm_sat_can_edit($s)) throw new RuntimeException(t('err.noaccess')); if ($s['answered_at']) throw new RuntimeException(t('crm.sat_answered_already'));
    $tok = crm_sat_token(); q('UPDATE crm_surveys SET token_hash = ?, expires_at = ? + INTERVAL ' . CRM_SAT_DAYS . ' DAY, mailed_at = NULL, mailed_how = NULL WHERE id = ?', [crm_sat_hash($tok), crm_now_db(), $id]);
    $_SESSION['crm_sat'][$id] = $tok; return $tok;
}
function crm_sat_delete(int $id): void { $s = crm_sat_get($id); if (!$s) throw new RuntimeException(t('err.notfound')); if (!crm_sat_can_edit($s)) throw new RuntimeException(t('err.noaccess')); if ($s['answered_at'] && !crm_manage()) throw new RuntimeException(t('err.noaccess')); q('DELETE FROM crm_survey_answers WHERE survey_id = ?', [$id]); q('DELETE FROM crm_surveys WHERE id = ?', [$id]); unset($_SESSION['crm_sat'][$id]); }
/** The message that carries the link, in the language of the questionnaire — offered in the e-mail card; the member of staff may change it before sending. */
function crm_sat_mail_text(array $s, string $token): array {
    $u = current_user(); $lg = in_array($s['lang'], CRM_SAT_LANGS, true) ? (string)$s['lang'] : 'en';
    $what = $s['kind'] === 'service' && $s['report_no'] ? t_in('crm.satm_service', $lg, ['n' => (string)$s['report_no'], 'v' => (string)$s['vessel']]) : ($s['kind'] === 'project' && $s['project_code'] ? t_in('crm.satm_project', $lg, ['n' => (string)$s['project_code'], 'v' => (string)$s['vessel']]) : t_in('crm.satm_general', $lg));
    return ['subject' => t_in('crm.satm_subject', $lg) . ($s['vessel'] ? ' — ' . $s['vessel'] : ''),
            'body' => t_in('crm.satm_body', $lg, ['name' => (string)$s['to_name'], 'what' => $what, 'link' => crm_sat_url($token), 'days' => CRM_SAT_DAYS, 'user' => (string)($u['full_name'] ?? 'Golden A/S')])];
}
/** Called by the e-mail card after the message was sent / placed as a draft (em_after): the questionnaire counts as sent. */
function crm_sat_mailed(int $id, string $how): void {
    if (!crm_sat_has()) return; $s = crm_sat_get($id); if (!$s || !crm_sat_can_edit($s) || $s['answered_at']) return;
    q('UPDATE crm_surveys SET mailed_at = ?, mailed_how = ? WHERE id = ?', [crm_now_db(), in_array($how, ['sent', 'outlook', 'file'], true) ? $how : 'file', $id]);
    try { crm_act_insert(['kind' => 'email', 'subject' => t('crm.sat_act', ['n' => (string)$s['to_name']]), 'body' => null, 'company_id' => $s['company_id'], 'contact_id' => $s['contact_id'], 'vessel_id' => $s['vessel_id']]); } catch (Throwable $e) {}
}
function crm_sat_reviewed(int $id): void { $s = crm_sat_get($id); if (!$s || !$s['answered_at']) throw new RuntimeException(t('err.notfound')); if (!crm_can()) throw new RuntimeException(t('err.noaccess')); q('UPDATE crm_surveys SET reviewed_at = ?, reviewed_by = ?, review_note = ? WHERE id = ?', [crm_now_db(), crm_me(), crm_text($_POST['review_note'] ?? '', 600), $id]); }

/* ---- the public side (customer/survey.php): no account, no session ---- */
function crm_sat_find(string $token): ?array { if (!preg_match('/^[A-Za-z0-9]{40}$/', $token) || !crm_sat_has()) return null; return one(CRM_SAT_SELECT . ' WHERE s.token_hash = ?', [crm_sat_hash($token)]); }
/** Stores the answer of the person. Returns false when the link was already used or is too old. Every value is checked; nothing else is taken from the request. */
function crm_sat_answer(array $s, array $in, string $ip, string $lg = ''): bool {
    if ($s['answered_at'] || $s['expires_at'] < crm_now_db()) return false; $A = is_array($in['a'] ?? null) ? $in['a'] : []; $rows = []; $marks = []; $nps = null; $low = 0;
    if ($lg === '') $lg = (string)$s['lang'];
    foreach (crm_satq_for((string)$s['kind']) as $q_) { $raw = $A[(int)$q_['id']] ?? null; if (!is_string($raw)) continue; $num = null; $txt = null;
        switch ($q_['qtype']) {
            case 'rate5':   if (preg_match('/^[1-5]$/', $raw)) { $num = (int)$raw; $marks[] = $num; if ($q_['alert'] && $num <= 2) $low = 1; } break;
            case 'score10': if (preg_match('/^(10|[0-9])$/', $raw)) { $num = (int)$raw; if ($nps === null) $nps = $num; if ($q_['alert'] && $num <= 6) $low = 1; } break;
            case 'yesno':   if ($raw === '1' || $raw === '0') { $num = (int)$raw; if ($q_['alert'] && !$num) $low = 1; } break;
            default:        $x = mb_substr(trim(str_replace("\r\n", "\n", $raw)), 0, 2000); if ($x !== '') $txt = $x;
        }
        if ($num !== null || $txt !== null) $rows[] = [(int)$s['id'], (int)$q_['id'], (string)$q_['qtype'], mb_substr(crm_satq_text($q_, $lg), 0, 300), $num, $txt];
    }
    $comment = mb_substr(trim(str_replace("\r\n", "\n", is_string($in['comment'] ?? null) ? $in['comment'] : '')), 0, 4000);
    if (!$rows && $comment === '') throw new RuntimeException('empty');
    $pdo = db(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    try {
        $n = q('UPDATE crm_surveys SET score = ?, nps = ?, low = ?, comment = ?, contact_me = ?, answered_at = ?, ip = ? WHERE id = ? AND answered_at IS NULL', [$marks ? round(array_sum($marks) / count($marks), 2) : null, $nps, $low, $comment !== '' ? $comment : null, !empty($in['contact_me']) ? 1 : 0, crm_now_db(), mb_substr($ip, 0, 45), (int)$s['id']])->rowCount();
        if (!$n) { if ($own) $pdo->rollBack(); return false; }
        foreach ($rows as $r) q('INSERT INTO crm_survey_answers (survey_id, question_id, qtype, label, val_num, val_text) VALUES (?,?,?,?,?,?)', $r);
        if ($own) $pdo->commit();
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    try { crm_sat_tell((int)$s['id']); } catch (Throwable $e) { error_log('[crm] survey notice: ' . $e->getMessage()); }
    return true;
}
/** Who hears of an answer: the person who asked, always; a low answer or «contact me» also the account owner and the managers of the pipeline. */
function crm_sat_tell(int $id): void {
    if (!function_exists('nf_push')) return; $s = one(CRM_SAT_SELECT . ' WHERE s.id = ?', [$id]); if (!$s) return; $low = crm_sat_low($s); $to = array_filter([(int)$s['created_by']]);
    if ($low) { $own = $s['company_id'] ? (int) scalar('SELECT owner_id FROM crm_accounts WHERE company_id = ?', [(int)$s['company_id']]) : 0; if ($own) $to[] = $own; if (function_exists('pp_managers')) $to = array_merge($to, pp_managers()); }
    $to = array_values(array_unique(array_map('intval', $to))); if (!$to) return; $sc = crm_sat_score($s);
    $who = trim((string)$s['to_name'] . ($s['company_name'] ? ' · ' . $s['company_name'] : '') . ($s['vessel'] ? ' · ' . $s['vessel'] : ''));
    nf_push($to, 'of:opp', 'crmsat:' . $id, t($low ? 'crm.sat_nf_low' : 'crm.sat_nf'), $who . ($sc !== null ? ' — ' . number_format($sc, 1, ',', '') . ' / 5' : '') . (!empty($s['contact_me']) ? ' — ' . t('crm.sat_contact_me') : ''), url('crm', ['tab' => 'satisfaction', 'id' => $id]), null, null);
}

/* ================================================================== complaints — the QHSE register, seen from the CRM */
/** LIKE patterns that find "key":"value" inside the JSON text of a record, written with or without escaped letters (no JSON function is used: an empty or old text must never stop the statement). */
function crm_json_like(string $key, string $value): array {
    $out = []; foreach ([JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, 0] as $fl) { $j = '"' . $key . '":' . json_encode($value, $fl); $out['%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $j) . '%'] = true; }
    return array_keys($out);
}
function crm_cpl_has(): bool { return function_exists('ism_reg') && function_exists('ism_has_links') && ism_has_links() && ism_reg('qcomplaint') !== null; }
/** Complaints, feedback and praise of the quality register that belong to an account (by its vessels and projects), or all of them. Read-only here. */
function crm_complaints(?array $S = null, array $f = [], int $limit = 200): array {
    if (!crm_cpl_has()) return []; $w = ["r.reg = 'qcomplaint'"]; $a = [];
    if ($S !== null) { $or = []; if ($S['vessel_ids']) $or[] = 'r.vessel_id IN (' . implode(',', array_map('intval', $S['vessel_ids'])) . ')'; if ($S['customer_id']) { $or[] = 'p.customer_id = ?'; $a[] = (int)$S['customer_id']; } foreach (crm_json_like('customer', (string)$S['company']['name']) as $pat) { $or[] = 'r.data LIKE ?'; $a[] = $pat; } $w[] = '(' . implode(' OR ', $or) . ')'; }
    if (!empty($f['open'])) $w[] = "r.status <> 'closed'";
    $q = trim((string)($f['q'] ?? '')); if ($q !== '') { $w[] = '(r.code LIKE ? OR r.title LIKE ? OR v.name LIKE ? OR r.data LIKE ?)'; $l = '%' . $q . '%'; array_push($a, $l, $l, $l, $l); }
    $sx = function_exists('ism_suplink') && ism_suplink('qcomplaint'); if ($sx && !empty($f['supplier'])) { $w[] = 'r.supplier_id = ?'; $a[] = (int)$f['supplier']; }   // R97-430: the supplier the complaint is traced to
    $rows = all('SELECT r.id, r.code, r.title, r.status, r.owner_name, r.due_date, r.created_at, r.created_name, r.data, r.vessel_id, r.project_id, v.name AS vessel, p.project_code' . ($sx ? ', r.supplier_id, sc.name AS supplier' : ', NULL AS supplier_id, NULL AS supplier') . ' FROM ism_records r LEFT JOIN vessels v ON v.id = r.vessel_id LEFT JOIN projects p ON p.id = r.project_id' . ($sx ? ' LEFT JOIN companies sc ON sc.id = r.supplier_id' : '') . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY r.id DESC LIMIT ' . max(1, (int)$limit), $a);
    foreach ($rows as &$r) { $d = json_decode((string)$r['data'], true) ?: []; $r['fb_kind'] = (string)($d['fb_kind'] ?? 'complaint'); $r['customer'] = (string)($d['customer'] ?? ''); $r['received_on'] = (string)($d['received_on'] ?? ''); unset($r['data']); } unset($r);
    if (!empty($f['kind'])) $rows = array_values(array_filter($rows, fn($r) => $r['fb_kind'] === $f['kind']));
    return $rows;
}
/** Complaint tickets of the service desk (category «complaint») of an account, or all open ones. */
function crm_complaint_tickets(?array $S = null, int $limit = 60): array {
    $w = ["t.category = 'complaint'", "COALESCE(t.dept, '') = ''"]; $a = [];
    if ($S !== null) { $sc = crm_scope_sql($S, 't.customer_id', 't.vessel_id'); if (!$sc) return []; $w[] = $sc[0]; $a = $sc[1]; }
    try { return all('SELECT t.id, t.ticket_no, t.title, t.status, t.created_at, v.name AS vessel FROM tickets t LEFT JOIN vessels v ON v.id = t.vessel_id WHERE ' . implode(' AND ', $w) . ' ORDER BY t.id DESC LIMIT ' . max(1, (int)$limit), $a); } catch (Throwable $e) { return []; }
}
/** Sales or a project manager writes a complaint (or feedback, praise) of a customer into the quality register. QHSE is told and takes it from there. Returns the id of the record. */
function crm_complaint_register_from_post(): int {
    crm_require(); if (!crm_cpl_has()) throw new RuntimeException(t('crm.cpl_no_register'));
    $title = crm_text($_POST['title'] ?? '', 255); $descr = crm_text($_POST['description'] ?? '', 8000); if ($title === null || $descr === null) throw new RuntimeException(t('crm.cpl_need_text'));
    $kind = in_array($_POST['fb_kind'] ?? '', ['complaint', 'feedback', 'praise'], true) ? (string)$_POST['fb_kind'] : 'complaint'; $L = crm_links_from_post(); $prj = (int)($_POST['project_id'] ?? 0); if ($prj && !scalar('SELECT COUNT(*) FROM projects WHERE id = ?', [$prj])) $prj = 0;
    if (!$L['company_id'] && !$L['vessel_id']) throw new RuntimeException(t('crm.need_party'));
    $cust = $L['company_id'] ? (string) scalar('SELECT name FROM companies WHERE id = ?', [$L['company_id']]) : ''; $rec = crm_date($_POST['received_on'] ?? '') ?: date('Y-m-d'); if ($rec > date('Y-m-d')) $rec = date('Y-m-d');
    $sup = function_exists('ism_suplink') && ism_suplink('qcomplaint') ? ((int)(is_scalar($_POST['supplier_id'] ?? null) ? $_POST['supplier_id'] : 0) ?: null) : null; if ($sup && !scalar('SELECT COUNT(*) FROM companies co WHERE co.id = ? AND ' . sup_where(), [$sup])) throw new RuntimeException(t('ism.e_sup_unknown'));   // R97-430
    $u = current_user(); $code = ism_next_code('qcomplaint'); $data = array_filter(['fb_kind' => $kind, 'customer' => $cust, 'received_on' => $rec, 'description' => $descr]);
    q('INSERT INTO ism_records (reg, code, title, status, due_date, data, created_by, created_name, created_at, updated_name, updated_at, project_id, vessel_id) VALUES (?,?,?,?,?,?,?,?,NOW(),?,NOW(),?,?)',
      ['qcomplaint', $code, $title, $kind === 'complaint' ? 'open' : 'closed', $kind === 'complaint' ? date('Y-m-d', strtotime('+14 days')) : null, json_encode($data, JSON_UNESCAPED_UNICODE), (int)$u['id'], (string)$u['full_name'], (string)$u['full_name'], $prj ?: null, $L['vessel_id']]);
    $id = (int) db()->lastInsertId(); if (function_exists('ism_event')) ism_event($id, 'created', t('crm.cpl_from_crm'));
    if ($sup) q('UPDATE ism_records SET supplier_id = ? WHERE id = ?', [$sup, $id]);
    $sv = (int)($_POST['survey_id'] ?? 0); if ($sv && crm_sat_has()) { try { q('UPDATE crm_surveys SET complaint_id = ?, reviewed_at = COALESCE(reviewed_at, ?), reviewed_by = COALESCE(reviewed_by, ?) WHERE id = ?', [$id, crm_now_db(), crm_me(), $sv]); } catch (Throwable $e) {} }
    try { crm_act_insert(['kind' => 'note', 'subject' => t('crm.cpl_k_' . $kind) . ' ' . $code . ' — ' . $title, 'body' => $descr, 'company_id' => $L['company_id'], 'contact_id' => $L['contact_id'], 'vessel_id' => $L['vessel_id']]); } catch (Throwable $e) {}
    if (function_exists('nf_push')) { try { $to = function_exists('qh_notify_uids') ? qh_notify_uids() : (function_exists('qh_team') ? qh_team() : []); $to = array_values(array_diff(array_map('intval', $to), [(int)$u['id']]));
        if ($to) nf_push($to, 'ism:due', 'crmcpl:' . $id, t('crm.cpl_nf', ['c' => $code, 'k' => t('crm.cpl_k_' . $kind)]), mb_substr($title . ($cust ? ' — ' . $cust : ''), 0, 200), url('isms_rec', ['id' => $id]), (int)$u['id'], (string)$u['full_name']); } catch (Throwable $e) {} }
    return $id;
}

/* ================================================================== cards and actions of this part */
/** The cards that the later parts add to the page of an account (file names of views). */
function crm_account_cards(): array { $c = []; if (crm_sat_has()) $c[] = '_crm_acc_sat.php'; if (function_exists('crm_terms_has') && crm_terms_has()) $c[] = '_crm_acc_terms.php'; return $c; }
function crm_handle_action_c(string $action): bool {
    if (!in_array($action, ['crm_sat_new', 'crm_sat_renew', 'crm_sat_delete', 'crm_sat_reviewed', 'crm_cpl_new', 'crm_satq_save', 'crm_satq_delete'], true)) return false;
    $id = (int)($_POST['id'] ?? 0);
    switch ($action) {
        case 'crm_sat_new':      [$sid] = crm_sat_create_from_post(); flash('good', t('crm.sat_created')); redirect('crm', ['tab' => 'satisfaction', 'id' => $sid, '_r' => uniqid()], '#sat-one');
        case 'crm_sat_renew':    crm_sat_renew($id); flash('good', t('crm.sat_renewed')); redirect('crm', ['tab' => 'satisfaction', 'id' => $id, '_r' => uniqid()], '#sat-one');
        case 'crm_sat_delete':   crm_sat_delete($id); flash('good', t('crm.deleted_ok')); redirect('crm', ['tab' => 'satisfaction', '_r' => uniqid()]);
        case 'crm_satq_save':    crm_satq_save_from_post($id); flash('good', t('crm.saved')); redirect('crm', ['tab' => 'satisfaction', 'questions' => 1, '_r' => uniqid()], '#sat-q');
        case 'crm_satq_delete':  flash('good', crm_satq_delete($id) ? t('crm.deleted_ok') : t('crm.sq_off_ok')); redirect('crm', ['tab' => 'satisfaction', 'questions' => 1, '_r' => uniqid()], '#sat-q');
        case 'crm_sat_reviewed': crm_sat_reviewed($id); flash('good', t('crm.saved')); redirect('crm', ['tab' => 'satisfaction', 'id' => $id, '_r' => uniqid()], '#sat-one');
        case 'crm_cpl_new':      $rid = crm_complaint_register_from_post(); $code = (string) scalar('SELECT code FROM ism_records WHERE id = ?', [$rid]); flash('good', t('crm.cpl_created', ['c' => $code])); $b = (int)($_POST['back_id'] ?? 0); if (($_POST['back'] ?? '') === 'crm_account' && $b) redirect('crm_account', ['id' => $b, '_r' => uniqid()], '#acc-sat'); redirect('crm', ['tab' => 'complaints', '_r' => uniqid()]);
    }
    return true;
}
