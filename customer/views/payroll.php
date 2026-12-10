<?php
/**
 * Accounting › Payroll — stage 1: periods with the locked sheet of changes, payroll record, lists, roles, log.   GAS-CP-R97-382
 *   ?p=payroll[&tab=periods|record|lists|roles|log][&id=<period>][&export=xlsx]
 * The external accountant (scope «payx») sees the tabs Periods and Lists only; a period reaches him after the internal accountant has checked it.
 */
require __DIR__ . '/_layout.php';
$u = require_pyr();
$isHr = pyr_is_hr(); $isInt = pyr_is_int(); $isExt = payx_only(); $isOwner = pyr_is_owner(); $need2fa = pyr_needs_2fa();
$tabs = PYR_TABS; if ($isExt) $tabs = array_intersect_key($tabs, ['periods' => 1, 'lists' => 1]); elseif (!$isHr) unset($tabs['roles']);
$tab = (string)($_GET['tab'] ?? 'periods'); if (!isset($tabs[$tab])) $tab = 'periods';
$dmy = fn($d) => $d ? date('d/m/Y', (int) strtotime((string)$d)) : '—'; $dt = fn($d) => $d ? date('d/m/Y H:i', (int) strtotime((string)$d)) : '—';
$stPill = fn(string $s) => pill(['open' => 'gold', 'locked' => 'navy', 'checked' => 'green', 'received' => 'green'][$s] ?? 'mute', t('pyr.s_' . $s));
$num = fn($v) => rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
$codeField = '<div class="field"><label>' . tt('pyr.code') . '</label><input type="text" name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" required style="width:130px;"></div>';
$per = null; $sheet = null;
if ($tab === 'periods' && !$need2fa && ($pid0 = (int)($_GET['id'] ?? 0))) {
    $per = pyr_period($pid0); if (!$per || !pyr_can_see($per)) { flash('warn', t('pyr.not_visible')); redirect('payroll'); }
    $sheet = pyr_sheet($per);
    if (($_GET['export'] ?? '') === 'xlsx') { require_once __DIR__ . '/../app/xlsxw.php'; pyr_log((int)$per['id'], 'download', $per['status'] === 'open' ? 'preview' : substr((string)$per['sha256'], 0, 12)); while (ob_get_level()) ob_end_clean(); xlsx_download('GAS-PAY-' . $per['ym'] . '-' . $per['kind'] . ((int)$per['seq'] > 1 ? '-' . (int)$per['seq'] : '') . ($per['status'] === 'open' ? '-preview' : '') . '.xlsx', pyr_sheets($per, $sheet)); }
    if (!$isHr && !scalar("SELECT 1 FROM pyr_log WHERE period_id = ? AND user_id = ? AND kind = 'view' AND at > NOW() - INTERVAL 30 MINUTE LIMIT 1", [(int)$per['id'], (int)$u['id']])) pyr_log((int)$per['id'], 'view');   // one line per half hour, not one per click
}
layout_head(t('pyr.title'), 'payroll');
?>
<div class="page-head"><h1>🧾 <?= tt('pyr.title') ?></h1>
  <div class="btn-row"><?= pill('navy', t($isExt ? 'pyr.r_ext' : ($isInt && !$isHr ? 'pyr.r_int' : ($isOwner ? 'pyr.r_owner' : 'pyr.r_hr')))) ?> <?= pill('gold', t('pyr.stage1')) ?></div></div>
<p class="hint" style="margin:0 0 6px;"><?= tt('pyr.lede') ?></p>
<?php if ($need2fa): ?>
<div class="card" style="border-left:4px solid var(--gold, #C9A227);"><h2><?= tt('pyr.need_2fa_title') ?></h2><p><?= tt('pyr.need_2fa') ?></p><a class="btn" href="<?= url('account') ?>"><?= tt('pyr.to_account') ?> →</a></div>
<?php layout_foot(); return; endif; ?>
<nav class="tabs" style="margin:6px 0 12px;" aria-label="<?= tt('pyr.title') ?>"><?php foreach ($tabs as $k => $lk): ?><a href="<?= url('payroll', ['tab' => $k]) ?>"<?= $k === $tab ? ' class="is-on"' : '' ?>><?= tt($lk) ?></a><?php endforeach; ?></nav>

<?php if ($tab === 'periods' && $per):
  $rows = array_values($sheet['rows']); $q = mb_strtolower(trim((string)($_GET['q'] ?? ''))); $only = (string)($_GET['only'] ?? '');
  if ($q !== '') $rows = array_values(array_filter($rows, fn($r) => mb_strpos(mb_strtolower($r['name'] . ' ' . $r['name_el'] . ' ' . $r['emp']), $q) !== false));
  if ($only === 'chg') $rows = array_values(array_filter($rows, fn($r) => $r['abs'] || $r['ot'] || $r['hired_in'] || $r['left_in'])); elseif ($only === 'miss') $rows = array_values(array_filter($rows, fn($r) => (bool)$r['miss']));
  $total = count($rows); $pp = max(1, (int)($_GET['pp'] ?? 1)); $perPage = 50; $show = array_slice($rows, ($pp - 1) * $perPage, $perPage); $st = (string)$per['status']; $open = $sheet['open']; $openSum = array_sum($open);
  $keep = ['id' => (int)$per['id'], 'q' => $q, 'only' => $only]; $mine = (int)$per['locked_by'] === (int)$u['id']; ?>
<div class="card">
  <div class="card-head"><h2><?= e(pyr_label($per)) ?> <?= $stPill($st) ?></h2>
    <div class="btn-row"><a class="btn btn--ghost btn--sm" href="<?= url('payroll') ?>">← <?= tt('pyr.back') ?></a> <a class="btn btn--sm" href="<?= url('payroll', ['id' => (int)$per['id'], 'export' => 'xlsx']) ?>">⬇ <?= tt($st === 'open' ? 'pyr.b_excel_preview' : 'pyr.b_excel') ?></a></div></div>
  <div class="stat-row" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;">
    <div><div class="hint"><?= tt('pyr.x_dates') ?></div><b><?= e($dmy($per['date_from'])) ?> – <?= e($dmy($per['date_to'])) ?></b></div>
    <div><div class="hint"><?= tt('pyr.x_people') ?></div><b><?= $st === 'open' ? count($sheet['rows']) : (int)$per['people'] ?></b></div>
    <div><div class="hint"><?= tt('pyr.x_locked') ?></div><b><?= $per['locked_at'] && $st !== 'open' ? e((string)$per['locked_name']) . ' · ' . e($dt($per['locked_at'])) : '—' ?></b></div>
    <div><div class="hint"><?= tt('pyr.x_checked') ?></div><b><?= $per['checked_at'] ? e((string)$per['checked_name']) . ' · ' . e($dt($per['checked_at'])) : '—' ?></b></div>
    <div><div class="hint"><?= tt('pyr.x_received') ?></div><b><?= $per['received_at'] ? e((string)$per['received_name']) . ' · ' . e($dt($per['received_at'])) : '—' ?></b></div>
  </div>
  <?php if ($per['sha256']): ?><p class="hint" style="margin:10px 0 0;word-break:break-all;">SHA-256 · <?= e((string)$per['sha256']) ?></p><?php endif; ?>
  <?php if ($per['note']): ?><p class="hint" style="margin:6px 0 0;"><?= e((string)$per['note']) ?></p><?php endif; ?>
  <?php if ($per['check_note']): ?><p style="margin:6px 0 0;"><b><?= tt('pyr.check_note') ?>:</b> <?= e((string)$per['check_note']) ?></p><?php endif; ?>
  <?php if ($st === 'open' && $per['returned_at']): ?><p style="margin:8px 0 0;"><?= pill('bad', t('pyr.was_returned')) ?> <?= e((string)$per['returned_name']) ?> · <?= e($dt($per['returned_at'])) ?> — <?= e((string)$per['return_note']) ?></p><?php endif; ?>
</div>

<?php if ($st === 'open' && $isHr): ?>
<div class="card" style="border-left:4px solid var(--gold, #C9A227);">
  <h2><?= tt('pyr.open_title') ?></h2><p class="hint"><?= tt('pyr.open_hint') ?></p>
  <div class="table-wrap"><table class="table"><tbody>
    <?php foreach ([['leave', 'hr_requests', []], ['punch', 'inout', []], ['ot', 'inout', []], ['doc', 'hr_leaves', []], ['record', 'payroll', ['tab' => 'record', 'only' => 'miss']]] as [$k, $pg, $pa]): ?>
    <tr><td><?= tt('pyr.op_' . $k) ?></td><td style="width:90px;text-align:right;"><?= ($open[$k] ?? 0) ? pill('bad', (string)(int)$open[$k]) : pill('green', '0') ?></td><td style="width:140px;"><?php if ($open[$k] ?? 0): ?><a href="<?= url($pg, $pa) ?>"><?= tt('pyr.op_go') ?> →</a><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <form method="post" action="<?= url('payroll', ['id' => (int)$per['id']]) ?>" data-lock style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="pyr_lock"><input type="hidden" name="id" value="<?= (int)$per['id'] ?>">
    <?php if ($openSum): ?><label class="check" style="display:block;margin-bottom:8px;"><input type="checkbox" name="ack" value="1" required> <?= tt('pyr.lock_ack', ['n' => $openSum]) ?></label><?php endif; ?>
    <div class="btn-row"><button class="btn" type="submit">🔒 <?= tt('pyr.b_lock') ?></button></div><p class="hint" style="margin:6px 0 0;"><?= tt('pyr.lock_hint') ?></p></form>
  <?php if (!$per['locked_at']): ?><form method="post" action="<?= url('payroll') ?>" data-lock style="margin-top:8px;" onsubmit="return confirm('<?= e(t('pyr.delete_q')) ?>');"><?= csrf_field() ?><input type="hidden" name="action" value="pyr_delete"><input type="hidden" name="id" value="<?= (int)$per['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit"><?= tt('pyr.b_delete') ?></button></form><?php endif; ?>
</div>
<?php elseif ($st !== 'open' && !empty($open) && array_sum($open)): ?>
<div class="card"><p style="margin:0;"><?= pill('gold', t('pyr.locked_with_open')) ?> <?php foreach ($open as $k => $n) if ($n) echo e(t('pyr.op_' . $k)) . ': <b>' . (int)$n . '</b> · '; ?></p></div>
<?php endif; ?>

<?php $canCheck = $isInt && $st === 'locked' && !$mine; $canRecv = $isExt && $st === 'checked';
      $canReturn = ($isInt && in_array($st, ['locked', 'checked'], true)) || ($isExt && $st === 'checked') || ($isHr && $st === 'locked'); $needCode = $isInt || $isExt;
if ($canCheck || $canRecv || $canReturn || ($isInt && $st === 'locked' && $mine)): ?>
<div class="card">
  <h2><?= tt('pyr.act_title') ?></h2>
  <?php if ($isInt && $st === 'locked' && $mine): ?><p><?= pill('gold', t('pyr.own_lock')) ?></p><?php endif; ?>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px;">
  <?php if ($canCheck): ?><form method="post" action="<?= url('payroll', ['id' => (int)$per['id']]) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="pyr_check"><input type="hidden" name="id" value="<?= (int)$per['id'] ?>">
    <div class="field"><label><?= tt('pyr.check_note') ?></label><input type="text" name="note" maxlength="300"></div><?= $codeField ?>
    <button class="btn" type="submit">✔ <?= tt('pyr.b_check') ?></button><p class="hint" style="margin:6px 0 0;"><?= tt('pyr.check_hint') ?></p></form><?php endif; ?>
  <?php if ($canRecv): ?><form method="post" action="<?= url('payroll', ['id' => (int)$per['id']]) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="pyr_receive"><input type="hidden" name="id" value="<?= (int)$per['id'] ?>">
    <?= $codeField ?><button class="btn" type="submit">✔ <?= tt('pyr.b_receive') ?></button><p class="hint" style="margin:6px 0 0;"><?= tt('pyr.receive_hint') ?></p></form><?php endif; ?>
  <?php if ($canReturn): ?><form method="post" action="<?= url('payroll', ['id' => (int)$per['id']]) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="pyr_return"><input type="hidden" name="id" value="<?= (int)$per['id'] ?>">
    <div class="field"><label><?= tt('pyr.return_note') ?></label><input type="text" name="note" maxlength="300" minlength="5" required></div><?= $needCode ? $codeField : '' ?>
    <button class="btn btn--ghost" type="submit">↩ <?= tt('pyr.b_return') ?></button><p class="hint" style="margin:6px 0 0;"><?= tt('pyr.return_hint') ?></p></form><?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-head"><h2><?= tt($st === 'open' ? 'pyr.sheet_live' : 'pyr.sheet_stored') ?></h2></div>
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));margin-bottom:10px;"><input type="hidden" name="p" value="payroll"><input type="hidden" name="id" value="<?= (int)$per['id'] ?>">
    <div class="field"><label><?= tt('pyr.f_search') ?></label><input type="search" name="q" value="<?= e($q) ?>"></div>
    <div class="field"><label><?= tt('pyr.f_show') ?></label><select name="only" data-nosearch><option value=""><?= tt('pyr.f_all') ?></option><option value="chg"<?= $only === 'chg' ? ' selected' : '' ?>><?= tt('pyr.f_chg') ?></option><option value="miss"<?= $only === 'miss' ? ' selected' : '' ?>><?= tt('pyr.f_miss') ?></option></select></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit"><?= tt('pyr.b_filter') ?></button></div></form>
  <?php if (!$show): ?><p class="hint"><?= tt('pyr.none') ?></p><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th><?= tt('pyr.h_name') ?></th><th><?= tt('pyr.h_dept') ?></th><th><?= tt('pyr.h_workdays') ?></th><th><?= tt('pyr.h_present') ?></th><th><?= tt('pyr.h_present_h') ?></th><th><?= tt('pyr.h_abs_paid') ?></th><th><?= tt('pyr.h_abs_unpaid') ?></th><th><?= tt('pyr.h_ot_pay') ?></th><th><?= tt('pyr.h_ot_rest') ?></th><th><?= tt('pyr.h_ot_toil') ?></th><th><?= tt('pyr.h_notes') ?></th></tr></thead><tbody>
  <?php foreach ($show as $r): ?>
    <tr><td><?= e($r['name']) ?><div class="hint"><?= e(trim($r['emp'] . ' ' . $r['name_el'])) ?></div></td><td><?= e($r['dept']) ?></td>
      <td><?= (int)$r['work_days'] ?></td><td><?= (int)$r['days_present'] ?></td><td><?= e(pyr_hm((int)$r['min_present'])) ?></td>
      <td><?= e(pyr_abs_text($r, 1)) ?></td><td><?= e(pyr_abs_text($r, 0)) ?></td>
      <td><?= $r['ot_pay_min'] ? e(pyr_hm((int)$r['ot_pay_min'])) : '' ?></td><td><?= $r['ot_pay_rest_min'] ? e(pyr_hm((int)$r['ot_pay_rest_min'])) : '' ?></td><td><?= $r['ot_toil_min'] ? e(pyr_hm((int)$r['ot_toil_min'])) : '' ?></td>
      <td><?= $r['hired_in'] ? pill('green', t('pyr.n_hired') . ' ' . $dmy($r['hire'])) . ' ' : '' ?><?= $r['left_in'] ? pill('bad', t('pyr.n_left') . ' ' . $dmy($r['left'])) . ' ' : '' ?><?= $r['miss'] ? pill('gold', t('pyr.n_miss', ['n' => count($r['miss'])])) : '' ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?= pager_html('payroll', $pp, $total, $perPage, $keep, 'pp') ?><p class="hint" style="margin:8px 0 0;"><?= tt('pyr.sheet_hint') ?></p><?php endif; ?>
</div>

<?php elseif ($tab === 'periods'):
  $year = (int)($_GET['year'] ?? date('Y')); if ($year < 2024 || $year > (int) date('Y') + 1) $year = (int) date('Y'); $list = pyr_periods($year); ?>
<div class="card">
  <div class="card-head"><h2><?= tt('pyr.t_periods') ?> <?= $year ?></h2>
    <div class="btn-row"><a class="btn btn--ghost btn--sm" href="<?= url('payroll', ['year' => $year - 1]) ?>">← <?= $year - 1 ?></a><?php if ($year < (int) date('Y') + 1): ?> <a class="btn btn--ghost btn--sm" href="<?= url('payroll', ['year' => $year + 1]) ?>"><?= $year + 1 ?> →</a><?php endif; ?></div></div>
  <?php if (!$list): ?><p class="hint"><?= tt($isExt ? 'pyr.none_ext' : ($isHr ? 'pyr.none_hr' : 'pyr.none_int')) ?></p><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th><?= tt('pyr.x_period') ?></th><th><?= tt('pyr.x_dates') ?></th><th><?= tt('pyr.x_status') ?></th><th><?= tt('pyr.x_people') ?></th><th><?= tt('pyr.x_locked') ?></th><th><?= tt('pyr.x_checked') ?></th><th><?= tt('pyr.x_received') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($list as $p): ?>
    <tr><td><a href="<?= url('payroll', ['id' => (int)$p['id']]) ?>"><b><?= e(pyr_label($p)) ?></b></a></td><td><?= e($dmy($p['date_from'])) ?> – <?= e($dmy($p['date_to'])) ?></td><td><?= $stPill((string)$p['status']) ?></td><td><?= $p['status'] === 'open' ? '—' : (int)$p['people'] ?></td>
      <td><?= $p['status'] !== 'open' && $p['locked_at'] ? e((string)$p['locked_name']) . '<div class="hint">' . e($dt($p['locked_at'])) . '</div>' : '—' ?></td>
      <td><?= $p['checked_at'] ? e((string)$p['checked_name']) . '<div class="hint">' . e($dt($p['checked_at'])) . '</div>' : '—' ?></td>
      <td><?= $p['received_at'] ? e((string)$p['received_name']) . '<div class="hint">' . e($dt($p['received_at'])) . '</div>' : '—' ?></td>
      <td><a class="btn btn--ghost btn--sm" href="<?= url('payroll', ['id' => (int)$p['id']]) ?>"><?= tt('pyr.b_open') ?></a></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
<?php if ($isHr): ?>
<div class="card">
  <h2><?= tt('pyr.new_title') ?></h2><p class="hint"><?= tt('pyr.new_hint') ?></p>
  <form method="post" action="<?= url('payroll') ?>" data-lock class="fltbar" style="grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));"><?= csrf_field() ?><input type="hidden" name="action" value="pyr_open">
    <div class="field"><label><?= tt('pyr.n_month') ?></label><input type="month" name="ym" value="<?= e(date('Y-m')) ?>" required></div>
    <div class="field"><label><?= tt('pyr.n_kind') ?></label><select name="kind" data-nosearch><?php foreach (PYR_KINDS as $k): ?><option value="<?= $k ?>"><?= tt('pyr.k_' . $k) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('pyr.n_from') ?></label><input type="date" name="date_from"></div>
    <div class="field"><label><?= tt('pyr.n_to') ?></label><input type="date" name="date_to"></div>
    <div class="field"><label><?= tt('pyr.x_note_f') ?></label><input type="text" name="note" maxlength="300"></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit"><?= tt('pyr.b_new') ?></button></div></form>
  <p class="hint" style="margin:8px 0 0;"><?= tt('pyr.new_dates_hint') ?></p>
</div>
<?php endif; ?>
<div class="card"><h2><?= tt('pyr.flow_title') ?></h2><ol style="margin:0 0 0 18px;"><li><?= tt('pyr.flow_1') ?></li><li><?= tt('pyr.flow_2') ?></li><li><?= tt('pyr.flow_3') ?></li><li><?= tt('pyr.flow_4') ?></li></ol><p class="hint" style="margin:8px 0 0;"><?= tt('pyr.flow_note') ?></p></div>

<?php elseif ($tab === 'record'):
  $q = trim((string)($_GET['q'] ?? '')); $only = (string)($_GET['only'] ?? ''); if (!in_array($only, ['', 'miss', 'out'], true)) $only = '';
  $all = pyr_record_rows($q, $only); $total = count($all); $pp = max(1, (int)($_GET['pp'] ?? 1)); $perPage = 40; $rows = array_slice($all, ($pp - 1) * $perPage, $perPage);
  $L = []; foreach (['eid', 'kpk', 'cba', 'grade'] as $k) $L[$k] = pyr_list($k);
  $pick = function (string $name, string $val, string $k, int $max, string $lab) use ($L, $isHr): string {
      if (!$isHr) return e($val);
      if (!$L[$k]) return '<input type="text" name="' . $name . '" value="' . e($val) . '" maxlength="' . $max . '" aria-label="' . e($lab) . '" style="min-width:90px;">';
      $h = '<select name="' . $name . '" aria-label="' . e($lab) . '"><option value="">—</option>'; $seen = false;
      foreach ($L[$k] as $o) { $sel = (string)$o['code'] === $val; $seen = $seen || $sel; $h .= '<option value="' . e((string)$o['code']) . '"' . ($sel ? ' selected' : '') . '>' . e($o['code'] . ' — ' . mb_strimwidth((string)$o['label'], 0, 70, '…') . ($o['parent'] !== '' ? ' (' . $o['parent'] . ')' : '')) . '</option>'; }
      if ($val !== '' && !$seen) $h .= '<option value="' . e($val) . '" selected>' . e($val) . ' ⚠</option>'; return $h . '</select>'; }; ?>
<div class="card">
  <div class="card-head"><h2><?= tt('pyr.t_record') ?></h2></div>
  <p class="hint"><?= tt($isHr ? 'pyr.rec_hint' : 'pyr.rec_hint_ro') ?></p>
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));margin-bottom:10px;"><input type="hidden" name="p" value="payroll"><input type="hidden" name="tab" value="record">
    <div class="field"><label><?= tt('pyr.f_search') ?></label><input type="search" name="q" value="<?= e($q) ?>"></div>
    <div class="field"><label><?= tt('pyr.f_show') ?></label><select name="only" data-nosearch><option value=""><?= tt('pyr.f_all') ?></option><option value="miss"<?= $only === 'miss' ? ' selected' : '' ?>><?= tt('pyr.f_miss') ?></option><option value="out"<?= $only === 'out' ? ' selected' : '' ?>><?= tt('pyr.f_out') ?></option></select></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit"><?= tt('pyr.b_filter') ?></button></div></form>
  <?php if (!$rows): ?><p class="hint"><?= tt('pyr.none') ?></p><?php else: ?>
  <form method="post" action="<?= url('payroll', ['tab' => 'record']) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="pyr_record"><input type="hidden" name="pp" value="<?= $pp ?>"><input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="only" value="<?= e($only) ?>">
  <div class="table-wrap"><table class="table"><thead><tr><th><?= tt('pyr.h_name') ?></th><th><?= tt('pyr.h_missing') ?></th><th><?= tt('pyr.h_paykind') ?></th><th><?= tt('pyr.f_pay_eid') ?></th><th><?= tt('pyr.f_pay_kpk') ?></th><th><?= tt('pyr.f_pay_cba') ?></th><th><?= tt('pyr.f_pay_grade') ?></th><th><?= tt('pyr.h_run') ?></th></tr></thead><tbody>
  <?php foreach ($rows as $r): $id = (int)$r['pid']; $cardMiss = array_values(array_diff($r['miss'], ['pay_kind', 'pay_kpk', 'pay_eid'])); ?>
    <tr><td><?php if ($isHr): ?><a href="<?= url('hr_person', ['id' => $id]) ?>"><?= e($r['name']) ?></a><?php else: ?><?= e($r['name']) ?><?php endif; ?><div class="hint"><?= e(trim($r['emp'] . ' ' . $r['name_el'] . ' · ' . $r['dept'], ' ·')) ?></div></td>
      <td><?= $cardMiss ? implode(' ', array_map(fn($f) => pill('gold', t('pyr.f_' . $f)), $cardMiss)) : pill('green', t('pyr.rec_ok')) ?></td>
      <td><?php if ($isHr): ?><select name="p[<?= $id ?>][pay_kind]" data-nosearch aria-label="<?= tt('pyr.h_paykind') ?>"><option value="">—</option><?php foreach (PYR_PAY_KINDS as $k): ?><option value="<?= $k ?>"<?= $r['pay_kind'] === $k ? ' selected' : '' ?>><?= tt('pyr.pk_' . $k) ?></option><?php endforeach; ?></select><?php else: ?><?= $r['pay_kind'] !== '' ? tt('pyr.pk_' . $r['pay_kind']) : '—' ?><?php endif; ?></td>
      <td><?= $pick("p[$id][pay_eid]", $r['pay_eid'], 'eid', 6, t('pyr.f_pay_eid')) ?></td><td><?= $pick("p[$id][pay_kpk]", $r['pay_kpk'], 'kpk', 6, t('pyr.f_pay_kpk')) ?></td>
      <td><?= $pick("p[$id][pay_cba]", $r['pay_cba'], 'cba', 120, t('pyr.f_pay_cba')) ?></td><td><?= $pick("p[$id][pay_grade]", $r['pay_grade'], 'grade', 40, t('pyr.f_pay_grade')) ?></td>
      <td><?php if ($isHr): ?><label class="check"><input type="checkbox" name="p[<?= $id ?>][pay_run]" value="1"<?= $r['pay_run'] ? ' checked' : '' ?>> <?= tt('pyr.run_tick') ?></label><?php else: ?><?= $r['pay_run'] ? tt('pyr.yes') : tt('pyr.no') ?><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?php if ($isHr): ?><div class="btn-row" style="margin-top:10px;"><button class="btn" type="submit"><?= tt('pyr.b_save') ?></button></div><?php endif; ?></form>
  <?= pager_html('payroll', $pp, $total, $perPage, ['tab' => 'record', 'q' => $q, 'only' => $only], 'pp') ?><?php endif; ?>
  <p class="hint" style="margin:8px 0 0;"><?= tt('pyr.rec_lists_hint') ?></p>
</div>

<?php elseif ($tab === 'lists'):
  $k = (string)($_GET['k'] ?? 'eid'); if (!in_array($k, PYR_LISTS, true)) $k = 'eid'; $canEditAny = pyr_list_can_edit(); $canEdit = $canEditAny && $k !== 'kad'; $all = pyr_list($k, false); $q = mb_strtolower(trim((string)($_GET['q'] ?? '')));
  if ($q !== '') $all = array_values(array_filter($all, fn($r) => mb_strpos(mb_strtolower($r['code'] . ' ' . $r['label'] . ' ' . $r['parent']), $q) !== false));
  $total = count($all); $pp = max(1, (int)($_GET['pp'] ?? 1)); $perPage = 50; $rows = array_slice($all, ($pp - 1) * $perPage, $perPage); $hasParent = isset(PYR_LIST_PARENT[$k]); $isEarn = $k === 'earn';
  $ed = null; if ($canEdit && ($eid0 = (int)($_GET['e'] ?? 0))) foreach ($all as $r0) if ((int)$r0['id'] === $eid0) $ed = $r0; $parents = $hasParent ? pyr_list(PYR_LIST_PARENT[$k]) : [];
  $tri = fn($v) => $v === null ? pill('gold', t('pyr.l_undecided')) : ((int)$v ? t('pyr.yes') : t('pyr.no')); $toConfirm = count(array_filter($all, fn($r) => !$r['confirmed_at'] && $r['is_active'])); ?>
<nav class="tabs" style="margin:0 0 10px;" aria-label="<?= tt('pyr.t_lists') ?>"><?php foreach (PYR_LISTS as $lk): ?><a href="<?= url('payroll', ['tab' => 'lists', 'k' => $lk]) ?>"<?= $lk === $k ? ' class="is-on"' : '' ?>><?= tt('pyr.lk_' . $lk) ?></a><?php endforeach; ?></nav>
<div class="card">
  <div class="card-head"><h2><?= tt('pyr.lk_' . $k) ?> <?= $toConfirm ? pill('gold', t('pyr.l_wait_n', ['n' => $toConfirm])) : ($all ? pill('green', t('pyr.l_all_ok')) : '') ?></h2></div>
  <p class="hint"><?= tt('pyr.lh_' . $k) ?></p>
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));margin-bottom:10px;"><input type="hidden" name="p" value="payroll"><input type="hidden" name="tab" value="lists"><input type="hidden" name="k" value="<?= e($k) ?>">
    <div class="field"><label><?= tt('pyr.f_search') ?></label><input type="search" name="q" value="<?= e($q) ?>"></div><div class="field"><label>&nbsp;</label><button class="btn" type="submit"><?= tt('pyr.b_filter') ?></button></div></form>
  <?php if (!$rows): ?><p class="hint"><?= tt('pyr.l_none') ?></p><?php else: ?>
  <?php if ($isExt): ?><form method="post" action="<?= url('payroll', ['tab' => 'lists', 'k' => $k]) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="pyr_list_confirm"><input type="hidden" name="kind" value="<?= e($k) ?>"><?php endif; ?>
  <div class="table-wrap"><table class="table"><thead><tr><?php if ($isExt): ?><th></th><?php endif; ?><th><?= tt('pyr.l_code') ?></th><th><?= tt('pyr.l_label') ?></th><?php if ($hasParent): ?><th><?= tt('pyr.lk_' . PYR_LIST_PARENT[$k]) ?></th><?php endif; ?><?php if ($isEarn): ?><th><?= tt('pyr.lk_apd') ?></th><th><?= tt('pyr.lk_fmy') ?></th><th><?= tt('pyr.l_soc') ?></th><th><?= tt('pyr.l_tax') ?></th><?php endif; ?><th><?= tt('pyr.l_valid') ?></th><th><?= tt('pyr.l_source') ?></th><th><?= tt('pyr.x_status') ?></th><?php if ($canEdit): ?><th></th><?php endif; ?></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr<?= $r['is_active'] ? '' : ' style="opacity:.55;"' ?>><?php if ($isExt): ?><td><?php if (!$r['confirmed_at'] && $r['is_active']): ?><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="<?= tt('pyr.b_confirm') ?>"><?php endif; ?></td><?php endif; ?>
      <td><b><?= e((string)$r['code']) ?></b></td><td><?= e((string)$r['label']) ?></td><?php if ($hasParent): ?><td><?= e((string)$r['parent']) ?></td><?php endif; ?>
      <?php if ($isEarn): ?><td><?= e((string)($r['apd'] ?? '')) ?></td><td><?= e((string)($r['fmy'] ?? '')) ?></td><td><?= $tri($r['soc']) ?></td><td><?= $tri($r['tax']) ?></td><?php endif; ?>
      <td><?= $r['valid_from'] || $r['valid_to'] ? e(($r['valid_from'] ? $dmy($r['valid_from']) : '…') . ' – ' . ($r['valid_to'] ? $dmy($r['valid_to']) : '…')) : '' ?></td><td class="hint"><?= e((string)($r['source'] ?? '')) ?></td>
      <td><?= !$r['is_active'] ? pill('mute', t('pyr.l_off')) : ($r['confirmed_at'] ? pill('green', t('pyr.l_ok')) . '<div class="hint">' . e((string)$r['confirmed_name']) . ' · ' . e($dmy($r['confirmed_at'])) . '</div>' : pill('gold', t('pyr.l_wait'))) ?></td>
      <?php if ($canEdit): ?><td><a class="btn btn--ghost btn--sm" href="<?= url('payroll', ['tab' => 'lists', 'k' => $k, 'e' => (int)$r['id'], 'pp' => $pp, 'q' => $q]) ?>#edit"><?= tt('pyr.b_edit') ?></a></td><?php endif; ?></tr>
  <?php endforeach; ?></tbody></table></div>
  <?php if ($isExt): ?><div class="fltbar" style="grid-template-columns: repeat(auto-fit, minmax(170px, 260px));margin-top:10px;"><?= $codeField ?><div class="field"><label>&nbsp;</label><button class="btn" type="submit">✔ <?= tt('pyr.b_confirm') ?></button></div></div><p class="hint"><?= tt('pyr.l_confirm_hint') ?></p></form><?php endif; ?>
  <?= pager_html('payroll', $pp, $total, $perPage, ['tab' => 'lists', 'k' => $k, 'q' => $q], 'pp') ?><?php endif; ?>
</div>
<?php if ($canEditAny && in_array($k, ['kad', 'eid', 'kpk'], true)): $kads = pyr_list('kad'); $kadNow = (string)(cp_setting('pyr_kad', '') ?? ''); $osAt = (string)(cp_setting('pyr_osyk_at', '') ?? ''); ?>
<div class="card">
  <h2><?= tt('pyr.o_title') ?></h2><p class="hint"><?= tt('pyr.o_hint') ?></p>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px;">
  <form method="post" action="<?= url('payroll', ['tab' => 'lists', 'k' => 'kad']) ?>" enctype="multipart/form-data" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="pyr_osyk_upload">
    <div class="field"><label><?= tt('pyr.o_file') ?></label><input type="file" name="osyk" accept=".zip,application/zip" required></div>
    <button class="btn" type="submit"><?= tt('pyr.o_b_upload') ?></button><p class="hint" style="margin:6px 0 0;"><?= $osAt !== '' ? tt('pyr.o_have', ['d' => $osAt]) : tt('pyr.o_have_not') ?></p></form>
  <?php if ($kads && $osAt !== ''): ?><form method="post" action="<?= url('payroll', ['tab' => 'lists', 'k' => 'eid']) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="pyr_osyk_import">
    <div class="field"><label><?= tt('pyr.o_kad') ?></label><select name="kad" required><option value="">—</option><?php foreach ($kads as $o): ?><option value="<?= e((string)$o['code']) ?>"<?= $kadNow === (string)$o['code'] ? ' selected' : '' ?>><?= e($o['code'] . ' — ' . mb_strimwidth((string)$o['label'], 0, 110, '…')) ?></option><?php endforeach; ?></select></div>
    <button class="btn" type="submit"><?= tt('pyr.o_b_import') ?></button><p class="hint" style="margin:6px 0 0;"><?= tt('pyr.o_kad_hint') ?></p></form><?php endif; ?>
  </div>
</div>
<?php endif; ?>
<?php if ($canEdit): ?>
<div class="card" id="edit">
  <h2><?= tt($ed ? 'pyr.l_edit' : 'pyr.l_add') ?></h2>
  <form method="post" action="<?= url('payroll', ['tab' => 'lists', 'k' => $k]) ?>" data-lock class="fltbar" style="grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));"><?= csrf_field() ?><input type="hidden" name="action" value="pyr_list_save"><input type="hidden" name="kind" value="<?= e($k) ?>"><input type="hidden" name="lid" value="<?= (int)($ed['id'] ?? 0) ?>">
    <div class="field"><label><?= tt('pyr.l_code') ?></label><input type="text" name="code" maxlength="12" required value="<?= e((string)($ed['code'] ?? '')) ?>"></div>
    <div class="field" style="grid-column: span 2;"><label><?= tt('pyr.l_label') ?></label><input type="text" name="label" maxlength="200" required value="<?= e((string)($ed['label'] ?? '')) ?>"></div>
    <?php if ($hasParent): ?><div class="field"><label><?= tt('pyr.lk_' . PYR_LIST_PARENT[$k]) ?></label><select name="parent"><option value="">—</option><?php foreach ($parents as $o): ?><option value="<?= e((string)$o['code']) ?>"<?= (string)($ed['parent'] ?? '') === (string)$o['code'] ? ' selected' : '' ?>><?= e($o['code'] . ' — ' . mb_strimwidth((string)$o['label'], 0, 70, '…')) ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <?php if ($isEarn): foreach (['apd', 'fmy'] as $lk): ?><div class="field"><label><?= tt('pyr.lk_' . $lk) ?></label><select name="<?= $lk ?>"><option value="">—</option><?php foreach (pyr_list($lk) as $o): ?><option value="<?= e((string)$o['code']) ?>"<?= (string)($ed[$lk] ?? '') === (string)$o['code'] ? ' selected' : '' ?>><?= e($o['code'] . ' — ' . mb_strimwidth((string)$o['label'], 0, 60, '…')) ?></option><?php endforeach; ?></select></div><?php endforeach;
      foreach (['soc', 'tax'] as $f): $v = $ed[$f] ?? null; ?><div class="field"><label><?= tt('pyr.l_' . $f) ?></label><select name="<?= $f ?>" data-nosearch><option value=""><?= tt('pyr.l_undecided') ?></option><option value="1"<?= $v !== null && (int)$v === 1 ? ' selected' : '' ?>><?= tt('pyr.yes') ?></option><option value="0"<?= $v !== null && (int)$v === 0 ? ' selected' : '' ?>><?= tt('pyr.no') ?></option></select></div><?php endforeach; endif; ?>
    <div class="field"><label><?= tt('pyr.l_from') ?></label><input type="date" name="valid_from" value="<?= e((string)($ed['valid_from'] ?? '')) ?>"></div>
    <div class="field"><label><?= tt('pyr.l_to') ?></label><input type="date" name="valid_to" value="<?= e((string)($ed['valid_to'] ?? '')) ?>"></div>
    <div class="field" style="grid-column: span 2;"><label><?= tt('pyr.l_source') ?></label><input type="text" name="source" maxlength="200" value="<?= e((string)($ed['source'] ?? '')) ?>"></div>
    <?php if ($ed): ?><div class="field"><label>&nbsp;</label><label class="check"><input type="checkbox" name="is_active" value="1"<?= $ed['is_active'] ? ' checked' : '' ?>> <?= tt('pyr.l_active') ?></label></div><?php endif; ?>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit"><?= tt('pyr.b_save') ?></button><?php if ($ed): ?> <a class="btn btn--ghost" href="<?= url('payroll', ['tab' => 'lists', 'k' => $k]) ?>"><?= tt('pyr.b_cancel') ?></a><?php endif; ?></div></form>
  <p class="hint" style="margin:8px 0 0;"><?= tt('pyr.l_edit_hint') ?></p>
</div>
<?php if (in_array($k, ['cba', 'grade', 'eid', 'kpk'], true)): ?>
<div class="card">
  <h2><?= tt('pyr.l_paste_title') ?></h2><p class="hint"><?= tt($hasParent ? 'pyr.l_paste_hint_p' : 'pyr.l_paste_hint') ?></p>
  <form method="post" action="<?= url('payroll', ['tab' => 'lists', 'k' => $k]) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="pyr_list_paste"><input type="hidden" name="kind" value="<?= e($k) ?>">
    <div class="field"><label><?= tt('pyr.l_paste_text') ?></label><textarea name="text" rows="6" required style="font-family:monospace;"></textarea></div>
    <div class="field"><label><?= tt('pyr.l_source') ?></label><input type="text" name="source" maxlength="200"></div>
    <button class="btn" type="submit"><?= tt('pyr.b_paste') ?></button></form>
</div>
<?php endif; endif; ?>

<?php elseif ($tab === 'roles'): $ints = pyr_int_list(); $exts = pyr_ext_list(); $taken = array_map('intval', array_merge(array_column($ints, 'user_id'), array_column($exts, 'user_id'))); $fa = fn($r) => !empty($r['totp_enabled']) ? pill('green', t('pyr.fa_on')) : pill('bad', t('pyr.fa_off')); ?>
<div class="card">
  <h2><?= tt('pyr.r_int') ?></h2><p class="hint"><?= tt('pyr.r_int_hint') ?></p>
  <?php if (!$ints): ?><p class="hint"><?= tt('pyr.r_none') ?></p><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th><?= tt('pyr.h_name') ?></th><th><?= tt('pyr.r_mail') ?></th><th><?= tt('pyr.r_2fa') ?></th><th><?= tt('pyr.r_set') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($ints as $r): ?><tr><td><?= e((string)$r['full_name']) ?><?= $r['is_active'] ? '' : ' ' . pill('mute', t('pyr.l_off')) ?></td><td><?= e((string)$r['email']) ?></td><td><?= $fa($r) ?></td><td><?= e((string)($r['set_name'] ?? '')) ?> · <?= e($dmy($r['set_at'])) ?></td>
    <td><?php if ($isOwner): ?><form method="post" action="<?= url('payroll', ['tab' => 'roles']) ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="pyr_role"><input type="hidden" name="do" value="del"><input type="hidden" name="user_id" value="<?= (int)$r['user_id'] ?>"><button class="btn btn--ghost btn--sm" type="submit"><?= tt('pyr.b_remove') ?></button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  <?php if ($isOwner): ?><form method="post" action="<?= url('payroll', ['tab' => 'roles']) ?>" data-lock class="fltbar" style="grid-template-columns: repeat(auto-fit, minmax(220px, 320px));margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="pyr_role"><input type="hidden" name="do" value="add">
    <div class="field"><label><?= tt('pyr.r_add') ?></label><select name="user_id" required><option value="">—</option><?php foreach (io_staff() as $sid => $sname) if (!in_array((int)$sid, $taken, true)): ?><option value="<?= (int)$sid ?>"><?= e($sname) ?></option><?php endif; ?></select></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit"><?= tt('pyr.b_add') ?></button></div></form><?php else: ?><p class="hint"><?= tt('pyr.r_owner_only') ?></p><?php endif; ?>
</div>
<div class="card">
  <h2><?= tt('pyr.r_ext') ?></h2><p class="hint"><?= tt('pyr.r_ext_hint') ?></p>
  <?php if (!$exts): ?><p class="hint"><?= tt('pyr.r_none') ?></p><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th><?= tt('pyr.h_name') ?></th><th><?= tt('pyr.r_mail') ?></th><th><?= tt('pyr.r_2fa') ?></th><th><?= tt('pyr.x_status') ?></th></tr></thead><tbody>
  <?php foreach ($exts as $r): ?><tr><td><?= e((string)$r['full_name']) ?></td><td><?= e((string)$r['email']) ?></td><td><?= $fa($r) ?></td><td><?= $r['is_active'] ? pill('green', t('pyr.r_active')) : pill('mute', t('pyr.l_off')) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
<div class="card"><h2><?= tt('pyr.rules_title') ?></h2><ul style="margin:0 0 0 18px;"><li><?= tt('pyr.rule_1') ?></li><li><?= tt('pyr.rule_2') ?></li><li><?= tt('pyr.rule_3') ?></li><li><?= tt('pyr.rule_4') ?></li><li><?= tt('pyr.rule_5') ?></li></ul></div>

<?php elseif ($tab === 'log'): $pp = max(1, (int)($_GET['pp'] ?? 1)); [$rows, $total] = pyr_log_rows($pp, 50); ?>
<div class="card">
  <div class="card-head"><h2><?= tt('pyr.t_log') ?></h2></div>
  <?php if (!$rows): ?><p class="hint"><?= tt('pyr.none') ?></p><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th><?= tt('pyr.lg_at') ?></th><th><?= tt('pyr.lg_who') ?></th><th><?= tt('pyr.lg_what') ?></th><th><?= tt('pyr.x_period') ?></th><th><?= tt('pyr.x_note_f') ?></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><?= e($dt($r['at'])) ?></td><td><?= e((string)($r['full_name'] ?? '—')) ?></td><td><?= tt('pyr.lg_' . $r['kind']) ?></td><td><?= $r['ym'] ? e(pyr_label(['kind' => $r['pkind'], 'ym' => $r['ym'], 'seq' => $r['seq']])) : '' ?></td><td class="hint"><?= e((string)($r['note'] ?? '')) ?></td></tr><?php endforeach; ?></tbody></table></div>
  <?= pager_html('payroll', $pp, $total, 50, ['tab' => 'log'], 'pp') ?><?php endif; ?>
</div>
<?php endif; ?>
<?php layout_foot();
