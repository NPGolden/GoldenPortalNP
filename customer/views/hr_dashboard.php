<?php
/** HR › Dashboard (GAS-CP-R55-005): who is away today / this week, pending requests, expiring contracts, unread messages, balance overview per person. HR and administrators. */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('hr2_has') || !hr2_has() || !hr_can()) { http_response_code(403); layout_head(t('hr.dashboard'), 'hr_dashboard'); echo '<h1>' . tt('err.noaccess') . '</h1>'; layout_foot(); return; }
$year = (int)($_GET['year'] ?? date('Y')); $today = date('Y-m-d'); $wk0 = date('Y-m-d', strtotime('monday this week')); $wk1 = date('Y-m-d', strtotime('sunday this week'));
$fh = fn($v) => $v === null ? '—' : rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
$fq = mb_strtolower(trim((string)($_GET['q'] ?? ''))); $fs = (string)($_GET['fs'] ?? 'active'); if (!in_array($fs, ['active', 'left', 'all'], true)) $fs = 'active';   // R77-005
$people = array_values(array_filter(hr_people(), fn($p) => $p['is_active'])); $byUser = []; foreach ($people as $p) if ($p['user_id']) $byUser[(int)$p['user_id']] = $p;
$away = all("SELECT e.user_id, e.plan_date, e.kind, e.hours, t.code, t.name AS tname, e.request_id FROM plan_entries e LEFT JOIN hr_leave_types t ON t.id = e.leave_type_id WHERE e.kind <> 'work' AND e.plan_date BETWEEN ? AND ? ORDER BY e.plan_date, e.user_id", [$wk0, $wk1]);
$todayAway = []; $todayRemote = []; $weekAway = []; foreach ($away as $a) { $p = $byUser[(int)$a['user_id']] ?? null; if (!$p) continue; $weekAway[(int)$p['id']][$a['plan_date']] = $a; if ($a['plan_date'] === $today) { if ($a['kind'] === 'remote') $todayRemote[] = ['p' => $p, 'a' => $a]; else $todayAway[] = ['p' => $p, 'a' => $a]; } }   /* R97-391: remote work is shown apart — the person is working */
/* R97-420: the week also shows what is not on the planning board — an approved leave of a person without a portal account, and a leave that still waits for approval (marked) */
$byPid = []; foreach ($people as $p) $byPid[(int)$p['id']] = $p; $weekWait = false;
try { foreach (all("SELECT r.id, r.person_id, r.date_from, r.date_to, r.status, r.hours, t.code, t.name AS tname, t.kind, t.unit FROM hr_requests r JOIN hr_leave_types t ON t.id = r.type_id WHERE r.status IN ('approved','pending_pd','pending_mgr','pending_hr') AND r.date_from <= ? AND r.date_to >= ? ORDER BY r.date_from, r.id", [$wk1, $wk0]) as $r) {
    $p = $byPid[(int)$r['person_id']] ?? null; if (!$p) continue; $cal = ($p['user_id'] && function_exists('wc_user_calendar')) ? wc_user_calendar((int)$p['user_id']) : 'GR'; $wait = $r['status'] !== 'approved';
    for ($d = strtotime(max((string)$r['date_from'], $wk0)); $d <= strtotime(min((string)$r['date_to'], $wk1)); $d += 86400) { $k = date('Y-m-d', $d);
        if ($r['unit'] === 'day' && function_exists('wc_day') && !wc_day($cal, $k)['workday']) continue; if (isset($weekAway[(int)$p['id']][$k])) continue;
        $a = ['user_id' => (int)$p['user_id'], 'plan_date' => $k, 'kind' => (string)$r['kind'], 'hours' => $r['unit'] === 'hour' ? $r['hours'] : null, 'code' => $r['code'], 'tname' => $r['tname'], 'request_id' => (int)$r['id'], 'wait' => $wait, 'status' => (string)$r['status']];
        $weekAway[(int)$p['id']][$k] = $a; if ($wait) $weekWait = true; elseif ($k === $today) { if ($a['kind'] === 'remote') $todayRemote[] = ['p' => $p, 'a' => $a]; else $todayAway[] = ['p' => $p, 'a' => $a]; } } } } catch (Throwable $e) {}
$pending = array_filter(hr_requests_for('hr', 0), fn($r) => in_array($r['status'], ['pending_pd','pending_mgr','pending_hr'], true));
$alerts = function_exists('hr_contract_alerts') ? hr_contract_alerts(90) : []; $unread = function_exists('hr_messages_unread') ? hr_messages_unread() : 0; $ann = hr_annual_type_id();
$listAll = $fs === 'active' ? $people : array_values(array_filter(hr_people(false), fn($p) => $fs === 'all' || !$p['is_active']));
$list = $fq === '' ? $listAll : array_values(array_filter($listAll, fn($p) => str_contains(mb_strtolower(($p['name_en'] ?? '') . ' ' . ($p['name_el'] ?? '') . ' ' . ($p['emp_code'] ?? '') . ' ' . ($p['email'] ?? '') . ' ' . ($p['job_title'] ?? '') . ' ' . ($p['department'] ?? '')), $fq)));
$sumRows = []; foreach ($list as $p) { if (function_exists('hr_is_contractor') && hr_is_contractor($p)) continue; $b = $ann ? hr_balance($p, $ann, $year) : null; $sumRows[] = ['p' => $p, 'b' => $b]; }
usort($sumRows, fn($x, $y) => ($x['b']['available'] ?? 0) <=> ($y['b']['available'] ?? 0));
$totAvail = array_sum(array_map(fn($r) => (float)($r['b']['available'] ?? 0), $sumRows)); $totTaken = array_sum(array_map(fn($r) => (float)($r['b']['taken'] ?? 0) + (float)($r['b']['opening'] ?? 0), $sumRows)); $totEnt = array_sum(array_map(fn($r) => (float)($r['b']['total'] ?? 0), $sumRows));
layout_head(t('hr.dashboard'), 'hr_dashboard');
?>
<div class="page-head"><div><h1>📊 <?= tt('hr.dashboard') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('hr.dashboard_lede') ?></p></div>
  <form method="get" action="index.php" class="inline"><input type="hidden" name="p" value="hr_dashboard"><select name="year" data-nosearch data-js-submit="1"><?php foreach (array_unique(array_merge(hr_years(), [$year])) as $yy): ?><option value="<?= $yy ?>"<?= $yy === $year ? ' selected' : '' ?>><?= $yy ?></option><?php endforeach; ?></select></form></div>

<?php $flowAll_ = ($_GET['flow'] ?? '') === 'all' && function_exists('hrf_everyone'); $flowOpen_ = $flowAll_ && !empty($_GET['fopen']);   /* R97-301: «All personnel» */
  $flow_ = $flowAll_ ? hrf_everyone() : (function_exists('hrf_overview') ? hrf_overview() : ['on' => [], 'off' => []]); $flowN_ = ['c' => 0, 'o' => 0]; foreach (['on', 'off'] as $fk_) foreach ($flow_[$fk_] as $x_) $flowN_[$x_['pr']['complete'] ? 'c' : 'o']++;
  if ($flowOpen_) foreach (['on', 'off'] as $fk_) $flow_[$fk_] = array_values(array_filter($flow_[$fk_], fn($x_) => !$x_['pr']['complete']));
  if (function_exists('hrf_overview')): /* R97-125 */ ?>
<div class="card" id="hr-flows">
  <div class="page-head" style="margin-bottom:2px;"><h2 style="margin:0;">🧭 <?= tt('hrf.dash_title') ?> <span class="count"><?= count($flow_['on']) + count($flow_['off']) ?></span></h2>
    <nav class="tabs" style="margin:0;"><a class="tab<?= $flowAll_ ? '' : ' is-on' ?>" href="<?= url('hr_dashboard', ['year' => $year]) ?>#hr-flows"><?= tt('hrf.v_open') ?></a><a class="tab<?= $flowAll_ ? ' is-on' : '' ?>" href="<?= url('hr_dashboard', ['year' => $year, 'flow' => 'all']) ?>#hr-flows"><?= tt('hrf.v_all') ?></a></nav></div>
  <p class="hint"><?= tt($flowAll_ ? 'hrf.all_hint' : 'hrf.dash_hint') ?></p>
  <?php if ($flowAll_): ?><p class="hint" style="margin-top:0;"><b><?= e(t('hrf.all_sum', $flowN_)) ?></b> · <?php if ($flowOpen_): ?><a href="<?= url('hr_dashboard', ['year' => $year, 'flow' => 'all']) ?>#hr-flows"><?= tt('hrf.show_all') ?></a><?php else: ?><a href="<?= url('hr_dashboard', ['year' => $year, 'flow' => 'all', 'fopen' => 1]) ?>#hr-flows"><?= tt('hrf.only_open') ?></a><?php endif; ?></p><?php endif; ?>
  <?php if (!$flow_['on'] && !$flow_['off']): ?><div class="empty"><?= tt('hrf.none') ?></div><?php endif; ?>
  <?php foreach (['on' => 'hrf.on_title', 'off' => 'hrf.off_title'] as $fk_ => $ft_): if (!$flow_[$fk_]) continue; ?>
  <h3 style="margin:10px 0 4px;"><?= $fk_ === 'on' ? '🟢' : '↩' ?> <?= tt($ft_) ?> <span class="count"><?= count($flow_[$fk_]) ?></span></h3>
  <div class="table-scroll"<?= $flowAll_ ? ' style="max-height:640px;"' : '' ?>><table class="tbl" data-nosort><thead><tr><th><?= tt('hr.person') ?></th><th><?= tt($fk_ === 'on' ? 'hrf.hired' : 'hrf.left') ?></th><th><?= tt('hrf.flow') ?></th><th><?= tt('hrf.next') ?></th><th class="num"><?= tt('hrf.steps') ?></th></tr></thead><tbody>
  <?php foreach ($flow_[$fk_] as $x_): $nx_ = null; foreach ($x_['steps'] as $s_) if (in_array($s_['state'], ['run', 'todo'], true)) { $nx_ = $s_; break; } ?>
    <tr><td><a href="<?= url('hr_person', ['id' => (int)$x_['p']['id']]) ?>#hr-flow"><b><?= e($x_['p']['name_en']) ?></b></a><?= (string)($x_['p']['department'] ?? '') !== '' ? '<br><span class="hint">' . e($x_['p']['department']) . '</span>' : '' ?></td><td class="hint"><?= $x_['date'] ? e(fmt_date($x_['date'])) : '—' ?></td><td><?= hrf_html($x_['steps'], true) ?></td>
      <td><?php if ($nx_): ?><a href="<?= e($nx_['url']) ?>"><?= e($nx_['label']) ?></a><?= $nx_['note'] !== '' ? '<br><span class="hint">' . e($nx_['note']) . '</span>' : '' ?><?php else: ?><?= pill('green', t('hrf.complete')) ?><?php endif; ?></td><td class="num"><?= $x_['pr']['done'] ?> / <?= $x_['pr']['total'] ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?php endforeach; ?>
  <p class="hint" style="margin-top:8px;"><?= tt('hrf.legend') ?></p>
</div>
<?php endif; ?>
<?php if (function_exists('hry_has') && hry_has()): $hryA = hry_attention(); if ($hryA['late']): ?><div class="flash flash--bad"><b><?= e(t('hry.banner_late', ['n' => count($hryA['late'])])) ?></b> <?= e(implode(' · ', array_map(fn($s) => $s['label'] . ' (' . t('hry.late_days', ['n' => $s['late_days']]) . ')', array_slice($hryA['late'], 0, 6)))) ?> — <a href="#hr-year"><?= tt('hry.title') ?></a></div><?php endif;
  if ($year === (int) date('Y') && (int) date('n') === 1 && hry_cycle_started($year - 1)) echo hry_card_html($year - 1, true, url('hr_dashboard', ['year' => $year]));   /* January closes the last cycle */
  echo hry_card_html($year, true, url('hr_dashboard', ['year' => $year])); endif; ?>
<?php $lvHold = function_exists('hr_leavers_holding') ? hr_leavers_holding() : []; if ($lvHold): /* R97-123 */ ?>
<div class="card" id="hr-leavers" style="border-left:4px solid var(--red, #b3261e);">
  <h2>⚠ <?= tt('hr.lv_dash') ?> <span class="count"><?= count($lvHold) ?></span></h2><p class="hint"><?= tt('hr.lv_hint') ?></p>
  <table class="tbl" data-nosort><tbody><?php foreach ($lvHold as $x): ?><tr><td><a href="<?= url('hr_person', ['id' => (int)$x['p']['id'], 'tab' => 'emp']) ?>#hr-left"><b><?= e($x['p']['name_en']) ?></b></a><?= $x['p']['left_date'] ? ' <span class="hint">' . e(fmt_date($x['p']['left_date'])) . '</span>' : '' ?></td><td><?= e(implode(' · ', array_map(fn($h) => $h[0] . ': ' . $h[1], $x['holds']))) ?></td></tr><?php endforeach; ?></tbody></table>
</div>
<?php endif; ?>

<?php $eqW = function_exists('hre_can') && hre_can() ? hre_waiting() : null; if ($eqW && ($eqW['issue'] || $eqW['return'] || $eqW['leavers'] || $eqW['new'] || $eqW['exp'])): /* R97-124 */ ?>
<div class="card" id="hr-equipment" style="border-left:4px solid var(--cp-gold,#C9A227);">
  <div class="page-head" style="margin-bottom:4px;"><h2 style="margin:0;">🧰 <?= tt('hre.w_title') ?></h2><div class="btn-row"><a class="btn btn--ghost btn--sm" href="<?= url('hr_equipment') ?>"><?= tt('hre.title') ?></a></div></div>
  <p><?= e(t('hre.w_line', ['i' => count($eqW['issue']), 'r' => count($eqW['return']), 'l' => count($eqW['leavers']), 'n' => count($eqW['new'])])) ?><?= $eqW['exp'] ? ' · <a href="' . url('hr_equipment', ['st' => 'exp']) . '">' . e(t('hre.w_exp_line', ['n' => count($eqW['exp'])])) . '</a>' : '' ?></p>
  <?php foreach (array_slice(array_merge($eqW['return'], $eqW['issue']), 0, 8) as $d_): ?><a href="<?= url('hr_person', ['id' => (int)$d_['person_id'], 'tab' => 'eq']) ?>#eq-docs"><?= e($d_['name_en'] . ' — ' . $d_['doc_no']) ?></a> · <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="kpi kpi--4" style="margin-bottom:14px;">
  <a class="stat" href="#hr-today"><b><?= count($todayAway) ?></b><span class="s"><?= tt('hr.d_away_today') ?></span></a>
  <a class="stat<?= $pending ? ' gold' : '' ?>" href="<?= url('hr_requests', ['st' => 'open']) ?>"><b><?= count($pending) ?></b><span class="s"><?= tt('hr.d_pending') ?></span></a>
  <a class="stat<?= array_filter($alerts, fn($a) => (int)$a['left_days'] < 0) ? ' red' : ($alerts ? ' gold' : '') ?>" href="#hr-contracts"><b><?= count($alerts) ?></b><span class="s"><?= tt('hr.d_contracts') ?></span></a>
  <a class="stat<?= $unread ? ' gold' : '' ?>" href="<?= url('admin_hr', ['tab' => 'people']) ?>"><b><?= $unread ?></b><span class="s"><?= tt('hr.d_unread') ?></span></a>
</div>
<div class="kpi kpi--4" style="margin-bottom:14px;">
  <span class="stat"><b><?= count($people) ?></b><span class="s"><?= tt('hr.d_headcount') ?></span></span>
  <span class="stat"><b><?= e($fh($totEnt)) ?></b><span class="s"><?= tt('hr.d_ann_total') ?> <?= $year ?></span></span>
  <span class="stat"><b><?= e($fh($totTaken)) ?></b><span class="s"><?= tt('hr.d_ann_taken') ?></span></span>
  <span class="stat green"><b><?= e($fh($totAvail)) ?></b><span class="s"><?= tt('hr.d_ann_avail') ?></span></span>
</div>

<div class="cols">
<div class="card" id="hr-today">
  <h2>🏖 <?= tt('hr.d_today_title') ?> · <?= e(fmt_date($today)) ?></h2>
  <?php if (!$todayAway): ?><p class="hint"><?= tt('hr.d_nobody') ?></p><?php else: ?><ul><?php foreach ($todayAway as $x): ?><li><a href="<?= url('hr_person', ['id' => (int)$x['p']['id']]) ?>"><b><?= e($x['p']['name_en']) ?></b></a> <span class="hint">· <?= e($x['a']['code'] ?? t('pl.k_' . $x['a']['kind'])) ?><?= $x['a']['hours'] ? ' ' . e($fh($x['a']['hours'])) . ' h' : '' ?><?= $x['p']['department'] ? ' · ' . e($x['p']['department']) : '' ?></span></li><?php endforeach; ?></ul><?php endif; ?>
  <?php if ($todayRemote): ?><h3 style="margin-top:12px;">🏠 <?= tt('hr.d_remote_title') ?> <span class="count"><?= count($todayRemote) ?></span></h3><ul><?php foreach ($todayRemote as $x): ?><li><a href="<?= url('hr_person', ['id' => (int)$x['p']['id']]) ?>"><b><?= e($x['p']['name_en']) ?></b></a><?= $x['p']['department'] ? ' <span class="hint">· ' . e($x['p']['department']) . '</span>' : '' ?></li><?php endforeach; ?></ul><?php endif; ?>
  <h3 style="margin-top:12px;"><?= tt('hr.d_week_title') ?> <span class="hint"><?= e(fmt_date($wk0)) ?> – <?= e(fmt_date($wk1)) ?></span></h3>
  <?php if (!$weekAway): ?><p class="hint"><?= tt('hr.d_nobody') ?></p><?php else: ?>
  <div class="table-scroll"><table class="tbl"><thead><tr><th><?= tt('ll.who') ?></th><?php for ($d = strtotime($wk0); $d <= strtotime($wk1); $d += 86400): ?><th class="num"><?= date('D j', $d) ?></th><?php endfor; ?></tr></thead><tbody>
  <?php foreach ($weekAway as $pid => $days): $pp = hr_person((int)$pid); ?><tr><td><a href="<?= url('hr_person', ['id' => (int)$pid]) ?>"><?= e($pp['name_en'] ?? '') ?></a></td><?php for ($d = strtotime($wk0); $d <= strtotime($wk1); $d += 86400): $k = date('Y-m-d', $d); $a = $days[$k] ?? null; ?><td class="num"><?= $a ? '<span class="pl-chip pl-' . (PL_TONES[$a['kind']] ?? 'o') . '"' . (!empty($a['wait']) ? ' style="opacity:.6;outline:1px dashed currentColor;outline-offset:1px;"' : '') . ' title="' . e(($a['tname'] ?? t('pl.k_' . $a['kind'])) . (!empty($a['wait']) ? ' — ' . t('hr.s_' . $a['status']) : '')) . '">' . (!empty($a['wait']) ? '⏳ ' : '') . ($a['kind'] === 'remote' ? '🏠 ' : '') . e($a['code'] ?? ($a['kind'] === 'remote' ? 'RW' : '•')) . '</span>' : '' ?></td><?php endfor; ?></tr><?php endforeach; ?>
  </tbody></table></div><?php if ($weekWait): ?><p class="hint" style="margin:6px 0 0;">⏳ <?= tt('hr.d_week_wait') ?></p><?php endif; ?><?php endif; ?>
</div>
<div class="card" id="hr-pending">
  <div class="card-head"><h2>✅ <?= tt('hr.d_pending') ?></h2><a class="btn btn--ghost btn--sm" href="<?= url('hr_requests') ?>"><?= tt('hr.requests') ?> ›</a></div>
  <?php if (!$pending): ?><p class="hint"><?= tt('hr.no_requests2') ?></p><?php else: ?><ul><?php foreach (array_slice($pending, 0, 12) as $r): ?><li><a href="<?= url('hr_person', ['id' => (int)$r['person_id'], 'tab' => 'req']) ?>"><b><?= e($r['name_en']) ?></b></a> <span class="hint">· <?= e($r['code']) ?> <?= e(fmt_date($r['date_from'])) ?><?= $r['date_to'] !== $r['date_from'] ? ' – ' . e(fmt_date($r['date_to'])) : '' ?> · <?= hr_status_pill($r['status']) ?></span></li><?php endforeach; ?></ul><?php endif; ?>
  <?php if (function_exists('cel_upcoming')): $cel = cel_upcoming(30, function_exists('hr_personal_can') && hr_personal_can()); if ($cel): ?><h3 style="margin-top:12px;">🎉 <?= tt('cel.title') ?> <span class="hint">30 d</span></h3><ul><?php foreach ($cel as $c): ?><li><span class="hint"><?= e(fmt_date($c['date'])) ?></span> <a href="<?= url('hr_person', ['id' => (int)$c['person']['id']]) ?>"><b><?= e($c['person']['name_en']) ?></b></a> · <?= $c['kind'] === 'birthday' ? '🎂 ' . tt('cel.birthday') . ($c['age'] !== null ? ' (' . (int)$c['age'] . ')' : '') : '🎊 ' . tt('cel.nameday') . ' · ' . e((string)$c['name']) ?></li><?php endforeach; ?></ul><?php endif; endif; ?>
  <?php $hraPend = function_exists('hra_can_manage') && hra_can_manage() ? hra_queue('open') : []; if ($hraPend): ?><h3 style="margin-top:12px;">🤖 <?= tt('hra.d_tile') ?> (<?= count($hraPend) ?>)</h3><ul><?php foreach ($hraPend as $hp): ?><li><a href="<?= url('hra_flow', ['id' => (int)$hp['id']]) ?>"><b><?= e($hp['code']) ?></b> · <?= e((string)($hp['name_en'] ?: $hp['title'])) ?></a> <span class="hint"><?= e(t('hra.k_' . $hp['kind'])) ?> · <?= (int)$hp['n_fields'] ?> <?= tt('hra.fields') ?></span></li><?php endforeach; ?></ul><?php endif; ?>
  <?php $offPend = function_exists('hr_off_pending') ? hr_off_pending() : []; if ($offPend): ?><h3 style="margin-top:12px;">📋 <?= tt('hr.off_title') ?></h3><ul><?php foreach ($offPend as $op): ?><li><a href="<?= url('hr_person', ['id' => (int)$op['id'], 'tab' => 'emp']) ?>#hr-off"><b><?= e($op['name_en']) ?></b></a> <span class="hint">· <?= e(fmt_date($op['end_date'])) ?> · <?= e(t('hr.er_' . $op['reason'])) ?></span> <?= pill('gold', (int)$op['done'] . ' / ' . (int)$op['total']) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <?php $certA = function_exists('hr_cert_alerts') ? hr_cert_alerts(90) : []; if ($certA): ?><h3 style="margin-top:12px;">🏅 <?= tt('hr.tr_cert_alerts') ?></h3><ul><?php foreach ($certA as $ca): ?><li><a href="<?= url('hr_person', ['id' => (int)$ca['id'], 'tab' => 'train']) ?>"><b><?= e($ca['name_en']) ?></b></a> <span class="hint">· <?= e($ca['title']) ?> · <?= e(fmt_date($ca['cert_expiry'])) ?></span> <?= (int)$ca['left_days'] < 0 ? pill('bad', t('hr.tr_expired')) : pill('gold', e(t('hr.in_days', ['n' => (int)$ca['left_days']]))) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <h3 style="margin-top:12px;" id="hr-contracts">📄 <?= tt('hr.d_contracts') ?> <span class="hint">90 d</span></h3>
  <?php if (!$alerts): ?><p class="hint">—</p><?php else: ?><ul><?php foreach ($alerts as $a): ?><li><a href="<?= url('hr_person', ['id' => (int)$a['id']]) ?>"><b><?= e($a['name_en']) ?></b></a> <span class="hint">· <?= e(fmt_date($a['contract_end'])) ?></span> <?= (int)$a['left_days'] < 0 ? pill('bad', t('hr.contract_over_s')) : pill('gold', e(t('hr.in_days', ['n' => (int)$a['left_days']]))) ?></li><?php endforeach; ?></ul><?php endif; ?>
</div>
</div>

<?php if (function_exists('hr_doc_due_rows') && ($dueRows = hr_doc_due_rows())): ?>
<div class="card" id="hr-doc-due">
  <h2>📄 <?= tt('hr.doc_due_title') ?> <span class="count"><?= count($dueRows) ?></span></h2><p class="hint"><?= tt('hr.doc_due_hint') ?></p>
  <div class="table-scroll"><table class="tbl"><thead><tr><th><?= tt('ll.who') ?></th><th><?= tt('hr.type') ?></th><th><?= tt('pl.from') ?></th><th><?= tt('hr.reason') ?></th><th><?= tt('hr.doc_due_by') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($dueRows as $r): ?><tr class="<?= (int)$r['days_left'] < 0 ? 'is-late' : '' ?>"><td><a href="<?= url('hr_person', ['id' => (int)$r['person_id']]) ?>#hr-req"><b><?= e($r['name_en']) ?></b></a></td><td><b><?= e($r['code']) ?></b> <?= e($r['type_name']) ?></td><td class="date"><?= e(fmt_date($r['date_from'])) ?></td><td class="hint"><?= e(hr_reason_label($r['reason_code'])) ?></td><td><?= pill((int)$r['days_left'] < 0 ? 'bad' : ((int)$r['days_left'] <= 1 ? 'gold' : 'mute'), fmt_date($r['doc_due']) . ((int)$r['days_left'] < 0 ? ' · ' . t('hr.doc_overdue') : '')) ?></td><td class="row-actions"><a class="btn btn--ghost btn--sm" href="<?= url('hr_requests', ['st' => 'all']) ?>"><?= tt('hr.requests') ?> ›</a><?php if (function_exists('hr_req_charge_why')): $cw_ = hr_req_charge_why($r); if ($cw_ === ''): ?><form method="post" action="<?= url('hr_dashboard') ?>" class="inline" data-lock data-confirm="<?= e(t('hr.chg_confirm', ['e' => hr_request_text($r)])) ?>" data-confirm-title="<?= tt('dlg.title') ?>" style="display:inline-flex;gap:4px;flex-wrap:wrap;align-items:center;margin-top:4px;"><?= csrf_field() ?><input type="hidden" name="action" value="hr_req_to_annual"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back" value="dash"><input name="note" maxlength="120" placeholder="<?= tt('hr.corr_note') ?>" style="width:140px;"><?php if (function_exists('hr_over_can') && hr_over_can()): ?><label class="chk hint" title="<?= tt('hr.over_balance_hint') ?>"><input type="checkbox" name="over_balance" value="1"> <?= tt('hr.over_balance') ?></label><?php endif; ?><button class="btn btn--sm" type="submit">⇄ <?= tt('hr.chg_btn') ?></button></form><?php elseif ($cw_ === 'early'): ?><span class="hint" style="display:block;margin-top:4px;"><?= e(t('hr.chg_from', ['d' => fmt_date(hr_req_charge_from($r))])) ?></span><?php endif; endif; ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</div>
<?php endif; ?>
<div class="card" id="hr-balances">
  <div class="card-head"><h2>🗓 <?= tt('hr.d_balances') ?> <?= $year ?></h2><a class="btn btn--ghost btn--sm" href="<?= url('planning', ['hy' => $year]) ?>#hr-report">📈 <?= tt('hr.report') ?> ›</a> <a class="btn btn--ghost btn--sm" href="<?= url('hr_export', ['year' => $year]) ?>">⬇ Excel</a></div>
  <p class="hint"><?= tt('hr.d_balances_hint') ?></p>
  <form method="get" action="index.php" class="hr-filters"><input type="hidden" name="p" value="hr_dashboard"><input type="hidden" name="year" value="<?= $year ?>">
    <input name="q" value="<?= e((string)($_GET['q'] ?? '')) ?>" placeholder="<?= tt('hr.f_search') ?>" style="min-width:220px;" autofocus>
    <select name="fs" data-nosearch data-js-submit="1"><option value="active"<?= $fs === 'active' ? ' selected' : '' ?>><?= tt('hr.f_active') ?></option><option value="left"<?= $fs === 'left' ? ' selected' : '' ?>><?= tt('hr.f_left') ?></option><option value="all"<?= $fs === 'all' ? ' selected' : '' ?>><?= tt('hr.f_all') ?></option></select>
    <button class="btn btn--ghost btn--sm" type="submit">🔍</button><?php if ($fq !== '' || $fs !== 'active'): ?> <a class="btn btn--ghost btn--sm" href="<?= url('hr_dashboard', ['year' => $year]) ?>#hr-balances">× <?= tt('hr.f_clear') ?></a><?php endif; ?>
    <span class="hint"><?= e(t('hr.f_count', ['n' => count($sumRows), 't' => count($listAll)])) ?></span> <a class="btn btn--ghost btn--sm" href="<?= url('admin_hr', ['tab' => 'people']) ?>">👥 <?= tt('hr.people') ?> ›</a>
  </form>
  <div class="table-scroll"><table class="tbl"><thead><tr><th><?= tt('ll.who') ?></th><th><?= tt('hr.department') ?></th><th class="num"><?= tt('hr.entitled') ?></th><th class="num"><?= tt('hr.carry') ?></th><th class="num"><?= tt('hr.taken') ?></th><th class="num"><?= tt('hr.pending') ?></th><th class="num"><?= tt('hr.available') ?></th><th><?= tt('hr.mode') ?></th><th><?= tt('hr.d_others') ?></th></tr></thead><tbody>
  <?php foreach ($sumRows as $row): $p = $row['p']; $b = $row['b']; $others = []; if (function_exists('hr_status_summary')) foreach (hr_status_summary($p, $year)['others'] as $ob) if ($ob['taken'] > 0 || $ob['pending'] > 0) $others[] = $ob['type']['code'] . ' ' . $fh($ob['taken']) . ($ob['unit'] === 'hour' ? 'h' : ''); ?>
  <tr<?= $p['is_active'] ? '' : ' class="is-retired"' ?>><td><a href="<?= url('hr_person', ['id' => (int)$p['id']]) ?>"><b><?= e($p['name_en']) ?></b></a><?= $p['is_active'] ? '' : ' ' . pill('mute', t('hr.f_left')) ?></td><td class="hint"><?= e($p['department'] ?? '') ?></td><td class="num"><?= $b ? e($fh($b['entitled'])) : '—' ?></td><td class="num"><?= $b ? e($fh($b['carry'])) : '—' ?></td><td class="num"><?= $b ? e($fh($b['taken'] + $b['opening'])) : '—' ?></td><td class="num"><?= $b && $b['pending'] > 0 ? e($fh($b['pending'])) : '—' ?></td><td class="num"><?= $b && $b['available'] !== null ? pill($b['available'] < 0 ? 'bad' : ($b['available'] <= 3 ? 'gold' : 'green'), $fh($b['available'])) : '—' ?></td><td class="hint"><?= $b ? ($b['mode'] === 'auto' ? '🔒' : ($b['mode'] === 'manual' ? '🔓' : '—')) : '' ?></td><td class="hint"><?= e(implode(' · ', $others)) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</div>
<?php layout_foot(); ?>
