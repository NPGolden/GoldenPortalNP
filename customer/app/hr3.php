<?php
/**
 * HR · Employee card (GAS-CP-R56-001): employment periods (hire → termination → re-hire on the same card), contracts with or
 * without an end date, total service = company periods + prior service, documents attached to the card and to each event.
 * Needs migrate_cp_r56_employee_card.sql. Builds on app/hr.php + app/hr2.php.
 */
declare(strict_types=1);

const HR_CONTRACTS = ['indefinite', 'fixed', 'rotation', 'seasonal', 'probation', 'apprentice', 'internship', 'project', 'other'];
const HR_MARITAL = ['single', 'married', 'divorced', 'widowed', 'partnership'];
const HR_END_REASONS = ['resignation', 'dismissal', 'contract_end', 'retirement', 'mutual', 'other'];
const HR_DOC_KINDS = ['contract', 'hire', 'termination', 'ergani', 'id', 'certificate', 'training', 'evaluation', 'other'];
const HR_DOC_MIME = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'application/msword' => 'doc', 'application/zip' => 'docx'];

function hr3_has(): bool { static $h = null; if ($h === null) { try { $h = hr2_has() && (bool) scalar("SHOW TABLES LIKE 'hr_employments'") && (bool) scalar("SHOW COLUMNS FROM hr_people LIKE 'left_date'"); } catch (Throwable $e) { $h = false; } } return $h; }

/* ------------------------------------------------------------ employment periods */
function hr_employments(int $pid): array { static $memo = [], $all = false; $get = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'; if ($get && isset($memo[$pid])) return $memo[$pid];
    if ($get && !$all && hr3_has()) { $all = true; if (count($memo) >= 2) { /* R97-147: the third person asked on one page: everybody's periods in one statement */ $m2 = []; foreach (all('SELECT e.*, cu.full_name AS by_name FROM hr_employments e LEFT JOIN customer_users cu ON cu.id = e.created_by ORDER BY e.person_id, e.date_from, e.id') as $r) $m2[(int)$r['person_id']][] = $r; foreach (all('SELECT id FROM hr_people') as $r) $memo[(int)$r['id']] = $m2[(int)$r['id']] ?? []; if (isset($memo[$pid])) return $memo[$pid]; } else $all = false; }
    return $memo[$pid] = hr_employments_load($pid); }   // R69-002 per-request memo
function hr_employments_load(int $pid): array { return hr3_has() ? all('SELECT e.*, cu.full_name AS by_name FROM hr_employments e LEFT JOIN customer_users cu ON cu.id = e.created_by WHERE e.person_id = ? ORDER BY e.date_from, e.id', [$pid]) : []; }
/** The open period (hired, not terminated) or null. */
function hr_employment_open(int $pid): ?array { return hr3_has() ? one("SELECT * FROM hr_employments WHERE person_id = ? AND kind IN ('hire','rehire') AND date_to IS NULL ORDER BY date_from DESC LIMIT 1", [$pid]) : null; }
/** Months of service at Golden A/S from all periods (closed ones to their end, the open one to $at). */
function hr_company_months(int $pid, ?string $at = null): int {
    $m = 0; $end = new DateTime($at ?: date('Y-m-d'));
    foreach (hr_employments($pid) as $e) { if (!in_array($e['kind'], ['hire', 'rehire'], true)) continue; $a = new DateTime($e['date_from']); $b = $e['date_to'] ? new DateTime($e['date_to']) : $end; if ($b > $a) { $d = $a->diff($b); $m += $d->y * 12 + $d->m; } }
    return $m;
}
/** Service breakdown in months: company (periods, or the hiring date when R56 is not installed), prior, total. */
function hr_service(array $p, ?string $at = null): array {
    $company = hr3_has() ? hr_company_months((int)$p['id'], $at) : (hr_service_months($p, $at) - (int)($p['prior_months'] ?? 0));
    $prior = (int)($p['prior_months'] ?? 0); return ['company' => $company, 'prior' => $prior, 'total' => $company + $prior];
}
function hr_fmt_months(int $m): string { $y = intdiv($m, 12); $r = $m % 12; return ($y ? $y . ' ' . t('hr.y') . ' ' : '') . $r . ' ' . t('hr.m'); }

/** Hire / re-hire / change / terminate — POST ev=hire|rehire|change|end, date, contract_type, part_time, contract_end, job_title, reason, note, file doc[] (multiple). */
function hr_employment_event_from_post(int $pid): int {
    if (!hr_can() || !hr3_has()) throw new RuntimeException(t('err.noaccess'));
    $p = hr_person($pid); if (!$p) throw new RuntimeException(t('err.notfound'));
    $ev = (string)($_POST['ev'] ?? ''); $date = (string)($_POST['date'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new RuntimeException(t('pl.bad_dates'));
    $ct = in_array($_POST['contract_type'] ?? '', HR_CONTRACTS, true) ? $_POST['contract_type'] : 'indefinite'; $pt = (int)!empty($_POST['part_time']);
    $ce = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['contract_end'] ?? '')) ? $_POST['contract_end'] : null; if ($ct !== 'fixed' && $ct !== 'seasonal' && $ct !== 'probation' && $ct !== 'project' && $ct !== 'internship' && $ct !== 'apprentice') $ce = null;
    $jt = mb_substr(trim((string)($_POST['job_title'] ?? '')), 0, 120) ?: null; $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 500) ?: null; $me = (int)(current_user()['id'] ?? 0);
    $open = hr_employment_open($pid);
    db()->beginTransaction();
    try {
        if ($ev === 'hire' || $ev === 'rehire') {
            if ($open) throw new RuntimeException(t('hr.emp_already_open'));
            $kind = scalar('SELECT COUNT(*) FROM hr_employments WHERE person_id = ?', [$pid]) ? 'rehire' : 'hire';
            q('INSERT INTO hr_employments (person_id, kind, date_from, contract_type, part_time, contract_end, job_title, note, created_by) VALUES (?,?,?,?,?,?,?,?,?)', [$pid, $kind, $date, $ct, $pt, $ce, $jt, $note, $me]); $id = (int) db()->lastInsertId();
            q('UPDATE hr_people SET hire_date = ?, contract_type = ?, part_time = ?, contract_end = ?, job_title = COALESCE(?, job_title), left_date = NULL, is_active = 1 WHERE id = ?', [$date, $ct, $pt, $ce, $jt, $pid]);
        } elseif ($ev === 'change') {
            if (!$open) throw new RuntimeException(t('hr.emp_not_open'));
            q('INSERT INTO hr_employments (person_id, kind, date_from, contract_type, part_time, contract_end, job_title, note, created_by) VALUES (?,?,?,?,?,?,?,?,?)', [$pid, 'change', $date, $ct, $pt, $ce, $jt, $note, $me]); $id = (int) db()->lastInsertId();
            q('UPDATE hr_employments SET contract_type = ?, part_time = ?, contract_end = ?, job_title = COALESCE(?, job_title) WHERE id = ?', [$ct, $pt, $ce, $jt, (int)$open['id']]);
            q('UPDATE hr_people SET contract_type = ?, part_time = ?, contract_end = ?, job_title = COALESCE(?, job_title) WHERE id = ?', [$ct, $pt, $ce, $jt, $pid]);
        } elseif ($ev === 'end') {
            if (!$open) throw new RuntimeException(t('hr.emp_not_open')); if ($date < $open['date_from']) throw new RuntimeException(t('pl.bad_dates'));
            $reason = in_array($_POST['reason'] ?? '', HR_END_REASONS, true) ? $_POST['reason'] : 'other';
            q('INSERT INTO hr_employments (person_id, kind, date_from, contract_type, part_time, reason, note, created_by) VALUES (?,?,?,?,?,?,?,?)', [$pid, 'end', $date, $open['contract_type'], (int)$open['part_time'], $reason, $note, $me]); $id = (int) db()->lastInsertId();
            q('UPDATE hr_employments SET date_to = ?, reason = ? WHERE id = ?', [$date, $reason, (int)$open['id']]); $hroEnd = $date;   // R97-321: the leaving checklist starts below, once the end is written
            q('UPDATE hr_people SET left_date = ?, is_active = 0, contract_end = NULL WHERE id = ?', [$date, $pid]);
            if (!empty($p['user_id'])) q('UPDATE customer_users SET is_active = 0 WHERE id = ? AND role = ?', [(int)$p['user_id'], 'staff']);   // the portal account closes with the employment (administrators are never touched)
            hr_off_open($pid, $id);                                                                                      // R60-001: release-of-contract procedure
            $relLater = $pid;   // R97-123: released from the portal once the transaction is through
        } else throw new RuntimeException(t('err.notfound'));
        if (function_exists('hr_files_can') && hr_files_can()) hr_docs_store_from_files($pid, $id, (string)($_POST['doc_kind'] ?? ($ev === 'end' ? 'termination' : 'contract')), $note);   // R76-005: administrators cannot file documents
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    if (!empty($relLater)) { try { hr_leaver_release((int)$relLater); } catch (Throwable $e) { error_log('[hr_leaver] ' . $e->getMessage()); } }
    if (!empty($hroEnd) && function_exists('hro_from_end')) hro_from_end($pid, (string)$hroEnd);   // R97-321
    return $id;
}
/** Delete a mistaken event (last one only, HR). */
function hr_employment_delete(int $id): void {
    if (!hr_can() || !hr3_has()) throw new RuntimeException(t('err.noaccess')); $e = one('SELECT * FROM hr_employments WHERE id = ?', [$id]); if (!$e) throw new RuntimeException(t('err.notfound'));
    $last = one('SELECT id FROM hr_employments WHERE person_id = ? ORDER BY date_from DESC, id DESC LIMIT 1', [(int)$e['person_id']]); if ((int)$last['id'] !== $id) throw new RuntimeException(t('hr.emp_not_last'));
    if (scalar('SELECT COUNT(*) FROM hr_docs WHERE employment_id = ?', [$id])) throw new RuntimeException(t('hr.emp_has_docs'));
    if ($e['kind'] === 'end') { q("UPDATE hr_employments SET date_to = NULL, reason = NULL WHERE person_id = ? AND kind IN ('hire','rehire') AND date_to = ?", [(int)$e['person_id'], $e['date_from']]); q('UPDATE hr_people SET left_date = NULL, is_active = 1 WHERE id = ?', [(int)$e['person_id']]); }
    q('DELETE FROM hr_employments WHERE id = ?', [$id]);
    if ($e['kind'] === 'hire' || $e['kind'] === 'rehire') { $prev = one("SELECT * FROM hr_employments WHERE person_id = ? AND kind IN ('hire','rehire') ORDER BY date_from DESC LIMIT 1", [(int)$e['person_id']]); q('UPDATE hr_people SET hire_date = ?, is_active = ?, left_date = ? WHERE id = ?', [$prev['date_from'] ?? null, $prev && !$prev['date_to'] ? 1 : 0, $prev['date_to'] ?? null, (int)$e['person_id']]); }
}

/* ------------------------------------------------------------ documents */
function hr_docs(int $pid): array { return hr3_has() && function_exists('hr_files_can') && hr_files_can() ? all('SELECT d.*, cu.full_name AS by_name FROM hr_docs d LEFT JOIN customer_users cu ON cu.id = d.uploaded_by WHERE d.person_id = ? ORDER BY d.created_at DESC, d.id DESC', [$pid]) : []; }
/** Store every file of $_FILES['doc'] (multiple) for the person / event. */
function hr_docs_store_from_files(int $pid, ?int $empId, string $kind, ?string $note = null): int {
    $f = $_FILES['doc'] ?? null; if (!$f) return 0; $kind = in_array($kind, HR_DOC_KINDS, true) ? $kind : 'other'; $me = (int)(current_user()['id'] ?? 0); $n = 0;
    $names = (array)$f['name']; $tmps = (array)$f['tmp_name']; $errs = (array)$f['error']; $sizes = (array)$f['size'];
    foreach ($names as $i => $name) {
        $er = (int)($errs[$i] ?? UPLOAD_ERR_NO_FILE); if ($er === UPLOAD_ERR_NO_FILE) continue;
        if (in_array($er, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new RuntimeException(t('up.file_big', ['name' => (string)$name, 'max' => up_mb(min(up_limits()['file'], 15 * 1048576))]));   // R76-003
        if ($er !== UPLOAD_ERR_OK || !is_uploaded_file($tmps[$i])) throw new RuntimeException(t('up.file_err', ['name' => (string)$name]));
        if ((int)$sizes[$i] > 15 * 1024 * 1024) throw new RuntimeException(t('up.file_big', ['name' => (string)$name, 'max' => '15']));
        $mime = (string)(mime_content_type($tmps[$i]) ?: ''); $ext = HR_DOC_MIME[$mime] ?? null; $origExt = strtolower(pathinfo((string)$name, PATHINFO_EXTENSION));
        if ($ext === 'docx' && !in_array($origExt, ['docx', 'doc'], true)) $ext = null;   // zip-based: accept only when the original was a Word file
        if (!$ext) throw new RuntimeException(t('hr.doc_type2'));
        $dir = dirname(__DIR__) . '/storage/hr/people/' . $pid; if (!is_dir($dir)) @mkdir($dir, 0700, true);
        $fn = bin2hex(random_bytes(12)) . '.' . $ext; if (!move_uploaded_file($tmps[$i], $dir . '/' . $fn)) throw new RuntimeException(t('hr.doc_fail'));
        q('INSERT INTO hr_docs (person_id, employment_id, kind, name, path, sha, size, note, uploaded_by) VALUES (?,?,?,?,?,?,?,?,?)', [$pid, $empId, $kind, mb_substr((string)$name, 0, 160), 'people/' . $pid . '/' . $fn, hash_file('sha256', $dir . '/' . $fn), (int)$sizes[$i], $note ? mb_substr($note, 0, 200) : null, $me]); $n++;
    }
    if (count($names) >= up_limits()['files']) flash('warn', t('up.truncated', ['max' => up_limits()['files']]));   // R76-003: PHP drops the files beyond max_file_uploads silently
    return $n;
}
function hr_doc_upload_from_post(int $pid): int { if (!hr_can() || !hr3_has() || !hr_files_can()) throw new RuntimeException(t('err.noaccess')); if (!hr_person($pid)) throw new RuntimeException(t('err.notfound')); $emp = (int)($_POST['employment_id'] ?? 0) ?: null; return hr_docs_store_from_files($pid, $emp, (string)($_POST['doc_kind'] ?? 'other'), mb_substr(trim((string)($_POST['note'] ?? '')), 0, 200) ?: null); }
function hr_doc_delete(int $id): void { if (!hr_can() || !hr3_has() || !hr_files_can()) throw new RuntimeException(t('err.noaccess')); $d = one('SELECT * FROM hr_docs WHERE id = ?', [$id]); if (!$d) throw new RuntimeException(t('err.notfound')); $f = dirname(__DIR__) . '/storage/hr/' . $d['path']; $pn = function_exists('hr_person') ? (string)((hr_person((int)$d['person_id'])['name_en'] ?? '') ?: '#' . (int)$d['person_id']) : '#' . (int)$d['person_id']; ft_trash_row('hr_docs', $d, $f, (string)$d['name'], 'HR · ' . $pn); }   // R97-192: to the recycle bin, seen by HR only
/** ?p=hr_pdoc&id= — stream a card document to HR / admins, or to the person himself. */
function hr_pdoc_stream(int $id): void {
    $d = hr3_has() ? one('SELECT d.*, p.user_id FROM hr_docs d JOIN hr_people p ON p.id = d.person_id WHERE d.id = ?', [$id]) : null; $u = current_user(); if (!$d || !$u) { http_response_code(404); exit; }
    if (!((function_exists('hr_files_can') && hr_files_can()) || (int)$d['user_id'] === (int)$u['id'])) { http_response_code(403); exit; }   // R76-005: HR / Owner or the person
    $f = dirname(__DIR__) . '/storage/hr/' . $d['path']; if (!is_file($f)) { http_response_code(404); exit; }
    $ct = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'doc' => 'application/msword'][strtolower(pathinfo($f, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    $inline = in_array($ct, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true);
    header('Content-Type: ' . $ct); header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: default-src 'none'; sandbox"); header('Content-Length: ' . filesize($f)); header('Cache-Control: private, max-age=0');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$d['name']) . '"'); readfile($f); exit;
}

/* ------------------------------------------------------------ warnings for the People tab */
/** Fixed-term contracts ending within $days days and already past. */
function hr_contract_alerts(int $days = 60): array { if (!hr3_has()) return []; return all('SELECT id, name_en, contract_end, DATEDIFF(contract_end, CURDATE()) AS left_days FROM hr_people WHERE is_active = 1 AND contract_end IS NOT NULL AND contract_end <= DATE_ADD(CURDATE(), INTERVAL ? DAY) ORDER BY contract_end', [$days]); }
/** Map a register contract label (Greek or code) to the portal code + part-time flag. */
function hr_contract_from_label(string $v): array {
    $l = mb_strtolower(trim($v)); $pt = (int)(str_contains($l, 'μερική') || str_contains($l, 'part'));
    foreach (['αορίστου' => 'indefinite', 'indefinite' => 'indefinite', 'ορισμένου' => 'fixed', 'fixed' => 'fixed', 'περιτροπ' => 'rotation', 'rotation' => 'rotation', 'εποχ' => 'seasonal', 'seasonal' => 'seasonal', 'δοκιμ' => 'probation', 'probation' => 'probation', 'μαθητ' => 'apprentice', 'apprentice' => 'apprentice', 'πρακτ' => 'internship', 'internship' => 'internship', 'έργου' => 'project', 'project' => 'project'] as $k => $c) if ($l !== '' && str_contains($l, $k)) return [$c, $pt];
    return [$l === '' ? 'indefinite' : 'other', $pt];
}
function hr_marital_from_label(string $v): ?string { $l = mb_strtolower(trim($v)); foreach (['άγαμ' => 'single', 'single' => 'single', 'έγγαμ' => 'married', 'married' => 'married', 'διαζ' => 'divorced', 'divorced' => 'divorced', 'χήρ' => 'widowed', 'widow' => 'widowed', 'συμβίωσ' => 'partnership', 'partner' => 'partnership'] as $k => $c) if ($l !== '' && str_contains($l, $k)) return $c; return null; }

/* ------------------------------------------------------------ HR ↔ employee messages (GAS-CP-R56-002) */
function hr_msg_has(): bool { static $h = null; if ($h === null) { try { $h = hr3_has() && (bool) scalar("SHOW TABLES LIKE 'hr_messages'"); } catch (Throwable $e) { $h = false; } } return $h; }
function hr_messages(int $pid): array { return hr_msg_has() ? all('SELECT m.*, cu.full_name AS from_name FROM hr_messages m LEFT JOIN customer_users cu ON cu.id = m.from_user_id WHERE m.person_id = ? ORDER BY m.created_at, m.id', [$pid]) : []; }
/** Unread messages for the current side: HR counts employee messages, the employee counts HR messages. */
function hr_messages_unread(?int $pid = null): int {
    if (!hr_msg_has()) return 0; $u = current_user(); if (!$u) return 0;
    if (hr_can()) return (int) scalar('SELECT COUNT(*) FROM hr_messages WHERE from_hr = 0 AND seen_at IS NULL' . ($pid ? ' AND person_id = ' . (int)$pid : ''));
    $p = hr_person_of_user((int)$u['id']); return $p ? (int) scalar('SELECT COUNT(*) FROM hr_messages WHERE person_id = ? AND from_hr = 1 AND seen_at IS NULL', [(int)$p['id']]) : 0;
}
function hr_messages_mark_seen(int $pid, ?bool $hrSide = null): void { if (!hr_msg_has()) return; if ($hrSide ?? hr_can()) q('UPDATE hr_messages SET seen_at = NOW() WHERE person_id = ? AND from_hr = 0 AND seen_at IS NULL', [$pid]); else q('UPDATE hr_messages SET seen_at = NOW() WHERE person_id = ? AND from_hr = 1 AND seen_at IS NULL', [$pid]); }
/** POST person_id (HR) or none (employee), body. Visible only to HR / admins and the person. */
function hr_message_send_from_post(): int {
    if (!hr_msg_has()) throw new RuntimeException(t('err.noaccess')); $u = current_user(); if (!$u || !is_staff()) throw new RuntimeException(t('err.noaccess'));
    $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 2000); if ($body === '') throw new RuntimeException(t('hr.msg_need'));
    if (hr_can() && empty($_POST['as_employee'])) { $pid = (int)($_POST['person_id'] ?? 0); $p = hr_person($pid); if (!$p) throw new RuntimeException(t('err.notfound')); $fromHr = 1; }   // R72-002: as_employee = my own thread even when I hold the HR role (the apps)
    else { $p = hr_person_of_user((int)$u['id']); if (!$p) throw new RuntimeException(t('hr.no_person')); $pid = (int)$p['id']; $fromHr = 0; }
    q('INSERT INTO hr_messages (person_id, from_user_id, from_hr, body) VALUES (?,?,?,?)', [$pid, (int)$u['id'], $fromHr, $body]); $id = (int) db()->lastInsertId();
    if (function_exists('nf_push')) {
        $to = $fromHr ? array_filter([(int)($p['user_id'] ?? 0)]) : hr_hr_user_ids(); $to = array_values(array_unique(array_filter(array_map('intval', $to), fn($x) => $x !== (int)$u['id'])));
        if ($to) nf_push($to, 'hrm:new', 'hrm:' . $pid, t('hr.nf_msg') . ' — ' . ($fromHr ? 'HR' : $p['name_en']), mb_substr($body, 0, 140), $fromHr ? url('my_leave') . '#hr-msg' : url('hr_messages', ['pid' => $pid]) . '#hr-msg', (int)$u['id'], $u['full_name'] ?? null);   // R97-245: HR lands in the message pool, on the conversation
    }
    return $id;
}
/* R97-245: the pool of HR messages — one row per employee with a conversation; «to answer» = the employee wrote last and HR has neither answered nor closed it */
function hr_msg_done_has(): bool { static $h = null; if ($h === null) { try { $h = hr_msg_has() && (bool) scalar("SHOW COLUMNS FROM hr_messages LIKE 'done_at'"); } catch (Throwable $e) { $h = false; } } return $h; }
function hr_message_threads(): array {
    if (!hr_msg_has() || !hr_can()) return []; $done = hr_msg_done_has() ? 'm.done_at IS NULL' : '1 = 1';
    $rows = all("SELECT m.person_id, p.name_en, p.name_el, p.is_active, MAX(m.created_at) AS last_at, COUNT(*) AS n, SUM(CASE WHEN m.from_hr = 0 AND m.seen_at IS NULL THEN 1 ELSE 0 END) AS unread, MAX(CASE WHEN m.from_hr = 1 THEN m.id ELSE 0 END) AS last_hr, MAX(CASE WHEN m.from_hr = 0 AND $done THEN m.id ELSE 0 END) AS last_emp_open, MAX(m.id) AS last_id FROM hr_messages m JOIN hr_people p ON p.id = m.person_id GROUP BY m.person_id, p.name_en, p.name_el, p.is_active");
    if (!$rows) return []; $last = []; foreach (all('SELECT id, body, from_hr FROM hr_messages WHERE id IN (' . implode(',', array_map(fn($r) => (int)$r['last_id'], $rows)) . ')') as $m) $last[(int)$m['id']] = $m;
    foreach ($rows as &$r) { $r['unread'] = (int)$r['unread']; $r['wait'] = (int)$r['last_emp_open'] > (int)$r['last_hr']; $r['open'] = hr_msg_done_has() ? (int)$r['last_emp_open'] > 0 : $r['wait'];   /* R97-266: open until HR presses Done; wait = still to answer */ $l = $last[(int)$r['last_id']] ?? null; $r['last_body'] = $l ? (string)$l['body'] : ''; $r['last_from_hr'] = $l ? (bool)$l['from_hr'] : false; } unset($r);
    usort($rows, fn($a, $b) => [$b['unread'] > 0, $b['wait'], $b['open'], $b['last_at']] <=> [$a['unread'] > 0, $a['wait'], $a['open'], $a['last_at']]);
    return $rows;
}
function hr_messages_waiting(): int { return count(array_filter(hr_message_threads(), fn($r) => $r['wait'])); }
/** R97-266: is something of this employee still open with HR (an employee message not yet marked Done)? */
function hr_message_open(int $pid): bool { return hr_msg_done_has() && (bool) scalar('SELECT COUNT(*) FROM hr_messages WHERE person_id = ? AND from_hr = 0 AND done_at IS NULL', [$pid]); }
/** HR: Done — the request is handled. It leaves the open list, a closing line is written in the conversation in the language of the employee and the employee is notified (R97-266). */
function hr_message_done(int $pid, string $note = ''): void {
    if (!hr_can() || !hr_msg_done_has()) throw new RuntimeException(t('err.noaccess')); $p = hr_person($pid); if (!$p) throw new RuntimeException(t('err.notfound')); $u = current_user();
    if (!q('UPDATE hr_messages SET done_at = NOW(), seen_at = COALESCE(seen_at, NOW()) WHERE person_id = ? AND from_hr = 0 AND done_at IS NULL', [$pid])->rowCount()) return;
    $lc = 'en'; try { $l = (string) scalar('SELECT locale FROM customer_users WHERE id = ?', [(int)($p['user_id'] ?? 0)]); if (locale_valid($l)) $lc = $l; } catch (Throwable $e) {}
    $line = lang_table($lc)['hr.msg_done_line'] ?? lang_table(DEFAULT_LOCALE)['hr.msg_done_line'] ?? 'Done'; $note = mb_substr(trim($note), 0, 500); $body = '✔ ' . $line . ($note !== '' ? "\n" . $note : '');
    q('INSERT INTO hr_messages (person_id, from_user_id, from_hr, body) VALUES (?,?,1,?)', [$pid, (int)$u['id'], $body]);
    if (function_exists('nf_push') && !empty($p['user_id']) && (int)$p['user_id'] !== (int)$u['id']) nf_push([(int)$p['user_id']], 'hrm:new', 'hrm:' . $pid, t('hr.nf_msg') . ' — HR', mb_substr($body, 0, 140), url('my_leave') . '#hr-msg', (int)$u['id'], $u['full_name'] ?? null);
}
/** The message thread card (same markup for the employee card and My leave). */
function hr_messages_card(int $pid, bool $hrSide, string $back = ''): string {
    $msgs = hr_messages($pid); hr_messages_mark_seen($pid, $hrSide); $h = '<div class="card" id="hr-msg"><h2>💬 ' . tt('hr.msg_title') . '</h2><p class="hint">' . tt($hrSide ? 'hr.msg_hint_hr' : 'hr.msg_hint_emp') . '</p>';
    if (!$msgs) $h .= '<p class="hint">' . tt('hr.msg_none') . '</p>'; else { $h .= '<div class="hr-thread">'; foreach ($msgs as $m) $h .= '<div class="hr-m' . ($m['from_hr'] ? ' is-hr' : '') . '"><div class="hr-m-head"><b>' . e($m['from_name'] ?? ($m['from_hr'] ? 'HR' : '')) . '</b>' . ($m['from_hr'] ? ' <span class="hint">HR</span>' : '') . ' <span class="hint">' . e(fmt_datetime($m['created_at'])) . ($m['seen_at'] ? ' · ✔ ' . tt('hr.msg_seen') : '') . '</span></div><div class="hr-m-body">' . nl2br(e($m['body'])) . '</div></div>'; $h .= '</div>'; }
    $h .= '<form method="post" action="' . ($hrSide ? ($back === 'pool' ? url('hr_messages', ['pid' => $pid]) : url('hr_person', ['id' => $pid])) : url('my_leave')) . '#hr-msg" data-lock>' . csrf_field() . '<input type="hidden" name="action" value="hr_msg_send"><input type="hidden" name="person_id" value="' . $pid . '">' . ($back === 'pool' ? '<input type="hidden" name="back" value="pool">' : '') . ($hrSide ? '' : '<input type="hidden" name="as_employee" value="1">') . '<div class="field"><textarea name="body" rows="3" maxlength="2000" required data-plain placeholder="' . tt('hr.msg_ph') . '"></textarea></div><div class="btn-row"><button class="btn btn--gold btn--sm" type="submit">' . tt('hr.msg_send') . '</button></div></form>';
    if ($hrSide && hr_message_open($pid)) $h .= '<form method="post" action="' . url('hr_messages') . '" data-lock style="margin-top:12px;padding-top:10px;border-top:1px solid rgba(31,58,95,.15);display:flex;gap:8px;flex-wrap:wrap;align-items:center;">' . csrf_field() . '<input type="hidden" name="action" value="hr_msg_done"><input type="hidden" name="person_id" value="' . $pid . '"><input type="hidden" name="back" value="' . ($back === 'pool' ? 'pool' : 'card') . '"><input name="note" maxlength="500" placeholder="' . tt('hr.msg_done_note_ph') . '" style="flex:1;min-width:200px;"><button class="btn btn--gold btn--sm" type="submit">✔ ' . tt('hr.msg_done') . '</button><span class="hint" style="flex-basis:100%;">' . tt('hr.msg_done_hint') . '</span></form>';   // R97-266
    elseif (!$hrSide && $msgs) $h .= '<p class="hint" style="margin-top:8px;">' . (hr_message_open($pid) ? '🟡 ' . tt('hr.msg_emp_open') : '✔ ' . tt('hr.msg_emp_closed')) . '</p>';
    $h .= '</div>';
    return $h;
}

/* ------------------------------------------------------------ release of a contract — off-boarding procedure (GAS-CP-R60-001) */
/** Checklist items per jurisdiction; the key is the language key suffix hr.off_<key>. */
const HR_OFFBOARD_GR = ['notice', 'ergani', 'settlement', 'leave_payout', 'certificate', 'property', 'accounts', 'handover', 'projects', 'exit_interview', 'file'];
const HR_OFFBOARD_IT = ['notice', 'unilav', 'tfr', 'leave_payout', 'cu', 'property', 'accounts', 'handover', 'projects', 'exit_interview', 'file'];
function hr_off_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'hr_offboarding'"); } catch (Throwable $e) { $h = false; } } return $h; }
function hr_off_items(array $p): array { return (function_exists('hr_jurisdiction') ? hr_jurisdiction($p) : 'GR') === 'IT' ? HR_OFFBOARD_IT : HR_OFFBOARD_GR; }
/** Open the procedure for an "end" event: one row per item of the person's jurisdiction. */
function hr_off_open(int $pid, int $empId): void {
    if (!hr_off_has()) return; $p = hr_person($pid); if (!$p) return;
    foreach (hr_off_items($p) as $i => $k) q('INSERT IGNORE INTO hr_offboarding (person_id, employment_id, item_key, sort_order) VALUES (?,?,?,?)', [$pid, $empId, $k, $i]);
}
function hr_off_list(int $empId): array { return hr_off_has() ? all('SELECT o.*, cu.full_name AS by_name FROM hr_offboarding o LEFT JOIN customer_users cu ON cu.id = o.done_by WHERE o.employment_id = ? ORDER BY o.sort_order', [$empId]) : []; }
function hr_off_progress(int $empId): array { $rows = hr_off_list($empId); $d = count(array_filter($rows, fn($r) => $r['done'])); return ['done' => $d, 'total' => count($rows), 'complete' => $rows && $d === count($rows)]; }
/** HR ticks / unticks items; a note per item; when the last item is done the release is logged on the card. */
function hr_off_save_from_post(int $pid): void {
    if (!hr_can() || !hr_off_has()) throw new RuntimeException(t('err.noaccess')); $empId = (int)($_POST['employment_id'] ?? 0); $me = (int)(current_user()['id'] ?? 0);
    if (!scalar('SELECT COUNT(*) FROM hr_employments WHERE id = ? AND person_id = ? AND kind = ?', [$empId, $pid, 'end'])) throw new RuntimeException(t('err.notfound'));
    $before = hr_off_progress($empId);
    foreach (hr_off_list($empId) as $r) {
        $done = !empty($_POST['done'][$r['item_key']]); $note = mb_substr(trim((string)($_POST['onote'][$r['item_key']] ?? '')), 0, 300) ?: null;
        if ($done !== (bool)$r['done']) { q('UPDATE hr_offboarding SET done = ?, done_by = ?, done_at = ?, note = ? WHERE id = ?', [(int)$done, $done ? $me : null, $done ? date('Y-m-d H:i:s') : null, $note, (int)$r['id']]); if (function_exists('hr_audit')) hr_audit($pid, 'employment', t('hr.off_title') . ' · ' . t('hr.off_' . $r['item_key']), $r['done'] ? '✔' : '—', $done ? '✔' : '—', $note); }
        elseif ($note !== $r['note']) q('UPDATE hr_offboarding SET note = ? WHERE id = ?', [$note, (int)$r['id']]);
    }
    $after = hr_off_progress($empId);
    if ($after['complete'] && !$before['complete'] && function_exists('hr_audit')) hr_audit($pid, 'employment', t('hr.off_title'), null, t('hr.off_released'), null);
}
/** Open procedures across the company (HR dashboard). */
function hr_off_pending(): array {
    if (!hr_off_has()) return [];
    return all("SELECT p.id, p.name_en, e.id AS employment_id, e.date_from AS end_date, e.reason, SUM(o.done) AS done, COUNT(*) AS total FROM hr_offboarding o JOIN hr_employments e ON e.id = o.employment_id JOIN hr_people p ON p.id = o.person_id GROUP BY p.id, p.name_en, e.id, e.date_from, e.reason HAVING done < total ORDER BY e.date_from DESC");
}

/* ------------------------------------------------------------ R97-123 — a person whose employment has ended is out, whatever was saved afterwards */
/** The employment periods decide: true when the person has a closed hire / rehire period, no open one, and the end date has come. */
function hr_employment_ended(int $pid): ?string {
    if (!hr3_has()) return null;
    if (scalar("SELECT 1 FROM hr_employments WHERE person_id = ? AND kind IN ('hire','rehire') AND date_to IS NULL LIMIT 1", [$pid])) return null;
    $d = scalar("SELECT MAX(date_to) FROM hr_employments WHERE person_id = ? AND kind IN ('hire','rehire') AND date_to IS NOT NULL", [$pid]);
    return $d && (string)$d <= date('Y-m-d') ? (string)$d : null;
}
/** Put right every card that says "employed" although the employment has ended (an Excel update or a card save used to switch such a person back on).
 *  Returns the ids set to "left". Called once a day, after an import and after a card save; needs no rights of its own. */
function hr_leavers_reconcile(?int $personId = null): array {
    if (!hr3_has()) return [];
    $rows = all("SELECT p.id, p.name_en, (SELECT MAX(e.date_to) FROM hr_employments e WHERE e.person_id = p.id AND e.kind IN ('hire','rehire')) AS ended
                   FROM hr_people p
                  WHERE p.is_active = 1" . ($personId ? ' AND p.id = ' . (int)$personId : '') . "
                    AND EXISTS (SELECT 1 FROM hr_employments e WHERE e.person_id = p.id AND e.kind IN ('hire','rehire') AND e.date_to IS NOT NULL)
                    AND NOT EXISTS (SELECT 1 FROM hr_employments e WHERE e.person_id = p.id AND e.kind IN ('hire','rehire') AND e.date_to IS NULL)
                 HAVING ended <= CURDATE()");
    $ids = [];
    foreach ($rows as $r) {
        q('UPDATE hr_people SET is_active = 0, left_date = COALESCE(left_date, ?), contract_end = NULL WHERE id = ?', [$r['ended'], (int)$r['id']]);
        if (function_exists('hr_audit')) { try { hr_audit((int)$r['id'], 'employment', 'is_active', '1', '0', 'employment ended ' . $r['ended'] . ' — card corrected by the portal'); } catch (Throwable $e) {} }
        $ids[] = (int)$r['id'];
    }
    foreach ($ids as $pid) { try { hr_leaver_release($pid); } catch (Throwable $e) { error_log('[hr_leaver] ' . $e->getMessage()); } }
    if ($ids) { error_log('[hr_leavers] ' . count($ids) . ' card(s) set to left from the employment periods'); if (function_exists('cache_bump_later')) cache_bump_later('hr'); }
    return $ids;
}
/** What the portal takes away by itself when a person has left: the staff account, the sessions and app sign-ins, the planning and the leave requests
 *  after the last day, the QHSE / ISMS team lists. Things that need a successor are not touched here — hr_leaver_holds() lists them. Returns what was done. */
function hr_leaver_release(int $pid): array {
    $p = one('SELECT id, user_id, left_date, is_active FROM hr_people WHERE id = ?', [$pid]); if (!$p || $p['is_active']) return [];
    $uid = (int)($p['user_id'] ?? 0); $left = (string)($p['left_date'] ?: date('Y-m-d')); $done = [];
    if ($uid) {
        $n = q("UPDATE customer_users SET is_active = 0 WHERE id = ? AND role = 'staff' AND is_active = 1", [$uid])->rowCount(); if ($n) $done['account'] = 1;
        if (function_exists('sec_revoke_all')) { try { sec_revoke_all($uid); } catch (Throwable $e) {} }
        if (function_exists('ct_leavers_to_ceo')) { try { ct_leavers_to_ceo(); } catch (Throwable $e) { error_log('[ct leavers] ' . $e->getMessage()); } }   // R97-466
        try { $n = q("DELETE FROM plan_entries WHERE user_id = ? AND plan_date > ?", [$uid, $left])->rowCount(); if ($n) $done['planning'] = $n; } catch (Throwable $e) {}
        foreach (['qh_team', 'ism_team', 'ism_mteam'] as $k) { try { $v = json_decode((string) cp_setting($k, '[]'), true); if (is_array($v) && in_array($uid, array_map('intval', $v), true)) { cp_setting_set($k, json_encode(array_values(array_diff(array_map('intval', $v), [$uid])))); $done['teams'] = ($done['teams'] ?? 0) + 1; } } catch (Throwable $e) {} }
    }
    try { $n = q("UPDATE hr_requests SET status = 'cancelled' WHERE person_id = ? AND status IN ('pending_pd','pending_mgr','pending_hr') AND date_from > ?", [$pid, $left])->rowCount(); if ($n) $done['requests'] = $n; } catch (Throwable $e) {}
    if ($done && function_exists('hr_audit')) { try { hr_audit($pid, 'employment', 'release', null, json_encode($done), 'released from the portal after leaving'); } catch (Throwable $e) {} }
    return $done;
}
/** What a person who left still holds and somebody has to take over: [[label, number, url], …]. Empty = nothing left. */
function hr_leaver_holds(array $p): array {
    $uid = (int)($p['user_id'] ?? 0); $o = [];
    if (function_exists('hre_with_count') && ($eqn = hre_with_count((int)$p['id']))) $o[] = [t('hr.lv_equip'), $eqn, url('hr_person', ['id' => (int)$p['id'], 'tab' => 'eq'])];   // R97-124: equipment still in the name of the person
    if (!$uid) return $o;
    $add = function (string $k, string $sql, array $a, string $url) use (&$o) { try { $n = (int) scalar($sql, $a); if ($n) $o[] = [t('hr.lv_' . $k), $n, $url]; } catch (Throwable $e) {} };
    $add('admin', "SELECT COUNT(*) FROM customer_users WHERE id = ? AND is_active = 1", [$uid], url('admin_users', ['q' => (string)($p['account_name'] ?? '')]));
    $add('disc', 'SELECT COUNT(*) FROM disciplines WHERE manager_user_id = ? AND is_active = 1', [$uid], url('admin_hr', ['tab' => 'people']));
    $add('mgr', 'SELECT COUNT(*) FROM customer_users WHERE manager_user_id = ? AND is_active = 1', [$uid], url('admin_users'));
    $add('pm', "SELECT COUNT(*) FROM projects WHERE pm_user_id = ? AND status NOT IN ('closed','cancelled','lost')", [$uid], url('projects'));
    $add('tasks', "SELECT COUNT(*) FROM tasks WHERE assignee_id = ? AND status = 'open'", [$uid], url('tasks'));
    $add('vac', "SELECT COUNT(*) FROM rc_vacancies WHERE hiring_manager_id = ? AND status IN ('draft','open')", [$uid], url('rcr_dashboard'));
    return $o;
}
/** All who left and still hold something (HR dashboard, daily health report). */
function hr_leavers_holding(): array {
    if (!hr2_has()) return []; $o = []; $eq = []; if (function_exists('hre_has') && hre_has()) { try { $eq = array_flip(array_column(all("SELECT DISTINCT person_id FROM hr_eq_items WHERE status IN ('pending','held','missing')"), 'person_id')); } catch (Throwable $e) {} }
    foreach (hr_people(false) as $p) { if ($p['is_active'] || (empty($p['user_id']) && !isset($eq[(int)$p['id']]))) continue; $h = hr_leaver_holds($p); if ($h) $o[] = ['p' => $p, 'holds' => $h]; }
    return $o;
}

/* ------------------------------------------------------------ R97-093 — people who are no longer in the company do not stand in the lists of personnel */
/** Portal accounts that are still open although the HR card of the person is not active (left, or Active unticked). */
function hr_gone_accounts(): array {
    static $c = null; if ($c !== null) return $c; if (!hr2_has()) return $c = [];
    try { $c = all("SELECT cu.id, cu.full_name, cu.role, p.id AS person_id, " . (hr3_has() ? 'p.left_date' : 'NULL AS left_date') . " FROM hr_people p JOIN customer_users cu ON cu.id = p.user_id WHERE p.is_active = 0 AND cu.is_active = 1 AND cu.role IN ('staff','admin') ORDER BY cu.full_name"); } catch (Throwable $e) { error_log('[hr_gone] ' . $e->getMessage()); $c = []; }
    return $c;
}
function hr_gone_ids(): array { return array_map(fn($r) => (int)$r['id'], hr_gone_accounts()); }
/** Take the people who left out of a list of accounts (rows with an id). */
function hr_here(array $rows, string $key = 'id'): array { $g = hr_gone_ids(); return $g ? array_values(array_filter($rows, fn($r) => !in_array((int)$r[$key], $g, true))) : $rows; }
/** Close the staff accounts of people who are not active (administrator accounts are never closed by the portal — they are listed for a decision). Returns how many were closed. */
function hr_gone_close(?int $personId = null): int {
    if (!$personId && !(is_cp_admin() || (function_exists('hr_can') && hr_can()))) throw new RuntimeException(t('err.noaccess')); if (!hr2_has()) return 0;
    return q("UPDATE customer_users cu JOIN hr_people p ON p.user_id = cu.id SET cu.is_active = 0 WHERE p.is_active = 0 AND cu.is_active = 1 AND cu.role = 'staff'" . ($personId ? ' AND p.id = ' . (int)$personId : ''))->rowCount();
}
