<?php
/**
 * Suppliers – Notes: one confidential record per supplier, kept by Purchasing.   GAS-CP-R97-334
 * The notes hold what Purchasing needs at hand: the sign-in of the supplier's site, discount agreements, special terms.
 * Who: only accounts with the Purchasing right (the tick «Procurement» of Portal accounts). Management and administrators
 *      do not open it unless they hold the tick themselves. Nothing of it goes to notifications, the search, the assistant or the apps.
 * Storage: sup_notes.notes_enc is encrypted (libsodium secretbox); sup_notes_log keeps who did what kind of change and when — never text.
 */
const SUPN_MAX = 20000;          // characters of one note
const SUPN_IMPORT_MAX = 5000;    // lines of one import file

function supn_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'sup_notes'"); } catch (Throwable $e) { $h = false; } } return $h; }
function supn_can(): bool { static $v = null; if ($v === null) $v = is_staff() && supn_has() && function_exists('sodium_crypto_secretbox') && function_exists('col_flag') && col_flag('can_procurement'); return $v; }
function require_supn(): array { $u = require_staff(); if (!supn_can()) { http_response_code(403); exit(t('err.noaccess')); } return $u; }

/* ------------------------------------------------------------------ encryption at rest */
function supn_key(): string {
    static $k = null; if ($k !== null) return $k;
    $salt = (string) cp_setting('supn_salt', ''); if ($salt === '') { $salt = bin2hex(random_bytes(32)); cp_setting_set('supn_salt', $salt); }
    return $k = sodium_crypto_generichash('gascp-supn|' . lic_instance_id() . '|' . (string) cfg('app.session_name', 'GASCP') . '|' . $salt, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
}
function supn_enc(string $v): ?string { if ($v === '') return null; $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES); return base64_encode($n . sodium_crypto_secretbox($v, $n, supn_key())); }
function supn_dec(?string $v): string {
    if ($v === null || $v === '') return ''; $raw = base64_decode($v, true); if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return '';
    $p = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), supn_key()); return $p === false ? '' : $p;
}

/* ------------------------------------------------------------------ reading */
/** Lower case, without Greek accents — for searching. */
function supn_norm(string $s): string {
    return strtr(mb_strtolower($s), ['ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ώ' => 'ω', 'ϊ' => 'ι', 'ϋ' => 'υ', 'ΐ' => 'ι', 'ΰ' => 'υ', 'ς' => 'σ']);
}
function supn_clean_notes(string $v): string { $v = str_replace(["\r\n", "\r"], "\n", $v); $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $v); return mb_substr(trim((string)$v), 0, SUPN_MAX); }
/** Every record with its note in clear — only ever called behind supn_can(). */
function supn_all(): array {
    if (!supn_can()) return [];
    $rows = all('SELECT * FROM sup_notes ORDER BY name, id');
    foreach ($rows as &$r) { $r['notes'] = supn_dec($r['notes_enc']); unset($r['notes_enc']); } unset($r);
    return $rows;
}
/** Filters: q (everywhere), code, name, vat, pc, notes (each: contains), state = with|without, by = user id. */
function supn_filter(array $rows, array $f): array {
    $n = fn($k) => supn_norm(trim((string)($f[$k] ?? ''))); $q = $n('q'); $c = $n('code'); $nm = $n('name'); $vat = preg_replace('/\s+/', '', $n('vat')); $pc = preg_replace('/\s+/', '', $n('pc')); $nt = $n('notes');
    $state = (string)($f['state'] ?? ''); $by = (int)($f['by'] ?? 0);
    $has = fn(string $hay, string $needle) => $needle === '' || mb_strpos(supn_norm($hay), $needle) !== false;
    return array_values(array_filter($rows, function ($r) use ($q, $c, $nm, $vat, $pc, $nt, $state, $by, $has) {
        if ($state === 'with' && !$r['has_notes']) return false; if ($state === 'without' && $r['has_notes']) return false;
        if ($by && (int)$r['updated_by'] !== $by) return false;
        if (!$has((string)$r['code'], $c) || !$has((string)$r['name'], $nm) || !$has((string)$r['notes'], $nt)) return false;
        if (!$has(preg_replace('/\s+/', '', (string)$r['vat_no']), $vat) || !$has(preg_replace('/\s+/', '', (string)$r['postal_code']), $pc)) return false;
        return $has(implode("\n", [(string)$r['code'], (string)$r['name'], (string)$r['vat_no'], (string)$r['address'], (string)$r['postal_code'], (string)$r['notes']]), $q);
    }));
}
function supn_load(int $id): ?array { if (!supn_can()) return null; $r = one('SELECT * FROM sup_notes WHERE id = ?', [$id]); if (!$r) return null; $r['notes'] = supn_dec($r['notes_enc']); unset($r['notes_enc']); return $r; }
function supn_log_of(int $id): array { return supn_can() ? all('SELECT * FROM sup_notes_log WHERE note_id = ? ORDER BY id DESC LIMIT 30', [$id]) : []; }
function supn_log(?int $id, string $kind, ?string $info = null): void { $u = current_user(); q('INSERT INTO sup_notes_log (note_id, kind, info, user_id, user_name) VALUES (?,?,?,?,?)', [$id, $kind, $info !== null ? mb_substr($info, 0, 200) : null, (int)($u['id'] ?? 0) ?: null, (string)($u['full_name'] ?? '')]); }
/** The supplier of the register this record belongs to: by ERP code, else by VAT number. */
function supn_match_company(?string $code, ?string $vat): ?int {
    try {
        if ($code !== null && $code !== '') { $id = (int) scalar('SELECT company_id FROM supplier_details WHERE erp_code = ? LIMIT 1', [$code]); if ($id) return $id; }
        $d = preg_replace('/\D/', '', (string)$vat); if (strlen($d) >= 8) { foreach (all("SELECT company_id, vat_no FROM supplier_details WHERE vat_no IS NOT NULL AND vat_no <> ''") as $r) if (preg_replace('/\D/', '', (string)$r['vat_no']) === $d) return (int)$r['company_id']; }
    } catch (Throwable $e) {}
    return null;
}
function supn_register_of(?int $companyId): ?array { if (!$companyId) return null; try { return one('SELECT co.id, co.name, sd.vat_no, sd.address, sd.postal_code FROM companies co LEFT JOIN supplier_details sd ON sd.company_id = co.id WHERE co.id = ?', [$companyId]) ?: null; } catch (Throwable $e) { return null; } }

/* ------------------------------------------------------------------ writing */
/** Add or update one record. $d: code, name, vat_no, address, postal_code, notes (null = leave the note as it is). */
function supn_write(int $id, array $d, string $kind): int {
    $u = current_user(); $s = fn($k, $n) => mb_substr(trim((string)($d[$k] ?? '')), 0, $n);
    $code = $s('code', 40) ?: null; $name = $s('name', 200); if ($name === '') throw new RuntimeException(t('supn.e_name'));
    if ($code !== null && scalar('SELECT COUNT(*) FROM sup_notes WHERE code = ? AND id <> ?', [$code, $id])) throw new RuntimeException(t('supn.e_dup', ['c' => $code]));
    $vat = $s('vat_no', 40) ?: null; $addr = $s('address', 200) ?: null; $pc = $s('postal_code', 20) ?: null;
    $co = !empty($d['company_id']) ? (int)$d['company_id'] : supn_match_company($code, $vat);
    if ($co && scalar('SELECT COUNT(*) FROM sup_notes WHERE company_id = ? AND id <> ?', [$co, $id])) { if (!empty($d['company_id'])) throw new RuntimeException(t('supn.e_taken')); $co = null; }   // R97-335: one record per supplier of the register
    if ($co && ($reg = supn_register_of($co))) { $vat = $vat ?: (mb_substr((string)$reg['vat_no'], 0, 40) ?: null); $addr = $addr ?: (mb_substr((string)$reg['address'], 0, 200) ?: null); $pc = $pc ?: (mb_substr((string)$reg['postal_code'], 0, 20) ?: null); }
    $who = [(int)$u['id'], (string)$u['full_name']];
    if ($id) {
        q('UPDATE sup_notes SET code = ?, name = ?, vat_no = ?, address = ?, postal_code = ?, company_id = ?, updated_by = ?, updated_name = ?, updated_at = NOW() WHERE id = ?', [$code, $name, $vat, $addr, $pc, $co, $who[0], $who[1], $id]);
    } else {
        q('INSERT INTO sup_notes (code, name, vat_no, address, postal_code, company_id, created_by, created_name, updated_by, updated_name, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())', [$code, $name, $vat, $addr, $pc, $co, $who[0], $who[1], $who[0], $who[1]]);
        $id = (int) db()->lastInsertId();
    }
    if (array_key_exists('notes', $d) && $d['notes'] !== null) { $nt = supn_clean_notes((string)$d['notes']); q('UPDATE sup_notes SET notes_enc = ?, has_notes = ? WHERE id = ?', [supn_enc($nt), (int)($nt !== ''), $id]); }
    supn_log($id, $kind);
    return $id;
}
/** Suppliers of the register for the picker (R97-335): active ones without a record of their own, plus the one of this record. */
function supn_suppliers(int $exceptId = 0): array {
    if (!supn_can()) return [];
    try { return all('SELECT co.id, co.name, sd.erp_code FROM companies co LEFT JOIN supplier_details sd ON sd.company_id = co.id WHERE ' . sup_where() . ' AND co.is_active = 1 AND co.id NOT IN (SELECT company_id FROM sup_notes WHERE company_id IS NOT NULL AND id <> ?) ORDER BY co.name', [$exceptId]); } catch (Throwable $e) { return []; }
}
function supn_save_from_post(): int {
    require_supn(); $id = (int)($_POST['id'] ?? 0); $old = $id ? supn_load($id) : null; if ($id && !$old) throw new RuntimeException(t('err.notfound'));
    $d = ['code' => $_POST['code'] ?? '', 'name' => $_POST['name'] ?? '', 'vat_no' => $_POST['vat_no'] ?? '', 'address' => $_POST['address'] ?? '', 'postal_code' => $_POST['postal_code'] ?? '', 'notes' => (string)($_POST['notes'] ?? '')];
    $co = (int)($_POST['company_id'] ?? 0);   // R97-335: the supplier is chosen from the register
    if (!$id && !$co) throw new RuntimeException(t('supn.e_pick'));
    if ($co) {
        $reg = one('SELECT co.id, co.name, sd.erp_code, sd.vat_no, sd.address, sd.postal_code FROM companies co LEFT JOIN supplier_details sd ON sd.company_id = co.id WHERE co.id = ? AND ' . sup_where(), [$co]);
        if (!$reg) throw new RuntimeException(t('supn.e_pick'));
        if (scalar('SELECT COUNT(*) FROM sup_notes WHERE company_id = ? AND id <> ?', [$co, $id])) throw new RuntimeException(t('supn.e_taken'));
        $d['company_id'] = $co;
        if (!$old || (int)$old['company_id'] !== $co) $d = ['code' => (string)$reg['erp_code'], 'name' => (string)$reg['name'], 'vat_no' => (string)$reg['vat_no'], 'address' => (string)$reg['address'], 'postal_code' => (string)$reg['postal_code']] + $d;   // a newly chosen supplier brings its particulars
    }
    return supn_write($id, $d, $id ? 'edit' : 'add');
}
function supn_delete_from_post(): void {
    require_supn(); $id = (int)($_POST['id'] ?? 0); $r = supn_load($id); if (!$r) throw new RuntimeException(t('err.notfound'));
    q('DELETE FROM sup_notes WHERE id = ?', [$id]); supn_log($id, 'delete', trim((string)$r['code'] . ' ' . (string)$r['name']));
}

/* ------------------------------------------------------------------ import from Excel */
function supn_import_cols(): array {
    return ['code' => ['Κωδικός', 'Κωδ.', 'Κωδικός προμηθευτή', 'Code', 'Supplier code', 'ERP code'], 'name' => ['Επωνυμία', 'Προμηθευτής', 'Προμηθευτής (επωνυμία)', 'Supplier', 'Name', 'Company'],
            'vat_no' => ['ΑΦΜ', 'Α.Φ.Μ.', 'VAT', 'VAT No.', 'VAT number'], 'address' => ['Διεύθυνση', 'Address'], 'postal_code' => ['ΤΚ', 'Τ.Κ.', 'Ταχ. κώδικας', 'Postal code', 'Post code', 'ZIP'],
            'notes' => ['Παρατηρήσεις', 'Σημειώσεις', 'Notes', 'Remarks', 'Comments']];
}
/** Reads the first sheet. $mode: 'keep' = a record that already has a note keeps it, 'replace' = the note of the file replaces it. $dry = count only, write nothing. */
function supn_import(string $path, string $mode, bool $dry): array {
    require_supn(); require_once __DIR__ . '/xlsx.php';
    $rows = xlsx_rows($path); $key = fn($s) => preg_replace('/[^\p{L}\p{N}]+/u', '', supn_norm((string)$s));
    $want = []; foreach (supn_import_cols() as $k => $als) foreach ($als as $a) $want[$key($a)] = $k;
    $map = []; $hdr = -1;
    foreach (array_slice($rows, 0, 15, true) as $i => $r) { $m = []; foreach ($r as $ci => $cell) { $k = $want[$key($cell)] ?? null; if ($k && !isset($m[$k])) $m[$k] = $ci; } if (isset($m['name']) && count($m) >= 2) { $map = $m; $hdr = $i; break; } }
    if ($hdr < 0) throw new RuntimeException(t('supn.imp_e_head'));
    $g = fn(array $r, string $k) => isset($map[$k]) ? trim((string)($r[$map[$k]] ?? '')) : '';
    $recs = [];
    foreach ($rows as $i => $r) {
        if ($i <= $hdr) continue; $code = $g($r, 'code'); $name = $g($r, 'name'); $nt = $g($r, 'notes');
        if ($code === '' && $name === '') { if ($nt !== '' && $recs) $recs[count($recs) - 1]['notes'] .= "\n" . $nt; continue; }   // a note that continues on the next line
        if (count($recs) >= SUPN_IMPORT_MAX) throw new RuntimeException(t('supn.imp_e_big', ['n' => SUPN_IMPORT_MAX]));
        $recs[] = ['line' => $i + 1, 'code' => $code, 'name' => $name, 'vat_no' => $g($r, 'vat_no'), 'address' => $g($r, 'address'), 'postal_code' => $g($r, 'postal_code'), 'notes' => $nt];
    }
    if (!$recs) throw new RuntimeException(t('stk.imp_empty'));
    $byCode = []; $byName = []; foreach (all('SELECT id, code, name, has_notes FROM sup_notes') as $e) { if ((string)$e['code'] !== '') $byCode[mb_strtolower((string)$e['code'])] = $e; $byName[supn_norm((string)$e['name'])] = $e; }
    $res = ['lines' => count($recs), 'new' => 0, 'updated' => 0, 'kept' => 0, 'skipped' => 0, 'with_notes' => 0, 'dry' => $dry]; $seen = [];
    $run = function () use ($recs, $mode, $dry, &$res, &$seen, $byCode, $byName) {
        foreach ($recs as $x) {
            if ($x['name'] === '') { $res['skipped']++; continue; }
            $k = $x['code'] !== '' ? 'c:' . mb_strtolower($x['code']) : 'n:' . supn_norm($x['name']); if (isset($seen[$k])) { $res['skipped']++; continue; } $seen[$k] = true;
            $ex = $x['code'] !== '' ? ($byCode[mb_strtolower($x['code'])] ?? null) : ($byName[supn_norm($x['name'])] ?? null);
            $nt = supn_clean_notes($x['notes']); if ($nt !== '') $res['with_notes']++;
            if ($ex) {
                $keep = $nt === '' || ($mode !== 'replace' && (int)$ex['has_notes']);
                if ($keep) { $res['kept']++; continue; }
                $res['updated']++; if (!$dry) supn_write((int)$ex['id'], ['code' => $x['code'], 'name' => $x['name'], 'vat_no' => $x['vat_no'], 'address' => $x['address'], 'postal_code' => $x['postal_code'], 'notes' => $nt], 'import');
            } else { $res['new']++; if (!$dry) supn_write(0, $x + [], 'import'); }
        }
    };
    if ($dry) $run(); else { db()->beginTransaction(); try { $run(); db()->commit(); } catch (Throwable $e) { db()->rollBack(); throw $e; } supn_log(null, 'import', $res['new'] . ' + ' . $res['updated']); }
    return $res;
}
function supn_import_from_post(): array {
    require_supn(); $f = $_FILES['file'] ?? null; if (!$f || (int)($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) throw new RuntimeException(t('supn.imp_e_file'));
    if (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'xlsx' || (int)$f['size'] > 4 * 1024 * 1024) throw new RuntimeException(t('supn.imp_e_file'));
    return supn_import((string)$f['tmp_name'], ($_POST['mode'] ?? 'keep') === 'replace' ? 'replace' : 'keep', !empty($_POST['dry']));
}
function supn_template(): void {
    require_supn(); require_once __DIR__ . '/xlsxw.php';
    xlsx_download('GAS-suppliers-notes-import-template.xlsx', [['name' => 'Suppliers Notes', 'rows' => [['Code', 'Supplier', 'VAT', 'Address', 'Postal code', 'Notes']]]]);
}

/* ------------------------------------------------------------------ actions */
function supn_handle_action(string $action): bool {
    if (!str_starts_with($action, 'supn_')) return false;
    if (!supn_can()) throw new RuntimeException(t('err.noaccess'));
    if ($action === 'supn_save') { $id = supn_save_from_post(); flash('good', t('supn.saved')); redirect('sup_notes', ['id' => $id]); }
    if ($action === 'supn_delete') { supn_delete_from_post(); flash('good', t('supn.deleted')); redirect('sup_notes'); }
    if ($action === 'supn_import') { $r = supn_import_from_post(); flash('good', t($r['dry'] ? 'supn.imp_dry' : 'supn.imp_ok', ['l' => $r['lines'], 'n' => $r['new'], 'u' => $r['updated'], 'k' => $r['kept'], 's' => $r['skipped'], 'w' => $r['with_notes']])); redirect('sup_notes', ['import' => 1]); }
    throw new RuntimeException(t('err.noaccess'));
}
