<?php
declare(strict_types=1);
/**
 * Vessel documents — every file the portal holds for a vessel, across all its projects, grouped the way the
 * project archive groups them (file-kind archive tab) plus ticket attachments and delivery notes.   GAS-CP-R93-005
 * Customers see external files of their own vessel only; staff see everything (archived files on request).
 */

const VD_GROUPS = ['vessel-papers', /* R97-431 */ 'reports', 'service-reports', 'inspections', 'drawings', 'owner-approvals', 'class', 'tests', 'weekly-notes', 'offers', 'files', 'tickets', 'delivery-notes'];

function vd_group_label(string $g): string {
    return match ($g) { 'vessel-papers' => t('vd.g_papers'), 'offers' => t('vd.g_offers'), 'tickets' => t('vd.g_tickets'), 'delivery-notes' => t('vd.g_delivery_notes'), default => t('fkc.tab_' . str_replace('-', '_', $g)) };
}
function vd_group_icon(string $g): string {
    return ['vessel-papers' => '📜', 'reports' => '📑', 'service-reports' => '🛠', 'inspections' => '🔍', 'drawings' => '📐', 'owner-approvals' => '✍', 'class' => '⚓', 'tests' => '🧪', 'weekly-notes' => '🗓', 'offers' => '💶', 'files' => '📁', 'tickets' => '🎫', 'delivery-notes' => '📦'][$g] ?? '📁';
}
function vd_group_of_kind(string $kind): string {
    if ($kind === 'offer') return 'offers';
    if ($kind === 'ga') return 'drawings';
    $t = function_exists('fk_tab') ? fk_tab($kind) : 'files';
    return in_array($t, VD_GROUPS, true) ? $t : 'files';
}

/**
 * Collect. $f: project (int), group, q, year.
 * Returns ['items' => [...], 'groups' => [group => count], 'years' => [...], 'projects' => [...]].
 */
function vd_collect(int $vesselId, bool $staff, array $f = []): array {
    $items = [];
    $vis = $staff ? '1 = 1' : "f.visibility = 'external'";
    $pw = ''; $pa = [$vesselId];
    if (!empty($f['project'])) { $pw = ' AND p.id = ?'; $pa[] = (int)$f['project']; }
    // 1. project files (includes generated report PDFs, FSR / ISR documents, offer PDFs, drawings, test reports, photos)
    $rows = all("SELECT f.id, f.kind, f.title, f.doc_no, f.revision, f.original_name, f.mime_type, f.size_bytes, f.visibility, f.archived_at, f.created_at, f.fsr_id, f.isr_id, f.offer_id, f.note_id,
                        p.id AS project_id, p.project_code, p.name AS project_name, sp.code AS sub_code, sp.name AS sub_name, cu.full_name AS by_name
                 FROM sp_files f JOIN projects p ON p.id = f.project_id LEFT JOIN subprojects sp ON sp.id = f.subproject_id LEFT JOIN customer_users cu ON cu.id = f.uploaded_by
                 WHERE p.vessel_id = ? AND $vis $pw ORDER BY f.created_at DESC", $pa);
    foreach ($rows as $r) {
        if (!$staff && in_array($r['kind'], ['fsr_sign'], true)) continue;
        $items[] = ['group' => vd_group_of_kind((string)$r['kind']), 'kind' => fk_label((string)$r['kind']), 'title' => (string)($r['title'] ?: $r['original_name']), 'file' => (string)$r['original_name'],
            'doc_no' => trim((string)$r['doc_no'] . ($r['revision'] !== null && $r['revision'] !== '' ? ' ' . (preg_match('/^R/i', (string)$r['revision']) ? $r['revision'] : 'R' . $r['revision']) : '')), 'size' => (int)$r['size_bytes'], 'date' => (string)$r['created_at'],
            'project' => (string)($r['project_code'] ?: $r['project_name']), 'project_id' => (int)$r['project_id'], 'sub' => trim((string)$r['sub_code'] . ' ' . (string)$r['sub_name']), 'by' => (string)($r['by_name'] ?? ''),
            'url' => url('file', ['id' => $r['id']]), 'visibility' => (string)$r['visibility'], 'archived' => false,
            'ctx' => $r['fsr_id'] ? url('fsr', ['id' => $r['fsr_id']]) : ($r['isr_id'] ? url('isr', ['id' => $r['isr_id']]) : ($r['offer_id'] ? url('offer', ['id' => $r['offer_id']]) : ''))];
    }
    // 2. ticket attachments
    $tw = $staff ? '' : " AND t.customer_id = " . (int)(current_user()['customer_id'] ?? 0);
    $rows = all("SELECT tf.id, tf.original_name, tf.mime_type, tf.size_bytes, tf.created_at, tf.uploaded_name, t.id AS tid, t.ticket_no, t.title, p.project_code, p.id AS project_id
                 FROM ticket_files tf JOIN tickets t ON t.id = tf.ticket_id LEFT JOIN projects p ON p.id = t.project_id
                 WHERE t.vessel_id = ? $tw " . ($pw ? str_replace('p.id', 'p.id', $pw) : '') . " ORDER BY tf.created_at DESC", $pa);
    foreach ($rows as $r) $items[] = ['group' => 'tickets', 'kind' => t('vd.k_ticket_file'), 'title' => (string)$r['original_name'], 'file' => (string)$r['original_name'], 'doc_no' => (string)$r['ticket_no'], 'size' => (int)$r['size_bytes'], 'date' => (string)$r['created_at'],
        'project' => (string)($r['project_code'] ?? ''), 'project_id' => (int)($r['project_id'] ?? 0), 'sub' => (string)$r['title'], 'by' => (string)$r['uploaded_name'], 'url' => url('tfile', ['id' => $r['id']]), 'visibility' => 'external', 'archived' => false, 'ctx' => url('ticket', ['id' => $r['tid']])];
    // 3. delivery notes (staff)
    if ($staff && function_exists('dn_can') && dn_can()) {
        $rows = all("SELECT d.id, d.dn_no, d.kind, d.issued_at, d.user_name, d.created_at, p.project_code, p.id AS project_id, sp.code AS sub_code FROM inv_delivery_notes d LEFT JOIN projects p ON p.id = d.project_id LEFT JOIN subprojects sp ON sp.id = d.subproject_id
                     WHERE (d.vessel_id = ? OR p.vessel_id = ?) AND d.status <> 'cancelled' $pw ORDER BY d.created_at DESC", array_merge([$vesselId], $pa));
        foreach ($rows as $r) $items[] = ['group' => 'delivery-notes', 'kind' => t('vd.k_dn'), 'title' => (string)$r['dn_no'], 'file' => $r['dn_no'] . '.pdf', 'doc_no' => (string)$r['dn_no'], 'size' => 0, 'date' => (string)($r['issued_at'] ?: $r['created_at']),
            'project' => (string)($r['project_code'] ?? ''), 'project_id' => (int)($r['project_id'] ?? 0), 'sub' => (string)($r['sub_code'] ?? ''), 'by' => (string)$r['user_name'], 'url' => url('delivery_note', ['id' => $r['id'], 'format' => 'pdf']), 'visibility' => 'internal', 'archived' => false, 'ctx' => url('delivery_note', ['id' => $r['id']])];
    }
    // 4. R97-431 — the papers of the vessel itself (registry, class certificate …), uploaded on this page; not tied to a project
    if (vd_docs_has() && empty($f['project'])) {
        $today = date('Y-m-d'); $soon = date('Y-m-d', strtotime('+' . VD_SOON_DAYS . ' days'));
        foreach (all('SELECT * FROM vessel_docs WHERE vessel_id = ?' . ($staff ? '' : " AND visibility = 'external'") . ' ORDER BY id DESC', [$vesselId]) as $r) {
            $exp = (string)($r['expires_on'] ?? ''); $kind = in_array($r['kind'], VD_KINDS, true) ? (string)$r['kind'] : 'other';
            $items[] = ['group' => 'vessel-papers', 'kind' => t('vd.k_' . $kind), 'title' => (string)$r['title'], 'file' => (string)$r['original_name'], 'doc_no' => (string)($r['doc_no'] ?? ''), 'size' => (int)$r['size_bytes'], 'date' => (string)($r['issued_on'] ?: $r['created_at']),
                'project' => '', 'project_id' => 0, 'sub' => (string)($r['note'] ?? ''), 'by' => (string)($r['uploaded_name'] ?? ''), 'url' => url('vessel', ['id' => $vesselId, 'vdoc' => (int)$r['id']]), 'visibility' => $r['visibility'] === 'external' ? 'external' : 'internal', 'archived' => false, 'ctx' => '',
                'vdoc' => (int)$r['id'], 'expires' => $exp, 'exp_state' => $exp === '' ? '' : ($exp < $today ? 'expired' : ($exp <= $soon ? 'soon' : 'valid'))];
        }
    }
    // filters
    $q = mb_strtolower(trim((string)($f['q'] ?? '')));
    if ($q !== '') $items = array_values(array_filter($items, fn($i) => str_contains(mb_strtolower($i['title'] . ' ' . $i['file'] . ' ' . $i['doc_no'] . ' ' . $i['kind'] . ' ' . $i['sub'] . ' ' . $i['project']), $q)));
    if (!empty($f['year'])) $items = array_values(array_filter($items, fn($i) => substr($i['date'], 0, 4) === (string)$f['year']));
    $groups = array_fill_keys(VD_GROUPS, 0); $years = [];
    foreach ($items as $i) { $groups[$i['group']]++; $y = substr($i['date'], 0, 4); $years[$y] = ($years[$y] ?? 0) + 1; }
    krsort($years);
    if (!empty($f['group'])) $items = array_values(array_filter($items, fn($i) => $i['group'] === $f['group']));
    usort($items, fn($a, $b) => strcmp($b['date'], $a['date']));
    return ['items' => $items, 'groups' => array_filter($groups), 'years' => $years, 'total' => array_sum($groups)];
}


/* ------------------------------------------------------------ R97-431 — papers of the vessel itself, uploaded on Vessel › Documents */
const VD_KINDS = ['registry', 'class', 'statutory', 'tonnage', 'insurance', 'radio', 'survey', 'other'];
const VD_EXT = ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'xlsx'];
const VD_MAX_FILE = 26214400;   // 25 MB
const VD_MAX_PER_VESSEL = 300;
const VD_SOON_DAYS = 60;
function vd_docs_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'vessel_docs'"); } catch (Throwable $e) { $h = false; } } return $h; }
function vd_dir(): string { $d = dirname(__DIR__) . '/storage/vessel_docs'; if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }
/** Staff may add and remove papers of a vessel they can open — the same people who may edit the vessel. */
function vd_can_edit(): bool { return is_staff() && !(function_exists('staff_view') && !staff_view()); }
function vd_date($v): ?string { $v = is_string($v) ? trim($v) : ''; if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return null; return ($v < '1950-01-01' || $v > '2100-12-31') ? null : $v; }
function vd_text($v, int $max): ?string { if (!is_string($v)) return null; $v = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v) ?? ''); return $v === '' ? null : mb_substr($v, 0, $max); }
/** The content must be what the ending says: a renamed file is refused. */
function vd_file_ok(string $path, string $ext): bool {
    $h = (string) @file_get_contents($path, false, null, 0, 8);
    return match ($ext) { 'pdf' => str_starts_with($h, '%PDF-'), 'png' => str_starts_with($h, "\x89PNG\r\n\x1a\n"), 'jpg', 'jpeg' => str_starts_with($h, "\xFF\xD8\xFF"), 'docx', 'xlsx' => str_starts_with($h, "PK\x03\x04"), default => false };
}
/** POST vdoc_add: one paper of the vessel. Returns the vessel id. */
function vd_doc_add_from_post(): int {
    if (!vd_can_edit()) throw new RuntimeException(t('err.noaccess')); if (!vd_docs_has()) throw new RuntimeException(t('vd.need_db'));
    $vid = (int)(is_scalar($_POST['vessel_id'] ?? null) ? $_POST['vessel_id'] : 0); if (!$vid || !vessel_history($vid)) throw new RuntimeException(t('err.notfound'));
    $kind = in_array($_POST['kind'] ?? '', VD_KINDS, true) ? (string)$_POST['kind'] : ''; if ($kind === '') throw new RuntimeException(t('vd.e_kind'));
    $up = $_FILES['file'] ?? null; if (!is_array($up) || is_array($up['name'] ?? null) || ($up['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$up['tmp_name'])) throw new RuntimeException(t('vd.e_file'));
    $ext = strtolower(pathinfo((string)$up['name'], PATHINFO_EXTENSION)); $size = (int) @filesize((string)$up['tmp_name']);
    if ($size <= 0 || $size > VD_MAX_FILE || !in_array($ext, VD_EXT, true) || !vd_file_ok((string)$up['tmp_name'], $ext)) throw new RuntimeException(t('vd.e_file'));
    if ((int) scalar('SELECT COUNT(*) FROM vessel_docs WHERE vessel_id = ?', [$vid]) >= VD_MAX_PER_VESSEL) throw new RuntimeException(t('vd.e_many', ['n' => VD_MAX_PER_VESSEL]));
    $iss = vd_date($_POST['issued_on'] ?? ''); $exp = vd_date($_POST['expires_on'] ?? ''); if ($iss && $exp && $exp < $iss) throw new RuntimeException(t('vd.e_dates'));
    $name = mb_substr(preg_replace('/[^\p{L}\p{N} ._()\-]+/u', '_', basename((string)$up['name'])) ?? 'file.' . $ext, 0, 190); $title = vd_text($_POST['title'] ?? null, 190) ?? t('vd.k_' . $kind);
    $stored = bin2hex(random_bytes(16)) . '.' . $ext; $abs = vd_dir() . '/' . $stored; if (!@move_uploaded_file((string)$up['tmp_name'], $abs)) throw new RuntimeException(t('vd.e_file'));
    $u = current_user(); $mime = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'][$ext];
    try { q('INSERT INTO vessel_docs (vessel_id, kind, title, doc_no, issued_on, expires_on, visibility, note, stored_name, original_name, mime_type, size_bytes, sha256, uploaded_by, uploaded_name) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$vid, $kind, $title, vd_text($_POST['doc_no'] ?? null, 80), $iss, $exp, ($_POST['visibility'] ?? '') === 'external' ? 'external' : 'internal', vd_text($_POST['note'] ?? null, 255), $stored, $name, $mime, $size, (string) hash_file('sha256', $abs), (int)($u['id'] ?? 0) ?: null, mb_substr((string)($u['full_name'] ?? ''), 0, 120)]); }
    catch (Throwable $e) { @unlink($abs); throw $e; }
    return $vid;
}
/** POST vdoc_del: to the recycle bin. Returns the vessel id. */
function vd_doc_del_from_post(): int {
    if (!vd_can_edit()) throw new RuntimeException(t('err.noaccess')); if (!vd_docs_has()) throw new RuntimeException(t('vd.need_db'));
    $r = one('SELECT * FROM vessel_docs WHERE id = ?', [(int)(is_scalar($_POST['id'] ?? null) ? $_POST['id'] : 0)]); if (!$r || !vessel_history((int)$r['vessel_id'])) throw new RuntimeException(t('err.notfound'));
    $abs = vd_dir() . '/' . basename((string)$r['stored_name']); $vn = (string) scalar('SELECT name FROM vessels WHERE id = ?', [(int)$r['vessel_id']]);
    if (function_exists('ft_trash_row')) ft_trash_row('vessel_docs', $r, $abs, (string)$r['original_name'], t('vd.g_papers') . ' · ' . $vn); else { if (is_file($abs)) @unlink($abs); q('DELETE FROM vessel_docs WHERE id = ?', [(int)$r['id']]); }
    return (int)$r['vessel_id'];
}
/** GET ?p=vessel&id=&vdoc= : the file. Staff who can open the vessel; a customer only what is shared with the customer, of an own vessel. */
function vd_doc_send(int $vesselId, int $docId): void {
    $r = vd_docs_has() ? one('SELECT * FROM vessel_docs WHERE id = ? AND vessel_id = ?', [$docId, $vesselId]) : null;
    if (!$r || (!is_staff() && $r['visibility'] !== 'external')) { http_response_code(404); exit; }
    $p = vd_dir() . '/' . basename((string)$r['stored_name']); if (!is_file($p)) { http_response_code(404); exit; }
    $ext = strtolower(pathinfo((string)$r['stored_name'], PATHINFO_EXTENSION)); $inline = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg'], true);
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: ' . ($inline ? (string)$r['mime_type'] : 'application/octet-stream')); header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', "\r", "\n", '\\'], '', (string)$r['original_name']) . '"');
    header('Content-Length: ' . filesize($p)); header('X-Content-Type-Options: nosniff'); header('Content-Security-Policy: sandbox; default-src \'none\'; img-src \'self\'; style-src \'unsafe-inline\''); header('Cache-Control: private, no-store'); readfile($p); exit;
}
function vd_handle_action(string $action): bool {
    if (!in_array($action, ['vdoc_add', 'vdoc_del'], true)) return false; require_staff(); $vid = (int)(is_scalar($_POST['vessel_id'] ?? null) ? $_POST['vessel_id'] : 0);
    try { $vid = $action === 'vdoc_add' ? vd_doc_add_from_post() : vd_doc_del_from_post(); flash('good', t($action === 'vdoc_add' ? 'vd.added' : 'vd.deleted')); }
    catch (RuntimeException $e) { flash('bad', $e->getMessage()); }
    if ($vid) redirect('vessel', ['id' => $vid, 'tab' => 'documents', '_r' => uniqid()]); else redirect('vessels');
    return true;
}
