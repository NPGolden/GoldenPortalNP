<?php
/**
 * GAS-CP-R97-463 - more than one e-mail address, mobile and land phone per contact.
 * The first of each kind stays on the contact itself (contacts.email / mobile / phone), so everything that reads a contact keeps working;
 * the others are rows of contact_points. Of the e-mail addresses one may be named for newsletters and one for wishes (use_nl / use_wish);
 * when none is named the first address is used.
 */
const CTP_KINDS = ['email', 'mobile', 'phone'];
const CTP_MAX = 8;   // further values per kind
function ctp_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'contact_points'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** The further values of a contact by kind: ['email' => [rows], 'mobile' => [...], 'phone' => [...]]. */
function ctp_of(int $cid): array {
    $o = ['email' => [], 'mobile' => [], 'phone' => []]; if ($cid <= 0 || !ctp_has()) return $o;
    foreach (all('SELECT id, kind, value, label, use_nl, use_wish FROM contact_points WHERE contact_id = ? ORDER BY sort_no, id', [$cid]) as $r) if (isset($o[$r['kind']])) $o[$r['kind']][] = $r;
    return $o;
}
/** The same for a list of contacts, read once: [contact id => ['email' => [values], ...]]. */
function ctp_many(array $ids): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); $o = []; if (!$ids || !ctp_has()) return $o;
    foreach (array_chunk($ids, 500) as $ch) foreach (all('SELECT contact_id, kind, value FROM contact_points WHERE contact_id IN (' . implode(',', $ch) . ') ORDER BY sort_no, id') as $r) $o[(int)$r['contact_id']][$r['kind']][] = (string)$r['value'];
    return $o;
}
/** Which address of each contact is named for newsletters ('nl') or wishes ('wish'): [contact id => address], read once per request. */
function ctp_named(string $use): array {
    static $m = []; $col = $use === 'wish' ? 'use_wish' : 'use_nl';
    if (!isset($m[$col])) { $m[$col] = []; if (ctp_has()) { try { foreach (all("SELECT contact_id, value FROM contact_points WHERE kind = 'email' AND $col = 1 ORDER BY id DESC") as $r) $m[$col][(int)$r['contact_id']] = strtolower(trim((string)$r['value'])); } catch (Throwable $e) {} } }
    return $m[$col];
}
/** The address a contact receives newsletters or wishes at: the named one, otherwise the first address of the contact. */
function ctp_mail(array $c, string $use): string { $n = ctp_named($use)[(int)($c['id'] ?? 0)] ?? ''; return $n !== '' && filter_var($n, FILTER_VALIDATE_EMAIL) ? $n : strtolower(trim((string)($c['email'] ?? ''))); }
/** Puts that address in the row of the contact (the first address is kept under email_first). */
function ctp_use(array &$c, string $use): void { if (!ctp_has() || empty($c['id'])) return; $m = ctp_mail($c, $use); if ($m !== '' && $m !== strtolower(trim((string)($c['email'] ?? '')))) { $c['email_first'] = $c['email'] ?? null; $c['email'] = $m; } }
/** SQL expression of that address for a query on contacts with the given alias. */
function ctp_mail_sql(string $alias, string $use): string {
    if (!ctp_has()) return $alias . '.email'; $col = $use === 'wish' ? 'use_wish' : 'use_nl';
    return "COALESCE((SELECT p.value FROM contact_points p WHERE p.contact_id = $alias.id AND p.kind = 'email' AND p.$col = 1 ORDER BY p.id DESC LIMIT 1), $alias.email)";
}
function ctp_clean(string $kind, string $v): string {
    $v = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v));
    return $kind === 'email' ? mb_substr(strtolower($v), 0, 190) : mb_substr($v, 0, 60);
}
/**
 * Saves the further values from the contact form: pt_kind[], pt_value[], pt_label[]; nl_to / wish_to = the address chosen for newsletters / wishes.
 * An empty first value takes the first further one of its kind; a value equal to the first one, or repeated, is dropped.
 */
/** Checks the further values of the form before anything of the contact is saved, so a refused value leaves the contact as it was. */
function ctp_check_post(): void {
    if (!ctp_has() || !isset($_POST['pt_form'])) return; $vals = (array)($_POST['pt_value'] ?? []);
    foreach ((array)($_POST['pt_kind'] ?? []) as $i => $k) {
        $k = is_string($k) && in_array($k, CTP_KINDS, true) ? $k : ''; $v = $k !== '' && is_string($vals[$i] ?? null) ? ctp_clean($k, (string)$vals[$i]) : ''; if ($k === '' || $v === '') continue;
        if ($k === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) throw new RuntimeException(t('ct.bad_email') . ' (' . $v . ')');
        if ($k !== 'email' && !preg_match('/\d{3}/', $v)) throw new RuntimeException(t('ctp.bad_phone', ['v' => $v]));
    }
}
function ctp_save_from_post(int $cid): void {
    if ($cid <= 0 || !ctp_has() || !isset($_POST['pt_form'])) return;
    $kinds = (array)($_POST['pt_kind'] ?? []); $vals = (array)($_POST['pt_value'] ?? []); $labs = (array)($_POST['pt_label'] ?? []);
    $c = one('SELECT email, mobile, phone FROM contacts WHERE id = ?', [$cid]); if (!$c) return; $rows = []; $seen = []; $n = ['email' => 0, 'mobile' => 0, 'phone' => 0];
    $key = fn(string $k, string $v) => $k . ':' . ($k === 'email' ? strtolower($v) : preg_replace('/[^+\d]/', '', $v));
    foreach (CTP_KINDS as $k) if (trim((string)$c[$k]) !== '') $seen[$key($k, (string)$c[$k])] = 1;
    foreach ($kinds as $i => $k) {
        $k = is_string($k) && in_array($k, CTP_KINDS, true) ? $k : ''; $v = $k !== '' && is_string($vals[$i] ?? null) ? ctp_clean($k, (string)$vals[$i]) : ''; if ($k === '' || $v === '') continue;
        if ($k === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) throw new RuntimeException(t('ct.bad_email') . ' (' . $v . ')');
        if ($k !== 'email' && !preg_match('/\d{3}/', $v)) throw new RuntimeException(t('ctp.bad_phone', ['v' => $v]));
        if (trim((string)$c[$k]) === '') { q("UPDATE contacts SET $k = ? WHERE id = ?", [$v, $cid]); $c[$k] = $v; $seen[$key($k, $v)] = 1; continue; }   // nothing first yet: this one becomes the first
        if (isset($seen[$key($k, $v)]) || $n[$k] >= CTP_MAX) continue; $seen[$key($k, $v)] = 1; $n[$k]++;
        $rows[] = [$k, $v, mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', is_string($labs[$i] ?? null) ? (string)$labs[$i] : '')), 0, 40) ?: null];
    }
    $to = fn(string $f) => is_string($_POST[$f] ?? null) ? strtolower(trim((string)$_POST[$f])) : '';
    $nl = $to('nl_to'); $wish = $to('wish_to');
    db()->beginTransaction();
    try { q('DELETE FROM contact_points WHERE contact_id = ?', [$cid]);
        foreach ($rows as $i => [$k, $v, $lab]) q('INSERT INTO contact_points (contact_id, kind, value, label, use_nl, use_wish, sort_no) VALUES (?,?,?,?,?,?,?)', [$cid, $k, $v, $lab, (int)($k === 'email' && $nl !== '' && $v === $nl), (int)($k === 'email' && $wish !== '' && $v === $wish), $i]);
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
}
function ctp_delete(array $ids): void { $ids = array_values(array_filter(array_map('intval', $ids))); if ($ids && ctp_has()) q('DELETE FROM contact_points WHERE contact_id IN (' . implode(',', $ids) . ')'); }
/** Contacts that carry this address, first or further (for unsubscribing and for finding a person by address). */
function ctp_contact_ids_of_mail(string $email): array { $e = strtolower(trim($email)); if ($e === '' || !ctp_has()) return []; return array_map('intval', array_column(all("SELECT DISTINCT contact_id FROM contact_points WHERE kind = 'email' AND LOWER(value) = ?", [$e]), 'contact_id')); }
/** Lines of the further values for a page: list of ['value', 'label', 'marks' => [...]] of one kind. */
function ctp_lines(array $rows): array { return array_map(fn($r) => ['value' => (string)$r['value'], 'label' => (string)($r['label'] ?? ''), 'marks' => array_values(array_filter([!empty($r['use_nl']) ? t('ctp.m_nl') : '', !empty($r['use_wish']) ? t('ctp.m_wish') : '']))], $rows); }
