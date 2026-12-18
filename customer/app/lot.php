<?php
/**
 * GAS-CP-R97-370 — Lots of an inventory item.
 * An item «kept by lot» (a cable) lives in the warehouse as lots — one drum / reel each, with its own remaining quantity.
 * Every movement of such an item names its lots, so the lots of a warehouse always add up to the stock of the item there.
 * The rule sits in stk_move(): lot_plan() before the stock changes (nothing is written when it refuses), lot_commit() after.
 */
const LOT_EPS = 0.0005;
function lot_has(): bool { static $h = null; if ($h === null) { try { $h = function_exists('stk_has') && stk_has() && (bool) scalar("SHOW TABLES LIKE 'inv_lot_stock'") && (bool) scalar("SHOW COLUMNS FROM inv_items LIKE 'lot_tracked'"); } catch (Throwable $e) { $h = false; } } return $h; }
function lot_tracked($item, bool $forget = false): bool {
    static $m = []; if ($forget) { $m = []; return false; } if (!lot_has()) return false;
    if (is_array($item) && array_key_exists('lot_tracked', $item)) return !empty($item['lot_tracked']);
    $id = (int)(is_array($item) ? ($item['id'] ?? 0) : $item); if (!$id) return false;
    return $m[$id] ??= (bool) scalar('SELECT lot_tracked FROM inv_items WHERE id = ?', [$id]);
}
function lot_clean(?string $s, int $max): ?string { $s = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$s)); $s = trim(preg_replace('/\s+/u', ' ', $s)); return $s === '' ? null : mb_substr($s, 0, $max); }
function lot_label(array $l): string { return (string)$l['lot_no'] . (($l['supplier_ref'] ?? '') !== '' && $l['supplier_ref'] !== null ? ' (' . $l['supplier_ref'] . ')' : ''); }
/** The lots named for the next movement of an item, for callers that reach stk_move() through other functions. Used once. */
function lot_next(int $itemId, ?array $spec): void { if ($spec === null) unset($GLOBALS['__lot_next'][$itemId]); else $GLOBALS['__lot_next'][$itemId] = $spec; }
/** What a form sent: JSON {"lot id": qty, …} for goods that leave, or [{"qty":…, "ref":…, "location":…, "lot_no":…, "lot_id":…}, …] for goods that come in. */
function lot_spec($raw): ?array {
    if (is_string($raw)) { $raw = trim($raw); if ($raw === '' || strlen($raw) > 20000) return null; $raw = json_decode($raw, true); }
    if (!is_array($raw) || !$raw) return null; $out = [];
    foreach ($raw as $k => $v) {
        if (is_array($v)) { $q = max(0.0, (float) str_replace(',', '.', (string)($v['qty'] ?? '0'))); if ($q <= 0 && lot_clean($v['ref'] ?? null, 80) === null && lot_clean($v['lot_no'] ?? null, 40) === null && lot_clean($v['location'] ?? null, 60) === null) continue; $out[] = ['lot_id' => (int)($v['lot_id'] ?? 0), 'qty' => $q, 'lot_no' => lot_clean($v['lot_no'] ?? null, 40), 'ref' => lot_clean($v['ref'] ?? null, 80), 'location' => lot_clean($v['location'] ?? null, 60)]; }
        else { $q = (float) str_replace(',', '.', (string)$v); if ($q > 0 && (int)$k > 0) $out[] = ['lot_id' => (int)$k, 'qty' => $q, 'lot_no' => null, 'ref' => null, 'location' => null]; }
        if (count($out) >= 200) break;
    }
    return $out ?: null;
}
/** Which lots a movement touches. null: the item is not kept by lot. Throws before anything is written. */
function lot_plan(int $itemId, int $whId, float $delta, array $o): ?array {
    if (!lot_tracked($itemId)) return null;
    $spec = $o['lots'] ?? null; $from = (int)($o['lots_from_move'] ?? 0);
    if ($spec === null && !$from && isset($GLOBALS['__lot_next'][$itemId])) { $h = $GLOBALS['__lot_next'][$itemId]; unset($GLOBALS['__lot_next'][$itemId]); $spec = $h['lots'] ?? null; $from = (int)($h['from_move'] ?? 0); }
    if ($spec !== null && !is_array($spec)) $spec = lot_spec($spec); elseif (is_array($spec)) $spec = lot_spec($spec);
    $abs = abs($delta); $sign = $delta < 0 ? -1 : 1; $code = (string) scalar('SELECT code FROM inv_items WHERE id = ?', [$itemId]);
    $have = []; foreach (all('SELECT s.lot_id, s.qty FROM inv_lot_stock s JOIN inv_lots l ON l.id = s.lot_id WHERE l.item_id = ? AND s.warehouse_id = ? ORDER BY s.lot_id FOR UPDATE', [$itemId, $whId]) as $r) $have[(int)$r['lot_id']] = (float)$r['qty'];
    $plan = [];
    if ($from) {   // the lots of an earlier movement: goods that come back, or arrive in the other warehouse of a transfer
        $left = $abs; foreach (all('SELECT lot_id, SUM(ABS(qty)) AS q FROM inv_lot_moves WHERE move_id = ? GROUP BY lot_id ORDER BY lot_id', [$from]) as $r) { if ($left <= LOT_EPS) break; $q = min($left, (float)$r['q']); if ($q <= LOT_EPS) continue; $plan[] = ['lot_id' => (int)$r['lot_id'], 'qty' => $sign * $q]; $left -= $q; }
        if ($plan && $left > LOT_EPS) throw new RuntimeException(t('lot.e_sum', ['c' => $code, 's' => stk_qty($abs - $left), 'q' => stk_qty($abs)]));
    }
    if (!$plan && $spec) { $sum = 0.0;
        $open = array_keys(array_filter($spec, fn($x) => $x['qty'] <= 0)); if ($open) { $rest = $abs - array_sum(array_column($spec, 'qty')); if ($sign < 0 || count($open) > 1 || $rest <= LOT_EPS) throw new RuntimeException(t('lot.e_sum', ['c' => $code, 's' => stk_qty(array_sum(array_column($spec, 'qty'))), 'q' => stk_qty($abs)])); $spec[$open[0]]['qty'] = $rest; }   // one drum without a quantity takes what is left
        foreach ($spec as $x) { $lid = (int)$x['lot_id'];
            if (!$lid && $x['lot_no'] !== null) $lid = (int) scalar('SELECT id FROM inv_lots WHERE item_id = ? AND lot_no = ?', [$itemId, $x['lot_no']]);
            if ($lid) { if (!scalar('SELECT id FROM inv_lots WHERE id = ? AND item_id = ?', [$lid, $itemId])) throw new RuntimeException(t('lot.e_unknown', ['c' => $code])); $plan[] = ['lot_id' => $lid, 'qty' => $sign * $x['qty'], 'location' => $x['location']]; }
            elseif ($sign > 0) $plan[] = ['lot_id' => null, 'new' => ['lot_no' => $x['lot_no'], 'ref' => $x['ref'], 'location' => $x['location']], 'qty' => $x['qty']];
            else throw new RuntimeException(t('lot.e_unknown', ['c' => $code]));
            $sum += $x['qty']; }
        if (abs($sum - $abs) > LOT_EPS) throw new RuntimeException(t('lot.e_sum', ['c' => $code, 's' => stk_qty($sum), 'q' => stk_qty($abs)]));
    }
    if (!$plan) {
        if ($sign > 0) $plan[] = ['lot_id' => null, 'new' => ['lot_no' => null, 'ref' => null, 'location' => lot_clean($o['location'] ?? null, 60)], 'qty' => $abs];   // no lot named: what came in is one new lot, to be split into its drums on the item page
        else { $with = array_filter($have, fn($q) => $q > LOT_EPS); if (count($with) === 1 && reset($with) >= $abs - LOT_EPS) $plan[] = ['lot_id' => (int) array_key_first($with), 'qty' => -$abs]; else throw new RuntimeException(t('lot.need', ['c' => $code])); }   // one lot only: no doubt which
    }
    $need = []; foreach ($plan as $p) if ($p['lot_id'] && $p['qty'] < 0) $need[$p['lot_id']] = ($need[$p['lot_id']] ?? 0.0) - $p['qty'];
    foreach ($need as $lid => $q) if (($have[$lid] ?? 0.0) < $q - LOT_EPS) throw new RuntimeException(t('lot.e_short', ['l' => (string) scalar('SELECT lot_no FROM inv_lots WHERE id = ?', [$lid]), 'q' => stk_qty(max(0.0, $have[$lid] ?? 0.0)), 'c' => $code]));
    return $plan;
}
function lot_create(int $itemId, array $n, float $qty): int {
    $u = current_user(); $no = lot_clean($n['lot_no'] ?? null, 40);
    if ($no !== null && ($id = (int) scalar('SELECT id FROM inv_lots WHERE item_id = ? AND lot_no = ?', [$itemId, $no]))) return $id;
    q('INSERT INTO inv_lots (item_id, lot_no, supplier_ref, note, qty_initial, created_by, created_name) VALUES (?,?,?,?,?,?,?)', [$itemId, $no ?? ('tmp-' . bin2hex(random_bytes(8))), lot_clean($n['ref'] ?? null, 80), lot_clean($n['note'] ?? null, 255), $qty, (int)($u['id'] ?? 0) ?: null, $u['full_name'] ?? null]);
    $id = (int) db()->lastInsertId(); if ($no === null) q('UPDATE inv_lots SET lot_no = ? WHERE id = ?', [sprintf('LOT-%s-%05d', date('y'), $id), $id]);
    return $id;
}
function lot_put(int $lotId, int $whId, float $qty, int $moveId, ?string $location = null, ?string $note = null): void {
    q('INSERT INTO inv_lot_stock (lot_id, warehouse_id, qty, location) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)' . ($location !== null ? ', location = VALUES(location)' : ''), [$lotId, $whId, $qty, $location]);
    q('INSERT INTO inv_lot_moves (move_id, lot_id, warehouse_id, qty, note) VALUES (?,?,?,?,?)', [$moveId, $lotId, $whId, $qty, $note]);
}
function lot_commit(int $moveId, int $itemId, int $whId, array $plan): void {
    foreach ($plan as $p) { $lid = (int)($p['lot_id'] ?? 0); $loc = $p['location'] ?? null;
        if (!$lid) { $lid = lot_create($itemId, $p['new'], (float)$p['qty']); $loc = $p['new']['location'] ?? null; }
        lot_put($lid, $whId, (float)$p['qty'], $moveId, $loc); }
}
/** Lots of an item with what each warehouse holds. $all: also the lots that are used up. */
function lot_rows(int $itemId, bool $all = false, ?int $whId = null): array {
    if (!lot_has()) return [];
    return all('SELECT l.*, s.warehouse_id, s.qty, s.location, w.code AS wh_code, w.name AS wh_name FROM inv_lots l ' . ($all ? 'LEFT JOIN' : 'JOIN') . ' inv_lot_stock s ON s.lot_id = l.id' . ($all ? '' : ' AND s.qty > ' . LOT_EPS) . ($whId ? ' AND s.warehouse_id = ' . (int)$whId : '') . ' LEFT JOIN inv_warehouses w ON w.id = s.warehouse_id WHERE l.item_id = ?' . ($whId && $all ? ' AND s.warehouse_id IS NOT NULL' : '') . ' ORDER BY (COALESCE(s.qty, 0) > 0) DESC, l.id, w.code', [$itemId]);
}
/** [move id => «LOT-26-00012 (D-123) 120; …»] for a list of movements — one query. */
function lot_of_moves(array $moveIds): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $moveIds)))); if (!$ids || !lot_has()) return [];
    $out = []; foreach (all('SELECT m.move_id, l.lot_no, l.supplier_ref, SUM(ABS(m.qty)) AS q FROM inv_lot_moves m JOIN inv_lots l ON l.id = m.lot_id WHERE m.move_id IN (' . implode(',', $ids) . ') GROUP BY m.move_id, m.lot_id ORDER BY m.lot_id') as $r) $out[(int)$r['move_id']][] = lot_label($r) . ' × ' . stk_qty((float)$r['q']);
    return array_map(fn($a) => implode('; ', $a), $out);
}
/** Switch «kept by lot» on or off. On: what each warehouse holds outside lots becomes one opening lot there, to be split into its drums. */
function lot_set_tracked(int $itemId, bool $on): void {
    if (!lot_has()) return; $it = one('SELECT id, code, lot_tracked' . (function_exists('sn_has') && sn_has() ? ', track_serial' : '') . ' FROM inv_items WHERE id = ?', [$itemId]); if (!$it || (bool)$it['lot_tracked'] === $on) return;
    if ($on && !empty($it['track_serial'])) throw new RuntimeException(t('lot.e_serial'));
    stk_tx(function () use ($itemId, $on) {
        if ($on) foreach (all('SELECT s.warehouse_id, s.qty_on_hand, (SELECT COALESCE(SUM(ls.qty), 0) FROM inv_lot_stock ls JOIN inv_lots l ON l.id = ls.lot_id WHERE l.item_id = s.item_id AND ls.warehouse_id = s.warehouse_id) AS in_lots FROM inv_stock s WHERE s.item_id = ? FOR UPDATE', [$itemId]) as $s) {
            $d = (float)$s['qty_on_hand'] - (float)$s['in_lots']; if ($d < -LOT_EPS) throw new RuntimeException(t('lot.e_reopen'));
            if ($d > LOT_EPS) lot_put(lot_create($itemId, ['note' => t('lot.opening')], $d), (int)$s['warehouse_id'], $d, 0, null, 'opening'); }
        if (!$on) foreach (all('SELECT ls.lot_id, ls.warehouse_id, ls.qty FROM inv_lot_stock ls JOIN inv_lots l ON l.id = ls.lot_id WHERE l.item_id = ? AND ls.qty <> 0 FOR UPDATE', [$itemId]) as $s) lot_put((int)$s['lot_id'], (int)$s['warehouse_id'], -(float)$s['qty'], 0, null, 'off');   // off: the lots are emptied (their history stays), so a later start finds the stock outside lots
        q('UPDATE inv_items SET lot_tracked = ? WHERE id = ?', [(int)$on, $itemId]);
    });
    lot_tracked(0, true); cache_bump_later('inv');
}
/** Part of a lot becomes a new lot in the same warehouse (the opening lot split into its drums, a drum rewound on two reels). The stock of the item does not change. */
function lot_split_from_post(): int {
    require_pr_wh(); $lid = (int)($_POST['lot_id'] ?? 0); $wh = (int)($_POST['warehouse_id'] ?? 0); $q = (float) str_replace(',', '.', (string)($_POST['qty'] ?? '0'));
    $l = one('SELECT * FROM inv_lots WHERE id = ?', [$lid]); if (!$l) throw new RuntimeException(t('err.notfound')); if ($q <= 0) throw new RuntimeException(t('stk.need_qty'));
    return stk_tx(function () use ($l, $wh, $q) {
        $cur = (float) scalar('SELECT qty FROM inv_lot_stock WHERE lot_id = ? AND warehouse_id = ? FOR UPDATE', [(int)$l['id'], $wh]);
        if ($q > $cur - LOT_EPS) throw new RuntimeException(t('lot.e_split', ['q' => stk_qty($cur)]));
        $no = lot_clean($_POST['lot_no'] ?? null, 40); if ($no !== null && scalar('SELECT id FROM inv_lots WHERE item_id = ? AND lot_no = ?', [(int)$l['item_id'], $no])) throw new RuntimeException(t('lot.e_dup', ['l' => $no]));
        $new = lot_create((int)$l['item_id'], ['lot_no' => $no, 'ref' => $_POST['supplier_ref'] ?? null, 'note' => t('lot.split_of', ['l' => (string)$l['lot_no']])], $q);
        lot_put((int)$l['id'], $wh, -$q, 0, null, 'split'); lot_put($new, $wh, $q, 0, lot_clean($_POST['location'] ?? null, 60), 'split');
        cache_bump_later('inv'); return (int)$l['item_id'];
    });
}
function lot_edit_from_post(): int {
    require_pr_wh(); $l = one('SELECT * FROM inv_lots WHERE id = ?', [(int)($_POST['lot_id'] ?? 0)]); if (!$l) throw new RuntimeException(t('err.notfound'));
    $no = lot_clean($_POST['lot_no'] ?? null, 40) ?? (string)$l['lot_no']; if ($no !== (string)$l['lot_no'] && scalar('SELECT id FROM inv_lots WHERE item_id = ? AND lot_no = ? AND id <> ?', [(int)$l['item_id'], $no, (int)$l['id']])) throw new RuntimeException(t('lot.e_dup', ['l' => $no]));
    q('UPDATE inv_lots SET lot_no = ?, supplier_ref = ?, note = ? WHERE id = ?', [$no, lot_clean($_POST['supplier_ref'] ?? null, 80), lot_clean($_POST['note'] ?? null, 255), (int)$l['id']]);
    $wh = (int)($_POST['warehouse_id'] ?? 0); if ($wh) q('UPDATE inv_lot_stock SET location = ? WHERE lot_id = ? AND warehouse_id = ?', [lot_clean($_POST['location'] ?? null, 60), (int)$l['id'], $wh]);
    cache_bump_later('inv'); return (int)$l['item_id'];
}
/** POST lot_new (R97-429): a lot added from the page of the item. Without quantity the number is only registered; with a quantity it is new stock that comes in (a stock entry), or it is taken out of a lot the item already has (a split). */
function lot_new_from_post(): int {
    require_pr_wh(); $item = (int)($_POST['item_id'] ?? 0); $it = function_exists('stk_item') ? stk_item($item) : null; if (!$it || !lot_tracked($item)) throw new RuntimeException(t('err.notfound'));
    $no = lot_clean(is_string($_POST['lot_no'] ?? null) ? $_POST['lot_no'] : null, 40); if ($no === null) throw new RuntimeException(t('lot.new_e_no'));
    if (scalar('SELECT id FROM inv_lots WHERE item_id = ? AND lot_no = ?', [$item, $no])) throw new RuntimeException(t('lot.e_dup', ['l' => $no]));
    $q = round((float) str_replace(',', '.', is_string($_POST['qty'] ?? null) ? $_POST['qty'] : '0'), 3); if ($q < 0 || $q > 99999999) throw new RuntimeException(t('stk.need_qty'));
    $ref = lot_clean(is_string($_POST['supplier_ref'] ?? null) ? $_POST['supplier_ref'] : null, 80); $loc = lot_clean(is_string($_POST['location'] ?? null) ? $_POST['location'] : null, 60); $note = lot_clean(is_string($_POST['note'] ?? null) ? $_POST['note'] : null, 255);
    $src = is_string($_POST['src'] ?? null) ? $_POST['src'] : 'new';
    if ($q <= 0) { lot_create($item, ['lot_no' => $no, 'ref' => $ref, 'note' => $note], 0.0); cache_bump_later('inv'); return $item; }   // the number only: it takes stock when goods are received with it
    if (preg_match('/^(\d+):(\d+)$/', $src, $m)) {   // out of a lot the item already has, in the warehouse where that lot is
        if (!scalar('SELECT id FROM inv_lots WHERE id = ? AND item_id = ?', [(int)$m[1], $item])) throw new RuntimeException(t('err.notfound'));
        $_POST = ['lot_id' => (int)$m[1], 'warehouse_id' => (int)$m[2], 'qty' => (string)$q, 'lot_no' => $no, 'supplier_ref' => (string)$ref, 'location' => (string)$loc, 'item_id' => $item]; return lot_split_from_post();
    }
    $wh = (int)($_POST['warehouse_id'] ?? 0); if (!$wh || !scalar('SELECT id FROM inv_warehouses WHERE id = ? AND is_active = 1', [$wh])) throw new RuntimeException(t('stk.need_to_wh')); if ($note === null) throw new RuntimeException(t('lot.new_e_note'));
    stk_tx(fn() => stk_move($item, $wh, 'in', $q, ['note' => $note, 'reason' => 'manual', 'location' => $loc, 'lots' => [['lot_no' => $no, 'ref' => $ref, 'location' => $loc, 'qty' => $q]]]));
    cache_bump_later('inv'); return $item;
}
function lot_handle_action(string $action): bool {
    if (!in_array($action, ['lot_split', 'lot_edit', 'lot_new'], true)) return false; require_staff(); require_pr_wh(); $item = 0; $item0 = (int)($_POST['item_id'] ?? 0);
    try { if (!lot_has()) throw new RuntimeException(t('lot.need_db')); $item = $action === 'lot_split' ? lot_split_from_post() : ($action === 'lot_new' ? lot_new_from_post() : lot_edit_from_post()); flash('good', t('lot.saved')); }
    catch (RuntimeException $e) { flash('bad', $e->getMessage()); $item = $item ?: ((int)($_POST['item_id'] ?? 0) ?: $item0); }
    redirect('inventory_item', ['id' => $item, '_r' => uniqid()], '#lots'); return true;
}
/* ---- R97-371: categories whose items are kept by lot without anybody ticking it (the cable categories) */
const LOT_CATS_371 = ['Antenna Cables', 'Cables', 'CABLES MARINE', 'CANBus Cables', 'DALI Cables', 'Data Cables', 'Data Cables (Non Marine)', 'KNX Cables', 'Marine Cables', 'Marine Cables-old', 'Shore Cables', 'Sound Cable', 'Special Cables', 'Switchboard Cables'];
function lot_cats(): array { static $c = null; if ($c === null) $c = array_values(array_filter(array_map('intval', explode(',', (string) cp_setting('lot_cats', ''))))); return $c; }
function lot_cat_on(int $catId): bool { return $catId > 0 && in_array($catId, lot_cats(), true); }
function lot_cat_set(int $catId, bool $on): void { if ($catId <= 0 || !lot_has()) return; $c = array_diff(lot_cats(), [$catId]); if ($on) $c[] = $catId; sort($c); cp_setting_set('lot_cats', implode(',', array_unique($c))); if ($on) cp_setting_set('lot_auto_left', '1'); cp_setting_set('lot_auto_after', '0'); }
/** A new item of such a category starts kept by lot (not one followed by serial numbers). */
function lot_cat_default(int $itemId): void {
    if (!lot_has() || !lot_cats()) return; try { $it = one('SELECT id, category_id, lot_tracked' . (function_exists('sn_has') && sn_has() ? ', track_serial' : '') . ' FROM inv_items WHERE id = ?', [$itemId]);
        if ($it && !$it['lot_tracked'] && empty($it['track_serial']) && lot_cat_on((int)$it['category_id'])) lot_set_tracked($itemId, true); } catch (Throwable $e) {}
}
/** Runs from the inventory pages until nothing is left: the first time it finds the cable categories by name; then the items of the marked categories that are not yet kept by lot get the tick, their stock becoming an opening lot per warehouse. A few hundred items per page view. */
function lot_auto(int $max = 300): int {
    if (!lot_has()) return 0; $n = 0;
    try {
        if (cp_setting('lot_fix_371', '') !== '1') { cp_setting_set('lot_fix_371', '1'); $ids = lot_cats();
            foreach (LOT_CATS_371 as $nm) { $id = (int) scalar('SELECT id FROM inv_categories WHERE LOWER(TRIM(name)) = LOWER(?) LIMIT 1', [$nm]); if ($id) $ids[] = $id; }
            $ids = array_values(array_unique($ids)); sort($ids); cp_setting_set('lot_cats', implode(',', $ids)); cp_setting_set('lot_auto_left', $ids ? '1' : '0'); }
        if (cp_setting('lot_auto_left', '0') !== '1') return 0;
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) cp_setting('lot_cats', ''))))); if (!$ids) { cp_setting_set('lot_auto_left', '0'); return 0; }
        $after = (int) cp_setting('lot_auto_after', '0');   // R97-386: the round continues after the last item tried — an item that cannot be converted is not read again on every visit
        $rows = all('SELECT id FROM inv_items WHERE lot_tracked = 0 AND id > ' . $after . ' AND category_id IN (' . implode(',', $ids) . ')' . (function_exists('sn_has') && sn_has() ? ' AND COALESCE(track_serial, 0) = 0' : '') . ' ORDER BY id LIMIT ' . max(1, min(2000, $max + 1)));
        $last = $after; foreach (array_slice($rows, 0, $max) as $r) { $last = (int)$r['id']; try { lot_set_tracked((int)$r['id'], true); $n++; } catch (Throwable $e) {} }
        if (count($rows) <= $max) { cp_setting_set('lot_auto_left', '0'); cp_setting_set('lot_auto_after', '0'); } elseif ($last !== $after) cp_setting_set('lot_auto_after', (string)$last);
    } catch (Throwable $e) {}
    return $n;
}

/* ---- pieces of pages */
/** JSON for the lot pickers: the lots of an item in a warehouse. */
function lot_json(int $itemId, int $whId): array {
    $it = $itemId ? one('SELECT id, code, unit' . (lot_has() ? ', lot_tracked' : '') . ' FROM inv_items WHERE id = ?', [$itemId]) : null; if (!$it || empty($it['lot_tracked'])) return ['tracked' => false, 'lots' => []];
    return ['tracked' => true, 'unit' => (string)$it['unit'], 'lots' => array_map(fn($r) => ['id' => (int)$r['id'], 'no' => (string)$r['lot_no'], 'ref' => (string)($r['supplier_ref'] ?? ''), 'loc' => (string)($r['location'] ?? ''), 'qty' => (float)$r['qty']], lot_rows($itemId, false, $whId ?: (int) stk_default_wh()))];
}
/** The script of the pickers, once per page. GASLot.out(box, item, warehouse, hidden, qtyInput) · GASLot.in(box, hidden, qtyInput) */
function lot_js(): string {
    static $done = false; if ($done || !lot_has()) return ''; $done = true;
    $T = json_encode(['u' => url('lot_json'), 'pick' => t('lot.pick'), 'none' => t('lot.none_here'), 'add' => t('lot.add_drum'), 'qty' => t('prq.qty'), 'ref' => t('lot.ref'), 'loc' => t('stk.location'), 'no' => t('lot.no_ph'), 'in' => t('lot.in_h')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
    return '<style>.lot-box{margin-top:6px;padding:8px;border:1px dashed #C9A227;border-radius:8px;display:grid;gap:6px;}.lot-box[hidden]{display:none;}.lot-row{display:grid;grid-template-columns:1fr 7em;gap:6px;align-items:center;}.lot-row--in{grid-template-columns:6em 1fr 1fr 1fr auto;}.lot-row small{color:#5b6b7f;}@media(max-width:640px){.lot-row--in{grid-template-columns:1fr 1fr;}}</style>'
      . '<script nonce="' . csp_nonce() . '">(function(){var T=' . $T . ';function esc(s){return String(s==null?"":s).replace(/[&<>"]/g,function(c){return {"&":"&amp;","<":"&lt;",">":"&gt;",\'"\':"&quot;"}[c];});}'
      . 'function num(v){v=parseFloat(String(v).replace(",","."));return isFinite(v)&&v>0?v:0;}function fmt(n){return String(Math.round(n*1000)/1000);}'
      . 'function lock(q,on){if(!q)return;q.readOnly=on;q.title=on?T.pick:"";if(!on)q.placeholder="";}'
      . 'window.GASLot={out:function(box,item,wh,hid,q){box.innerHTML="";box.hidden=true;hid.value="";lock(q,false);if(!item)return;fetch(T.u+"&item="+encodeURIComponent(item)+"&wh="+encodeURIComponent(wh||""),{credentials:"same-origin"}).then(function(r){return r.json();}).then(function(j){if(!j||!j.tracked)return;box.hidden=false;box.classList.add("lot-box");var h="<b>"+esc(T.pick)+"</b>";if(!j.lots.length)h+="<span class=\\"hint\\">"+esc(T.none)+"</span>";j.lots.forEach(function(l){h+="<label class=\\"lot-row\\"><span><b>"+esc(l.no)+"</b>"+(l.ref?" · "+esc(l.ref):"")+(l.loc?" · "+esc(l.loc):"")+" <small>"+fmt(l.qty)+" "+esc(j.unit)+"</small></span><input type=\\"number\\" step=\\"0.001\\" min=\\"0\\" max=\\""+l.qty+"\\" data-lot=\\""+l.id+"\\" placeholder=\\"0\\"></label>";});box.innerHTML=h;var want=q?num(q.value):0;lock(q,true);if(q){q.placeholder=want?fmt(want):"";q.value="";}function sync(){var m={},s=0;box.querySelectorAll("input[data-lot]").forEach(function(i){var v=num(i.value);if(v){m[i.getAttribute("data-lot")]=v;s+=v;}});hid.value=s?JSON.stringify(m):"";if(q)q.value=s?fmt(s):"";}box.oninput=sync;if(want&&j.lots.length===1){box.querySelector("input[data-lot]").value=fmt(Math.min(want,j.lots[0].qty));sync();}}).catch(function(){});},'
      . 'in:function(box,hid,q){box.hidden=false;box.classList.add("lot-box");box.innerHTML="<b>"+esc(T.in)+"</b><div class=\\"lot-rows\\"></div><div><button type=\\"button\\" class=\\"btn btn--ghost btn--sm lot-add\\">+ "+esc(T.add)+"</button></div>";var rows=box.querySelector(".lot-rows");lock(q,true);function sync(){var a=[],s=0;rows.querySelectorAll(".lot-row").forEach(function(r){var v=num(r.querySelector(".lq").value),o={qty:v,ref:r.querySelector(".lr").value.trim(),location:r.querySelector(".ll").value.trim(),lot_no:r.querySelector(".ln").value.trim()};if(!v&&!o.ref&&!o.location&&!o.lot_no)return;a.push(o);s+=v;});hid.value=a.length?JSON.stringify(a):"";if(q)q.value=s?fmt(s):"";}'
      . 'function add(v){var d=document.createElement("div");d.className="lot-row lot-row--in";d.innerHTML="<input class=\\"lq\\" type=\\"number\\" step=\\"0.001\\" min=\\"0\\" placeholder=\\""+esc(T.qty)+"\\"><input class=\\"lr\\" maxlength=\\"80\\" placeholder=\\""+esc(T.ref)+"\\"><input class=\\"ll\\" maxlength=\\"60\\" placeholder=\\""+esc(T.loc)+"\\"><input class=\\"ln\\" maxlength=\\"40\\" placeholder=\\""+esc(T.no)+"\\"><button type=\\"button\\" class=\\"btn btn--ghost btn--sm\\">✕</button>";d.querySelector("button").addEventListener("click",function(){d.remove();sync();});rows.appendChild(d);if(v)d.querySelector(".lq").value=v;}'
      . 'var first=q?num(q.value):0;add(first?fmt(first):"");box.querySelector(".lot-add").addEventListener("click",function(){add("");});box.oninput=sync;sync();},off:function(box,hid,q){box.innerHTML="";box.hidden=true;hid.value="";lock(q,false);}};
document.querySelectorAll("[data-lot-in]").forEach(function(b){var h=b.previousElementSibling;if(h&&h.tagName==="INPUT")GASLot.in(b,h,null);});})();</script>';
}
