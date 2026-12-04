<?php
/**
 * Health and safety incidents reported to the customer.   GAS-CP-R97-346
 * An incident of the QHSE register (Incidents & near misses) or an entry of a project's safety log is written as a report,
 * sent to the people of the customer with a personal link (the same link, 6-digit code and reminders as every document sent
 * for acceptance — app/dl.php, document kind 'hsr') and acknowledged by the customer, or answered with remarks.
 * The report is kept exactly as it was sent, with its state, the answer, the history and the follow-up.
 * The report never carries the names of the persons involved — what happened, where, the action taken and what follows.
 * Who: QHSE, management, administrators — and, for a project, whoever keeps its safety log (xs_can_edit).
 */
const HSR_STATES = ['awaiting', 'accepted', 'disputed', 'withdrawn'];
const HSR_TONE = ['awaiting' => 'gold', 'accepted' => 'green', 'disputed' => 'bad', 'withdrawn' => 'mute'];
const HSR_STAGES = ['notice', 'final'];
const HSR_EVENTS = ['created', 'sent', 'accepted', 'disputed', 'followup', 'fu_done', 'withdrawn'];

function hsr_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'hsr_docs'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** Sees every report: QHSE, management, administrators. */
function hsr_all(): bool { static $v = null; if ($v === null) $v = hsr_has() && is_staff() && (is_cp_admin() || (function_exists('mgmt_can') && mgmt_can()) || (function_exists('qh_can') && qh_can())); return $v; }
/** May open the list at all: the above, and project managers for the reports of their projects. */
function hsr_can(): bool { static $v = null; if ($v === null) $v = hsr_has() && is_staff() && (hsr_all() || (function_exists('pm_is_pm') && pm_is_pm()) || (bool) scalar('SELECT COUNT(*) FROM projects WHERE pm_user_id = ?', [(int)(current_user()['id'] ?? 0)])); return $v; }
function hsr_can_project(int $pid): bool { return hsr_has() && (hsr_all() || ($pid > 0 && function_exists('xs_can_edit') && xs_can_edit($pid))); }
function hsr_can_doc(array $d): bool { return hsr_can_project((int)($d['project_id'] ?? 0)); }
function hsr_pill(string $s): string { return pill(HSR_TONE[$s] ?? 'mute', t('hsr.s_' . $s)); }
function hsr_kind_label(string $k, ?string $lang = null): string { if ($k === '') return ''; $key = 'ism.o_' . $k; return $lang ? t_in($key, $lang) : t($key); }
const HSR_COLS = 'd.id, d.src, d.src_id, d.src_code, d.stage, d.doc_no, d.title, d.hs_kind, d.occurred_on, d.customer_id, d.customer_name, d.vessel_id, d.vessel, d.project_id, d.lang, d.status, d.created_by, d.created_name, d.created_at, d.decided_at, d.decided_name, d.decided_role, d.decided_email, d.decided_ip, d.remark, d.fu_next, d.fu_note, d.fu_by, d.fu_at';
function hsr_load(int $id): ?array { return hsr_has() && $id > 0 ? (one('SELECT ' . HSR_COLS . ' FROM hsr_docs d WHERE d.id = ?', [$id]) ?: null) : null; }
function hsr_pdf_of(int $id): ?string { $b = hsr_has() ? scalar('SELECT pdf FROM hsr_docs WHERE id = ?', [$id]) : null; return is_string($b) && $b !== '' ? $b : null; }
function hsr_log(int $id, string $event, ?string $note = null): void { $u = current_user(); q('INSERT INTO hsr_log (doc_id, event, note, user_id, user_name) VALUES (?,?,?,?,?)', [$id, $event, $note !== null && $note !== '' ? mb_substr($note, 0, 500) : null, (int)($u['id'] ?? 0) ?: null, (string)($u['full_name'] ?? '')]); }
function hsr_log_of(int $id): array { return all('SELECT * FROM hsr_log WHERE doc_id = ? ORDER BY id DESC LIMIT 100', [$id]); }

/* ------------------------------------------------------------------ the incident as the report reads it */
/**
 * What the report says about an incident — from the QHSE register ('qhsinc', a record of ism_records) or from the safety log of a
 * project ('sf', a line of pm_safety). The names of the persons involved are never part of it.
 * ['src','src_id','code','title','kind','occurred_on','location','description','containment','root_cause','action','lost_days','closed_on',
 *  'project_id','project','customer_id','customer','vessel_id','vessel','back'] — null when it does not exist or is not the user's to report.
 */
function hsr_source(string $src, int $id): ?array {
    if (!hsr_has() || $id < 1) return null;
    if ($src === 'qhsinc') {
        if (!function_exists('ism_get') || !function_exists('qh_can')) return null; $r = ism_get($id); if (!$r || $r['reg'] !== 'qhsinc') return null; $d = ism_data($r);
        $pid = (int)($r['project_id'] ?? 0); $vid = (int)($r['vessel_id'] ?? 0);
        if (!$pid && !empty($r['subproject_id'])) $pid = (int) scalar('SELECT project_id FROM subprojects WHERE id = ?', [(int)$r['subproject_id']]);
        if (!hsr_all() && !hsr_can_project($pid)) return null;
        $S = ['src' => 'qhsinc', 'src_id' => $id, 'code' => (string)$r['code'], 'title' => (string)$r['title'], 'kind' => (string)($d['hs_kind'] ?? ''), 'occurred_on' => (string)($d['occurred_on'] ?? ''), 'location' => (string)($d['location'] ?? ''),
            'description' => (string)($d['description'] ?? ''), 'containment' => (string)($d['containment'] ?? ''), 'root_cause' => (string)($d['root_cause'] ?? ''), 'action' => (string)($d['action'] ?? ''), 'lost_days' => (string)($d['lost_days'] ?? ''), 'closed_on' => (string)($d['closed_on'] ?? ''),
            'project_id' => $pid, 'vessel_id' => $vid, 'back' => url('isms_rec', ['id' => $id])];
    } elseif ($src === 'sf') {
        if (!function_exists('xs_has') || !xs_has()) return null; $f = one('SELECT * FROM pm_safety WHERE id = ?', [$id]); if (!$f || !hsr_can_project((int)$f['project_id'])) return null;
        $S = ['src' => 'sf', 'src_id' => $id, 'code' => 'SL-' . $id, 'title' => (string)$f['title'], 'kind' => ['lti' => 'lost_time', 'observation' => 'unsafe_condition'][$f['kind']] ?? (string)$f['kind'], 'occurred_on' => (string)$f['event_date'], 'location' => '',
            'description' => (string)($f['description'] ?? ''), 'containment' => (string)($f['action_taken'] ?? ''), 'root_cause' => '', 'action' => '', 'lost_days' => $f['kind'] === 'lti' ? (string)(int)$f['lost_days'] : '', 'closed_on' => '',
            'project_id' => (int)$f['project_id'], 'vessel_id' => 0, 'back' => url('project_ms', ['project' => (int)$f['project_id']])];
    } else return null;
    $P = $S['project_id'] ? one('SELECT p.id, p.name, p.project_code, p.customer_id, p.vessel_id FROM projects p WHERE p.id = ?', [$S['project_id']]) : null;
    if ($P && !$S['vessel_id']) $S['vessel_id'] = (int)$P['vessel_id'];
    $V = $S['vessel_id'] ? one('SELECT id, name, customer_id FROM vessels WHERE id = ?', [$S['vessel_id']]) : null;
    $S['project'] = $P ? trim((string)$P['project_code'] . ' ' . (string)$P['name']) : ''; $S['vessel'] = $V ? (string)$V['name'] : '';
    $S['customer_id'] = (int)($P['customer_id'] ?? 0) ?: (int)($V['customer_id'] ?? 0);
    $S['customer'] = $S['customer_id'] ? (string) scalar('SELECT name FROM customers WHERE id = ?', [$S['customer_id']]) : '';
    return $S;
}
/** The reports already made for an incident, newest first. */
function hsr_of_source(string $src, int $id): array { return hsr_has() ? all('SELECT ' . HSR_COLS . ' FROM hsr_docs d WHERE d.src = ? AND d.src_id = ? ORDER BY d.id DESC', [$src, $id]) : []; }
function hsr_next_no(): string { $y = date('y'); $n = (int) scalar("SELECT COUNT(*) FROM hsr_docs WHERE doc_no LIKE ?", ['GAS-HSR-' . $y . '-%']) + 1; do { $no = sprintf('GAS-HSR-%s-%04d', $y, $n++); } while (scalar('SELECT COUNT(*) FROM hsr_docs WHERE doc_no = ?', [$no])); return $no; }

/** The report as a PDF, in the language of the customer. $note = a few words of the sender for the customer (optional). */
function hsr_pdf(array $S, string $docNo, string $stage, string $lang, string $note = ''): string {
    require_once __DIR__ . '/pdf.php'; $T = fn(string $k, array $v = []) => t_in($k, $lang, $v);
    $pdf = new PdfWriter(); $navy = '#0B1E2D'; $gold = '#C89B3C'; $ink = '#1F2933'; $head = '#EEF2F6'; $Lm = 15.0; $R = 195.0; $W = $R - $Lm; $y = 0.0;
    $bd = function_exists('br_doc') ? br_doc($S['project_id'] ?: null) : ['logo' => null, 'name' => 'Golden Automation Systems', 'lines' => [], 'footer' => ''];
    $title = $T('hsr.pdf_title'); $sub = $docNo . ' · ' . fmt_date(date('Y-m-d')) . ' · ' . $T('hsr.st_' . $stage);
    $header = function () use ($pdf, &$y, $navy, $gold, $Lm, $R, $bd, $title, $sub) { $pdf->addPage(); if (!empty($bd['logo'])) $pdf->image($bd['logo'], 150, 12, 45, 16); $pdf->setColor($navy); $pdf->setFont('B', 15); $pdf->text($Lm, 20, mb_strtoupper($title)); $pdf->setFont('R', 8.5); $pdf->setColor($gold); $pdf->text($Lm, 26, $sub); $pdf->setLineWidth(0.5); $pdf->line($Lm, 30, $R, 30); $y = 37.0; };
    $footer = function () use ($pdf, $Lm, $R, $bd, $docNo, $T) { $pdf->setFont('R', 7); $pdf->setColor('#6a7179'); $pdf->text($Lm, 290, ($bd['footer'] ?: $bd['name']) . ' · ' . $docNo . ' · ' . $T('hsr.pdf_conf')); $pdf->text($R, 290, (string)$pdf->pageNo(), 'R'); };
    $need = function (float $hh) use (&$y, $header, $footer) { if ($y + $hh > 272) { $footer(); $header(); } };
    $header();
    $pdf->setFont('B', 8); $pdf->setColor($navy); $pdf->text($Lm, $y, mb_strtoupper($T('pi.from'))); $pdf->text(110, $y, mb_strtoupper($T('hsr.pdf_to'))); $y += 4.5;
    $pdf->setFont('R', 8.5); $pdf->setColor($ink); $yl = $y; foreach (array_merge([(string)$bd['name']], $bd['lines']) as $ln0) foreach ($pdf->wrap((string)$ln0, 88) as $ln) { $pdf->text($Lm, $yl, $ln); $yl += 4; }
    $yr = $y; foreach (array_filter([(string)$S['customer'], (string)$S['vessel']]) as $ln0) foreach ($pdf->wrap($ln0, 85) as $ln) { $pdf->text(110, $yr, $ln); $yr += 4; }
    $y = max($yl, $yr) + 4;
    $kv = [[$T('hsr.f_ref'), (string)$S['code']], [$T('hsr.f_kind'), hsr_kind_label((string)$S['kind'], $lang)], [$T('hsr.f_date'), $S['occurred_on'] !== '' ? fmt_date($S['occurred_on']) : ''], [$T('hsr.f_place'), (string)$S['location']], [$T('v.one'), (string)$S['vessel']], [$T('hsr.f_project'), (string)$S['project']],
        [$T('hsr.f_lost'), $S['lost_days'] !== '' && (float)$S['lost_days'] > 0 ? (string)(0 + $S['lost_days']) : ''], [$T('hsr.f_closed'), $S['closed_on'] !== '' ? fmt_date($S['closed_on']) : '']];
    $kv = array_values(array_filter($kv, fn($r) => trim((string)$r[1]) !== ''));
    $pdf->setColor($head); $pdf->rect($Lm, $y, $W, count($kv) * 4.8 + 3, 'F'); $yy = $y + 4.2;
    foreach ($kv as [$k, $v]) { $pdf->setFont('B', 8); $pdf->setColor($navy); $pdf->text($Lm + 2, $yy, $k); $pdf->setFont('R', 8.5); $pdf->setColor($ink); $pdf->text($Lm + 46, $yy, mb_substr((string)$v, 0, 100)); $yy += 4.8; }
    $y = $yy + 4;
    $section = function (string $h, string $body) use ($pdf, &$y, $need, $navy, $gold, $ink, $Lm, $R, $W) {
        $body = trim(str_replace(["\r\n", "\r"], "\n", $body)); if ($body === '') return;
        $need(16); $pdf->setFont('B', 10); $pdf->setColor($navy); $pdf->text($Lm, $y, $h); $pdf->setColor($gold); $pdf->setLineWidth(0.3); $pdf->line($Lm, $y + 1.6, $R, $y + 1.6); $y += 6.5;
        $pdf->setFont('R', 9); $pdf->setColor($ink);
        foreach (explode("\n", $body) as $para) { if (trim($para) === '') { $y += 2; continue; } foreach ($pdf->wrap($para, $W) as $ln) { $need(5); $pdf->setFont('R', 9); $pdf->setColor($ink); $pdf->text($Lm, $y, $ln); $y += 4.4; } }
        $y += 4;
    };
    $pdf->setFont('B', 11); $pdf->setColor($navy); foreach ($pdf->wrap((string)$S['title'], $W) as $ln) { $pdf->text($Lm, $y, $ln); $y += 5.2; } $y += 2;
    $section($T('hsr.h_what'), (string)$S['description']);
    $section($T('hsr.h_immediate'), (string)$S['containment']);
    $section($T('hsr.h_cause'), (string)$S['root_cause']);
    $section($T('hsr.h_action'), (string)$S['action']);
    $section($T('hsr.h_note'), $note);
    $section($T('hsr.h_ack'), $T($stage === 'final' ? 'hsr.pdf_ack_final' : 'hsr.pdf_ack_notice'));
    $footer();
    return $pdf->bytes($title . ' ' . $docNo);
}
/** Makes the report of an incident for sending — or gives back the one still awaiting an answer. */
function hsr_make_from_post(): int {
    $src = (string)($_POST['src'] ?? ''); $S = hsr_source($src, (int)($_POST['src_id'] ?? 0)); if (!$S) throw new RuntimeException(t('err.noaccess'));
    if (!$S['customer_id']) throw new RuntimeException(t('hsr.e_customer'));
    if (trim($S['description']) === '') throw new RuntimeException(t('hsr.e_desc'));
    $open = (int) scalar("SELECT id FROM hsr_docs WHERE src = ? AND src_id = ? AND status = 'awaiting' ORDER BY id DESC LIMIT 1", [$S['src'], $S['src_id']]); if ($open) return $open;
    $stage = in_array($_POST['stage'] ?? '', HSR_STAGES, true) ? (string)$_POST['stage'] : 'notice'; $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 1500);
    $lang = function_exists('et_customer_locale') ? et_customer_locale($S['customer_id']) : 'en'; $lang = in_array($lang, ['en', 'el', 'it'], true) ? $lang : 'en';
    $no = hsr_next_no(); $pdf = hsr_pdf($S, $no, $stage, $lang, $note); if (strlen($pdf) < 100 || strlen($pdf) > 12 * 1024 * 1024) throw new RuntimeException(t('acd.e_pdf'));
    $u = current_user();
    $st = db()->prepare('INSERT INTO hsr_docs (src, src_id, src_code, stage, doc_no, title, hs_kind, occurred_on, customer_id, customer_name, vessel_id, vessel, project_id, lang, pdf, created_by, created_name) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $vals = [$S['src'], $S['src_id'], $S['code'], $stage, $no, mb_substr($S['title'], 0, 200), $S['kind'] ?: null, $S['occurred_on'] ?: null, $S['customer_id'], mb_substr($S['customer'], 0, 200), $S['vessel_id'] ?: null, mb_substr($S['vessel'], 0, 200) ?: null, $S['project_id'] ?: null, $lang, $pdf, (int)$u['id'], (string)$u['full_name']];
    foreach ($vals as $i => $v) $st->bindValue($i + 1, $v, $i === 14 ? PDO::PARAM_LOB : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
    $st->execute(); $id = (int) db()->lastInsertId(); hsr_log($id, 'created', t('hsr.st_' . $stage) . ($note !== '' ? ' — ' . $note : '')); return $id;
}

/* ------------------------------------------------------------------ lists */
/** Filters: status, stage, q (number, incident, customer, vessel, title), fu = due. Project managers see the reports of the projects they keep. */
function hsr_where(array $f, array &$a): string {
    $w = ['1 = 1'];
    if (!hsr_all()) { $w[] = '(d.created_by = ? OR d.project_id IN (SELECT id FROM projects WHERE pm_user_id = ?))'; $uid = (int)(current_user()['id'] ?? 0); array_push($a, $uid, $uid); }
    if (in_array($f['status'] ?? '', HSR_STATES, true)) { $w[] = 'd.status = ?'; $a[] = $f['status']; }
    if (in_array($f['stage'] ?? '', HSR_STAGES, true)) { $w[] = 'd.stage = ?'; $a[] = $f['stage']; }
    if (($f['fu'] ?? '') === 'due') $w[] = "d.status IN ('awaiting','disputed') AND ((d.fu_next IS NOT NULL AND d.fu_next <= CURDATE()) OR (d.fu_next IS NULL AND d.created_at < NOW() - INTERVAL 3 DAY))";
    if (($f['fu'] ?? '') === 'unsent') $w[] = "d.status = 'awaiting' AND NOT EXISTS (SELECT 1 FROM doc_links l WHERE l.doc = 'hsr' AND l.doc_id = d.id AND l.cancelled_at IS NULL AND l.expires_at > NOW())";
    $q = trim((string)($f['q'] ?? '')); if ($q !== '') { $w[] = '(d.doc_no LIKE ? OR d.src_code LIKE ? OR d.customer_name LIKE ? OR d.vessel LIKE ? OR d.title LIKE ?)'; $l = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%'; array_push($a, $l, $l, $l, $l, $l); }
    return implode(' AND ', $w);
}
function hsr_list(array $f = []): array {
    if (!hsr_can()) return []; $a = []; $w = hsr_where($f, $a);
    return all('SELECT ' . HSR_COLS . ", (SELECT CONCAT(l.email, '|', l.created_at, '|', COALESCE(l.used_at, ''), '|', COALESCE(l.cancelled_at, ''), '|', l.expires_at) FROM doc_links l WHERE l.doc = 'hsr' AND l.doc_id = d.id ORDER BY l.id DESC LIMIT 1) AS last_link,
        (SELECT COUNT(*) FROM doc_links l WHERE l.doc = 'hsr' AND l.doc_id = d.id) AS n_links
        FROM hsr_docs d WHERE $w ORDER BY FIELD(d.status, 'disputed', 'awaiting', 'accepted', 'withdrawn'), d.id DESC LIMIT 2000", $a);
}
function hsr_counts(): array {
    $c = ['awaiting' => 0, 'accepted' => 0, 'disputed' => 0, 'withdrawn' => 0, 'due' => 0, 'unsent' => 0]; if (!hsr_can()) return $c;
    $a = []; $w = hsr_where([], $a); foreach (all("SELECT d.status, COUNT(*) n FROM hsr_docs d WHERE $w GROUP BY d.status", $a) as $r) if (isset($c[$r['status']])) $c[$r['status']] = (int)$r['n'];
    foreach (['due', 'unsent'] as $k) { $a = []; $w = hsr_where(['fu' => $k], $a); $c[$k] = (int) scalar("SELECT COUNT(*) FROM hsr_docs d WHERE $w", $a); }
    return $c;
}
/** What the list says about the mail of a report: [tone, text]. */
function hsr_link_state(array $r): array {
    if (empty($r['last_link'])) return ['bad', t('acd.l_none')];
    [$mail, $sent, $used, $canc, $exp] = array_pad(explode('|', (string)$r['last_link']), 5, '');
    if ($used !== '') return ['green', t('acd.l_answered', ['e' => $mail])];
    if ($r['status'] !== 'awaiting') return ['mute', $mail];
    if ($canc !== '') return ['bad', t('acd.l_cancelled', ['e' => $mail])];
    if (strtotime($exp) < time()) return ['bad', t('acd.l_expired', ['e' => $mail, 'd' => fmt_date($exp)])];
    return ['gold', t('acd.l_sent', ['e' => $mail, 'd' => fmt_date($sent)])];
}
/** Who hears about the answer of the customer: the QHSE team, the manager of the project. */
function hsr_people(array $d): array {
    $ids = function_exists('qh_team') ? array_map('intval', qh_team()) : [];
    if ($d['project_id']) { $pm = (int) scalar('SELECT pm_user_id FROM projects WHERE id = ?', [(int)$d['project_id']]); if ($pm) $ids[] = $pm; }
    if ($d['created_by']) $ids[] = (int)$d['created_by'];
    return array_values(array_unique(array_filter($ids)));
}

/* ------------------------------------------------------------------ recipients and sending */
/** The people of the customer for this report: the contacts of the vessel and of the company. Nobody is ticked beforehand — the sender chooses. */
function hsr_recipients(array $d): array {
    $people = em_people((int)$d['vessel_id'] ?: null, (int)$d['customer_id'] ?: null);
    foreach ($people as &$p) $p['on'] = false; unset($p);
    usort($people, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    return $people;
}
function hsr_send_from_post(): array {
    $id = (int)($_POST['id'] ?? 0); $d = hsr_load($id); if (!$d || !hsr_can_doc($d)) throw new RuntimeException(t('err.notfound'));
    if ($d['status'] !== 'awaiting') throw new RuntimeException(t('dl.not_open'));
    $names = []; foreach (hsr_recipients($d) as $p) $names[$p['email']] = $p['name'];
    $to = []; foreach ((array)($_POST['to'] ?? []) as $e) { $e = strtolower(trim((string)$e)); if (isset($names[$e])) $to[$e] = $names[$e]; }   // ticked addresses must be of the list
    $x = strtolower(trim((string)($_POST['email'] ?? ''))); if ($x !== '') { if (!filter_var($x, FILTER_VALIDATE_EMAIL)) throw new RuntimeException(t('dl.bad_email')); $to[$x] = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120); }
    if (!$to) throw new RuntimeException(t('acd.e_to')); if (count($to) > 8) throw new RuntimeException(t('acd.e_many'));
    $cc = function_exists('dl_cc_parse') ? dl_cc_parse((string)($_POST['cc'] ?? ''), array_keys($to)) : []; $ccLink = 0;   // R97-347: copies for information, sent once with the first link that leaves
    $ok = []; $no = [];
    foreach ($to as $e => $n) { try { [$lid_] = dl_create('hsr', $id, $e, (string)$n); $ok[] = $e; if (!$ccLink) $ccLink = (int)$lid_; } catch (RuntimeException $ex) { $no[] = $e . ': ' . $ex->getMessage(); } }
    if ($ccLink && $cc) dl_cc_from_post($ccLink, 'hsr', $id, $cc);
    return [$id, $ok, $no];
}

/* ------------------------------------------------------------------ the answer (from the link) and the actions of the staff */
/** Called by dl_decide(): 1 when the report was awaiting and is now answered. */
function hsr_decided(int $id, string $decision, string $name, string $role, string $email, string $remark, string $ip): int {
    if (!in_array($decision, ['accepted', 'disputed'], true)) throw new RuntimeException(t('err.notfound'));
    $n = q("UPDATE hsr_docs SET status = ?, decided_at = NOW(), decided_name = ?, decided_role = ?, decided_email = ?, decided_ip = ?, remark = ? WHERE id = ? AND status = 'awaiting'", [$decision, mb_substr($name, 0, 160), mb_substr($role, 0, 80) ?: null, mb_substr($email, 0, 190), mb_substr($ip, 0, 45), $remark !== '' ? $remark : null, $id])->rowCount();
    if (!$n) return 0;
    q('INSERT INTO hsr_log (doc_id, event, note, user_id, user_name) VALUES (?,?,?,?,?)', [$id, $decision, mb_substr(trim($name . ($role !== '' ? ', ' . $role : '') . ' · ' . $email . ($remark !== '' ? ' — ' . $remark : '')), 0, 500), null, mb_substr($name, 0, 160)]);
    $d = hsr_load($id);
    if ($d && function_exists('nf_push')) { try { $to = hsr_people($d); if ($to) nf_push($to, 'hsr', 'hsr:' . $id . ':' . $decision, t('hsr.nf_' . $decision, ['no' => (string)$d['doc_no']]), trim((string)$d['customer_name'] . ' · ' . $name . ($remark !== '' ? ' — ' . $remark : '')), url('hsr_doc', ['id' => $id]), null, mb_substr($name, 0, 120)); } catch (Throwable $e) {} }
    return 1;
}
function hsr_followup_from_post(): int {
    $id = (int)($_POST['id'] ?? 0); $d = hsr_load($id); if (!$d || !hsr_can_doc($d)) throw new RuntimeException(t('err.notfound'));
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 500); $next = (string)($_POST['next'] ?? ''); $next = preg_match('/^\d{4}-\d{2}-\d{2}$/', $next) ? $next : null;
    if ($note === '' && $next === null && empty($_POST['done'])) throw new RuntimeException(t('acd.e_fu'));
    $u = current_user();
    if (!empty($_POST['done'])) { q('UPDATE hsr_docs SET fu_next = NULL, fu_note = ?, fu_by = ?, fu_at = NOW() WHERE id = ?', [$note ?: $d['fu_note'], (string)$u['full_name'], $id]); hsr_log($id, 'fu_done', $note); }
    else { q('UPDATE hsr_docs SET fu_next = ?, fu_note = ?, fu_by = ?, fu_at = NOW() WHERE id = ?', [$next, $note ?: null, (string)$u['full_name'], $id]); hsr_log($id, 'followup', trim($note . ($next ? ' → ' . fmt_date($next) : ''))); }
    return $id;
}
function hsr_withdraw_from_post(): int {
    $id = (int)($_POST['id'] ?? 0); $d = hsr_load($id); if (!$d || !hsr_can_doc($d)) throw new RuntimeException(t('err.notfound'));
    if (!in_array($d['status'], ['awaiting', 'disputed'], true)) throw new RuntimeException(t('hr.req_closed'));
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 500); if ($note === '') throw new RuntimeException(t('acd.e_reason'));
    q("UPDATE hsr_docs SET status = 'withdrawn', fu_next = NULL WHERE id = ?", [$id]);
    q("UPDATE doc_links SET cancelled_at = NOW(), cancel_note = 'staff' WHERE doc = 'hsr' AND doc_id = ? AND used_at IS NULL AND cancelled_at IS NULL", [$id]);
    hsr_log($id, 'withdrawn', $note); return $id;
}
function hsr_handle_action(string $action): bool {
    if (!str_starts_with($action, 'hsr_')) return false;
    if (!hsr_has() || !is_staff()) throw new RuntimeException(t('err.noaccess'));
    if ($action === 'hsr_make') { $id = hsr_make_from_post(); flash('good', t('hsr.made')); redirect('hsr_doc', ['id' => $id], '#send'); }
    if ($action === 'hsr_send') { [$id, $ok, $no] = hsr_send_from_post(); if ($ok) flash('good', t('acd.sent', ['e' => implode(', ', $ok)])); if ($no) flash('bad', implode(' · ', $no)); redirect('hsr_doc', ['id' => $id, '_r' => uniqid()], '#dl'); }
    if ($action === 'hsr_followup') { $id = hsr_followup_from_post(); flash('good', t('acd.fu_saved')); redirect('hsr_doc', ['id' => $id], '#fu'); }
    if ($action === 'hsr_withdraw') { $id = hsr_withdraw_from_post(); flash('good', t('hsr.withdrawn')); redirect('hsr_doc', ['id' => $id]); }
    throw new RuntimeException(t('err.noaccess'));
}
