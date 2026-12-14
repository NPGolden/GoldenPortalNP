<?php
/**
 * CRM, part 2 — competitors, win / loss analysis, the year against its target.   GAS-CP-R97-404
 *
 *   Competitors   a short register (name, country, strong and weak points). A lost offer or opportunity can name the competitor it went to.
 *   Win / loss    the offers decided in a period: hit rate by number and by value, by customer, shipyard of the vessel, class of offer,
 *                 sales person and competitor; the reasons of the lost ones; the lost offers that still miss a reason.
 *                 It reads the same offers as the Sales KPIs (app/sales.php) — nothing is counted in another way.
 *   Targets       the monthly targets of the Sales KPIs (table sales_targets) added up for the year, against what was won, with the
 *                 weighted value of the open offers and of the opportunities as forecast. The management sets a yearly target per
 *                 person in one step; it is spread over the twelve months.
 */

function crm_cmp_has(): bool { static $h = null; if ($h === null) { try { $h = crm_has() && (bool) scalar("SHOW TABLES LIKE 'crm_competitors'") && (bool) scalar("SHOW COLUMNS FROM offers LIKE 'competitor_id'"); } catch (Throwable $e) { $h = false; } } return $h; }
function crm_competitors(bool $activeOnly = true): array { if (!crm_cmp_has()) return []; return all('SELECT * FROM crm_competitors' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY is_active DESC, name'); }
function crm_cmp_name(?int $id): string { static $m = null; if ($m === null) { $m = []; foreach (crm_competitors(false) as $c) $m[(int)$c['id']] = (string)$c['name']; } return $id ? ($m[$id] ?? '') : ''; }
function crm_cmp_save_from_post(int $id = 0): int {
    if (!crm_manage()) throw new RuntimeException(t('err.noaccess'));
    $name = crm_text($_POST['name'] ?? '', 160); if ($name === null) throw new RuntimeException(t('crm.cmp_need_name'));
    if (scalar('SELECT COUNT(*) FROM crm_competitors WHERE name = ? AND id <> ?', [$name, $id])) throw new RuntimeException(t('crm.cmp_dup'));
    $web = crm_text($_POST['website'] ?? '', 190); if ($web !== null && !preg_match('#^(https?://)?[a-z0-9][a-z0-9.\-]+\.[a-z]{2,}(/\S*)?$#i', $web)) $web = null;
    $v = [$name, crm_text($_POST['country'] ?? '', 80), $web, crm_text($_POST['strengths'] ?? '', 4000), crm_text($_POST['weaknesses'] ?? '', 4000), crm_text($_POST['notes'] ?? '', 4000), empty($_POST['inactive']) ? 1 : 0];
    if ($id) { if (!scalar('SELECT COUNT(*) FROM crm_competitors WHERE id = ?', [$id])) throw new RuntimeException(t('err.notfound')); q('UPDATE crm_competitors SET name = ?, country = ?, website = ?, strengths = ?, weaknesses = ?, notes = ?, is_active = ? WHERE id = ?', array_merge($v, [$id])); return $id; }
    q('INSERT INTO crm_competitors (name, country, website, strengths, weaknesses, notes, is_active, created_by) VALUES (?,?,?,?,?,?,?,?)', array_merge($v, [crm_me()])); return (int) db()->lastInsertId();
}
/** A competitor named on an offer or an opportunity is kept (switched off instead); one that was never used is removed. */
function crm_cmp_delete(int $id): string {
    if (!crm_manage()) throw new RuntimeException(t('err.noaccess'));
    $used = (int) scalar('SELECT COUNT(*) FROM offers WHERE competitor_id = ?', [$id]) + (int) scalar('SELECT COUNT(*) FROM crm_opps WHERE competitor_id = ?', [$id]);
    if ($used) { q('UPDATE crm_competitors SET is_active = 0 WHERE id = ?', [$id]); return 'off'; }
    q('DELETE FROM crm_competitors WHERE id = ?', [$id]); return 'deleted';
}
/** Called by the decision on an offer (of_decide) when it is rejected: the competitor chosen in the form. */
function crm_offer_competitor_post(int $offerId): void {
    if (!crm_cmp_has() || !is_staff()) return; $c = (int)($_POST['competitor_id'] ?? 0); if (!$c || !scalar('SELECT COUNT(*) FROM crm_competitors WHERE id = ?', [$c])) return;
    q('UPDATE offers SET competitor_id = ? WHERE id = ?', [$c, $offerId]);
}
/** Reason and competitor of an offer that is already lost — by a manager of the CRM or the person who made the offer. */
function crm_offer_loss_save_from_post(int $offerId): void {
    if (!crm_cmp_has()) throw new RuntimeException(t('err.notfound'));
    $o = one('SELECT id, status, created_by, lost_reason, competitor_id FROM offers WHERE id = ?', [$offerId]); if (!$o) throw new RuntimeException(t('err.notfound'));
    if (!(crm_manage() || (int)$o['created_by'] === crm_me())) throw new RuntimeException(t('err.noaccess'));
    if (of_status_behaves((string)$o['status']) !== 'closed_lost') throw new RuntimeException(t('crm.wl_not_lost'));
    $why = in_array($_POST['lost_reason'] ?? '', SL_LOST, true) ? (string)$_POST['lost_reason'] : null; if (!$why) throw new RuntimeException(t('crm.need_reason'));
    $c = (int)($_POST['competitor_id'] ?? 0); if ($c && !scalar('SELECT COUNT(*) FROM crm_competitors WHERE id = ?', [$c])) $c = 0;
    q('UPDATE offers SET lost_reason = ?, competitor_id = ? WHERE id = ?', [$why, $c ?: null, $offerId]);
    if (function_exists('of_event')) of_event($offerId, 'note', t('sl.lost_reason') . ': ' . (function_exists('sl_lost_label') ? sl_lost_label($why) : $why) . ($c ? ' · ' . crm_cmp_name($c) : ''));
}

/* ================================================================== win / loss */
/** Period of the analysis: 'ytd' this year so far · '12' the last twelve months · 'last' the last calendar year · a year (2025). */
function crm_wl_period(string $sel): array {
    $y = (int) date('Y');
    if ($sel === '12') return [date('Y-m-d', strtotime('-12 months')), date('Y-m-d')];
    if ($sel === 'last') return [($y - 1) . '-01-01', ($y - 1) . '-12-31'];
    if (preg_match('/^20\d{2}$/', $sel) && (int)$sel <= $y) return [$sel . '-01-01', (int)$sel === $y ? date('Y-m-d') : $sel . '-12-31'];
    return [$y . '-01-01', date('Y-m-d')];
}
function crm_wl_bucket(array &$g, string $key, bool $won, float $amt): void {
    $k = $key !== '' ? $key : '—'; $g[$k] ??= ['won' => 0, 'lost' => 0, 'won_v' => 0.0, 'lost_v' => 0.0];
    if ($won) { $g[$k]['won']++; $g[$k]['won_v'] += $amt; } else { $g[$k]['lost']++; $g[$k]['lost_v'] += $amt; }
}
function crm_wl_finish(array $g): array {
    foreach ($g as &$x) { $n = $x['won'] + $x['lost']; $x['n'] = $n; $x['hit'] = $n ? $x['won'] / $n : null; $v = $x['won_v'] + $x['lost_v']; $x['hit_v'] = $v > 0 ? $x['won_v'] / $v : null; } unset($x);
    uasort($g, fn($a, $b) => [$b['n'], $b['won_v']] <=> [$a['n'], $a['won_v']]); return $g;
}
/** Everything the Win / loss tab shows for a period. $f: user, branch (as the Sales KPIs). */
function crm_winloss(string $from, string $to, array $f = []): array {
    $all = function_exists('sl_offers') ? sl_offers($f) : []; $yards = []; $classes = [];
    try { foreach (all("SELECT o.id, TRIM(COALESCE(v.yard, '')) AS yard FROM offers o JOIN projects p ON p.id = o.project_id LEFT JOIN vessels v ON v.id = COALESCE(o.vessel_id, p.vessel_id)") as $v) $yards[(int)$v['id']] = (string)$v['yard']; } catch (Throwable $e) {}   // shipyard of the vessel of each offer
    try { foreach (all('SELECT id, name FROM offer_classes') as $c) $classes[(int)$c['id']] = (string)$c['name']; } catch (Throwable $e) {}
    $T = ['won' => 0, 'lost' => 0, 'won_v' => 0.0, 'lost_v' => 0.0]; $G = ['customer' => [], 'yard' => [], 'class' => [], 'person' => [], 'competitor' => []]; $why = []; $todo = [];
    foreach ($all as $o) {
        $b = of_status_behaves((string)$o['status']); $won = in_array($b, ['approved', 'closed_won'], true); $lost = $b === 'closed_lost'; if (!$won && !$lost) continue;
        $d = $o['decided_at'] ? substr((string)$o['decided_at'], 0, 10) : (string)$o['status_at']; if ($d === '' || $d < $from || $d > $to) continue;
        $amt = (float)$o['amount']; if ($won) { $T['won']++; $T['won_v'] += $amt; } else { $T['lost']++; $T['lost_v'] += $amt; }
        crm_wl_bucket($G['customer'], (string)$o['customer_name'], $won, $amt);
        crm_wl_bucket($G['yard'], (string)($yards[(int)$o['id']] ?? ''), $won, $amt);
        crm_wl_bucket($G['class'], (string)($classes[(int)($o['class_id'] ?? 0)] ?? ''), $won, $amt);
        crm_wl_bucket($G['person'], (string)$o['creator'], $won, $amt);
        if ($lost) {
            $r = (string)($o['lost_reason'] ?: 'unknown'); $why[$r] ??= ['n' => 0, 'v' => 0.0]; $why[$r]['n']++; $why[$r]['v'] += $amt;
            $c = (int)($o['competitor_id'] ?? 0); if ($c) crm_wl_bucket($G['competitor'], crm_cmp_name($c), false, $amt);
            if (!$o['lost_reason'] || ($o['lost_reason'] === 'competitor' && !$c)) $todo[] = $o;
        }
    }
    foreach ($G as $k => $g) $G[$k] = crm_wl_finish($g);
    uasort($why, fn($a, $b) => $b['n'] <=> $a['n']);
    // opportunities closed in the period: how many reached an offer, by source; reasons of the lost ones
    $src = []; $owhy = []; $OT = ['converted' => 0, 'lost' => 0, 'dropped' => 0];
    foreach (all("SELECT source, status, lost_reason, competitor_id, est_value FROM crm_opps WHERE status <> 'open' AND closed_at BETWEEN ? AND ?", [crm_to_db($from . ' 00:00:00'), crm_to_db($to . ' 23:59:59')]) as $o) {
        $OT[$o['status']] = ($OT[$o['status']] ?? 0) + 1; $s = (string)$o['source']; $src[$s] ??= ['converted' => 0, 'lost' => 0, 'dropped' => 0]; $src[$s][$o['status']] = ($src[$s][$o['status']] ?? 0) + 1;
        if ($o['status'] === 'lost') { $r = (string)($o['lost_reason'] ?: 'other'); $owhy[$r] = ($owhy[$r] ?? 0) + 1; $c = (int)($o['competitor_id'] ?? 0); if ($c) crm_wl_bucket($G['competitor'], crm_cmp_name($c), false, (float)$o['est_value']); }
    }
    $G['competitor'] = crm_wl_finish($G['competitor']); arsort($owhy);
    $n = $T['won'] + $T['lost']; $v = $T['won_v'] + $T['lost_v'];
    return ['from' => $from, 'to' => $to, 'T' => $T + ['n' => $n, 'hit' => $n ? $T['won'] / $n : null, 'hit_v' => $v > 0 ? $T['won_v'] / $v : null], 'G' => $G, 'why' => $why, 'todo' => $todo, 'opp' => $OT, 'opp_src' => $src, 'opp_why' => $owhy];
}

/* ================================================================== the year against its target */
function crm_tg_can_set(): bool { return is_staff() && (is_cp_admin() || (function_exists('mgmt_can') && mgmt_can())); }
/** Per sales person (the maker of the offers) and for the company: target of the year, won so far, weighted open offers, weighted opportunities. */
function crm_targets_year(int $year): array {
    $from = $year . '-01-01'; $to = $year . '-12-31'; $rows = []; $months = array_fill(1, 12, ['target' => 0.0, 'won' => 0.0]); $C = ['target' => 0.0, 'won' => 0.0, 'won_n' => 0, 'open_w' => 0.0, 'opp_w' => 0.0];
    $row = function (int $uid, string $name) use (&$rows): void { $rows[$uid] ??= ['name' => $name ?: '—', 'target' => 0.0, 'won' => 0.0, 'won_n' => 0, 'open_w' => 0.0, 'opp_w' => 0.0]; if ($rows[$uid]['name'] === '—' && $name !== '') $rows[$uid]['name'] = $name; };
    try { foreach (all('SELECT t.user_id, t.month, t.value_approved, u.full_name FROM sales_targets t LEFT JOIN customer_users u ON u.id = t.user_id WHERE t.year = ? AND COALESCE(t.branch_id, 0) = 0', [$year]) as $t) {
        $uid = (int)$t['user_id']; $v = (float)$t['value_approved'];
        if (!$uid) { $C['target'] += $v; $months[(int)$t['month']]['target'] += $v; } else { $row($uid, (string)$t['full_name']); $rows[$uid]['target'] += $v; }
    } } catch (Throwable $e) {}
    foreach (function_exists('sl_offers') ? sl_offers() : [] as $o) {
        $b = of_status_behaves((string)$o['status']); $uid = (int)($o['created_by'] ?? 0); $amt = (float)$o['amount'];
        if (in_array($b, ['approved', 'closed_won'], true)) { $d = $o['decided_at'] ? substr((string)$o['decided_at'], 0, 10) : (string)$o['status_at']; if ($d < $from || $d > $to) continue;
            $row($uid, (string)$o['creator']); $rows[$uid]['won'] += $amt; $rows[$uid]['won_n']++; $C['won'] += $amt; $C['won_n']++; $months[(int) substr($d, 5, 2)]['won'] += $amt; }
        elseif ($b === 'open' && $o['status'] !== 'draft' && $year === (int) date('Y')) { $w = $amt * (function_exists('pp_prob') ? pp_prob($o) : 30) / 100; $row($uid, (string)$o['creator']); $rows[$uid]['open_w'] += $w; $C['open_w'] += $w; }
    }
    if ($year === (int) date('Y')) foreach (crm_opps(['status' => 'open']) as $o) { if ($o['expected_close'] && substr((string)$o['expected_close'], 0, 4) > (string)$year) continue; $uid = (int)$o['owner_id']; $row($uid, (string)$o['owner_name']); $rows[$uid]['opp_w'] += $o['weighted']; $C['opp_w'] += $o['weighted']; }
    $sumT = 0.0; foreach ($rows as &$r) { $r['forecast'] = $r['won'] + $r['open_w'] + $r['opp_w']; $r['pct'] = $r['target'] > 0 ? $r['won'] / $r['target'] : null; $r['gap'] = $r['target'] > 0 ? $r['target'] - $r['forecast'] : null; $sumT += $r['target']; } unset($r);
    if ($C['target'] <= 0) $C['target'] = $sumT;   // no company target entered: the sum of the persons
    $C['forecast'] = $C['won'] + $C['open_w'] + $C['opp_w']; $C['pct'] = $C['target'] > 0 ? $C['won'] / $C['target'] : null; $C['gap'] = $C['target'] > 0 ? $C['target'] - $C['forecast'] : null;
    uasort($rows, fn($a, $b) => [$b['target'], $b['won']] <=> [$a['target'], $a['won']]);
    return ['year' => $year, 'rows' => $rows, 'company' => $C, 'months' => $months, 'sum_persons' => $sumT];
}
/** The yearly target of each person and of the company, spread equally over the twelve months of sales_targets (branch not set). The number of offers per month is kept. */
function crm_targets_save_from_post(): int {
    if (!crm_tg_can_set()) throw new RuntimeException(t('err.noaccess'));
    $y = (int)($_POST['year'] ?? date('Y')); if ($y < 2020 || $y > (int) date('Y') + 2) throw new RuntimeException(t('err.notfound')); $n = 0;
    foreach ((array)($_POST['target'] ?? []) as $uid => $raw) {
        $uid = (int)$uid; $raw = trim((string)$raw); if ($raw === '') continue; $v = crm_amount($raw) ?? 0.0;
        if ($uid && !scalar("SELECT COUNT(*) FROM customer_users WHERE id = ? AND role IN ('staff','admin')", [$uid])) continue;
        $per = floor($v / 12 * 100) / 100; $last = round($v - $per * 11, 2);
        for ($m = 1; $m <= 12; $m++) {
            $val = $m === 12 ? $last : $per; $ex = one('SELECT id FROM sales_targets WHERE year = ? AND month = ? AND ' . ($uid ? 'user_id = ?' : 'user_id IS NULL') . ' AND branch_id IS NULL ORDER BY id LIMIT 1', $uid ? [$y, $m, $uid] : [$y, $m]);
            if ($ex) q('UPDATE sales_targets SET value_approved = ? WHERE id = ?', [$val, (int)$ex['id']]); else q('INSERT INTO sales_targets (year, month, user_id, branch_id, offers_sent, value_approved) VALUES (?,?,?,NULL,0,?)', [$y, $m, $uid ?: null, $val]);
        }
        $n++;
    }
    return $n;
}

/* ================================================================== actions of this part */
function crm_handle_action_b(string $action): bool {
    if (!in_array($action, ['crm_cmp_save', 'crm_cmp_delete', 'crm_offer_loss', 'crm_targets_save'], true)) return false;
    if (!crm_cmp_has()) throw new RuntimeException(t('err.notfound'));
    $id = (int)($_POST['id'] ?? 0); $keep = array_filter(['period' => preg_replace('/[^a-z0-9]/', '', (string)($_POST['period'] ?? ''))]);
    switch ($action) {
        case 'crm_cmp_save':    crm_cmp_save_from_post($id); flash('good', t('crm.saved')); redirect('crm', ['tab' => 'winloss', '_r' => uniqid()] + $keep, '#competitors');
        case 'crm_cmp_delete':  $r = crm_cmp_delete($id); flash('good', t($r === 'off' ? 'crm.cmp_off' : 'crm.deleted_ok')); redirect('crm', ['tab' => 'winloss', '_r' => uniqid()] + $keep, '#competitors');
        case 'crm_offer_loss':  crm_offer_loss_save_from_post($id); flash('good', t('crm.saved')); redirect('crm', ['tab' => 'winloss', '_r' => uniqid()] + $keep, '#todo');
        case 'crm_targets_save': $n = crm_targets_save_from_post(); flash('good', t('crm.tg_saved', ['n' => $n])); redirect('crm', ['tab' => 'targets', 'year' => (int)($_POST['year'] ?? date('Y')), '_r' => uniqid()]);
    }
    return true;
}
