<?php
/** Delivery notes — dispatch (GAS-CP-R97-364).
 *  A delivery note issued from a fixed warehouse is «Ready in the warehouse» until the goods leave; then it is «Shipped».
 *  While it is ready — and at the moment it is shipped — the warehouse fills in or corrects what is known only when the goods leave:
 *  the vehicle plate, the reference, the attention, the carrier / forwarder. Lines and quantities never change (stock was booked at issue).
 *  Ready notes are offered in Transport & drivers; when our driver presses Collected the note becomes Shipped with his vehicle. Every change is in the history. */
declare(strict_types=1);

const DNS_FIELDS = ['ref_no' => 80, 'attention' => 120, 'carrier' => 120, 'vehicle_plate' => 40];
function dns_has(): bool { static $h = null; if ($h === null) { try { $h = function_exists('dn_x_has') && dn_x_has() && (bool) scalar("SHOW COLUMNS FROM inv_delivery_notes LIKE 'ship'"); } catch (Throwable $e) { $h = false; } } return $h; }
function dns_state(array $d): string { return dns_has() && ($d['status'] ?? '') === 'issued' ? (string)($d['ship'] ?? 'shipped') : ''; }
function dns_pill(array $d): string { $s = dns_state($d); if ($s === '') return ''; return $s === 'ready' ? pill('gold', '📦 ' . t('dns.ready')) : (!empty($d['shipped_at']) ? pill('ok', '🚚 ' . t('dns.shipped') . ' ' . fmt_date(substr((string)$d['shipped_at'], 0, 10))) : ''); }
/** A new note starts «ready» when goods leave a fixed warehouse; a note written on the spot from a van, to a member of staff for testing, or an inbound return is already on its way. */
function dns_after_create(int $id): void {
    if (!dns_has()) return;
    try { $d = one('SELECT d.kind, w.kind AS wh_kind FROM inv_delivery_notes d LEFT JOIN inv_warehouses w ON w.id = d.warehouse_id WHERE d.id = ?', [$id]); if (!$d) return;
        $ready = !in_array((string)$d['kind'], ['back', 'test'], true) && (string)($d['wh_kind'] ?? '') !== 'mobile';
        if ($ready) q("UPDATE inv_delivery_notes SET ship = 'ready' WHERE id = ?", [$id]); else q("UPDATE inv_delivery_notes SET ship = 'shipped', shipped_at = NOW() WHERE id = ?", [$id]); } catch (Throwable $e) {}
}
function dns_can(array $d): bool { return dns_has() && ($d['status'] ?? '') === 'issued' && function_exists('dn_can') && dn_can(); }
function dns_clean(string $s, int $n): string { return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s)), 0, $n); }
/** Writes the posted dispatch fields that changed; returns the list of changes for the history ('' = nothing changed). */
function dns_write(array $d, array $in): string {
    $set = []; $a = []; $log = [];
    foreach (DNS_FIELDS as $k => $n) { if (!array_key_exists($k, $in)) continue; $v = dns_clean((string)$in[$k], $n); if ($k === 'vehicle_plate') $v = mb_strtoupper($v); if ($v === (string)($d[$k] ?? '')) continue; $set[] = "$k = ?"; $a[] = $v !== '' ? $v : null; $log[] = t('dns.f_' . $k) . ': ' . ((string)($d[$k] ?? '') !== '' ? (string)$d[$k] . ' → ' : '') . ($v !== '' ? $v : '—'); }
    if ($set) { $a[] = (int)$d['id']; q('UPDATE inv_delivery_notes SET ' . implode(', ', $set) . ' WHERE id = ?', $a); }
    return implode(' · ', $log);
}
/** POST dns_save: id + ref_no, attention, carrier, vehicle_plate — while the note is ready in the warehouse. */
function dns_save_from_post(): int {
    $d = dn_load((int)($_POST['id'] ?? 0)); if (!$d || !dns_can($d)) throw new RuntimeException(t('err.noaccess')); if (dns_state($d) !== 'ready') throw new RuntimeException(t('dns.e_shipped'));
    $log = dns_write($d, $_POST); if ($log !== '') dn_event((int)$d['id'], 'ship_edit', $log); return (int)$d['id'];
}
/** POST dns_ship: the goods leave — the fields as posted, then Shipped. */
function dns_ship_from_post(): int {
    $d = dn_load((int)($_POST['id'] ?? 0)); if (!$d || !dns_can($d)) throw new RuntimeException(t('err.noaccess')); if (dns_state($d) !== 'ready') throw new RuntimeException(t('dns.e_shipped'));
    $log = dns_write($d, $_POST); dns_mark_shipped((int)$d['id'], $log); return (int)$d['id'];
}
function dns_mark_shipped(int $id, string $note = ''): bool {
    $u = current_user(); $n = q("UPDATE inv_delivery_notes SET ship = 'shipped', shipped_at = NOW(), shipped_name = ? WHERE id = ? AND status = 'issued' AND ship = 'ready'", [mb_substr((string)($u['full_name'] ?? ''), 0, 120), $id])->rowCount();
    if ($n) dn_event($id, 'shipped', $note); return (bool)$n;
}
/** POST dns_reopen: shipped by mistake — back to ready (the history keeps both). Not while our driver carries it. */
function dns_reopen_from_post(): int {
    $d = dn_load((int)($_POST['id'] ?? 0)); if (!$d || !dns_can($d) || !(function_exists('dn_wh') && dn_wh())) throw new RuntimeException(t('err.noaccess')); if (dns_state($d) !== 'shipped') throw new RuntimeException(t('dns.e_state'));
    $note = dns_clean((string)($_POST['note'] ?? ''), 300); if ($note === '') throw new RuntimeException(t('dns.e_reason'));
    if (function_exists('drv_has') && drv_has() && scalar("SELECT 1 FROM drv_jobs WHERE dn_id = ? AND status IN ('collected','delivered') LIMIT 1", [(int)$d['id']])) throw new RuntimeException(t('dns.e_carried'));
    q("UPDATE inv_delivery_notes SET ship = 'ready', shipped_at = NULL, shipped_name = NULL WHERE id = ? AND ship = 'shipped'", [(int)$d['id']]); dn_event((int)$d['id'], 'ship_ready', $note); return (int)$d['id'];
}
/** Our driver collected the goods of the note: Shipped, with his vehicle and name where the note has none. */
function dns_by_transport(int $dnId, array $job): void {
    if (!dns_has()) return; $d = dn_load($dnId); if (!$d || dns_state($d) !== 'ready') return; $set = [];
    $plate = preg_match('/\(([^()]{2,40})\)\s*$/', (string)($job['vehicle'] ?? ''), $m) ? $m[1] : (string)($job['vehicle'] ?? '');
    if ((string)($d['vehicle_plate'] ?? '') === '' && $plate !== '') $set['vehicle_plate'] = mb_strtoupper($plate); if ((string)($d['carrier'] ?? '') === '' && (string)($job['driver_name'] ?? '') !== '') $set['carrier'] = t('dns.own_driver', ['n' => (string)$job['driver_name']]);
    try { $log = $set ? dns_write($d, $set) : ''; if (dns_mark_shipped($dnId, trim('🚚 ' . (string)($job['job_no'] ?? '') . ($log !== '' ? ' · ' . $log : '')))) { /* shipped */ } } catch (Throwable $e) {}
}
function dns_transport_note(int $dnId, string $text): void { try { if (dns_has()) dn_event($dnId, 'transport', $text); } catch (Throwable $e) {} }
/** The card of the delivery note page. */
function dns_card(array $d): string {
    $s = dns_state($d); if ($s === '') return ''; $can = dns_can($d); $id = (int)$d['id']; $v = fn(string $k) => e((string)($d[$k] ?? ''));
    $h = '<div class="card" id="dispatch" style="border-left:4px solid ' . ($s === 'ready' ? 'var(--cp-gold,#C9A227)' : '#2E7D32') . ';"><h2>🚚 ' . tt('dns.title') . ' ' . dns_pill($d) . '</h2>';
    if ($s === 'ready' && $can) {
        $h .= '<p class="hint">' . tt('dns.ready_hint') . '</p><form method="post" action="' . e(url('delivery_note', ['id' => $id])) . '" data-lock>' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><div class="form-grid">'
            . '<div class="field"><label>' . tt('dns.f_vehicle_plate') . '</label><input name="vehicle_plate" maxlength="40" value="' . $v('vehicle_plate') . '" placeholder="ABC-1234" style="text-transform:uppercase;"></div>'
            . '<div class="field"><label>' . tt('dns.f_carrier') . '</label>' . (function_exists('drv_carrier_field') ? drv_carrier_field((string)($d['carrier'] ?? '')) : '<input name="carrier" maxlength="120" value="' . $v('carrier') . '">') . '</div>'
            . '<div class="field"><label>' . tt('dns.f_ref_no') . '</label><input name="ref_no" maxlength="80" value="' . $v('ref_no') . '" placeholder="' . tt('dn.ref_ph') . '"></div>'
            . '<div class="field"><label>' . tt('dns.f_attention') . '</label><input name="attention" maxlength="120" value="' . $v('attention') . '"></div></div>'
            . '<div class="btn-row" style="margin-top:8px;"><button class="btn" type="submit" name="action" value="dns_save">' . tt('btn.save') . '</button> <button class="btn btn--gold" type="submit" name="action" value="dns_ship">🚚 ' . tt('dns.b_ship') . '</button></div></form>';
    } else {
        $h .= '<div class="kv-grid"><div class="kv"><span>' . tt('dns.f_vehicle_plate') . '</span><b>' . ($v('vehicle_plate') ?: '—') . '</b></div><div class="kv"><span>' . tt('dns.f_carrier') . '</span><b>' . ($v('carrier') ?: '—') . '</b></div>'
            . '<div class="kv"><span>' . tt('dns.f_ref_no') . '</span><b>' . ($v('ref_no') ?: '—') . '</b></div><div class="kv"><span>' . tt('dns.f_attention') . '</span><b>' . ($v('attention') ?: '—') . '</b></div>'
            . ($s === 'shipped' && !empty($d['shipped_at']) ? '<div class="kv kv--full"><span>' . tt('dns.shipped') . '</span><b>' . e(fmt_datetime((string)$d['shipped_at'])) . ((string)($d['shipped_name'] ?? '') !== '' ? ' · ' . $v('shipped_name') : '') . '</b></div>' : '') . '</div>';
        if ($s === 'shipped' && $can && function_exists('dn_wh') && dn_wh()) $h .= '<details style="margin-top:8px;"><summary class="hint">' . tt('dns.b_reopen') . '</summary><form method="post" action="' . e(url('delivery_note', ['id' => $id])) . '" data-lock class="btn-row">' . csrf_field() . '<input type="hidden" name="action" value="dns_reopen"><input type="hidden" name="id" value="' . $id . '"><input name="note" maxlength="300" required placeholder="' . tt('dns.reason') . '"> <button class="btn btn--ghost btn--sm" type="submit">↩ ' . tt('dns.b_reopen') . '</button></form></details>';
    }
    return $h . '</div>';
}
function dns_handle_action(string $action): bool {
    if (!in_array($action, ['dns_save', 'dns_ship', 'dns_reopen'], true)) return false; require_staff(); $id = (int)($_POST['id'] ?? 0);
    try { if ($action === 'dns_save') { dns_save_from_post(); flash('good', t('dns.saved')); } elseif ($action === 'dns_ship') { dns_ship_from_post(); flash('good', t('dns.done_shipped')); } else { dns_reopen_from_post(); flash('good', t('dns.done_ready')); } }
    catch (RuntimeException $e) { flash('bad', $e->getMessage()); }
    redirect('delivery_note', ['id' => $id, '_r' => uniqid()], '#dispatch'); return true;
}
