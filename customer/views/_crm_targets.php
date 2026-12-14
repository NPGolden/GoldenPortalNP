<?php
/** CRM › Targets (GAS-CP-R97-404): the year against its target — per sales person and for the company, with the weighted open offers and
 *  opportunities as forecast; the management sets the yearly targets.   &year= */
if (!function_exists('crm_cmp_has') || !crm_cmp_has()) { echo '<div class="card"><div class="empty">' . tt('err.notfound') . '</div></div>'; return; }
$year = (int)($_GET['year'] ?? date('Y')); if ($year < 2020 || $year > (int) date('Y') + 1) $year = (int) date('Y');
$Y = crm_targets_year($year); $C = $Y['company']; $m0 = fn($v) => number_format((float)$v, 0, ',', '.'); $pct = fn($v) => $v === null ? '—' : round($v * 100) . ' %'; $cur = $year === (int) date('Y');
$bar = function (?float $done, ?float $fc = null): string { if ($done === null) return ''; $a = max(0, min(100, round($done * 100))); $b = $fc === null ? 0 : max(0, min(100 - $a, round($fc * 100) - $a));
    return '<div style="height:8px;border-radius:5px;background:var(--line,#d9dee7);overflow:hidden;display:flex;min-width:90px;"><span style="width:' . $a . '%;background:#2E7D4F;"></span><span style="width:' . $b . '%;background:#C89B3C;"></span></div>'; };
$expected = $cur ? (int) date('z') / 365 : 1.0;   // the part of the year that has passed
?>
<form method="get" action="index.php" class="fltbar" style="grid-template-columns: 200px auto;">
  <input type="hidden" name="p" value="crm"><input type="hidden" name="tab" value="targets">
  <div class="field"><label><?= tt('crm.tg_year') ?></label><select name="year" data-nosearch><?php for ($y_ = (int) date('Y') + 1; $y_ >= (int) date('Y') - 3; $y_--): ?><option value="<?= $y_ ?>"<?= $sel($year, $y_) ?>><?= $y_ ?></option><?php endfor; ?></select></div>
  <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.apply') ?></button><?php if (function_exists('sl_can') && sl_can()): ?><a class="btn btn--ghost" href="<?= url('sales') ?>">📈 <?= tt('sl.title') ?></a><?php endif; ?></div>
</form>
<div class="kpi kpi--5" style="margin-bottom:16px;">
  <div class="stat gold"><b><?= e($m0($C['target'])) ?></b><?= e(t('crm.tg_k_target', ['y' => $year])) ?><span class="s">EUR</span></div>
  <div class="stat green"><b><?= e($m0($C['won'])) ?></b><?= tt('crm.tg_k_won') ?><span class="s"><?= $pct($C['pct']) ?> · <?= (int)$C['won_n'] ?></span></div>
  <div class="stat"><b><?= e($m0($C['open_w'])) ?></b><?= tt('crm.tg_k_open') ?></div>
  <div class="stat"><b><?= e($m0($C['opp_w'])) ?></b><?= tt('crm.tg_k_opp') ?></div>
  <div class="stat<?= $C['gap'] !== null && $C['gap'] > 0 ? ' red' : ($C['gap'] !== null ? ' green' : '') ?>"><b><?= $C['gap'] === null ? '—' : e($m0(abs($C['gap']))) ?></b><?= $C['gap'] !== null && $C['gap'] <= 0 ? tt('crm.tg_k_over') : tt('crm.tg_k_gap') ?></div>
</div>
<div class="card">
  <h2><?= e(t('crm.tg_title', ['y' => $year])) ?></h2><p class="hint"><?= tt('crm.tg_hint') ?><?= $cur ? ' ' . e(t('crm.tg_passed', ['p' => round($expected * 100)])) : '' ?></p>
  <?php if (!$Y['rows']): ?><div class="empty"><?= tt('crm.tg_none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--wrap"><thead><tr><th><?= tt('crm.wl_person') ?></th><th class="num"><?= tt('crm.tg_c_target') ?></th><th class="num"><?= tt('crm.tg_c_won') ?></th><th style="width:150px;"><?= tt('crm.tg_c_progress') ?></th><th class="num"><?= tt('crm.tg_c_open') ?></th><th class="num"><?= tt('crm.tg_c_opp') ?></th><th class="num"><?= tt('crm.tg_c_forecast') ?></th><th class="num"><?= tt('crm.tg_c_gap') ?></th></tr></thead><tbody>
  <?php foreach ($Y['rows'] as $uid => $r): $fcp = $r['target'] > 0 ? $r['forecast'] / $r['target'] : null; ?><tr>
    <td><b><?= e($r['name']) ?></b></td><td class="num"><?= $r['target'] > 0 ? e($m0($r['target'])) : '<span class="hint">—</span>' ?></td>
    <td class="num"><?= e($m0($r['won'])) ?><br><span class="hint"><?= (int)$r['won_n'] ?> · <?= $pct($r['pct']) ?></span></td><td><?= $bar($r['pct'], $fcp) ?><?= $r['pct'] !== null && $cur && $r['pct'] < $expected - 0.15 ? ' ' . pill('bad', t('crm.tg_behind')) : '' ?></td>
    <td class="num"><?= e($m0($r['open_w'])) ?></td><td class="num"><?= e($m0($r['opp_w'])) ?></td><td class="num"><b><?= e($m0($r['forecast'])) ?></b></td>
    <td class="num"><?= $r['gap'] === null ? '—' : ($r['gap'] > 0 ? '<span style="color:#B3261E;">−' . e($m0($r['gap'])) . '</span>' : '<span style="color:#2E7D4F;">+' . e($m0(-$r['gap'])) . '</span>') ?></td>
  </tr><?php endforeach; ?>
  <tr style="font-weight:600;border-top:2px solid var(--cp-gold,#C89B3C);"><td><?= tt('crm.tg_company') ?></td><td class="num"><?= e($m0($C['target'])) ?></td><td class="num"><?= e($m0($C['won'])) ?><br><span class="hint"><?= (int)$C['won_n'] ?> · <?= $pct($C['pct']) ?></span></td><td><?= $bar($C['pct'], $C['target'] > 0 ? $C['forecast'] / $C['target'] : null) ?></td><td class="num"><?= e($m0($C['open_w'])) ?></td><td class="num"><?= e($m0($C['opp_w'])) ?></td><td class="num"><?= e($m0($C['forecast'])) ?></td><td class="num"><?= $C['gap'] === null ? '—' : ($C['gap'] > 0 ? '−' . e($m0($C['gap'])) : '+' . e($m0(-$C['gap']))) ?></td></tr>
  </tbody></table></div>
  <p class="hint">▬ <span style="color:#2E7D4F;"><?= tt('crm.tg_leg_won') ?></span> · <span style="color:#9A7522;"><?= tt('crm.tg_leg_fc') ?></span></p>
  <?php endif; ?>
</div>
<div class="grid grid-2">
  <div class="card" style="min-width:0;"><h2><?= tt('crm.tg_months') ?></h2>
    <div class="table-scroll"><table class="tbl tbl--compact" data-nosort><thead><tr><th><?= tt('crm.tg_month') ?></th><th class="num"><?= tt('crm.tg_c_target') ?></th><th class="num"><?= tt('crm.tg_c_won') ?></th><th style="width:130px;"></th></tr></thead><tbody>
    <?php foreach ($Y['months'] as $m_ => $x): $t_ = $x['target'] > 0 ? $x['target'] : ($Y['sum_persons'] > 0 ? $Y['sum_persons'] / 12 : 0); ?><tr><td><?= e(t('month.' . $m_)) ?></td><td class="num"><?= $t_ > 0 ? e($m0($t_)) : '—' ?></td><td class="num"><?= e($m0($x['won'])) ?></td><td><?= $t_ > 0 ? $bar($x['won'] / $t_) : '' ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  </div>
  <div class="card" style="min-width:0;"><h2><?= tt('crm.tg_set') ?></h2>
    <?php if (crm_tg_can_set()): $people = []; foreach ($Y['rows'] as $uid => $r) if ($uid) $people[$uid] = $r['name']; foreach ($staffList as $x) { try { if (!isset($people[(int)$x['id']]) && scalar('SELECT can_sales FROM customer_users WHERE id = ?', [(int)$x['id']])) $people[(int)$x['id']] = $x['name']; } catch (Throwable $e) {} } ?>
    <p class="hint"><?= tt('crm.tg_set_hint') ?></p>
    <form method="post" action="<?= url('crm', ['tab' => 'targets', 'year' => $year]) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_targets_save"><input type="hidden" name="year" value="<?= $year ?>">
      <div class="table-scroll"><table class="tbl tbl--compact" data-nosort><thead><tr><th><?= tt('crm.wl_person') ?></th><th class="num"><?= e(t('crm.tg_set_col', ['y' => $year])) ?></th></tr></thead><tbody>
      <tr><td><b><?= tt('crm.tg_company') ?></b></td><td class="num"><input name="target[0]" inputmode="decimal" style="width:150px;text-align:right;" value="<?= $C['target'] > 0 && abs($C['target'] - $Y['sum_persons']) > 0.5 ? e(number_format($C['target'], 2, ',', '.')) : '' ?>" placeholder="<?= e($m0($Y['sum_persons'])) ?>"></td></tr>
      <?php foreach ($people as $uid => $nm): ?><tr><td><?= e($nm) ?></td><td class="num"><input name="target[<?= (int)$uid ?>]" inputmode="decimal" style="width:150px;text-align:right;" value="<?= !empty($Y['rows'][$uid]['target']) ? e(number_format($Y['rows'][$uid]['target'], 2, ',', '.')) : '' ?>"></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.save') ?></button></div>
    </form>
    <?php else: ?><p class="hint"><?= tt('crm.tg_set_no') ?></p><?php endif; ?>
  </div>
</div>
