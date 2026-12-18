<?php
/** Transport by our own people (drivers) — GAS-CP-R97-358.
 *  A transport job = one load from a place (supplier, warehouse) to a place (warehouse, project, vessel, shipyard). It comes from a purchase
 *  order (collection from the supplier), from a delivery note (delivery by us) or is written freely. Project managers, Procurement and the
 *  Warehouse program the jobs: person, day, order in the run, time window, vehicle — and change them while the run is under way.
 *  Any member of staff can be the driver; the regular drivers are listed first. The driver presses «Collected» and «Delivered»; each press
 *  keeps the time and the position of the phone. While he has open jobs of the day the app sends his last position (one row per person,
 *  no track is kept). The driver never sees prices. A goods receipt is NOT booked by the driver: the warehouse receives as before. */
declare(strict_types=1);

const DRV_ST   = ['pool', 'planned', 'collected', 'delivered', 'failed', 'cancelled'];
const DRV_TONE = ['pool' => 'gold', 'planned' => 'navy', 'collected' => 'blue', 'delivered' => 'green', 'failed' => 'bad', 'cancelled' => 'mute'];
const DRV_TO   = ['warehouse', 'project', 'vessel', 'yard', 'other'];
const DRV_OPEN = ['planned', 'collected'];
const DRV_POS_HOURS = 12;   // a position older than this is not shown and is deleted
const DRV_SELECT = "SELECT j.*, o.po_no, o.status AS po_status, d.dn_no, p.project_code, p.name AS project_name, p.pm_user_id, v.name AS vessel, w.code AS wh_code, w.name AS wh_name
                    FROM drv_jobs j LEFT JOIN po_orders o ON o.id = j.po_id LEFT JOIN inv_delivery_notes d ON d.id = j.dn_id LEFT JOIN projects p ON p.id = j.project_id
                    LEFT JOIN vessels v ON v.id = p.vessel_id LEFT JOIN inv_warehouses w ON w.id = j.warehouse_id";

function drv_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'drv_jobs'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** Who programs the transport: project managers, Procurement, the Warehouse, the Management and administrators. */
function drv_can(): bool {
    static $v = null; if ($v !== null) return $v; $u = current_user(); if (!$u || !is_staff() || !drv_has()) return $v = false;
    return $v = (($u['role'] ?? '') === 'admin') || (function_exists('mgmt_can') && mgmt_can()) || (function_exists('pr_can') && pr_can()) || (function_exists('pm_is_pm') && pm_is_pm())
        || (function_exists('pm_is_manager') && pm_is_manager()) || (function_exists('pjd_is') && pjd_is());
}
/* ---- R97-411: general purpose transport — a request without purchase order or delivery note, by the people the Management named in the settings.
 * The named person does not programme: the request goes to «To be programmed» and those who programme the transport are told. */
const DRV_GP_PER_DAY = 10;   // requests one named person may add in 24 hours
function drv_gp_ids(): array { return array_values(array_filter(array_map('intval', explode(',', (string) cp_setting('drv_gp', ''))))); }
function drv_gp_admin(): bool { $u = current_user(); return (bool)$u && is_staff() && ((($u['role'] ?? '') === 'admin') || (function_exists('mgmt_can') && mgmt_can())); }
/** May add a general purpose request: a named person, and whoever programmes the transport anyway. */
function drv_gp_can(): bool { static $v = null; if ($v !== null) return $v; $u = current_user(); if (!$u || !is_staff() || !drv_has()) return $v = false; return $v = drv_can() || in_array((int)$u['id'], drv_gp_ids(), true); }
function drv_gp_save_from_post(): int { if (!drv_gp_admin()) throw new RuntimeException(t('err.noaccess')); $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))))); $ids = array_slice(array_values(array_intersect($ids, array_keys(drv_people()))), 0, 200); cp_setting_set('drv_gp', implode(',', $ids)); return count($ids); }
function drv_gp_today(): int { $u = current_user(); return (int) scalar("SELECT COUNT(*) FROM drv_jobs WHERE created_by = ? AND src = 'other' AND po_id IS NULL AND dn_id IS NULL AND created_at > (NOW() - INTERVAL 24 HOUR)", [(int)$u['id']]); }
function drv_gp_mine(): array { $u = current_user(); return all(DRV_SELECT . " WHERE j.created_by = ? AND j.src = 'other' AND j.po_id IS NULL AND j.dn_id IS NULL ORDER BY j.id DESC LIMIT 300", [(int)$u['id']]); }
/** POST drv_gp_new: only what, from, to, when and a note are taken from the person; no driver, day, payment, order or note is accepted. */
function drv_gp_new_from_post(): int {
    require_staff(); if (!drv_gp_can()) throw new RuntimeException(t('drv.gp_noaccess')); if (drv_gp_today() >= DRV_GP_PER_DAY) throw new RuntimeException(t('drv.gp_e_day', ['n' => DRV_GP_PER_DAY]));
    $in = $_POST; $_POST = ['to_kind' => 'other']; foreach (['title', 'from_name', 'from_addr', 'from_contact', 'to_name', 'to_addr', 'to_contact', 'ready_date', 'win_from', 'win_to', 'note'] as $k) if (isset($in[$k]) && is_string($in[$k])) $_POST[$k] = $in[$k];
    $rd = drv_date((string)($_POST['ready_date'] ?? '')); if ($rd !== null && $rd < drv_today()) throw new RuntimeException(t('drv.gp_e_past'));
    $id = drv_save_from_post(); $j = drv_load($id); $u = current_user();
    try { $to = array_diff(array_unique(array_merge(drv_wh_ids(), function_exists('prq_proc_ids') ? prq_proc_ids() : [])), [(int)$u['id']]);
        if ($to && function_exists('nf_push')) nf_push(array_values($to), 'drv', 'drv:gp:' . $id, t('drv.gp_nf_new', ['n' => (string)$u['full_name'], 'no' => (string)$j['job_no']]), trim((string)$j['title'] . ' · ' . (string)$j['from_name'] . ' → ' . (string)$j['to_name']), url('drivers', ['id' => $id]), (int)$u['id'], (string)$u['full_name']); } catch (Throwable $e) {}
    return $id;
}
/** POST drv_gp_cancel: the person takes back his own request while nobody has programmed it. */
function drv_gp_cancel_from_post(): array {
    require_staff(); $u = current_user(); $j = drv_load((int)($_POST['id'] ?? 0)); if (!$j || (int)$j['created_by'] !== (int)$u['id'] || $j['src'] !== 'other' || !empty($j['po_id']) || !empty($j['dn_id'])) throw new RuntimeException(t('err.notfound'));
    if ($j['status'] !== 'pool') throw new RuntimeException(t('drv.gp_e_planned'));
    q("UPDATE drv_jobs SET status = 'cancelled', fail_note = ?, updated_at = NOW() WHERE id = ? AND status = 'pool'", [t('drv.gp_cancelled_by'), (int)$j['id']]); drv_log((int)$j['id'], 'cancel', t('drv.gp_cancelled_by')); return $j;
}
function require_drv(): void { require_staff(); if (!drv_can()) { http_response_code(403); exit(t('err.noaccess')); } }
function drv_pill(string $s): string { return pill(DRV_TONE[$s] ?? 'mute', t('drv.s_' . (in_array($s, DRV_ST, true) ? $s : 'pool'))); }
function drv_load(int $id): ?array { return drv_has() && $id ? (one(DRV_SELECT . ' WHERE j.id = ?', [$id]) ?: null) : null; }
function drv_today(): string { return date('Y-m-d'); }
function drv_number(): string { $p = 'GAS-TRN-' . date('y') . '-'; $n = (int) scalar('SELECT MAX(CAST(SUBSTRING(job_no, ?) AS UNSIGNED)) FROM drv_jobs WHERE job_no LIKE ?', [strlen($p) + 1, $p . '%']); return $p . str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT); }
function drv_log(int $jobId, string $event, ?string $note = null): void { $u = current_user(); try { q('INSERT INTO drv_log (job_id, user_id, user_name, event, note) VALUES (?,?,?,?,?)', [$jobId, $u['id'] ?? null, (string)($u['full_name'] ?? ''), $event, $note !== null ? mb_substr($note, 0, 400) : null]); } catch (Throwable $e) {} }
function drv_logs(int $jobId): array { return all('SELECT * FROM drv_log WHERE job_id = ? ORDER BY id DESC LIMIT 100', [$jobId]); }
function drv_clean(?string $s, int $n): string { return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$s)), 0, $n); }
function drv_date(?string $s): ?string { $s = trim((string)$s); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && strtotime($s) ? $s : null; }
function drv_time(?string $s): ?string { $s = trim((string)$s); return preg_match('/^([01]\d|2[0-3]):[0-5]\d/', $s) ? substr($s, 0, 5) . ':00' : null; }
function drv_coord($lat, $lng): ?array { if ($lat === null || $lng === null || $lat === '' || $lng === '' || !is_numeric($lat) || !is_numeric($lng)) return null; $a = (float)$lat; $b = (float)$lng; if ($a < -90 || $a > 90 || $b < -180 || $b > 180 || ($a == 0.0 && $b == 0.0)) return null; return [round($a, 6), round($b, 6)]; }

/* ---- people */
function drv_regular(): array { return array_values(array_filter(array_map('intval', explode(',', (string) cp_setting('drv_regular', ''))))); }
/** Every active member of staff can be given a job; the regular drivers first. [id => ['name','regular']] */
function drv_people(): array {
    static $c = null; if ($c !== null) return $c; $reg = drv_regular(); $a = []; $b = [];
    foreach (staff_users() as $s) { $id = (int)$s['id']; $row = ['name' => (string)$s['full_name'], 'regular' => in_array($id, $reg, true)]; if ($row['regular']) $a[$id] = $row; else $b[$id] = $row; }
    return $c = $a + $b;
}
function drv_people_options(int $sel = 0): string {
    $h = '<option value="">🚚 ' . tt('drv.f_driver') . ' —</option>'; $P = drv_people(); $g = null;
    foreach ($P as $id => $p) { $grp = $p['regular'] ? 'r' : 's'; if ($grp !== $g) { if ($g !== null) $h .= '</optgroup>'; $h .= '<optgroup label="' . tt($p['regular'] ? 'drv.g_regular' : 'drv.g_staff') . '">'; $g = $grp; }
        $h .= '<option value="' . $id . '"' . ($id === $sel ? ' selected' : '') . '>' . e($p['name']) . '</option>'; }
    return $h . ($g !== null ? '</optgroup>' : '');
}
function drv_regular_save_from_post(): int { $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))))); $ok = array_keys(drv_people()); $ids = array_slice(array_values(array_intersect($ids, $ok)), 0, 60); cp_setting_set('drv_regular', implode(',', $ids)); return count($ids); }

/* ---- vehicles (GAS-CP-R97-361): the cars defined in Planning — one list for the planning and for the transport */
function drv_vehicles(): array { static $c = null; if ($c !== null) return $c; $c = []; try { if (function_exists('pl_cars')) foreach (pl_cars() as $x) { $n = trim((string)$x['name'] . ((string)($x['plate'] ?? '') !== '' ? ' (' . $x['plate'] . ')' : '')); if ($n !== '') $c[] = mb_substr($n, 0, 80); } } catch (Throwable $e) {} return $c = array_values(array_unique($c)); }
/** The vehicle as posted: one of the cars of Planning (or the value the transport already had); free text only while no car is defined. */
function drv_vehicle_in(string $posted, string $had = ''): string { $v = drv_clean($posted, 80); $L = drv_vehicles(); return (!$L || $v === '' || $v === $had || in_array($v, $L, true)) ? $v : $had; }
/** The field: a drop-down of the cars of Planning; a text box only while none is defined. */
/** R97-389 — carrier of a delivery note: the vehicles of the company in a drop-down, and a box for another carrier (courier, forwarder). What is typed wins. */
function drv_carrier_field(string $cur = ''): string {
    $L = drv_vehicles(); if (!$L) return '<input name="carrier" maxlength="120" value="' . e($cur) . '">';
    $isV = $cur !== '' && in_array($cur, $L, true); $h = '<select name="carrier_v" title="' . tt('drv.carrier_pick') . '"><option value="">🚗 ' . tt('drv.carrier_pick') . ' —</option>';
    foreach ($L as $v) $h .= '<option value="' . e($v) . '"' . ($isV && $v === $cur ? ' selected' : '') . '>' . e($v) . '</option>';
    return $h . '</select><input name="carrier" maxlength="120" value="' . e($isV ? '' : $cur) . '" placeholder="' . tt('drv.carrier_other') . '" style="margin-top:6px;">';
}
/** The chosen vehicle becomes the carrier when nothing was typed; its plate fills an empty plate field of the same form. */
function drv_carrier_post(): void {
    $v = trim((string)($_POST['carrier_v'] ?? '')); if ($v === '' || !in_array($v, drv_vehicles(), true)) return;
    if (trim((string)($_POST['carrier'] ?? '')) === '') $_POST['carrier'] = $v;
    if (array_key_exists('vehicle_plate', $_POST) && trim((string)$_POST['vehicle_plate']) === '' && (string)$_POST['carrier'] === $v && preg_match('/\(([^()]+)\)\s*$/u', $v, $m)) $_POST['vehicle_plate'] = $m[1];
}
function drv_vehicle_field(string $cur = '', bool $label = true): string {
    $L = drv_vehicles(); if (!$L) return '<input name="vehicle" maxlength="80" value="' . e($cur) . '" placeholder="' . tt('drv.f_vehicle') . '" style="max-width:200px;">';
    $h = '<select name="vehicle" title="' . tt('drv.f_vehicle') . '"><option value="">' . ($label ? '🚗 ' . tt('drv.f_vehicle') . ' —' : '—') . '</option>'; if ($cur !== '' && !in_array($cur, $L, true)) $L[] = $cur;
    foreach ($L as $x) $h .= '<option value="' . e($x) . '"' . ($x === $cur ? ' selected' : '') . '>' . e($x) . '</option>'; return $h . '</select>';
}

/* ---- places and maps (links only: no map script, no key) */
function drv_point(array $j, string $side): string { $c = drv_coord($j[$side . '_lat'] ?? null, $j[$side . '_lng'] ?? null); if ($c) return $c[0] . ',' . $c[1]; return trim((string)$j[$side . '_addr']) !== '' ? trim((string)$j[$side . '_name'] . ', ' . (string)$j[$side . '_addr'], ' ,') : ''; }
function drv_map_url(string $point): string { return $point === '' ? '' : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($point); }
function drv_pos_url($lat, $lng): string { $c = drv_coord($lat, $lng); return $c ? drv_map_url($c[0] . ',' . $c[1]) : ''; }
/** The remaining stops of a run in their order, as one route (from where the driver is). */
function drv_route_url(array $jobs): string {
    $pts = []; foreach (drv_line_nodes($jobs) as $x) if (!$x['at'] && $x['pt'] !== '' && (!$pts || end($pts) !== $x['pt'])) $pts[] = $x['pt'];   // R97-366: the stops as on the line — one per place
    $pts = array_slice(array_values($pts), 0, 10); if (!$pts) return ''; $dest = array_pop($pts);
    return 'https://www.google.com/maps/dir/?api=1&travelmode=driving&destination=' . rawurlencode($dest) . ($pts ? '&waypoints=' . rawurlencode(implode('|', $pts)) : '');
}

/* ---- what is carried: lines without prices */
function drv_lines(array $j): array {
    try {
        if ($j['src'] === 'po' && $j['po_id']) return array_map(fn($l) => ['description' => (string)$l['description'], 'qty' => rtrim(rtrim(number_format((float)$l['qty'] - (float)$l['qty_received'], 3, '.', ''), '0'), '.'), 'unit' => (string)$l['unit']],
            all("SELECT description, qty, qty_received, unit FROM po_lines WHERE order_id = ? AND status IN ('open','partial') ORDER BY seq, id LIMIT 80", [(int)$j['po_id']]));
        if ($j['src'] === 'dn' && $j['dn_id']) return array_map(fn($l) => ['description' => (string)$l['description'], 'qty' => rtrim(rtrim(number_format((float)$l['qty'], 3, '.', ''), '0'), '.'), 'unit' => (string)$l['unit']],
            all('SELECT description, qty, unit FROM inv_dn_lines WHERE dn_id = ? ORDER BY seq, id LIMIT 80', [(int)$j['dn_id']]));
    } catch (Throwable $e) {}
    return [];
}

/* ---- a job from a purchase order / a delivery note */
function drv_prefill_po(array $o): array {
    $c = one('SELECT name, address, postal_code, city, country, phone FROM companies WHERE id = ?', [(int)$o['supplier_id']]) ?: [];
    $to = !empty($o['warehouse_id']) ? 'warehouse' : (!empty($o['project_id']) ? 'project' : 'warehouse'); $w = !empty($o['warehouse_id']) ? (one('SELECT code, name, location FROM inv_warehouses WHERE id = ?', [(int)$o['warehouse_id']]) ?: []) : [];
    return ['src' => 'po', 'po_id' => (int)$o['id'], 'title' => trim((string)$o['po_no'] . ' ' . (string)($o['title'] ?? '')), 'from_name' => (string)($c['name'] ?? ''), 'from_addr' => trim(implode(', ', array_filter([(string)($c['address'] ?? ''), trim((string)($c['postal_code'] ?? '') . ' ' . (string)($c['city'] ?? '')), (string)($c['country'] ?? '')], 'strlen'))),
            'from_contact' => trim((string)($o['supplier_contact'] ?? '') . ' ' . (string)($c['phone'] ?? '')), 'to_kind' => $to, 'to_name' => $w ? trim((string)$w['code'] . ' ' . (string)$w['name']) : '', 'to_addr' => (string)($w['location'] ?? ''),
            'warehouse_id' => (int)($o['warehouse_id'] ?? 0) ?: null, 'project_id' => (int)($o['project_id'] ?? 0) ?: null, 'ready_date' => $o['expected_date'] ?? ($o['delivery_date'] ?? null)];
}
function drv_prefill_dn(array $d): array {
    $w = one('SELECT code, name, location FROM inv_warehouses WHERE id = ?', [(int)$d['warehouse_id']]) ?: []; $tw = !empty($d['to_warehouse_id']) ? (one('SELECT code, name, location FROM inv_warehouses WHERE id = ?', [(int)$d['to_warehouse_id']]) ?: []) : [];
    $ves = !empty($d['vessel_id']) ? (string) scalar('SELECT name FROM vessels WHERE id = ?', [(int)$d['vessel_id']]) : ''; $co = !empty($d['company_id']) ? (string) scalar('SELECT name FROM companies WHERE id = ?', [(int)$d['company_id']]) : '';
    return ['src' => 'dn', 'dn_id' => (int)$d['id'], 'title' => (string)$d['dn_no'], 'from_name' => trim((string)($w['code'] ?? '') . ' ' . (string)($w['name'] ?? '')), 'from_addr' => (string)($w['location'] ?? ''), 'from_contact' => '',
            'to_kind' => $tw ? 'warehouse' : ($ves !== '' ? 'vessel' : (!empty($d['project_id']) ? 'project' : 'other')), 'to_name' => $tw ? trim((string)$tw['code'] . ' ' . (string)$tw['name']) : trim($ves !== '' ? $ves : $co), 'to_addr' => $tw ? (string)($tw['location'] ?? '') : (string)($d['address'] ?? ''),
            'to_contact' => (string)($d['attention'] ?? ''), 'warehouse_id' => $tw ? (int)$d['to_warehouse_id'] : null, 'project_id' => (int)($d['project_id'] ?? 0) ?: null, 'ready_date' => drv_today()];
}

/* ---- notices */
function drv_tell(array $ids, array $j, string $key, string $extra = ''): void {
    if (!function_exists('nf_push')) return; $u = current_user(); $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); if (!$ids) return;
    $toDriver = in_array($key, ['assigned', 'changed', 'removed'], true);
    try { nf_push($ids, 'drv', 'drv:' . (int)$j['id'] . ':' . $key . ':' . substr(md5((string)($j['plan_date'] ?? '') . '|' . (string)($j['seq'] ?? '') . '|' . (string)$j['status'] . '|' . $extra), 0, 8),
        t('drv.nf_' . $key, ['no' => (string)$j['job_no']]), trim((string)$j['title'] . ' · ' . (string)$j['from_name'] . ' → ' . (string)$j['to_name'] . (!empty($j['plan_date']) ? ' · ' . fmt_date((string)$j['plan_date']) : '') . ($extra !== '' ? ' — ' . $extra : ''), ' ·'),
        $toDriver ? url('my_run') : url('drivers', ['id' => (int)$j['id']]), (int)($u['id'] ?? 0) ?: null, (string)($u['full_name'] ?? '')); } catch (Throwable $e) {}
}
/** Who follows a job: who wrote it, the project manager of its project, who made the purchase order. */
function drv_followers(array $j): array {
    if (cp_setting('drv_nf_follow', '0') !== '1') return [];   // R97-364: transport notices go only to the driver it is given to; the office follows on the board and on the documents
    $a = [(int)($j['created_by'] ?? 0), (int)($j['pm_user_id'] ?? 0)];
    if (!empty($j['po_id'])) { try { $a[] = (int) scalar('SELECT created_by FROM po_orders WHERE id = ?', [(int)$j['po_id']]); } catch (Throwable $e) {} if (function_exists('prq_proc_ids')) $a = array_merge($a, prq_proc_ids()); }   // R97-360: Procurement follows the collection of its orders
    if (!empty($j['po_id']) || !empty($j['dn_id']) || ($j['to_kind'] ?? '') === 'warehouse') $a = array_merge($a, drv_wh_ids());   // the Warehouse: what comes to it and what leaves it
    return $a;
}
function drv_wh_ids(): array { static $c = null; if ($c === null) { try { $c = array_map('intval', array_column(all("SELECT id FROM customer_users WHERE can_warehouse = 1 AND is_active = 1 AND role IN ('staff','admin')"), 'id')); } catch (Throwable $e) { $c = []; } } return $c; }
/** The transport of each purchase order that has one (the latest), for the process bar and the lists of orders — one query a page. */
function drv_po_live(bool $fresh = false): array {
    static $m = null; if ($fresh) $m = null; if ($m !== null) return $m; $m = []; if (!drv_has()) return $m;
    try { foreach (all("SELECT id, po_id, job_no, status, driver_name, plan_date, collected_at, delivered_at, to_name, fail_note FROM drv_jobs WHERE po_id IS NOT NULL AND status <> 'cancelled' ORDER BY id") as $r) $m[(int)$r['po_id']] = $r; } catch (Throwable $e) {}
    return $m;
}
/** The step «In transit» of the process bar of a purchase order, set by the transport: ['state' => todo|run|done|bad, 'note' => …] or null when the order has no transport. */
function drv_po_transit(int $poId): ?array {
    $j = drv_po_live()[$poId] ?? null; if (!$j) return null; $d = fn($v) => $v ? fmt_date(substr((string)$v, 0, 10)) : '';
    switch ($j['status']) {
        case 'pool':      return ['state' => 'todo', 'note' => '🚚 ' . t('drv.s_pool')];
        case 'planned':   return ['state' => 'run', 'note' => '🚚 ' . trim((string)$j['driver_name'] . ' · ' . $d($j['plan_date']), ' ·')];
        case 'collected': return ['state' => 'run', 'note' => '🚚 ' . t('drv.s_collected') . ' ' . fmt_datetime((string)$j['collected_at']) . ' · ' . (string)$j['driver_name']];
        case 'delivered': return ['state' => 'done', 'note' => '🚚 ' . t('drv.s_delivered') . ' ' . $d($j['delivered_at']) . ' → ' . (string)$j['to_name'] . ' · ' . t('drv.pof_wait')];
        case 'failed':    return ['state' => 'bad', 'note' => '🚚 ' . t('drv.s_failed') . ((string)$j['fail_note'] !== '' ? ' — ' . (string)$j['fail_note'] : '')];
    }
    return null;
}
/** The transport state next to the status of an order that is not yet received. */
function drv_po_pill(int $poId, string $poStatus): string {
    if (in_array($poStatus, ['received', 'closed', 'cancelled', 'draft'], true)) return ''; $j = drv_po_live()[$poId] ?? null; if (!$j) return '';
    return ' ' . pill(DRV_TONE[$j['status']] ?? 'mute', '🚚 ' . t('drv.s_' . $j['status']) . ($j['status'] === 'delivered' ? ' · ' . t('drv.pof_wait') : ''));
}

/* ---- programming */
/* ---- R97-385: payment at collection, number of the supplier, vessel as a stop, route with several stops */
function drv_x_has(): bool { static $h = null; if ($h === null) { try { $h = drv_has() && (bool) scalar("SHOW COLUMNS FROM drv_jobs LIKE 'pay_mode'"); } catch (Throwable $e) { $h = false; } } return $h; }
const DRV_PAY = ['none', 'paid', 'driver']; const DRV_FROM = ['other', 'warehouse', 'vessel']; const DRV_MAX_LEGS = 4;
function drv_vessels(): array { static $c = null; if ($c === null) { try { $c = all('SELECT id, name, yard FROM vessels WHERE is_active = 1 AND merged_into IS NULL ORDER BY name LIMIT 1500'); } catch (Throwable $e) { try { $c = all('SELECT id, name, yard FROM vessels ORDER BY name LIMIT 1500'); } catch (Throwable $e2) { $c = []; } } } return $c; }
function drv_vessel(int $id): ?array { if ($id <= 0) return null; try { return one('SELECT id, name, yard FROM vessels WHERE id = ?', [$id]) ?: null; } catch (Throwable $e) { return null; } }
/** Where the vessel was last met by a transport (the address typed then); else its yard. */
function drv_vessel_addr(int $vid): string {
    if (!drv_x_has() || $vid <= 0) return '';
    try { $a = (string) (scalar("SELECT addr FROM (SELECT to_addr AS addr, id FROM drv_jobs WHERE to_vessel_id = ? AND to_addr <> '' UNION ALL SELECT from_addr, id FROM drv_jobs WHERE from_vessel_id = ? AND from_addr <> '') x ORDER BY id DESC LIMIT 1", [$vid, $vid]) ?: ''); if ($a !== '') return $a; $v = drv_vessel($vid); return (string)($v['yard'] ?? ''); } catch (Throwable $e) { return ''; }
}
function drv_money($v): ?float { $s = preg_replace('/[^\d,.\-]/', '', (string)$v); if ($s === '') return null; if (str_contains($s, ',')) $s = str_replace(',', '.', str_replace('.', '', $s)); return is_numeric($s) ? round((float)$s, 2) : null; }
function drv_pay_text(array $j, ?string $lang = null): string {
    $tr = fn(string $k, array $v = []) => $lang !== null && function_exists('t_in') ? t_in($k, $lang, $v) : t($k, $v);
    $m = (string)($j['pay_mode'] ?? 'none'); if ($m === 'driver') return $tr('drv.pay_badge_driver', ['v' => number_format((float)($j['pay_amount'] ?? 0), 2, ',', '.')]); if ($m === 'paid') return $tr('drv.pay_badge_paid'); return '';
}
/** Small labels of a transport: payment at collection, number of the supplier, the route it belongs to. */
function drv_extra_html(array $j): string {
    $h = ''; $m = (string)($j['pay_mode'] ?? 'none');
    if ($m === 'driver') $h .= ' ' . pill('bad', '💶 ' . drv_pay_text($j)); elseif ($m === 'paid') $h .= ' ' . pill('green', '💶 ' . drv_pay_text($j));
    if ((string)($j['ref_no'] ?? '') !== '') $h .= ' ' . pill('navy', '🔖 ' . t('drv.ref_badge', ['v' => (string)$j['ref_no']]));
    if (!empty($j['chain_id'])) { $no = (int)$j['chain_id'] === (int)$j['id'] ? (string)$j['job_no'] : (string) (scalar('SELECT job_no FROM drv_jobs WHERE id = ?', [(int)$j['chain_id']]) ?: ''); if ($no !== '') $h .= ' ' . pill('mute', '⛓ ' . t('drv.chain_badge', ['no' => $no])); }
    return $h;
}
/** The further stops typed on a new transport, checked before anything is written. */
function drv_legs_parse(): array {
    if (!drv_x_has()) return []; $K = (array)($_POST['leg_kind'] ?? []); $out = [];
    for ($i = 0; $i < DRV_MAX_LEGS; $i++) {
        $kind = (string)($K[$i] ?? ''); if (!in_array($kind, ['warehouse', 'vessel', 'other'], true)) continue;
        $p = fn(string $k, int $n) => drv_clean((string)(((array)($_POST[$k] ?? []))[$i] ?? ''), $n); $name = $p('leg_name', 160); $addr = $p('leg_addr', 255); $wh = null; $vid = null;
        if ($kind === 'warehouse') { $w = one('SELECT id, code, name, location FROM inv_warehouses WHERE id = ?', [(int)$p('leg_wh', 12)]); if ($w) { $wh = (int)$w['id']; if ($name === '') $name = trim((string)$w['code'] . ' ' . (string)$w['name']); if ($addr === '') $addr = (string)($w['location'] ?? ''); } }
        if ($kind === 'vessel') { $v = drv_vessel((int)$p('leg_vessel', 12)); if ($v) { $vid = (int)$v['id']; if ($name === '') $name = (string)$v['name']; if ($addr === '') $addr = drv_vessel_addr($vid); } }
        if ($name === '') throw new RuntimeException(t('drv.e_leg', ['n' => count($out) + 2]));
        $out[] = ['to_kind' => $kind, 'to_name' => $name, 'to_addr' => $addr, 'to_contact' => $p('leg_contact', 160), 'warehouse_id' => $wh, 'to_vessel_id' => $vid, 'title' => $p('leg_title', 200)];
    }
    return $out;
}
/** One transport per further stop: from the stop before to this one, same person, day and vehicle, next in the order. */
function drv_legs_make(int $firstId, array $legs): int {
    if (!$legs) return 0; $prev = drv_load($firstId); $u = current_user(); $n = 0;
    foreach ($legs as $L) {
        $open = in_array($prev['status'], DRV_OPEN, true) && (int)$prev['driver_id'] && $prev['plan_date'];
        $row = ['job_no' => drv_number(), 'src' => 'other', 'title' => $L['title'] !== '' ? $L['title'] : mb_substr(t('drv.leg_title', ['to' => $L['to_name']]), 0, 200),
            'from_name' => (string)$prev['to_name'], 'from_addr' => (string)$prev['to_addr'], 'from_contact' => (string)$prev['to_contact'], 'from_lat' => $prev['to_lat'], 'from_lng' => $prev['to_lng'],
            'from_kind' => in_array($prev['to_kind'], ['warehouse', 'vessel'], true) ? (string)$prev['to_kind'] : 'other', 'from_vessel_id' => $prev['to_vessel_id'] ?? null,
            'to_kind' => $L['to_kind'], 'to_name' => $L['to_name'], 'to_addr' => $L['to_addr'], 'to_contact' => $L['to_contact'], 'to_vessel_id' => $L['to_vessel_id'], 'warehouse_id' => $L['warehouse_id'], 'project_id' => $prev['project_id'],
            'ready_date' => $prev['ready_date'], 'plan_date' => $prev['plan_date'], 'driver_id' => $prev['driver_id'], 'driver_name' => (string)$prev['driver_name'], 'vehicle' => (string)$prev['vehicle'],
            'seq' => $open ? drv_next_seq((int)$prev['driver_id'], (string)$prev['plan_date']) : 0, 'status' => $open ? 'planned' : 'pool', 'chain_id' => $firstId, 'created_by' => (int)($u['id'] ?? 0) ?: null, 'created_name' => (string)($u['full_name'] ?? '')];
        q('INSERT INTO drv_jobs (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row)); $id = (int) db()->lastInsertId();
        drv_log($id, 'create', t('drv.chain_badge', ['no' => (string) scalar('SELECT job_no FROM drv_jobs WHERE id = ?', [$firstId])])); $j = drv_load($id); if (drv_geo_fill($j)) $j = drv_load($id); $prev = $j; $n++;
    }
    q('UPDATE drv_jobs SET chain_id = ? WHERE id = ?', [$firstId, $firstId]);
    return $n;
}
function drv_next_seq(int $driverId, string $date, int $notId = 0): int { return 1 + (int) scalar("SELECT MAX(seq) FROM drv_jobs WHERE driver_id = ? AND plan_date = ? AND status IN ('planned','collected') AND id <> ?", [$driverId, $date, $notId]); }
/** POST drv_save: a new job (po_id | dn_id | free) or the change of an existing one — also while the run is under way. Returns the id. */
function drv_save_from_post(): int {
    $id = (int)($_POST['id'] ?? 0); $old = $id ? drv_load($id) : null; if ($id && !$old) throw new RuntimeException(t('err.notfound')); $u = current_user();
    if ($old && in_array($old['status'], ['delivered', 'cancelled'], true)) throw new RuntimeException(t('drv.e_closed'));
    $f = $old ?: ['src' => 'other', 'po_id' => null, 'dn_id' => null, 'status' => 'pool', 'seq' => 0];
    if (!$old) { $po = (int)($_POST['po_id'] ?? 0); $dn = (int)($_POST['dn_id'] ?? 0);
        if ($po) { $o = function_exists('po_load') ? po_load($po) : null; if (!$o || ($o['kind'] ?? 'po') !== 'po' || !in_array((string)$o['status'], ['sent', 'awarded', 'confirmed', 'partial'], true)) throw new RuntimeException(t('err.notfound')); $f = drv_prefill_po($o) + $f; }
        elseif (($psId = (int)($_POST['ps_id'] ?? 0)) && drv_sub_has()) { $ps = function_exists('psa_row') ? psa_row($psId) : null; if (!$ps || ($ps['status'] ?? '') === 'cancelled') throw new RuntimeException(t('err.notfound')); $f = drv_prefill_sub($ps, (string)($_POST['dir'] ?? 'collect')) + $f; }   // R97-367
        elseif ($dn) { $d = function_exists('dn_load') ? dn_load($dn) : null; if (!$d || ($d['status'] ?? '') !== 'issued' || ($d['kind'] ?? '') === 'back') throw new RuntimeException(t('err.notfound')); $f = drv_prefill_dn($d) + $f; } }
    $g = fn(string $k, int $n) => array_key_exists($k, $_POST) ? drv_clean((string)$_POST[$k], $n) : (string)($f[$k] ?? '');
    $toKind = array_key_exists('to_kind', $_POST) && in_array($_POST['to_kind'], DRV_TO, true) ? (string)$_POST['to_kind'] : (string)($f['to_kind'] ?? 'warehouse');
    $wh = array_key_exists('warehouse_id', $_POST) ? ((int)$_POST['warehouse_id'] ?: null) : ($f['warehouse_id'] ?? null); $prj = array_key_exists('project_id', $_POST) ? ((int)$_POST['project_id'] ?: null) : ($f['project_id'] ?? null);
    if ($wh && !scalar('SELECT 1 FROM inv_warehouses WHERE id = ?', [$wh])) $wh = null; if ($prj && !scalar('SELECT 1 FROM projects WHERE id = ?', [$prj])) $prj = null;
    $toName = $g('to_name', 160); $toAddr = $g('to_addr', 255);
    if ($toKind === 'warehouse' && $wh && array_key_exists('warehouse_id', $_POST) && $toName === '') { $w = one('SELECT code, name, location FROM inv_warehouses WHERE id = ?', [$wh]) ?: []; $toName = trim((string)($w['code'] ?? '') . ' ' . (string)($w['name'] ?? '')); if ($toAddr === '') $toAddr = (string)($w['location'] ?? ''); }
    if (in_array($toKind, ['project', 'vessel'], true) && $prj && $toName === '') { $p = one('SELECT p.project_code, v.name AS vessel FROM projects p LEFT JOIN vessels v ON v.id = p.vessel_id WHERE p.id = ?', [$prj]) ?: []; $toName = trim((string)($p['vessel'] ?? '') . ' ' . (string)($p['project_code'] ?? '')); }
    $title = $g('title', 200); $fromName = $g('from_name', 160); $fromAddr = $g('from_addr', 255); $X = []; $legs = [];
    if (drv_x_has()) {   // R97-385
        $pm = array_key_exists('pay_mode', $_POST) && in_array($_POST['pay_mode'], DRV_PAY, true) ? (string)$_POST['pay_mode'] : (string)($f['pay_mode'] ?? 'none');
        $pa = $pm === 'driver' ? (array_key_exists('pay_amount', $_POST) ? drv_money($_POST['pay_amount']) : (isset($f['pay_amount']) ? (float)$f['pay_amount'] : null)) : null;
        if ($pm === 'driver' && ($pa === null || $pa <= 0 || $pa > 99999999)) throw new RuntimeException(t('drv.e_pay'));
        $fk = array_key_exists('from_kind', $_POST) && in_array($_POST['from_kind'], DRV_FROM, true) ? (string)$_POST['from_kind'] : (string)($f['from_kind'] ?? 'other');
        $fv = $fk === 'vessel' ? (array_key_exists('from_vessel_id', $_POST) ? (int)$_POST['from_vessel_id'] : (int)($f['from_vessel_id'] ?? 0)) : 0; $fvR = drv_vessel($fv); if (!$fvR) $fv = 0;
        if ($fvR && $fromName === '') $fromName = (string)$fvR['name']; if ($fv && $fromAddr === '') $fromAddr = drv_vessel_addr($fv);
        if ($fk === 'warehouse' && ($fw = one('SELECT code, name, location FROM inv_warehouses WHERE id = ?', [(int)($_POST['from_wh'] ?? 0)]))) { if ($fromName === '') $fromName = trim((string)$fw['code'] . ' ' . (string)$fw['name']); if ($fromAddr === '') $fromAddr = (string)($fw['location'] ?? ''); }
        $tv = $toKind === 'vessel' ? (array_key_exists('to_vessel_id', $_POST) ? (int)$_POST['to_vessel_id'] : (int)($f['to_vessel_id'] ?? 0)) : 0; $tvR = drv_vessel($tv); if (!$tvR) $tv = 0;
        if ($tvR && $toName === '') $toName = (string)$tvR['name']; if ($tv && $toAddr === '') $toAddr = drv_vessel_addr($tv);
        $X = ['pay_mode' => $pm, 'pay_amount' => $pa, 'ref_no' => $g('ref_no', 60), 'from_kind' => $fk, 'from_vessel_id' => $fv ?: null, 'to_vessel_id' => $tv ?: null];
        if (!$old) $legs = drv_legs_parse();   // checked before anything is written
    }
    if ($title === '' || $fromName === '' || $toName === '') throw new RuntimeException(t('drv.e_need'));
    $driver = array_key_exists('driver_id', $_POST) ? (int)$_POST['driver_id'] : (int)($f['driver_id'] ?? 0); $P = drv_people(); if ($driver && !isset($P[$driver])) throw new RuntimeException(t('drv.e_person'));
    $plan = array_key_exists('plan_date', $_POST) ? drv_date((string)$_POST['plan_date']) : ($f['plan_date'] ?? null); $ready = array_key_exists('ready_date', $_POST) ? drv_date((string)$_POST['ready_date']) : ($f['ready_date'] ?? null);
    $status = (string)$f['status']; if (in_array($status, ['pool', 'planned', 'failed'], true)) $status = ($driver && $plan) ? 'planned' : ($status === 'failed' ? 'failed' : 'pool');
    if ($status === 'collected' && (!$driver || !$plan)) throw new RuntimeException(t('drv.e_collected'));
    $moved = $old && ((int)$old['driver_id'] !== $driver || (string)$old['plan_date'] !== (string)$plan); $seq = (int)$f['seq']; if (in_array($status, DRV_OPEN, true) && (!$old || $moved || !$seq)) $seq = drv_next_seq($driver, (string)$plan, $id);
    $cF = drv_coord($_POST['from_lat'] ?? ($f['from_lat'] ?? null), $_POST['from_lng'] ?? ($f['from_lng'] ?? null)); $cT = drv_coord($_POST['to_lat'] ?? ($f['to_lat'] ?? null), $_POST['to_lng'] ?? ($f['to_lng'] ?? null));
    if ($old && !isset($_POST['from_lat']) && $fromAddr !== (string)$old['from_addr']) $cF = null; if ($old && !isset($_POST['to_lat']) && $toAddr !== (string)$old['to_addr']) $cT = null;   // R97-359: the address changed — looked up again
    $row = ['title' => $title, 'from_name' => $fromName, 'from_addr' => $fromAddr, 'from_contact' => $g('from_contact', 160), 'from_lat' => $cF[0] ?? null, 'from_lng' => $cF[1] ?? null,
            'to_kind' => $toKind, 'to_name' => $toName, 'to_addr' => $toAddr, 'to_contact' => $g('to_contact', 160), 'to_lat' => $cT[0] ?? null, 'to_lng' => $cT[1] ?? null, 'warehouse_id' => $wh, 'project_id' => $prj,
            'ready_date' => $ready, 'plan_date' => $plan, 'win_from' => array_key_exists('win_from', $_POST) ? drv_time((string)$_POST['win_from']) : ($f['win_from'] ?? null), 'win_to' => array_key_exists('win_to', $_POST) ? drv_time((string)$_POST['win_to']) : ($f['win_to'] ?? null),
            'driver_id' => $driver ?: null, 'driver_name' => $driver ? $P[$driver]['name'] : '', 'vehicle' => array_key_exists('vehicle', $_POST) ? drv_vehicle_in((string)$_POST['vehicle'], (string)($f['vehicle'] ?? '')) : (string)($f['vehicle'] ?? ''), 'seq' => $seq, 'status' => $status, 'note' => $g('note', 600)] + $X;
    if ($old) { q('UPDATE drv_jobs SET ' . implode(' = ?, ', array_keys($row)) . ' = ?, updated_at = NOW() WHERE id = ?', array_merge(array_values($row), [$id])); drv_log($id, 'edit', $moved ? trim($row['driver_name'] . ' ' . (string)$plan) : null); }
    else { if (!empty($f['ps_id'])) $row['ps_id'] = (int)$f['ps_id'];
        $row += ['job_no' => drv_number(), 'src' => (string)$f['src'], 'po_id' => $f['po_id'] ?? null, 'dn_id' => $f['dn_id'] ?? null, 'created_by' => (int)($u['id'] ?? 0) ?: null, 'created_name' => (string)($u['full_name'] ?? '')];
        q('INSERT INTO drv_jobs (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row)); $id = (int) db()->lastInsertId(); drv_log($id, 'create', $row['driver_name'] !== '' ? trim($row['driver_name'] . ' ' . (string)$plan) : null);
        if (!empty($row['po_id']) && function_exists('po_event')) { try { po_event((int)$row['po_id'], 'transport', t('drv.po_ev_new', ['no' => $row['job_no']])); } catch (Throwable $e) {} } }
    $j = drv_load($id); if (drv_geo_fill($j)) $j = drv_load($id);   // R97-359
    if (!$old && $legs) { $GLOBALS['drv_legs_made'] = drv_legs_make($id, $legs); $j = drv_load($id); }   // R97-385: route with several stops
    if ($old && $moved && (int)$old['driver_id'] && (int)$old['driver_id'] !== $driver) drv_tell([(int)$old['driver_id']], $old, 'removed');
    if ($driver && in_array($status, DRV_OPEN, true)) { drv_tell([$driver], $j, (!$old || $moved) ? 'assigned' : 'changed'); if (!$old || $moved) drv_tell(array_diff(drv_followers($j), [$driver]), $j, 'planned', (string)$j['driver_name']); }
    return $id;
}
/** POST drv_quick (R97-417): a transport in one line — driver, day, start time, pick-up point and drop-off point. A point that is the name of a warehouse or of a vessel is linked to it (its address is filled in); anything else is kept as typed. */
/* R97-425: the address book. Every place is [kind, id, name, address]; kinds: place (saved by the planners), warehouse, vessel, customer, company (suppliers and other companies). The first name wins, so a saved place overrides the rest. */
function drv_places_has(): bool { static $h = null; if ($h === null) { try { $h = drv_has() && (bool) scalar("SHOW TABLES LIKE 'drv_places'"); } catch (Throwable $e) { $h = false; } } return $h; }
function drv_quick_places(): array {
    static $o = null; if ($o !== null) return $o; $o = []; $seen = [];
    $add = function (string $k, int $id, string $name, string $addr) use (&$o, &$seen) { $name = trim($name); $key = mb_strtolower($name); if ($name === '' || isset($seen[$key])) return; $seen[$key] = 1; $o[] = [$k, $id, $name, trim($addr)]; };
    $join = fn(array $r) => trim(implode(', ', array_filter([(string)($r['address'] ?? ''), trim((string)($r['postal_code'] ?? '') . ' ' . (string)($r['city'] ?? '')), (string)($r['country'] ?? '')], 'strlen')));
    try { if (drv_places_has()) foreach (all('SELECT id, name, address FROM drv_places WHERE is_active = 1 ORDER BY name LIMIT 1000') as $r) $add('place', (int)$r['id'], (string)$r['name'], (string)$r['address']); } catch (Throwable $e) {}
    try { foreach ((function_exists('stk_warehouses') ? stk_warehouses() : []) as $w) $add('warehouse', (int)$w['id'], trim((string)$w['code'] . ' ' . (string)$w['name']), (string)($w['location'] ?? '')); } catch (Throwable $e) {}
    try { if (drv_x_has()) foreach (drv_vessels() as $v) $add('vessel', (int)$v['id'], (string)$v['name'], (string)($v['yard'] ?? '')); } catch (Throwable $e) {}
    try { foreach (all("SELECT id, name, address, postal_code, city, country FROM customers WHERE is_active = 1 AND address <> '' ORDER BY name LIMIT 1500") as $r) $add('customer', (int)$r['id'], (string)$r['name'], $join($r)); } catch (Throwable $e) {}
    try { foreach (all("SELECT id, name, address, postal_code, city, country FROM companies WHERE is_active = 1 AND address <> '' ORDER BY name LIMIT 2500") as $r) $add('company', (int)$r['id'], (string)$r['name'], $join($r)); } catch (Throwable $e) {}
    return $o;
}
function drv_quick_from_post(): int {
    $from = drv_clean(is_string($_POST['q_from'] ?? null) ? $_POST['q_from'] : '', 160); $to = drv_clean(is_string($_POST['q_to'] ?? null) ? $_POST['q_to'] : '', 160);
    $fromAddr = drv_clean(is_string($_POST['q_from_addr'] ?? null) ? $_POST['q_from_addr'] : '', 255); $toAddr = drv_clean(is_string($_POST['q_to_addr'] ?? null) ? $_POST['q_to_addr'] : '', 255);
    $driver = (int)($_POST['driver_id'] ?? 0); $plan = drv_date((string)($_POST['plan_date'] ?? '')); $start = drv_time(is_string($_POST['q_start'] ?? null) ? $_POST['q_start'] : '');
    if ($from === '' || $to === '' || !$driver || !$plan || !$start) throw new RuntimeException(t('drv.q_e_need')); if ($plan < drv_today()) throw new RuntimeException(t('drv.gp_e_past'));
    $find = function (string $s): ?array { $k = mb_strtolower($s); foreach (drv_quick_places() as $pl) if (mb_strtolower($pl[2]) === $k) return $pl; return null; }; $a = $find($from); $b = $find($to); if ($a) $from = $a[2]; if ($b) $to = $b[2];
    if ($fromAddr === '' && $a) $fromAddr = $a[0] === 'vessel' ? '' : $a[3]; if ($toAddr === '' && $b) $toAddr = $b[0] === 'vessel' ? '' : $b[3];   /* a vessel without address typed: the last address used for it is filled in when the transport is saved */
    $P = ['title' => mb_substr($from . ' → ' . $to, 0, 200), 'from_name' => $from, 'to_name' => $to, 'driver_id' => $driver, 'plan_date' => $plan, 'win_from' => substr($start, 0, 5), 'to_kind' => ($b && in_array($b[0], ['warehouse', 'vessel'], true)) ? $b[0] : 'other'];
    if ($a && $a[0] === 'warehouse') { $P['from_kind'] = 'warehouse'; $P['from_wh'] = $a[1]; } elseif ($a && $a[0] === 'vessel') { $P['from_kind'] = 'vessel'; $P['from_vessel_id'] = $a[1]; }
    if ($b && $b[0] === 'warehouse') $P['warehouse_id'] = $b[1]; elseif ($b && $b[0] === 'vessel') $P['to_vessel_id'] = $b[1];
    if ($fromAddr !== '') $P['from_addr'] = $fromAddr; if ($toAddr !== '') $P['to_addr'] = $toAddr;
    $keep = !empty($_POST['q_keep']) && drv_places_has() ? array_filter([!$a && $fromAddr !== '' ? [$from, $fromAddr] : null, !$b && $toAddr !== '' && mb_strtolower($to) !== mb_strtolower($from) ? [$to, $toAddr] : null]) : [];
    $_POST = $P; $id = drv_save_from_post();
    foreach ($keep as $k) { try { drv_place_put($k[0], $k[1]); } catch (Throwable $e) {} }
    return $id;
}
const DRV_PLACES_MAX = 1000;
/** A place into the address book; a name that exists gets the new address. Returns its id. */
function drv_place_put(string $name, string $addr): int {
    if (!drv_places_has()) throw new RuntimeException(t('drv.ab_need_db')); $name = drv_clean($name, 160); $addr = drv_clean($addr, 255); if ($name === '' || $addr === '') throw new RuntimeException(t('drv.ab_e_need'));
    $u = current_user(); $old = one('SELECT id FROM drv_places WHERE name = ? ORDER BY is_active DESC, id LIMIT 1', [$name]);
    if ($old) { q('UPDATE drv_places SET address = ?, is_active = 1 WHERE id = ?', [$addr, (int)$old['id']]); return (int)$old['id']; }
    if ((int) scalar('SELECT COUNT(*) FROM drv_places WHERE is_active = 1') >= DRV_PLACES_MAX) throw new RuntimeException(t('drv.ab_e_many', ['n' => DRV_PLACES_MAX]));
    q('INSERT INTO drv_places (name, address, created_by, created_name) VALUES (?,?,?,?)', [$name, $addr, (int)($u['id'] ?? 0) ?: null, (string)($u['full_name'] ?? '')]); return (int) db()->lastInsertId();
}
function drv_place_save_from_post(): int { require_drv(); return drv_place_put(is_string($_POST['name'] ?? null) ? $_POST['name'] : '', is_string($_POST['address'] ?? null) ? $_POST['address'] : ''); }
function drv_place_del_from_post(): string { require_drv(); if (!drv_places_has()) throw new RuntimeException(t('drv.ab_need_db')); $r = one('SELECT id, name FROM drv_places WHERE id = ? AND is_active = 1', [(int)($_POST['id'] ?? 0)]); if (!$r) throw new RuntimeException(t('err.notfound')); q('UPDATE drv_places SET is_active = 0 WHERE id = ?', [(int)$r['id']]); return (string)$r['name']; }
/** The saved places for the settings card: search and page. */
function drv_places_list(string $q, int $limit, int $offset, ?int &$total = null): array {
    $total = 0; if (!drv_places_has()) return []; $w = ' FROM drv_places WHERE is_active = 1'; $a = []; $q = trim($q); if ($q !== '') { $w .= ' AND (name LIKE ? OR address LIKE ?)'; $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($q, 0, 80)) . '%'; $a = [$like, $like]; }
    $total = (int) scalar('SELECT COUNT(*)' . $w, $a); return all('SELECT id, name, address, created_name, created_at' . $w . ' ORDER BY name, id LIMIT ' . max(1, min(100, $limit)) . ' OFFSET ' . max(0, $offset), $a);
}
/** POST drv_assign: ids[] + driver_id + plan_date (+ vehicle) — jobs of the pool, or of another run, given to a person and a day. */
function drv_assign_from_post(): int {
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))))), 0, 60); $driver = (int)($_POST['driver_id'] ?? 0); $date = drv_date((string)($_POST['plan_date'] ?? '')); $P = drv_people();
    if (!$ids) throw new RuntimeException(t('drv.e_pick')); if (!$driver || !isset($P[$driver]) || !$date) throw new RuntimeException(t('drv.e_assign')); $veh = drv_vehicle_in((string)($_POST['vehicle'] ?? '')); $n = 0;
    foreach ($ids as $id) { $j = drv_load($id); if (!$j || in_array($j['status'], ['delivered', 'cancelled'], true)) continue; $st = $j['status'] === 'collected' ? 'collected' : 'planned'; $prev = (int)$j['driver_id'];
        q('UPDATE drv_jobs SET driver_id = ?, driver_name = ?, plan_date = ?, seq = ?, status = ?, vehicle = IF(? <> \'\', ?, vehicle), fail_note = NULL, updated_at = NOW() WHERE id = ?', [$driver, $P[$driver]['name'], $date, drv_next_seq($driver, $date, $id), $st, $veh, $veh, $id]);
        drv_log($id, 'assign', $P[$driver]['name'] . ' · ' . $date); $n++; $j2 = drv_load($id); if (drv_geo_fill($j2)) $j2 = drv_load($id); if ($prev && $prev !== $driver) drv_tell([$prev], $j, 'removed'); drv_tell([$driver], $j2, 'assigned'); drv_tell(array_diff(drv_followers($j2), [$driver]), $j2, 'planned', $P[$driver]['name']); }
    return $n;
}
/** POST drv_move: id + dir (up|down) — the order of the stops in a run, also while it is under way. */
function drv_move_from_post(): void {
    $j = drv_load((int)($_POST['id'] ?? 0)); if (!$j || !in_array($j['status'], DRV_OPEN, true) || !$j['driver_id'] || !$j['plan_date']) throw new RuntimeException(t('err.notfound'));
    $run = all("SELECT id, seq FROM drv_jobs WHERE driver_id = ? AND plan_date = ? AND status IN ('planned','collected') ORDER BY seq, id", [(int)$j['driver_id'], (string)$j['plan_date']]); $ids = array_map(fn($r) => (int)$r['id'], $run);
    $i = array_search((int)$j['id'], $ids, true); $k = ($_POST['dir'] ?? '') === 'up' ? $i - 1 : $i + 1; if ($i === false || $k < 0 || $k >= count($ids)) return; [$ids[$i], $ids[$k]] = [$ids[$k], $ids[$i]];
    foreach ($ids as $n => $x) q('UPDATE drv_jobs SET seq = ? WHERE id = ?', [$n + 1, $x]); drv_log((int)$j['id'], 'order', (string)($k + 1)); drv_tell([(int)$j['driver_id']], drv_load((int)$j['id']) ?: $j, 'changed');
}
/** POST drv_state: id + to (pool | cancelled) + note — back to the pool, or cancelled. */
function drv_state_from_post(): array {
    $j = drv_load((int)($_POST['id'] ?? 0)); if (!$j) throw new RuntimeException(t('err.notfound')); $to = (string)($_POST['to'] ?? ''); $note = drv_clean((string)($_POST['note'] ?? ''), 300);
    if ($j['status'] === 'delivered' || $j['status'] === 'cancelled') throw new RuntimeException(t('drv.e_closed'));
    if ($to === 'pool') { if ($j['status'] === 'collected') throw new RuntimeException(t('drv.e_collected')); q("UPDATE drv_jobs SET status = 'pool', driver_id = NULL, driver_name = '', plan_date = NULL, seq = 0, updated_at = NOW() WHERE id = ?", [(int)$j['id']]); drv_log((int)$j['id'], 'pool', $note ?: null); }
    elseif ($to === 'cancelled') { if ($note === '') throw new RuntimeException(t('drv.e_reason')); q("UPDATE drv_jobs SET status = 'cancelled', fail_note = ?, updated_at = NOW() WHERE id = ?", [$note, (int)$j['id']]); drv_log((int)$j['id'], 'cancel', $note); }
    else throw new RuntimeException(t('err.notfound'));
    if ((int)$j['driver_id'] && in_array($j['status'], DRV_OPEN, true)) drv_tell([(int)$j['driver_id']], $j, 'removed', $note);
    return $j;
}

/* ---- the driver */
function drv_is_mine(array $j): bool { $u = current_user(); return $u && is_staff() && (int)$j['driver_id'] === (int)$u['id']; }
/** One press of the driver: collected | delivered | failed. $p: lat, lng, acc, received_by, note. The dispatcher may press for him (written in the history). */
function drv_mark(int $id, string $what, array $p): array {
    $j = drv_load($id); if (!$j) throw new RuntimeException(t('err.notfound')); $mine = drv_is_mine($j); if (!$mine && !drv_can()) throw new RuntimeException(t('err.noaccess'));
    $c = drv_coord($p['lat'] ?? null, $p['lng'] ?? null); $acc = isset($p['acc']) && is_numeric($p['acc']) ? max(0, min(100000, (int)$p['acc'])) : null; $note = drv_clean((string)($p['note'] ?? ''), 300); $u = current_user(); $by = $mine ? null : (string)($u['full_name'] ?? '');
    if ($what === 'collected') { if ($j['status'] !== 'planned') throw new RuntimeException(t('drv.e_state'));
        $n = q("UPDATE drv_jobs SET status = 'collected', collected_at = NOW(), c_lat = ?, c_lng = ?, c_acc = ?, updated_at = NOW() WHERE id = ? AND status = 'planned'", [$c[0] ?? null, $c[1] ?? null, $c ? $acc : null, $id])->rowCount(); if (!$n) throw new RuntimeException(t('drv.e_state'));
        if (!empty($j['po_id']) && function_exists('po_event')) { try { po_event((int)$j['po_id'], 'transport', t('drv.po_ev_collected', ['no' => (string)$j['job_no'], 'n' => (string)$j['driver_name']])); } catch (Throwable $e) {} }
        if (!empty($j['dn_id']) && function_exists('dns_by_transport')) dns_by_transport((int)$j['dn_id'], $j); drv_sub_log($j, t('drv.po_ev_collected', ['no' => (string)$j['job_no'], 'n' => (string)$j['driver_name']])); }   // R97-364: the goods left the warehouse with our driver — the note is shipped
    elseif ($what === 'delivered') { if ($j['status'] !== 'collected') throw new RuntimeException(t('drv.e_first'));
        $n = q("UPDATE drv_jobs SET status = 'delivered', delivered_at = NOW(), d_lat = ?, d_lng = ?, d_acc = ?, received_by = ?, updated_at = NOW() WHERE id = ? AND status = 'collected'", [$c[0] ?? null, $c[1] ?? null, $c ? $acc : null, drv_clean((string)($p['received_by'] ?? ''), 120) ?: null, $id])->rowCount(); if (!$n) throw new RuntimeException(t('drv.e_state'));
        if (!empty($j['po_id']) && function_exists('po_event')) { try { po_event((int)$j['po_id'], 'transport', t('drv.po_ev_delivered', ['no' => (string)$j['job_no'], 'to' => (string)$j['to_name']])); } catch (Throwable $e) {} }
        if (!empty($j['dn_id']) && function_exists('dns_transport_note')) dns_transport_note((int)$j['dn_id'], t('drv.po_ev_delivered', ['no' => (string)$j['job_no'], 'to' => (string)$j['to_name']]) . ((string)($p['received_by'] ?? '') !== '' ? ' · ' . drv_clean((string)$p['received_by'], 120) : '')); drv_sub_log($j, t('drv.po_ev_delivered', ['no' => (string)$j['job_no'], 'to' => (string)$j['to_name']])); }
    elseif ($what === 'failed') { if (!in_array($j['status'], DRV_OPEN, true)) throw new RuntimeException(t('drv.e_state')); if ($note === '') throw new RuntimeException(t('drv.e_reason'));
        q("UPDATE drv_jobs SET status = 'failed', fail_note = ?, updated_at = NOW() WHERE id = ?", [$note, $id]); }
    else throw new RuntimeException(t('err.notfound'));
    drv_log($id, $what, trim(($by !== null ? '(' . $by . ') ' : '') . ($c ? $c[0] . ',' . $c[1] . ' ' : '') . $note) ?: null); if ($mine && $c) drv_pos_write((int)$u['id'], $c, $acc);
    $j2 = drv_load($id) ?: $j; drv_tell(drv_followers($j2), $j2, $what, $what === 'failed' ? $note : (string)$j2['driver_name']);
    return $j2;
}
/** The jobs of the signed-in person: open ones up to 14 days ahead (late ones included) and what he delivered today. */
/* ---- R97-438: a transport the driver registers himself from the app — it goes straight on his own run; he may cancel or delete it while nothing is collected.
 * Who: the regular drivers (Transport & drivers › Regular drivers). The office is told by the bell when one is added, cancelled or deleted. */
const DRV_SELF_PER_DAY = 20; const DRV_SELF_DAYS_AHEAD = 14;
function drv_self_can(): bool { $u = current_user(); return (bool)$u && is_staff() && drv_has() && in_array((int)$u['id'], drv_regular(), true); }
function drv_self_is(array $j): bool { $u = current_user(); return (bool)$u && (int)($j['created_by'] ?? 0) === (int)$u['id'] && (int)($j['driver_id'] ?? 0) === (int)$u['id'] && (string)($j['src'] ?? '') === 'other' && empty($j['po_id']) && empty($j['dn_id']) && empty($j['ps_id']) && empty($j['chain_id']); }
/** May he still take it back: his own, and nothing collected yet. */
function drv_self_open(array $j): bool { return drv_self_is($j) && (string)$j['status'] === 'planned'; }
function drv_self_today(): int { $u = current_user(); return (int) scalar("SELECT COUNT(*) FROM drv_jobs WHERE created_by = ? AND driver_id = ? AND src = 'other' AND po_id IS NULL AND dn_id IS NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)", [(int)$u['id'], (int)$u['id']]); }
/** Names offered while he types: saved places, warehouses and vessels — not the customers and suppliers. */
function drv_self_places(): array {
    $o = []; $seen = []; $add = function (string $n, string $a) use (&$o, &$seen) { $n = trim($n); $k = mb_strtolower($n); if ($n === '' || isset($seen[$k]) || count($o) >= 400) return; $seen[$k] = 1; $o[] = ['name' => $n, 'addr' => trim($a)]; };
    try { if (drv_places_has()) foreach (all('SELECT name, address FROM drv_places WHERE is_active = 1 ORDER BY name LIMIT 300') as $r) $add((string)$r['name'], (string)$r['address']); } catch (Throwable $e) {}
    try { foreach ((function_exists('stk_warehouses') ? stk_warehouses() : []) as $w) $add(trim((string)$w['code'] . ' ' . (string)$w['name']), (string)($w['location'] ?? '')); } catch (Throwable $e) {}
    try { if (drv_x_has()) foreach (drv_vessels() as $v) $add((string)$v['name'], (string)($v['yard'] ?? '')); } catch (Throwable $e) {}
    return $o;
}
function drv_self_tell(array $j, string $key): void {
    try { $u = current_user(); $to = array_values(array_diff(array_unique(array_merge(drv_wh_ids(), function_exists('prq_proc_ids') ? prq_proc_ids() : [])), [(int)$u['id']]));
        if ($to && function_exists('nf_push')) nf_push($to, 'drv', 'drv:self:' . (int)$j['id'] . ':' . $key, t('drv.self_nf_' . $key, ['n' => (string)$u['full_name'], 'no' => (string)$j['job_no']]), trim((string)$j['from_name'] . ' → ' . (string)$j['to_name'] . ' · ' . fmt_date((string)$j['plan_date'])), url('drivers', $key === 'deleted' ? [] : ['id' => (int)$j['id']]), (int)$u['id'], (string)$u['full_name']); } catch (Throwable $e) {}
}
/** A new transport of the driver himself: pick-up and drop-off (name, address), day, start time, note. Returns the id. */
function drv_self_new(array $in): int {
    require_staff(); if (!drv_self_can()) throw new RuntimeException(t('drv.self_noaccess')); if (drv_self_today() >= DRV_SELF_PER_DAY) throw new RuntimeException(t('drv.gp_e_day', ['n' => DRV_SELF_PER_DAY]));
    $s = fn(string $k) => is_string($in[$k] ?? null) ? (string)$in[$k] : ''; $u = current_user();
    $day = drv_date($s('date')) ?: drv_today(); if ($day > date('Y-m-d', strtotime('+' . DRV_SELF_DAYS_AHEAD . ' days'))) throw new RuntimeException(t('drv.self_e_far', ['n' => DRV_SELF_DAYS_AHEAD]));
    $now = function_exists('tz_local') ? tz_local(date('Y-m-d H:i:s')) : null; $time = drv_time($s('time')) ?: ($now ? $now->format('H:i') : date('H:i')) . ':00';   // no time given: now, on the clock of the portal $note = drv_clean($s('note'), 600);
    $_POST = ['q_from' => $s('from'), 'q_to' => $s('to'), 'q_from_addr' => $s('from_addr'), 'q_to_addr' => $s('to_addr'), 'driver_id' => (int)$u['id'], 'plan_date' => $day, 'q_start' => substr($time, 0, 5)];
    return stk_tx(function () use ($note) { $id = drv_quick_from_post(); if ($note !== '') q('UPDATE drv_jobs SET note = ? WHERE id = ?', [$note, $id]); drv_log($id, 'self', t('drv.self_log_new')); $j = drv_load($id); drv_self_tell($j, 'new'); return $id; });
}
/** cancel: stays in the history as cancelled, with the reason · delete: removed, the office is told. Only his own, only while nothing is collected. */
function drv_self_end(int $id, string $what, string $note = ''): void {
    require_staff(); $j = drv_load($id); if (!$j || !drv_self_is($j)) throw new RuntimeException(t('err.notfound'));
    if ((string)$j['status'] !== 'planned') throw new RuntimeException(t($j['status'] === 'collected' ? 'drv.self_e_collected' : 'drv.e_closed'));
    $note = drv_clean($note, 300);
    if ($what === 'cancel') { $why = t('drv.self_cancelled_by') . ($note !== '' ? ' — ' . $note : ''); if (!q("UPDATE drv_jobs SET status = 'cancelled', fail_note = ?, updated_at = NOW() WHERE id = ? AND status = 'planned'", [mb_substr($why, 0, 300), $id])->rowCount()) throw new RuntimeException(t('drv.e_closed')); drv_log($id, 'cancel', $why); drv_self_tell($j, 'cancelled'); }
    elseif ($what === 'delete') { stk_tx(function () use ($id) { if (!q("DELETE FROM drv_jobs WHERE id = ? AND status = 'planned'", [$id])->rowCount()) throw new RuntimeException(t('drv.e_closed')); q('DELETE FROM drv_log WHERE job_id = ?', [$id]); return 1; }); drv_self_tell($j, 'deleted'); }
    else throw new RuntimeException(t('err.notfound'));
}
function drv_mine(): array {
    $u = current_user(); if (!$u || !is_staff() || !drv_has()) return [];
    $rows = all(DRV_SELECT . " WHERE j.driver_id = ? AND ((j.status IN ('planned','collected') AND j.plan_date <= DATE_ADD(?, INTERVAL 14 DAY)) OR (j.status = 'delivered' AND DATE(j.delivered_at) >= DATE_SUB(?, INTERVAL 1 DAY))) ORDER BY (j.status = 'delivered'), j.plan_date, j.seq, j.id LIMIT 120", [(int)$u['id'], drv_today(), drv_today()]);
    $by = []; $rest = []; foreach ($rows as $r) { if (in_array($r['status'], DRV_OPEN, true)) $by[(string)$r['plan_date']][] = $r; else $rest[] = $r; }   // R97-366: each day in the order of its stops
    $out = []; foreach ($by as $day) $out = array_merge($out, drv_sort_by_stops($day)); return array_merge($out, $rest);
}
function drv_mine_open(): int { static $n = null; if ($n === null) { $u = current_user(); try { $n = ($u && drv_has()) ? (int) scalar("SELECT COUNT(*) FROM drv_jobs WHERE driver_id = ? AND status IN ('planned','collected')", [(int)$u['id']]) : 0; } catch (Throwable $e) { $n = 0; } } return $n; }
/** The position is taken only from a person who has an open job today or late. */
function drv_tracked(int $uid): bool { return $uid > 0 && (bool) scalar("SELECT 1 FROM drv_jobs WHERE driver_id = ? AND status IN ('planned','collected') AND plan_date <= ? LIMIT 1", [$uid, drv_today()]); }
function drv_pos_write(int $uid, array $c, ?int $acc): void { try { q('INSERT INTO drv_pos (user_id, lat, lng, acc, at) VALUES (?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE lat = VALUES(lat), lng = VALUES(lng), acc = VALUES(acc), at = NOW()', [$uid, $c[0], $c[1], $acc]); } catch (Throwable $e) {} }
function drv_pos_save($lat, $lng, $acc): bool { $u = current_user(); $c = drv_coord($lat, $lng); if (!$u || !$c || !drv_has() || !drv_tracked((int)$u['id'])) return false; drv_pos_write((int)$u['id'], $c, is_numeric($acc) ? max(0, min(100000, (int)$acc)) : null); return true; }
/** Last positions [user id => row]; old ones are deleted, and those of people with no open job. */
function drv_positions(): array {
    drv_weekly();
    try { q('DELETE FROM drv_pos WHERE at < DATE_SUB(NOW(), INTERVAL ' . DRV_POS_HOURS . " HOUR) OR user_id NOT IN (SELECT driver_id FROM drv_jobs WHERE status IN ('planned','collected') AND driver_id IS NOT NULL)");
        $o = []; foreach (all('SELECT * FROM drv_pos') as $r) $o[(int)$r['user_id']] = $r; return $o; } catch (Throwable $e) { return []; }
}

/* ---- lists */
function drv_filter(): array { $st = (string)($_GET['st'] ?? ''); return ['date' => drv_date((string)($_GET['date'] ?? '')) ?: drv_today(), 'driver' => (int)($_GET['driver'] ?? 0), 'st' => in_array($st, DRV_ST, true) || $st === 'all' ? $st : '', 'q' => drv_clean((string)($_GET['q'] ?? ''), 80), 'project' => (int)($_GET['project'] ?? 0)]; }
function drv_where_q(string $q, array &$a): string { if ($q === '') return ''; $l = '%' . $q . '%'; array_push($a, $l, $l, $l, $l, $l); return ' AND (j.job_no LIKE ? OR j.title LIKE ? OR j.from_name LIKE ? OR j.to_name LIKE ? OR j.driver_name LIKE ?)'; }
/** The pool: not given to anybody, or reported «could not be done». */
function drv_pool(string $q, int $limit, int $offset, ?int &$total = null): array { $a = []; $w = " WHERE j.status IN ('pool','failed')" . drv_where_q($q, $a); $total = (int) scalar('SELECT COUNT(*) FROM drv_jobs j' . $w, $a); return all(DRV_SELECT . $w . ' ORDER BY (j.status = \'failed\') DESC, COALESCE(j.ready_date, DATE(j.created_at)), j.id LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset, $a); }
/** The runs of a day: jobs planned for the day, plus open jobs of earlier days (late). */
function drv_day(array $F): array { $a = [$F['date'], $F['date']]; $w = " WHERE ((j.plan_date = ? AND j.status IN ('planned','collected','delivered')) OR (j.plan_date < ? AND j.status IN ('planned','collected')))"; if ($F['driver']) { $w .= ' AND j.driver_id = ?'; $a[] = $F['driver']; } $w .= drv_where_q($F['q'], $a); return all(DRV_SELECT . $w . ' ORDER BY j.driver_name, j.driver_id, (j.status = \'delivered\'), j.plan_date, j.seq, j.id LIMIT 400', $a); }
function drv_history(array $F, int $limit, int $offset, ?int &$total = null): array { $a = []; $w = ' WHERE 1 = 1'; if ($F['st'] !== '' && $F['st'] !== 'all') { $w .= ' AND j.status = ?'; $a[] = $F['st']; } if ($F['driver']) { $w .= ' AND j.driver_id = ?'; $a[] = $F['driver']; } $w .= drv_where_q($F['q'], $a); $total = (int) scalar('SELECT COUNT(*) FROM drv_jobs j' . $w, $a); return all(DRV_SELECT . $w . ' ORDER BY j.id DESC LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset, $a); }
function drv_of(string $col, int $id): array { if (!drv_has() || !$id || !in_array($col, ['po_id', 'dn_id'], true)) return []; try { return all(DRV_SELECT . " WHERE j.$col = ? AND j.status <> 'cancelled' ORDER BY j.id DESC LIMIT 20", [$id]); } catch (Throwable $e) { return []; } }

/* ---- purchase orders to collect (GAS-CP-R97-360): confirmed orders with lines still to come and no transport under way */
function drv_po_open(string $q, int $limit, int $offset, ?int &$total = null, int $projectId = 0): array {
    if (!drv_has() || !function_exists('po_has') || !po_has()) { $total = 0; return []; } $a = [];
    $w = " FROM po_orders o JOIN companies co ON co.id = o.supplier_id LEFT JOIN projects p ON p.id = o.project_id LEFT JOIN vessels v ON v.id = p.vessel_id LEFT JOIN inv_warehouses w ON w.id = o.warehouse_id
           WHERE o.kind = 'po' AND o.status IN ('confirmed','partial') AND EXISTS (SELECT 1 FROM po_lines l WHERE l.order_id = o.id AND l.status IN ('open','partial'))
           AND NOT EXISTS (SELECT 1 FROM drv_jobs j WHERE j.po_id = o.id AND j.status IN ('pool','planned','collected','failed'))";
    if ($projectId) { $w .= ' AND o.project_id = ?'; $a[] = $projectId; }   // R97-366: the orders of one project
    if ($q !== '') { $l = '%' . $q . '%'; $w .= ' AND (o.po_no LIKE ? OR o.title LIKE ? OR co.name LIKE ? OR p.project_code LIKE ?)'; array_push($a, $l, $l, $l, $l); }
    try { $total = (int) scalar('SELECT COUNT(*)' . $w, $a);
        return all("SELECT o.id, o.po_no, o.title, o.status, o.incoterms, COALESCE(o.expected_date, o.delivery_date) AS due, co.name AS supplier, co.city, p.project_code, v.name AS vessel, w.code AS wh_code,
                    (SELECT COUNT(*) FROM po_lines l WHERE l.order_id = o.id AND l.status IN ('open','partial')) AS n_open" . $w . ' ORDER BY (COALESCE(o.expected_date, o.delivery_date) IS NULL), COALESCE(o.expected_date, o.delivery_date), o.id LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset, $a);
    } catch (Throwable $e) { $total = 0; return []; }
}
/** POST drv_po_add: po[] (+ driver_id + plan_date, vehicle) — a transport for each ticked order: given to the driver at once, or put in the list to be programmed. Returns [made, refused]. */
function drv_po_add_from_post(): array {
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array)($_POST['po'] ?? []))))), 0, 40); if (!$ids) throw new RuntimeException(t('drv.e_pick'));
    $driver = (int)($_POST['driver_id'] ?? 0); $date = drv_date((string)($_POST['plan_date'] ?? '')); if ($driver && !$date) throw new RuntimeException(t('drv.e_assign')); $veh = drv_vehicle_in((string)($_POST['vehicle'] ?? '')); $keep = $_POST; $ok = 0; $bad = 0;
    foreach ($ids as $id) { if (scalar("SELECT 1 FROM drv_jobs WHERE po_id = ? AND status IN ('pool','planned','collected','failed') LIMIT 1", [$id])) { $bad++; continue; }
        $_POST = ['po_id' => $id] + ($driver ? ['driver_id' => $driver, 'plan_date' => $date, 'vehicle' => $veh] : []); try { drv_save_from_post(); $ok++; } catch (RuntimeException $e) { $bad++; } }
    $_POST = $keep; return [$ok, $bad];
}

/* ---- delivery notes ready in the warehouse (GAS-CP-R97-364): issued, not yet shipped, no transport under way */
function drv_dn_ready(string $q, int $limit, int $offset, ?int &$total = null): array {
    if (!drv_has() || !function_exists('dns_has') || !dns_has()) { $total = 0; return []; } $a = [];
    $w = " FROM inv_delivery_notes d LEFT JOIN inv_warehouses w ON w.id = d.warehouse_id LEFT JOIN inv_warehouses tw ON tw.id = d.to_warehouse_id LEFT JOIN projects p ON p.id = d.project_id LEFT JOIN vessels v ON v.id = d.vessel_id LEFT JOIN companies co ON co.id = d.company_id
           WHERE d.status = 'issued' AND d.ship = 'ready' AND NOT EXISTS (SELECT 1 FROM drv_jobs j WHERE j.dn_id = d.id AND j.status IN ('pool','planned','collected','failed'))";
    if ($q !== '') { $l = '%' . $q . '%'; $w .= ' AND (d.dn_no LIKE ? OR co.name LIKE ? OR v.name LIKE ? OR p.project_code LIKE ? OR d.ref_no LIKE ?)'; array_push($a, $l, $l, $l, $l, $l); }
    try { $total = (int) scalar('SELECT COUNT(*)' . $w, $a);
        return all("SELECT d.id, d.dn_no, d.kind, d.issued_at, d.address, d.attention, w.code AS wh_code, tw.code AS to_wh_code, tw.name AS to_wh_name, p.project_code, v.name AS vessel, co.name AS company, (SELECT COUNT(*) FROM inv_dn_lines l WHERE l.dn_id = d.id) AS n_lines" . $w . ' ORDER BY d.issued_at, d.id LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset, $a);
    } catch (Throwable $e) { $total = 0; return []; }
}
/** POST drv_dn_add: dn[] (+ driver_id + plan_date, vehicle) — a transport for each ticked delivery note. Returns [made, refused]. */
function drv_dn_add_from_post(): array {
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array)($_POST['dn'] ?? []))))), 0, 40); if (!$ids) throw new RuntimeException(t('drv.e_pick'));
    $driver = (int)($_POST['driver_id'] ?? 0); $date = drv_date((string)($_POST['plan_date'] ?? '')); if ($driver && !$date) throw new RuntimeException(t('drv.e_assign')); $veh = drv_vehicle_in((string)($_POST['vehicle'] ?? '')); $keep = $_POST; $ok = 0; $bad = 0;
    foreach ($ids as $id) { if (scalar("SELECT 1 FROM drv_jobs WHERE dn_id = ? AND status IN ('pool','planned','collected','failed') LIMIT 1", [$id]) || !scalar("SELECT 1 FROM inv_delivery_notes WHERE id = ? AND status = 'issued' AND ship = 'ready'", [$id])) { $bad++; continue; }
        $_POST = ['dn_id' => $id] + ($driver ? ['driver_id' => $driver, 'plan_date' => $date, 'vehicle' => $veh] : []); try { drv_save_from_post(); $ok++; } catch (RuntimeException $e) { $bad++; } }
    $_POST = $keep; return [$ok, $bad];
}

/** The placed purchase orders a transport can be made for, grouped by project — for «New transport». [project label => [[id, label], …]] */
function drv_po_pick(int $projectId = 0): array {
    if (!drv_has() || !function_exists('po_has') || !po_has()) return []; $a = []; $w = '';
    if ($projectId) { $w = ' AND o.project_id = ?'; $a[] = $projectId; }
    try { $rows = all("SELECT o.id, o.po_no, o.title, o.status, co.name AS supplier, p.project_code, p.name AS project_name, v.name AS vessel FROM po_orders o JOIN companies co ON co.id = o.supplier_id LEFT JOIN projects p ON p.id = o.project_id LEFT JOIN vessels v ON v.id = p.vessel_id
                      WHERE o.kind = 'po' AND o.status IN ('sent','awarded','confirmed','partial') AND NOT EXISTS (SELECT 1 FROM drv_jobs j WHERE j.po_id = o.id AND j.status IN ('pool','planned','collected','failed'))" . $w . ' ORDER BY (p.project_code IS NULL), p.project_code, o.id DESC LIMIT 400', $a); } catch (Throwable $e) { return []; }
    $g = []; foreach ($rows as $r) { $k = trim((string)($r['project_code'] ?? '') . ' ' . (string)($r['vessel'] ?? '')) ?: t('drv.no_project'); $g[$k][] = [(int)$r['id'], mb_strimwidth(trim((string)$r['po_no'] . ' · ' . (string)$r['supplier'] . ((string)($r['title'] ?? '') !== '' ? ' · ' . $r['title'] : '')), 0, 110, '…')]; }
    return $g;
}

/* ---- transport for a subcontract line of a production order (GAS-CP-R97-367) */
function drv_sub_has(): bool { static $h = null; if ($h === null) { try { $h = drv_has() && (bool) scalar("SHOW COLUMNS FROM drv_jobs LIKE 'ps_id'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** $dir: collect = from the subcontractor to us · deliver = from us to the subcontractor. «Us» = the default warehouse. */
function drv_prefill_sub(array $ps, string $dir): array {
    $c = !empty($ps['company_id']) ? (one('SELECT name, address, postal_code, city, country, phone FROM companies WHERE id = ?', [(int)$ps['company_id']]) ?: []) : [];
    $sub = ['name' => (string)($c['name'] ?? $ps['supplier']), 'addr' => trim(implode(', ', array_filter([(string)($c['address'] ?? ''), trim((string)($c['postal_code'] ?? '') . ' ' . (string)($c['city'] ?? '')), (string)($c['country'] ?? '')], 'strlen'))), 'contact' => (string)($c['phone'] ?? '')];
    $w = one('SELECT id, code, name, location FROM inv_warehouses WHERE is_active = 1 ORDER BY is_default DESC, id LIMIT 1') ?: []; $own = ['name' => trim((string)($w['code'] ?? '') . ' ' . (string)($w['name'] ?? '')) ?: 'Golden A/S', 'addr' => (string)($w['location'] ?? ''), 'contact' => ''];
    $deliver = $dir === 'deliver'; $from = $deliver ? $own : $sub; $to = $deliver ? $sub : $own;
    return ['src' => 'sub', 'ps_id' => (int)$ps['id'], 'title' => mb_substr(trim((string)$ps['order_no'] . ' ' . (string)$ps['scope']), 0, 200), 'from_name' => $from['name'], 'from_addr' => $from['addr'], 'from_contact' => $from['contact'],
            'to_kind' => $deliver ? 'other' : 'warehouse', 'to_name' => $to['name'], 'to_addr' => $to['addr'], 'to_contact' => $to['contact'], 'warehouse_id' => $deliver ? null : ((int)($w['id'] ?? 0) ?: null), 'project_id' => (int)($ps['project_id'] ?? 0) ?: null, 'ready_date' => $ps['due_at'] ?? null];
}
/** The transports of the subcontract lines of a page: [line id => jobs, newest first] — one query. */
function drv_sub_live(): array { static $m = null; if ($m !== null) return $m; $m = []; if (!drv_sub_has()) return $m; try { foreach (all(DRV_SELECT . " WHERE j.ps_id IS NOT NULL AND j.status <> 'cancelled' ORDER BY j.id DESC LIMIT 600") as $r) $m[(int)$r['ps_id']][] = $r; } catch (Throwable $e) {} return $m; }
function drv_sub_log(array $j, string $text): void { if (empty($j['ps_id']) || !function_exists('psa_row') || !function_exists('pd_log')) return; try { $ps = psa_row((int)$j['ps_id']); if ($ps) pd_log((int)$ps['order_id'], 'sub_update', '🚚 ' . $text . ' · ' . (string)$ps['supplier'], !empty($ps['unit_id']) ? (int)$ps['unit_id'] : null); } catch (Throwable $e) {} }
/** The cell «Transport» of a subcontract line: its transports with the line of the run while one is under way, and the form to program one. */
function drv_sub_cell(array $ps): string {
    if (!drv_sub_has() || !is_staff()) return ''; $jobs = array_slice(drv_sub_live()[(int)$ps['id']] ?? [], 0, 4); $h = '';
    static $pos = null;
    foreach ($jobs as $j) { $h .= '<div style="margin-bottom:4px;">' . drv_job_line($j) . '</div>';
        if (in_array($j['status'], DRV_OPEN, true) && $j['driver_id'] && $j['plan_date']) { if ($pos === null) $pos = drv_positions(); $run = drv_run_of((int)$j['driver_id'], (string)$j['plan_date']); if ($run) $h .= drv_css_once() . '<div class="drv-po-run">' . drv_line_html($run, $pos[(int)$j['driver_id']] ?? null, (int)$j['id'], true) . '</div>'; } }
    $open = array_filter($jobs, fn($j) => in_array($j['status'], ['pool', 'planned', 'collected', 'failed'], true));
    if (drv_can() && !$open && ($ps['status'] ?? '') !== 'cancelled') $h .= '<details' . ($jobs ? '' : '') . '><summary class="hint">🚚 ' . tt('drv.sub_new') . '</summary><form method="post" action="' . e(url('drivers')) . '" data-lock style="display:grid;gap:6px;margin-top:6px;max-width:260px;">' . csrf_field() . '<input type="hidden" name="action" value="drv_save"><input type="hidden" name="ps_id" value="' . (int)$ps['id'] . '"><input type="hidden" name="back" value="sub">'
        . '<select name="dir" data-nosearch><option value="collect">' . tt('drv.sub_collect') . '</option><option value="deliver">' . tt('drv.sub_deliver') . '</option></select><select name="driver_id">' . drv_people_options() . '</select><input type="date" name="plan_date" title="' . tt('drv.f_day') . '">' . drv_vehicle_field() . '<button class="btn btn--sm" type="submit">🚚 ' . tt('drv.sub_go') . '</button></form></details>';
    return $h !== '' ? $h : '<span class="hint">—</span>';
}

/* ---- small pieces of pages */
function drv_when(array $j): string { $h = ''; if (!empty($j['plan_date'])) $h .= fmt_date((string)$j['plan_date']); if (!empty($j['win_from']) || !empty($j['win_to'])) $h .= ' ' . substr((string)($j['win_from'] ?? ''), 0, 5) . '–' . substr((string)($j['win_to'] ?? ''), 0, 5); return trim($h); }
function drv_stamp(array $j, string $k): string { $at = $j[$k === 'c' ? 'collected_at' : 'delivered_at'] ?? null; if (!$at) return ''; $m = drv_pos_url($j[$k . '_lat'] ?? null, $j[$k . '_lng'] ?? null); return e(fmt_datetime((string)$at)) . ($m !== '' ? ' <a href="' . e($m) . '" target="_blank" rel="noopener noreferrer" title="' . tt('drv.map') . '">📍</a>' : ''); }
/** The line of a job for the purchase order and the delivery note pages. */
function drv_job_line(array $j): string {
    $h = (drv_can() ? '<a href="' . url('drivers', ['id' => (int)$j['id']]) . '" style="font-family:var(--mono);">' . e((string)$j['job_no']) . '</a>' : '<span style="font-family:var(--mono);">' . e((string)$j['job_no']) . '</span>') . ' ' . drv_pill((string)$j['status']);
    if ((string)$j['driver_name'] !== '') $h .= ' · 🚚 ' . e((string)$j['driver_name']); $w = drv_when($j); if ($w !== '' && in_array($j['status'], ['planned', 'collected'], true)) $h .= ' · ' . e($w);
    $h .= drv_extra_html($j) . ' · → ' . e((string)$j['to_name']); if ($j['collected_at']) $h .= ' · ' . tt('drv.s_collected') . ' ' . drv_stamp($j, 'c'); if ($j['delivered_at']) $h .= ' · ' . tt('drv.s_delivered') . ' ' . drv_stamp($j, 'd') . ($j['received_by'] ? ' (' . e((string)$j['received_by']) . ')' : '');
    if ($j['status'] === 'failed' && $j['fail_note']) $h .= ' — ' . e((string)$j['fail_note']); return $h;
}
function drv_block(string $col, int $refId, bool $offer, string $back): string {
    if (!drv_has() || !is_staff()) return ''; $jobs = drv_of($col, $refId); if (!$jobs && !($offer && drv_can())) return '';
    $h = '<div class="card card--tight" id="drv" style="margin-bottom:12px;border-left:4px solid var(--cp-gold,#C9A227);"><b>🚚 ' . tt('drv.block') . '</b>'; foreach ($jobs as $j) $h .= '<div style="margin-top:4px;">' . drv_job_line($j) . '</div>';
    if ($col === 'po_id') $h .= drv_po_line($refId, '', false);   // R97-362
    $open = array_filter($jobs, fn($j) => !in_array($j['status'], ['delivered'], true));
    if ($offer && drv_can() && !$open) $h .= '<form method="post" action="' . e(url('drivers')) . '" data-lock class="btn-row" style="margin-top:6px;">' . csrf_field() . '<input type="hidden" name="action" value="drv_save"><input type="hidden" name="' . ($col === 'po_id' ? 'po_id' : 'dn_id') . '" value="' . $refId . '"><input type="hidden" name="back" value="' . e($back) . '">'
        . '<label class="hint">' . tt('drv.f_driver') . ' <select name="driver_id">' . drv_people_options() . '</select></label> <label class="hint">' . tt('drv.f_day') . ' <input type="date" name="plan_date"></label> <button class="btn btn--sm" type="submit">🚚 ' . tt($col === 'po_id' ? 'drv.b_collect' : 'drv.b_deliver') . '</button> <span class="hint">' . tt('drv.block_hint') . '</span></form>';
    return $h . '</div>';
}
function drv_po_block(array $o): string { $ok = ($o['kind'] ?? 'po') === 'po' && in_array((string)$o['status'], ['sent', 'confirmed', 'partial', 'awarded'], true); return drv_block('po_id', (int)$o['id'], $ok, 'po'); }
function drv_dn_block(array $d): string { return drv_block('dn_id', (int)$d['id'], (string)($d['status'] ?? '') !== 'cancelled', 'dn'); }

/* ---- actions */
function drv_handle_action(string $action): bool {
    if (in_array($action, ['drv_gp_new', 'drv_gp_cancel', 'drv_gp_save'], true)) {   // R97-411
        require_staff(); if (!drv_has()) { flash('bad', t('drv.need_db')); redirect('dashboard'); }
        try { if ($action === 'drv_gp_save') { $n = drv_gp_save_from_post(); flash('good', t('drv.gp_saved', ['n' => $n])); redirect('drivers', ['_r' => uniqid()], '#gp'); }
            if ($action === 'drv_gp_new') { $j = drv_load(drv_gp_new_from_post()); flash('good', t('drv.gp_sent', ['no' => (string)$j['job_no']])); }
            else { $j = drv_gp_cancel_from_post(); flash('good', t('drv.gp_cancel_ok', ['no' => (string)$j['job_no']])); }
        } catch (RuntimeException $e) { flash('bad', $e->getMessage()); if ($action === 'drv_gp_save') redirect('drivers', ['_r' => uniqid()]); }
        redirect('transport_request', ['_r' => uniqid()]); return true;
    }
    if (!in_array($action, ['drv_save', 'drv_assign', 'drv_move', 'drv_state', 'drv_regular', 'drv_mark', 'drv_po_add', 'drv_dn_add', 'drv_notify', 'drv_quick', 'drv_place_save', 'drv_place_del'], true)) return false; require_staff(); if (!drv_has()) { flash('bad', t('drv.need_db')); redirect('dashboard'); }
    $keep = array_filter(['date' => drv_date((string)($_POST['date'] ?? '')), 'driver' => (int)($_POST['f_driver'] ?? 0) ?: null, '_r' => uniqid()]);
    try {
        if ($action === 'drv_mark') {   // the driver himself (My transport page), or the dispatcher for him
            $j = drv_mark((int)($_POST['id'] ?? 0), (string)($_POST['what'] ?? ''), $_POST); flash('good', t('drv.done_' . ($j['status'] === 'failed' ? 'failed' : $j['status']), ['no' => (string)$j['job_no']]));
            if (($_POST['back'] ?? '') === 'job' && drv_can()) redirect('drivers', ['id' => (int)$j['id'], '_r' => uniqid()]); redirect('my_run', ['_r' => uniqid()]);
        }
        require_drv();
        if ($action === 'drv_save') { $id = drv_save_from_post(); $j = drv_load($id); flash('good', t('drv.saved', ['no' => (string)$j['job_no']]) . (!empty($GLOBALS['drv_legs_made']) ? ' ' . t('drv.legs_made', ['n' => (int)$GLOBALS['drv_legs_made']]) : ''));
            if (($_POST['back'] ?? '') === 'sub' && !empty($j['ps_id']) && function_exists('psa_row') && ($ps_ = psa_row((int)$j['ps_id']))) redirect('production_order', ['id' => (int)$ps_['order_id'], '_r' => uniqid()], '#subs');
            if (($_POST['back'] ?? '') === 'po' && $j['po_id']) redirect('purchase_order', ['id' => (int)$j['po_id'], '_r' => uniqid()], '#drv'); if (($_POST['back'] ?? '') === 'dn' && $j['dn_id']) redirect('delivery_note', ['id' => (int)$j['dn_id'], '_r' => uniqid()], '#drv');
            redirect('drivers', ['id' => $id, '_r' => uniqid()]); }
        if ($action === 'drv_place_save' || $action === 'drv_place_del') {   // R97-425: the address book
            try { if ($action === 'drv_place_save') { drv_place_save_from_post(); flash('good', t('drv.ab_saved')); } else { $nm_ = drv_place_del_from_post(); flash('good', t('drv.ab_removed', ['n' => $nm_])); } } catch (RuntimeException $e) { flash('bad', $e->getMessage()); }
            redirect('drivers', ['ab' => 1, '_r' => uniqid()], '#ab'); }
        if ($action === 'drv_quick') { try { $id = drv_quick_from_post(); } catch (RuntimeException $e) { flash('bad', $e->getMessage()); redirect('drivers', ['new' => 1, '_r' => uniqid()], '#quick'); } $j = drv_load($id); flash('good', t('drv.q_made', ['no' => (string)$j['job_no'], 'n' => (string)$j['driver_name']])); redirect('drivers', ['date' => (string)$j['plan_date'], '_r' => uniqid()], '#runs'); }   // R97-417
        if ($action === 'drv_assign') { $n = drv_assign_from_post(); flash('good', t('drv.assigned', ['n' => $n])); redirect('drivers', ['date' => drv_date((string)($_POST['plan_date'] ?? '')) ?: drv_today(), '_r' => uniqid()]); }
        if ($action === 'drv_po_add') { [$n, $b] = drv_po_add_from_post(); flash($n ? 'good' : 'bad', t('drv.po_added', ['n' => $n]) . ($b ? ' ' . t('drv.po_refused', ['n' => $b]) : '')); redirect('drivers', ['date' => drv_date((string)($_POST['plan_date'] ?? '')) ?: drv_today(), '_r' => uniqid()], (int)($_POST['driver_id'] ?? 0) ? '#runs' : '#pool'); }
        if ($action === 'drv_dn_add') { [$n, $b] = drv_dn_add_from_post(); flash($n ? 'good' : 'bad', t('drv.dn_added', ['n' => $n]) . ($b ? ' ' . t('drv.dn_refused', ['n' => $b]) : '')); redirect('drivers', ['date' => drv_date((string)($_POST['plan_date'] ?? '')) ?: drv_today(), '_r' => uniqid()], (int)($_POST['driver_id'] ?? 0) ? '#runs' : '#pool'); }
        if ($action === 'drv_notify') { cp_setting_set('drv_nf_follow', ($_POST['follow'] ?? '') === '1' ? '1' : '0'); flash('good', t('drv.nf_saved')); redirect('drivers', $keep, '#people'); }
        if ($action === 'drv_move') { drv_move_from_post(); redirect('drivers', $keep, '#runs'); }
        if ($action === 'drv_state') { $j = drv_state_from_post(); flash('good', t('drv.saved', ['no' => (string)$j['job_no']]) . (!empty($GLOBALS['drv_legs_made']) ? ' ' . t('drv.legs_made', ['n' => (int)$GLOBALS['drv_legs_made']]) : '')); redirect('drivers', $keep); }
        if ($action === 'drv_regular') { $n = drv_regular_save_from_post(); flash('good', t('drv.regular_saved', ['n' => $n])); redirect('drivers', $keep, '#people'); }
    } catch (RuntimeException $e) { flash('bad', $e->getMessage()); $id = (int)($_POST['id'] ?? 0); if ($action === 'drv_mark' && !drv_can()) redirect('my_run', ['_r' => uniqid()]); redirect('drivers', $id && $action !== 'drv_move' ? ['id' => $id, '_r' => uniqid()] : $keep); }
    return true;
}

/* ------------------------------------------------------------------ The run as a line (GAS-CP-R97-359)
 * Each run is drawn as a straight line from start to finish with its stops evenly spaced: 📦 a collection, 🏁 a delivery. Done stops are green,
 * the next one gold. The driver is placed on the line between the last stop done and the next one, by the distance of his last position to both.
 * For that the stops need coordinates: the address of a stop is looked up once at OpenStreetMap (Nominatim) by the server and kept in drv_geo.
 * Only addresses of suppliers, warehouses, yards are sent — never a person or a position. */
const DRV_GEO_URL = 'https://nominatim.openstreetmap.org/search';
const DRV_GEO_PER_REQUEST = 2;      // look-ups in one page request (the service allows one a second)
const DRV_ONLINE_MIN = 6;           // a position younger than this = online
function drv_geo_has(): bool { static $h = null; if ($h === null) { try { $h = drv_has() && (bool) scalar("SHOW TABLES LIKE 'drv_geo'"); } catch (Throwable $e) { $h = false; } } return $h; }
function drv_geo_on(): bool { return drv_geo_has() && function_exists('curl_init') && cp_setting('drv_geocode', '1') !== '0'; }
function drv_km(float $a, float $b, float $c, float $d): float { $r = M_PI / 180; $x = sin(($c - $a) * $r / 2) ** 2 + cos($a * $r) * cos($c * $r) * sin(($d - $b) * $r / 2) ** 2; return 2 * 6371 * asin(min(1.0, sqrt($x))); }
/** Coordinates of an address: from the kept answers, else one question to OpenStreetMap. null = not found (asked again after 7 days) or not asked now. */
function drv_geocode(string $addr): ?array {
    static $asked = 0, $last = 0.0; $addr = drv_clean($addr, 255); if (mb_strlen($addr) < 6 || !drv_geo_on()) return null; $h = md5(mb_strtolower($addr));
    try { $c = one('SELECT lat, lng, ok, at FROM drv_geo WHERE h = ?', [$h]); } catch (Throwable $e) { return null; }
    if ($c && (int)$c['ok'] === 1) return drv_coord($c['lat'], $c['lng']); if ($c && strtotime((string)$c['at'] . ' UTC') > time() - 7 * 86400) return null;
    if ($asked >= DRV_GEO_PER_REQUEST) return null; $asked++; $wait = 1.1 - (microtime(true) - $last); if ($last > 0 && $wait > 0) usleep((int)($wait * 1e6)); $last = microtime(true);
    $found = null;
    try { $ch = curl_init(DRV_GEO_URL . '?' . http_build_query(['format' => 'jsonv2', 'limit' => 1, 'q' => $addr]));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'GoldenAS-Portal/' . (defined('CP_VERSION') ? CP_VERSION : '1') . ' (goldensas.com)', CURLOPT_HTTPHEADER => ['Accept: application/json', 'Accept-Language: en']]);
        $body = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        if ($code !== 200 || !is_string($body) || strlen($body) > 20000) return null;   // the service did not answer: nothing is kept, asked again later
        $j = json_decode($body, true); if (is_array($j) && isset($j[0]['lat'], $j[0]['lon'])) $found = drv_coord($j[0]['lat'], $j[0]['lon']);
    } catch (Throwable $e) { return null; }
    try { q('INSERT INTO drv_geo (h, q, lat, lng, ok, at) VALUES (?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE lat = VALUES(lat), lng = VALUES(lng), ok = VALUES(ok), at = VALUES(at)', [$h, $addr, $found[0] ?? null, $found[1] ?? null, $found ? 1 : 0]); } catch (Throwable $e) {}
    return $found;
}
/** Gives a transport the coordinates of its two places when they are missing. true = something was written. */
function drv_geo_fill(?array $j): bool {
    if (!$j || !drv_geo_on() || in_array($j['status'], ['delivered', 'cancelled'], true)) return false; $w = false;
    foreach (['from', 'to'] as $s) { if (drv_coord($j[$s . '_lat'] ?? null, $j[$s . '_lng'] ?? null) || trim((string)$j[$s . '_addr']) === '') continue; $c = drv_geocode((string)$j[$s . '_addr']); if (!$c) continue;
        try { q("UPDATE drv_jobs SET {$s}_lat = ?, {$s}_lng = ? WHERE id = ?", [$c[0], $c[1], (int)$j['id']]); $w = true; } catch (Throwable $e) {} }
    return $w;
}
/** Once a week: positions that are left and the kept address answers older than a year are removed; what was collected and delivered stays. */
function drv_weekly(): void {
    try { $last = (int) cp_setting('drv_weekly_at', '0'); if ($last > time() - 7 * 86400) return; cp_setting_set('drv_weekly_at', (string) time());
        q('DELETE FROM drv_pos WHERE at < DATE_SUB(NOW(), INTERVAL ' . DRV_POS_HOURS . ' HOUR)'); if (drv_geo_has()) q('DELETE FROM drv_geo WHERE at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 365 DAY)'); } catch (Throwable $e) {}
}
/** The stops of a run in their order: what is done by its time, then what is open by the order of the run (collection, then delivery). */
function drv_line_nodes(array $jobs): array {
    /* R97-366: one stop per place. Everything of the same supplier is collected in one stop, and everything for the same destination is delivered in one stop:
       the collections come in the order of the run; a delivery waits until the run reaches its destination to collect there, or until the collections are over. */
    $key = fn(string $n, string $a) => mb_strtolower(trim($n) . '|' . trim($a));
    $mk = function (array $j, string $k): array { $s = $k === 'c' ? 'from' : 'to'; $at = $j[$k === 'c' ? 'collected_at' : 'delivered_at'] ?: null;
        $c = drv_coord($j[$k . '_lat'] ?? null, $j[$k . '_lng'] ?? null) ?: drv_coord($j[$s . '_lat'] ?? null, $j[$s . '_lng'] ?? null); $w = $j[$k === 'c' ? 'win_from' : 'win_to'] ?? null;
        return ['k' => $k, 'job' => (int)$j['id'], 'jobs' => [(int)$j['id']], 'no' => (string)$j['job_no'], 'name' => (string)$j[$s . '_name'], 'at' => $at, 'c' => $c, 'win' => $w ? substr((string)$w, 0, 5) : '', 'n' => 1, 'pt' => drv_point($j, $s)]; };
    $done = []; $picks = []; $drops = [];
    foreach ($jobs as $j) { if (!in_array($j['status'], ['planned', 'collected', 'delivered'], true)) continue; $a = $mk($j, 'c'); $b = $mk($j, 'd'); $a['key'] = $key((string)$j['from_name'], (string)$j['from_addr']); $b['key'] = $key((string)$j['to_name'], (string)$j['to_addr']);
        if ($a['at']) $done[] = $a; else $picks[] = $a; if ($b['at']) $done[] = $b; else $drops[] = $b; }
    usort($done, fn($x, $y) => strcmp((string)$x['at'], (string)$y['at']));
    if ($done && end($done)['k'] === 'c') { $here = end($done)['key']; usort($picks, fn($x, $y) => (int)($y['key'] === $here) <=> (int)($x['key'] === $here)); }   // first what is still to collect where the driver has just collected (usort keeps the order of equals)
    $have = []; foreach ($jobs as $j) if ($j['status'] === 'collected') $have[(int)$j['id']] = 1;   // what is already on the vehicle
    $open = []; $flush = function (?string $only) use (&$open, &$drops, &$have) { $rest = []; foreach ($drops as $d) { if (($only === null || ($d['key'] === $only && isset($have[$d['job']])))) $open[] = $d; else $rest[] = $d; } $drops = $rest; };
    $seen = []; foreach ($picks as $pk) { if (!isset($seen[$pk['key']])) { $seen[$pk['key']] = 1; $flush($pk['key']); foreach ($picks as $q) if ($q['key'] === $pk['key']) { $open[] = $q; $have[$q['job']] = 1; } } }
    $order = []; foreach ($drops as $d) $order[$d['key']] = 1; foreach (array_keys($order) as $k) $flush($k);
    $out = [];   // neighbours at the same place and of the same kind become one stop
    foreach (array_merge($done, $open) as $x) { $i = count($out) - 1;
        if ($i >= 0 && $out[$i]['k'] === $x['k'] && $out[$i]['key'] === $x['key'] && (bool)$out[$i]['at'] === (bool)$x['at']) { $out[$i]['jobs'][] = $x['job']; $out[$i]['no'] .= ', ' . $x['no']; $out[$i]['n']++; if ($x['at']) $out[$i]['at'] = max((string)$out[$i]['at'], (string)$x['at']); if (!$out[$i]['c']) $out[$i]['c'] = $x['c']; if ($out[$i]['pt'] === '') $out[$i]['pt'] = $x['pt']; if ($out[$i]['win'] === '') $out[$i]['win'] = $x['win']; }
        else $out[] = $x; }
    return $out;
}
/** The open transports of one run in the order of its stops — for the list of the driver, so that the orders of one supplier stand together. */
function drv_sort_by_stops(array $jobs): array {
    $pos = []; foreach (drv_line_nodes($jobs) as $i => $x) if (!$x['at']) foreach ($x['jobs'] as $id) if (!isset($pos[$id])) $pos[$id] = $i;
    $k = 0; $rows = array_map(function ($j) use (&$k, $pos) { return [$pos[(int)$j['id']] ?? 9999, $k++, $j]; }, $jobs); usort($rows, fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]); return array_column($rows, 2);
}
/** The run as a straight line: start → stops → finish, with the driver on it. $pos = his last position row or null. */
function drv_line_html(array $jobs, ?array $pos, int $mark = 0, bool $compact = false): string {
    $N = drv_line_nodes($jobs); $n = count($N); if (!$n) return ''; $doneN = count(array_filter($N, fn($x) => $x['at'])); $slots = $n; $step = 100 / $slots;   // slot 0 = start, slots 1..n = the stops
    $p = $pos ? drv_coord($pos['lat'], $pos['lng']) : null; $pt = $pos ? tz_local((string)$pos['at']) : null; $age = $pt ? max(0, (int) floor((time() - $pt->getTimestamp()) / 60)) : null; $online = $age !== null && $age <= DRV_ONLINE_MIN;
    $f = 0.0; $km = null; $next = $N[$doneN] ?? null; $prev = $doneN ? $N[$doneN - 1] : null;
    if ($next && $p) { if ($next['c']) $km = drv_km($p[0], $p[1], $next['c'][0], $next['c'][1]); if ($next['c'] && $prev && $prev['c']) { $a = drv_km($prev['c'][0], $prev['c'][1], $p[0], $p[1]); $f = ($a + $km) > 0.02 ? $a / ($a + $km) : 0.0; } else $f = 0.5; }
    $at = $next ? min(100.0, ($doneN + max(0.06, min(0.94, $f))) * $step) : 100.0; if (!$p) $at = $doneN * $step;
    $h = '<div class="drv-line' . ($compact ? ' drv-line--c' : '') . '" role="img" aria-label="' . tt('drv.line') . '"><div class="drv-track"><div class="drv-fill" style="width:' . round(min(100, $at), 1) . '%;"></div>';
    $h .= '<span class="drv-node drv-node--start" style="left:0%;" title="' . tt('drv.line_start') . '">▶</span>';
    foreach ($N as $i => $x) { $cls = $x['at'] ? 'done' : ($i === $doneN ? 'next' : 'todo');
        $tip = ($x['k'] === 'c' ? t('drv.f_from') : t('drv.f_to')) . ' ' . $x['name'] . ' · ' . $x['no'] . ($x['at'] ? ' · ' . fmt_datetime((string)$x['at']) : ($x['win'] !== '' ? ' · ' . $x['win'] : '')) . (!$x['c'] ? ' · ' . t('drv.line_nocoord') : '');
        $h .= '<a class="drv-node drv-node--' . $cls . ($mark && in_array($mark, $x['jobs'], true) ? ' drv-node--mine' : '') . '" style="left:' . round(($i + 1) * $step, 2) . '%;" href="' . url('drivers', ['id' => $x['job']]) . '" title="' . e($tip) . '">' . ($x['k'] === 'c' ? '📦' : '🏁') . ($x['n'] > 1 ? '<i class="drv-n">' . (int)$x['n'] . '</i>' : '') . '</a>'; }
    if ($doneN < $n || $p) $h .= '<span class="drv-van' . ($online ? ' drv-van--on' : '') . '" style="left:' . round($at, 2) . '%;" title="' . e($pos ? t('drv.last_pos') . ' ' . fmt_datetime((string)$pos['at']) : t('drv.no_pos')) . '">🚚</span>';
    $h .= '</div><div class="drv-labels">';
    if (!$compact) foreach ($N as $i => $x) $h .= '<span style="left:' . round(($i + 1) * $step, 2) . '%;" class="' . ($x['at'] ? 'is-done' : ($i === $doneN ? 'is-next' : '')) . '">' . e(mb_strimwidth($x['name'], 0, 22, '…')) . ($x['at'] ? '<br>' . e(substr((string) fmt_dt_doc((string)$x['at']), 11, 5)) : ($x['win'] !== '' ? '<br>' . e($x['win']) : '')) . '</span>';
    $h .= '</div><div class="hint drv-state">' . ($pos ? '<span class="drv-dot' . ($online ? ' drv-dot--on' : '') . '"></span> ' . ($online ? tt('drv.online') : e(t('drv.seen', ['m' => $age >= 120 ? (int) round($age / 60) . ' h' : $age . ' min']))) : '<span class="drv-dot"></span> ' . tt('drv.no_pos'));
    if ($next && $km !== null) $h .= ' · ' . e(t('drv.line_next', ['km' => $km < 10 ? number_format($km, 1, ',', '') : (string) round($km), 'n' => $next['name']]));
    elseif (!$next) $h .= ' · ' . tt('drv.line_done');
    return $h . '</div></div>';
}
const DRV_LINE_CSS = '.drv-line--c{margin:22px 16px 0 14px;}.drv-line--c .drv-labels{display:none;}.drv-line--c .drv-state{margin-top:16px;}.drv-line--c .drv-node{width:20px;height:20px;font-size:10px;}.drv-line--c .drv-van{font-size:15px;top:-20px;}.drv-n{position:absolute;top:-7px;right:-9px;min-width:16px;height:16px;padding:0 3px;border-radius:8px;background:#1F3A5F;color:#fff;font:700 10px/16px Arial,sans-serif;font-style:normal;text-align:center;}.drv-node--mine{outline:3px solid #1F3A5F;outline-offset:1px;}.drv-po-run{margin-top:6px;min-width:220px;}.drv-prog{align-items:center;gap:8px;flex-wrap:wrap;}.drv-prog select,.drv-prog input[type=date]{height:40px;min-width:170px;max-width:260px;margin:0;}.drv-line{margin:26px 48px 4px 18px;}.drv-track{position:relative;height:6px;border-radius:3px;background:var(--line,#D9DEE5);}.drv-fill{position:absolute;left:0;top:0;bottom:0;border-radius:3px;background:#2E7D32;}'
    . '.drv-node{position:absolute;top:50%;transform:translate(-50%,-50%);width:26px;height:26px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;text-decoration:none;background:var(--card,#fff);border:2px solid #9AA5B4;}'
    . '.drv-node--done{border-color:#2E7D32;background:#E6F3E7;}.drv-node--next{border-color:#C9A227;background:#FBF4D9;box-shadow:0 0 0 3px rgba(201,162,39,.25);}.drv-node--start{border-color:#1F3A5F;color:#1F3A5F;font-size:10px;}'
    . '.drv-van{position:absolute;top:-24px;transform:translateX(-50%);font-size:18px;line-height:1;filter:grayscale(1);opacity:.75;}.drv-van--on{filter:none;opacity:1;}'
    . '.drv-labels{position:relative;height:34px;margin-top:18px;}.drv-labels span{position:absolute;transform:translateX(-50%);text-align:center;font-size:11px;line-height:1.25;color:#6B7686;white-space:nowrap;}.drv-labels .is-done{color:#2E7D32;}.drv-labels .is-next{color:#1F3A5F;font-weight:600;}'
    . '.drv-state{margin-top:2px;}.drv-dot{display:inline-block;width:9px;height:9px;border-radius:50%;background:#9AA5B4;vertical-align:middle;}.drv-dot--on{background:#2E7D32;box-shadow:0 0 0 3px rgba(46,125,50,.2);}'
    . '@media (max-width:760px){.drv-labels span{font-size:9px;max-width:64px;overflow:hidden;text-overflow:ellipsis;}}';

/* ---- the run on the purchase order (GAS-CP-R97-362): while an order is under transport, the line of the run that carries it — its own two stops ringed */
function drv_css_once(): string { static $done = false; if ($done) return ''; $done = true; return '<style nonce="' . csp_nonce() . '">' . DRV_LINE_CSS . '</style>'; }
function drv_run_of(int $driverId, string $date): array { static $c = []; $k = $driverId . '|' . $date; if (!isset($c[$k])) { try { $c[$k] = all(DRV_SELECT . " WHERE j.driver_id = ? AND j.plan_date = ? AND j.status IN ('planned','collected','delivered') ORDER BY j.seq, j.id LIMIT 60", [$driverId, $date]); } catch (Throwable $e) { $c[$k] = []; } } return $c[$k]; }
/** The line for an order whose transport is planned or collected; '' otherwise. $compact = for lists and cards (no names under the stops). */
function drv_po_line(int $poId, string $poStatus = '', bool $compact = true): string {
    if (!is_staff() || in_array($poStatus, ['received', 'closed', 'cancelled', 'draft'], true)) return ''; $j = drv_po_live()[$poId] ?? null; if (!$j || !in_array($j['status'], DRV_OPEN, true)) return '';
    static $pos = null; $full = drv_load((int)$j['id']); if (!$full || !$full['driver_id'] || !$full['plan_date']) return ''; if ($pos === null) $pos = drv_positions();
    $run = drv_run_of((int)$full['driver_id'], (string)$full['plan_date']); if (!$run) return '';
    return drv_css_once() . '<div class="drv-po-run"><div class="hint">🚚 ' . e((string)$full['driver_name']) . ((string)$full['vehicle'] !== '' ? ' · ' . e((string)$full['vehicle']) : '') . ' · ' . e(fmt_date((string)$full['plan_date'])) . '</div>' . drv_line_html($run, $pos[(int)$full['driver_id']] ?? null, (int)$full['id'], $compact) . '</div>';
}

