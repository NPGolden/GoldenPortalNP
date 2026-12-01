<?php
/** Fleet › Annual services (GAS-CP-R97-311): the register of the service agreements of the equipment and the schedule of their visits — one picture for project managers, service and sales.
 *   ?p=eq_services[&tab=register|schedule|sales][&status=][&maker=][&pm=][&due=late|30|60|90|none][&q=] */
require __DIR__ . '/_layout.php';
$u = require_staff(); $ok = function_exists('eqs_can') && eqs_can();
if (!$ok) { layout_head(t('eqs.title'), 'eq_services'); echo '<h1>' . tt('eqs.title') . '</h1><div class="flash flash--warn">' . tt('eqs.need_db') . '</div>'; layout_foot(); return; }
$tab = in_array($_GET['tab'] ?? '', ['schedule', 'sales'], true) ? $_GET['tab'] : 'register'; $money = eqs_money();
$f = ['q' => trim((string)($_GET['q'] ?? '')), 'status' => (string)($_GET['status'] ?? ''), 'maker' => (string)($_GET['maker'] ?? ''), 'pm' => (int)($_GET['pm'] ?? 0), 'due' => (string)($_GET['due'] ?? '')];
if ($f['status'] !== 'all' && !in_array($f['status'], EQS_STATUS, true)) $f['status'] = ''; if (!in_array($f['due'], ['late', '30', '60', '90', 'none'], true)) $f['due'] = '';
$S = eqs_stats(); $sel = fn($a, $b) => (string)$a === (string)$b ? ' selected' : ''; $m = fn($v) => number_format((float)$v, 0, '.', ',');
$tabUrl = fn(string $t_) => url('eq_services', $t_ === 'register' ? [] : ['tab' => $t_]);
layout_head(t('eqs.title'), 'eq_services');
?>
<p class="eyebrow"><a href="<?= url('equipment') ?>"><?= tt('eq.title') ?></a></p>
<div class="page-head"><div><h1>🗓 <?= tt('eqs.title') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('eqs.lede') ?></p></div></div>
<nav class="tabs" aria-label="<?= tt('eqs.title') ?>"><a<?= $tab === 'register' ? ' class="is-on"' : '' ?> href="<?= $tabUrl('register') ?>">📋 <?= tt('eqs.tab_register') ?></a><a<?= $tab === 'schedule' ? ' class="is-on"' : '' ?> href="<?= $tabUrl('schedule') ?>">🗓 <?= tt('eqs.tab_schedule') ?></a><?php if ($money): ?><a<?= $tab === 'sales' ? ' class="is-on"' : '' ?> href="<?= $tabUrl('sales') ?>">€ <?= tt('eqs.tab_sales') ?></a><?php endif; ?></nav>
<div class="kpi kpi--4">
  <a class="stat green" href="<?= url('eq_services', ['status' => 'active']) ?>"><b><?= (int)$S['active'] ?></b><span class="s"><?= tt('eqs.k_active') ?></span></a>
  <a class="stat<?= $S['late'] ? ' bad' : '' ?>" href="<?= url('eq_services', ['due' => 'late']) ?>"><b><?= (int)$S['late'] ?></b><span class="s"><?= tt('eqs.k_late') ?></span></a>
  <a class="stat gold" href="<?= url('eq_services', ['due' => '30']) ?>"><b><?= (int)$S['soon'] ?></b><span class="s"><?= e(t('eqs.k_soon', ['n' => EQS_SOON_DAYS])) ?></span></a>
  <a class="stat" href="<?= url('eq_services', ['status' => 'offered']) ?>"><b><?= (int)$S['offered'] ?></b><span class="s"><?= tt('eqs.k_offered') ?></span></a>
</div>
<div class="kpi kpi--4" style="margin-top:8px;">
  <?php if ($money): ?><div class="stat"><b><?= $m($S['value']) ?> €</b><span class="s"><?= tt('eqs.k_value') ?></span></div>
  <div class="stat"><b><?= $m($S['offered_value']) ?> €</b><span class="s"><?= tt('eqs.k_offered_value') ?></span></div>
  <div class="stat"><b><?= (int)$S['done_year'] ?> · <?= $m($S['done_value']) ?> €</b><span class="s"><?= e(t('eqs.k_done_year', ['y' => date('Y')])) ?></span></div>
  <?php else: ?><div class="stat"><b><?= (int)$S['done_year'] ?></b><span class="s"><?= e(t('eqs.k_done_year', ['y' => date('Y')])) ?></span></div><?php endif; ?>
  <div class="stat"><b><?= rtrim(rtrim(number_format($S['free_used'], 1), '0'), '.') ?> / <?= rtrim(rtrim(number_format($S['free_given'], 1), '0'), '.') ?> h</b><span class="s"><?= tt('eqs.k_free') ?></span></div>
</div>
<?php if ($tab === 'register'): $rows = eqs_register($f); $makers = array_column(all('SELECT DISTINCT e.maker FROM eq_svc_plans p JOIN equipment e ON e.id = p.equipment_id WHERE e.maker <> \'\' ORDER BY e.maker'), 'maker'); $people = all('SELECT DISTINCT u.id, u.full_name FROM customer_users u JOIN eq_svc_plans p ON u.id IN (p.pm_user_id, p.sales_user_id) ORDER BY u.full_name'); ?>
<form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1.6fr 1fr 1fr 1fr 1fr auto;">
  <input type="hidden" name="p" value="eq_services">
  <div class="field"><label><?= tt('pr.search') ?></label><input name="q" value="<?= e($f['q']) ?>" placeholder="<?= tt('eqs.search_ph') ?>"></div>
  <div class="field"><label><?= tt('th.status') ?></label><select name="status" data-nosearch><option value=""><?= tt('eqs.f_open') ?></option><?php foreach (EQS_STATUS as $s_): ?><option value="<?= $s_ ?>"<?= $sel($f['status'], $s_) ?>><?= tt('eqs.st_' . $s_) ?></option><?php endforeach; ?><option value="all"<?= $sel($f['status'], 'all') ?>><?= tt('flt.all') ?></option></select></div>
  <div class="field"><label><?= tt('eq.maker') ?></label><select name="maker" data-nosearch><option value=""><?= tt('flt.all') ?></option><?php foreach ($makers as $mk): ?><option<?= $sel($f['maker'], $mk) ?>><?= e($mk) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('eqs.f_person') ?></label><select name="pm"><option value=""><?= tt('flt.all') ?></option><?php foreach ($people as $pp): ?><option value="<?= (int)$pp['id'] ?>"<?= $sel($f['pm'], $pp['id']) ?>><?= e($pp['full_name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('eqs.f_due') ?></label><select name="due" data-nosearch><option value=""><?= tt('flt.all') ?></option><option value="late"<?= $sel($f['due'], 'late') ?>><?= tt('eqs.v_late') ?></option><?php foreach ([30, 60, 90] as $d_): ?><option value="<?= $d_ ?>"<?= $sel($f['due'], $d_) ?>><?= e(t('eqs.f_within', ['n' => $d_])) ?></option><?php endforeach; ?><option value="none"<?= $sel($f['due'], 'none') ?>><?= tt('eqs.f_nodate') ?></option></select></div>
  <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.filter') ?></button><a class="btn btn--ghost" href="<?= url('eq_services') ?>"><?= tt('btn.clear') ?></a></div>
</form>
<div class="card">
  <h2><?= tt('eqs.tab_register') ?> <span class="count"><?= count($rows) ?></span></h2>
  <?php if (!$rows): ?><div class="empty"><?= tt('eqs.none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--wrap"><thead><tr><th><?= tt('eq.sn') ?></th><th><?= tt('th.vessel') ?></th><th><?= tt('eqs.c_agreement') ?></th><th><?= tt('eqs.c_offer') ?></th><?php if ($money): ?><th class="num"><?= tt('eqs.c_price') ?></th><?php endif; ?><th><?= tt('eqs.c_next') ?></th><th><?= tt('eqs.c_last') ?></th><th class="num"><?= tt('eqs.c_free') ?></th><th><?= tt('eqs.c_people') ?></th><th><?= tt('th.status') ?></th></tr></thead><tbody>
  <?php foreach ($rows as $r): $one = url('equipment_view', ['id' => (int)$r['equipment_id']]) . '#eqs'; $fr = $r['free']; ?>
    <tr><td><a class="mono" href="<?= $one ?>"><b><?= e($r['serial_no']) ?></b></a><br><span class="hint"><?= e(trim($r['maker'] . ' ' . ($r['family'] ?: ''))) ?></span></td>
      <td><?= e((string)($r['vessel'] ?: $r['site_name'] ?: '—')) ?><?= $r['customer'] ? '<br><span class="hint">' . e($r['customer']) . '</span>' : '' ?></td>
      <td><?= e($r['title']) ?><br><span class="hint"><?= e(t('eqs.every', ['n' => (int)$r['interval_months']])) ?> · <?= e(fmt_date($r['start_date'])) ?><?= $r['end_date'] ? ' → ' . e(fmt_date($r['end_date'])) : '' ?></span></td>
      <td><?php if ($r['offer_id'] && $money): ?><a class="mono" href="<?= url('offer', ['id' => (int)$r['offer_id']]) ?>"><?= e((string)$r['offer_ref']) ?></a><?php else: ?><span class="mono"><?= e((string)($r['offer_ref'] ?: '—')) ?></span><?php endif; ?><?= $r['o_status'] ? '<br><span class="hint">' . e(function_exists('of_status_label') ? of_status_label((string)$r['o_status']) : (string)$r['o_status']) . '</span>' : '' ?></td>
      <?php if ($money): ?><td class="num"><?= $r['price'] !== null ? e(number_format((float)$r['price'], 2, '.', ',')) . ' ' . e($r['currency']) : '—' ?></td><?php endif; ?>
      <td><?php if ($r['v_due']): ?><b class="<?= $r['late'] ? 'bad' : '' ?>"<?= $r['late'] ? ' style="color:#B3261E;"' : '' ?>><?= e(fmt_date($r['v_due'])) ?></b> <?= eqs_vpill(['status' => $r['v_status'], 'due_date' => $r['v_due']]) ?><?= $r['v_planned'] ? '<br><span class="hint">📅 ' . e(fmt_date($r['v_planned'])) . ($r['v_engineer'] ? ' · ' . e($r['v_engineer']) : '') . '</span>' : '' ?><?php else: ?>—<?php endif; ?></td>
      <td class="date"><?= $r['last_done'] ? e(fmt_date($r['last_done'])) : '—' ?></td>
      <td class="num"><?= $fr['given'] > 0 ? '<b' . ($fr['left'] < 0 ? ' style="color:#B3261E;"' : '') . '>' . e(rtrim(rtrim(number_format($fr['used'], 1), '0'), '.')) . '</b> / ' . e(rtrim(rtrim(number_format($fr['given'], 1), '0'), '.')) . ' h' : '—' ?></td>
      <td class="hint"><?= e(implode(' · ', array_filter([(string)$r['pm_name'], (string)$r['sales_name']]))) ?: '—' ?></td>
      <td><?= eqs_pill((string)$r['status']) ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
  <p class="hint"><?= tt('eqs.register_hint') ?></p>
</div>
<?php elseif ($tab === 'schedule'): $V = eqs_schedule(12); $by = []; $today = date('Y-m-d'); foreach ($V as $x) { $k = (string)$x['due_date'] < $today && $x['status'] !== 'done' && !$x['planned_date'] ? 'late' : substr((string)($x['planned_date'] ?: $x['due_date']), 0, 7); if ($k !== 'late' && $k < date('Y-m')) $k = 'late'; $by[$k][] = $x; } if (isset($by['late'])) { $l_ = $by['late']; unset($by['late']); ksort($by); $by = ['late' => $l_] + $by; } else ksort($by); ?>
<?php if (!$V): ?><div class="card"><div class="empty"><?= tt('eqs.sched_none') ?></div></div><?php endif; ?>
<?php foreach ($by as $k => $list): $sum = 0.0; foreach ($list as $x) $sum += (float)$x['amount']; ?>
<div class="card"<?= $k === 'late' ? ' style="border-left:4px solid #B3261E;"' : '' ?>>
  <h2><?= $k === 'late' ? '⚠ ' . tt('eqs.v_late') : e(fmt_month($k)) ?> <span class="count"><?= count($list) ?></span><?= $money && $sum > 0 ? ' <span class="hint" style="font-weight:400;">' . e($m($sum)) . ' €</span>' : '' ?></h2>
  <div class="table-scroll"><table class="tbl tbl--compact tbl--wrap" data-nosort><thead><tr><th style="width:110px;"><?= tt('eqs.c_due') ?></th><th style="width:150px;"><?= tt('eqs.c_planned') ?></th><th><?= tt('eq.sn') ?></th><th><?= tt('th.vessel') ?></th><th><?= tt('eqs.c_agreement') ?></th><?php if ($money): ?><th class="num"><?= tt('eqs.c_value') ?></th><?php endif; ?><th><?= tt('th.status') ?></th></tr></thead><tbody>
  <?php foreach ($list as $x): ?><tr><td class="date"><?= e(fmt_date($x['due_date'])) ?></td><td><?= $x['planned_date'] ? e(fmt_date($x['planned_date'])) . ($x['engineer'] ? '<br><span class="hint">' . e($x['engineer']) . '</span>' : '') : '<span class="hint">' . tt('eqs.not_planned') . '</span>' ?></td>
    <td><a class="mono" href="<?= url('equipment_view', ['id' => (int)$x['equipment_id']]) ?>#eqs"><b><?= e($x['serial_no']) ?></b></a> <span class="hint"><?= e(trim($x['maker'] . ' ' . ($x['family'] ?: ''))) ?></span></td>
    <td><?= e((string)($x['vessel'] ?: '—')) ?><?= $x['customer'] ? ' <span class="hint">· ' . e($x['customer']) . '</span>' : '' ?></td><td><?= e($x['title']) ?><?= $x['pm_name'] ? ' <span class="hint">· ' . e($x['pm_name']) . '</span>' : '' ?></td>
    <?php if ($money): ?><td class="num"><?= $x['amount'] !== null ? e(number_format((float)$x['amount'], 2, '.', ',')) : '—' ?></td><?php endif; ?><td><?= eqs_vpill($x) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</div>
<?php endforeach; ?>
<?php elseif ($money): $Y = eqs_years(); $rows = eqs_register(['status' => 'all']); $byC = []; foreach ($rows as $r) { if (!in_array($r['status'], ['active', 'offered'], true)) continue; $c_ = (string)($r['customer'] ?: $r['vessel'] ?: '—'); $byC[$c_] ??= ['active' => 0, 'offered' => 0, 'n' => 0]; $byC[$c_][$r['status']] += (float)$r['price'] * 12 / max(1, (int)$r['interval_months']); $byC[$c_]['n']++; } uasort($byC, fn($a, $b) => ($b['active'] + $b['offered']) <=> ($a['active'] + $a['offered'])); ?>
<div class="grid grid-2">
  <div class="card"><h2><?= tt('eqs.sales_cust') ?></h2>
    <?php if (!$byC): ?><div class="empty"><?= tt('eqs.none') ?></div><?php else: ?><div class="table-scroll"><table class="tbl tbl--compact"><thead><tr><th><?= tt('eqs.c_customer') ?></th><th class="num"><?= tt('eqs.c_units') ?></th><th class="num"><?= tt('eqs.k_value') ?></th><th class="num"><?= tt('eqs.k_offered_value') ?></th></tr></thead><tbody>
    <?php foreach (array_slice($byC, 0, 200, true) as $c_ => $x): ?><tr><td><?= e($c_) ?></td><td class="num"><?= (int)$x['n'] ?></td><td class="num"><?= e($m($x['active'])) ?></td><td class="num"><?= e($m($x['offered'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <p class="hint"><?= tt('eqs.sales_hint') ?></p></div>
  <div class="card"><h2><?= tt('eqs.sales_years') ?></h2>
    <?php if (!$Y): ?><div class="empty"><?= tt('eqs.years_none') ?></div><?php else: ?><table class="tbl tbl--compact" data-nosort><thead><tr><th><?= tt('eqs.c_year') ?></th><th class="num"><?= tt('eqs.c_services') ?></th><th class="num"><?= tt('eqs.c_value') ?> (€)</th></tr></thead><tbody>
    <?php foreach ($Y as $y_): ?><tr><td><?= (int)$y_['y'] ?></td><td class="num"><?= (int)$y_['n'] ?></td><td class="num"><?= e($m($y_['v'])) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div>
</div>
<?php endif; ?>
<?php layout_foot(); ?>
