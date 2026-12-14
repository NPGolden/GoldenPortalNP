<?php
/** CRM › Win / loss (GAS-CP-R97-404): the offers decided in a period by customer, shipyard, class of offer, sales person and competitor; reasons;
 *  the lost offers that miss a reason; the register of competitors.   &period=ytd|12|last|<year> &user= */
if (!function_exists('crm_cmp_has') || !crm_cmp_has()) { echo '<div class="card"><div class="empty">' . tt('err.notfound') . '</div></div>'; return; }
$period = (string)($_GET['period'] ?? 'ytd'); if (!in_array($period, ['ytd', '12', 'last'], true) && !preg_match('/^20\d{2}$/', $period)) $period = 'ytd';
[$from, $to] = crm_wl_period($period); $fu = (int)($_GET['user'] ?? 0); $W = crm_winloss($from, $to, $fu ? ['user' => $fu] : []); $T = $W['T'];
$pct = fn($v) => $v === null ? '—' : round($v * 100) . ' %'; $m0 = fn($v) => number_format((float)$v, 0, ',', '.'); $cmps = crm_competitors(false); $cmpOn = array_values(array_filter($cmps, fn($c) => (int)$c['is_active']));
$edit = (int)($_GET['cmp'] ?? 0); $E = null; foreach ($cmps as $c) if ((int)$c['id'] === $edit) $E = $c; $mg = crm_manage();
$tbl = function (string $title, array $g, string $first, int $max = 15) use ($pct, $m0): string {
    $h = '<div class="card" style="min-width:0;"><h2>' . e($title) . ' <span class="count">' . count($g) . '</span></h2>';
    if (!$g) return $h . '<div class="empty">' . tt('crm.wl_none') . '</div></div>';
    $h .= '<div class="table-scroll" style="max-height:420px;overflow:auto;"><table class="tbl tbl--compact tbl--wrap"><thead><tr><th>' . e($first) . '</th><th class="num">' . tt('crm.wl_decided') . '</th><th class="num">' . tt('crm.wl_won') . '</th><th class="num">' . tt('crm.wl_lost') . '</th><th class="num">' . tt('crm.wl_hit') . '</th><th class="num">' . tt('crm.wl_won_v') . '</th></tr></thead><tbody>';
    foreach (array_slice($g, 0, $max, true) as $k => $x) $h .= '<tr><td>' . e((string)$k) . '</td><td class="num">' . (int)$x['n'] . '</td><td class="num">' . (int)$x['won'] . '</td><td class="num">' . (int)$x['lost'] . '</td><td class="num">' . ($x['hit'] === null ? '—' : pill($x['hit'] >= 0.5 ? 'green' : ($x['hit'] >= 0.25 ? 'gold' : 'bad'), $pct($x['hit']))) . '</td><td class="num">' . e($m0($x['won_v'])) . '</td></tr>';
    return $h . '</tbody></table></div>' . (count($g) > $max ? '<p class="hint">' . e(t('crm.wl_more', ['n' => count($g) - $max])) . '</p>' : '') . '</div>';
};
?>
<form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1fr 1fr auto;">
  <input type="hidden" name="p" value="crm"><input type="hidden" name="tab" value="winloss">
  <div class="field"><label><?= tt('crm.wl_period') ?></label><select name="period" data-nosearch><option value="ytd"<?= $sel($period, 'ytd') ?>><?= tt('crm.wl_ytd') ?></option><option value="12"<?= $sel($period, '12') ?>><?= tt('crm.wl_12') ?></option><?php for ($y_ = (int) date('Y') - 1; $y_ >= (int) date('Y') - 4; $y_--): ?><option value="<?= $y_ ?>"<?= $sel($period === 'last' ? (int) date('Y') - 1 : $period, $y_) ?>><?= $y_ ?></option><?php endfor; ?></select></div>
  <div class="field"><label><?= tt('crm.wl_person') ?></label><select name="user"><option value=""><?= tt('flt.any') ?></option><?php foreach ($staffList as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $sel($fu, $x['id']) ?>><?= e($x['name']) ?></option><?php endforeach; ?></select></div>
  <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.filter') ?></button><a class="btn btn--ghost" href="<?= url('crm', ['tab' => 'winloss']) ?>"><?= tt('btn.clear') ?></a></div>
</form>
<p class="hint"><?= e(t('crm.wl_lede', ['a' => fmt_date($from), 'b' => fmt_date($to)])) ?></p>
<div class="kpi kpi--5" style="margin-bottom:16px;">
  <div class="stat"><b><?= (int)$T['n'] ?></b><?= tt('crm.wl_k_decided') ?></div>
  <div class="stat green"><b><?= (int)$T['won'] ?></b><?= tt('crm.wl_k_won') ?><span class="s"><?= e($money($T['won_v'])) ?></span></div>
  <div class="stat<?= $T['lost'] ? ' red' : '' ?>"><b><?= (int)$T['lost'] ?></b><?= tt('crm.wl_k_lost') ?><span class="s"><?= e($money($T['lost_v'])) ?></span></div>
  <div class="stat gold"><b><?= $pct($T['hit']) ?></b><?= tt('crm.wl_k_hit') ?></div>
  <div class="stat gold"><b><?= $pct($T['hit_v']) ?></b><?= tt('crm.wl_k_hit_v') ?></div>
</div>

<div class="grid grid-2">
  <?= $tbl(t('crm.wl_by_customer'), $W['G']['customer'], t('crm.wl_c_customer')) ?>
  <?= $tbl(t('crm.wl_by_person'), $W['G']['person'], t('crm.wl_person')) ?>
</div>
<div class="grid grid-2">
  <?= $tbl(t('crm.wl_by_yard'), $W['G']['yard'], t('crm.wl_c_yard')) ?>
  <?= $tbl(t('crm.wl_by_class'), $W['G']['class'], t('crm.wl_c_class')) ?>
</div>
<div class="grid grid-2">
  <div class="card" style="min-width:0;"><h2><?= tt('crm.wl_reasons') ?></h2>
    <?php if (!$W['why']): ?><div class="empty"><?= tt('crm.wl_none') ?></div><?php else: ?><table class="tbl tbl--compact"><thead><tr><th><?= tt('sl.lost_reason') ?></th><th class="num"><?= tt('crm.wl_lost') ?></th><th class="num"><?= tt('crm.c_amount') ?></th></tr></thead><tbody><?php foreach ($W['why'] as $k => $x): ?><tr><td><?= e(sl_lost_label((string)$k)) ?></td><td class="num"><?= (int)$x['n'] ?></td><td class="num"><?= e($m0($x['v'])) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
    <?php if ($W['opp_why']): ?><h3 style="margin-top:14px;"><?= tt('crm.wl_opp_reasons') ?></h3><table class="tbl tbl--compact"><tbody><?php foreach ($W['opp_why'] as $k => $n_): ?><tr><td><?= e(crm_lost_label((string)$k)) ?></td><td class="num"><?= (int)$n_ ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
  </div>
  <div class="card" style="min-width:0;"><h2><?= tt('crm.wl_by_competitor') ?></h2>
    <?php if (!$W['G']['competitor']): ?><div class="empty"><?= tt('crm.wl_no_cmp') ?></div><?php else: ?><table class="tbl tbl--compact"><thead><tr><th><?= tt('crm.cmp_one') ?></th><th class="num"><?= tt('crm.wl_lost') ?></th><th class="num"><?= tt('crm.c_amount') ?></th></tr></thead><tbody><?php foreach ($W['G']['competitor'] as $k => $x): ?><tr><td><?= e((string)$k) ?></td><td class="num"><?= (int)$x['lost'] ?></td><td class="num"><?= e($m0($x['lost_v'])) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
    <h3 style="margin-top:14px;"><?= tt('crm.wl_opps') ?></h3>
    <p><?= e(t('crm.wl_opps_line', ['c' => (int)$W['opp']['converted'], 'l' => (int)$W['opp']['lost'], 'd' => (int)$W['opp']['dropped']])) ?></p>
    <?php if ($W['opp_src']): ?><table class="tbl tbl--compact"><thead><tr><th><?= tt('crm.f_source') ?></th><th class="num"><?= tt('crm.s_converted') ?></th><th class="num"><?= tt('crm.s_lost') ?></th><th class="num"><?= tt('crm.s_dropped') ?></th></tr></thead><tbody><?php foreach ($W['opp_src'] as $k => $x): ?><tr><td><?= e(crm_source_label((string)$k)) ?></td><td class="num"><?= (int)$x['converted'] ?></td><td class="num"><?= (int)$x['lost'] ?></td><td class="num"><?= (int)$x['dropped'] ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
  </div>
</div>

<div class="card" id="todo">
  <h2><?= tt('crm.wl_todo') ?> <span class="count"><?= count($W['todo']) ?></span></h2><p class="hint"><?= tt('crm.wl_todo_hint') ?></p>
  <?php if (!$W['todo']): ?><div class="empty"><?= tt('crm.wl_todo_none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--compact tbl--wrap" data-nosort><thead><tr><th><?= tt('crm.c_offer') ?></th><th><?= tt('crm.wl_c_customer') ?></th><th class="num"><?= tt('crm.c_amount') ?></th><th><?= tt('sl.lost_reason') ?> · <?= tt('crm.cmp_one') ?></th></tr></thead><tbody>
  <?php foreach (array_slice($W['todo'], 0, 60) as $o): $can = $mg || (int)$o['created_by'] === crm_me(); ?><tr>
    <td><a class="mono" href="<?= url('offer', ['id' => (int)$o['id']]) ?>"><b><?= e(trim($o['offer_no'] . ' ' . $o['revision'])) ?></b></a><br><span class="hint"><?= e(mb_substr((string)$o['title'], 0, 70)) ?></span></td>
    <td><?= e((string)$o['customer_name']) ?><?= $o['vessel'] ? '<br><span class="hint">⚓ ' . e((string)$o['vessel']) . '</span>' : '' ?></td><td class="num"><?= e($m0($o['amount'])) ?></td>
    <td><?php if ($can): ?><form method="post" action="<?= url('crm', ['tab' => 'winloss']) ?>" data-lock style="display:flex;gap:6px;flex-wrap:wrap;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_offer_loss"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="period" value="<?= e($period) ?>">
      <select name="lost_reason" data-nosearch required><option value="">—</option><?php foreach (SL_LOST as $lr): ?><option value="<?= $lr ?>"<?= $sel($o['lost_reason'], $lr) ?>><?= e(sl_lost_label($lr)) ?></option><?php endforeach; ?></select>
      <select name="competitor_id" data-nosearch><option value="">—</option><?php foreach ($cmpOn as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select>
      <button class="btn btn--navy btn--sm" type="submit"><?= tt('btn.save') ?></button></form><?php else: ?><span class="hint"><?= e((string)$o['creator']) ?></span><?php endif; ?></td>
  </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>

<div class="card" id="competitors">
  <h2><?= tt('crm.cmp_title') ?> <span class="count"><?= count($cmps) ?></span></h2><p class="hint"><?= tt('crm.cmp_hint') ?></p>
  <?php if ($cmps): ?><div class="table-scroll"><table class="tbl tbl--wrap"><thead><tr><th><?= tt('crm.cmp_name') ?></th><th><?= tt('crm.cmp_strong') ?></th><th><?= tt('crm.cmp_weak') ?></th><th><?= tt('crm.cmp_notes') ?></th><?php if ($mg): ?><th></th><?php endif; ?></tr></thead><tbody>
  <?php foreach ($cmps as $c): ?><tr<?= (int)$c['is_active'] ? '' : ' class="is-retired"' ?>><td><b><?= e($c['name']) ?></b><?= $c['country'] ? '<br><span class="hint">' . e((string)$c['country']) . '</span>' : '' ?><?= (int)$c['is_active'] ? '' : ' ' . pill('mute', t('crm.cmp_inactive')) ?></td><td><?= nl2br(e((string)$c['strengths'])) ?></td><td><?= nl2br(e((string)$c['weaknesses'])) ?></td><td><?= nl2br(e((string)$c['notes'])) ?></td>
    <?php if ($mg): ?><td style="white-space:nowrap;"><a class="btn btn--ghost btn--sm" href="<?= url('crm', ['tab' => 'winloss', 'period' => $period, 'cmp' => (int)$c['id']]) ?>#cmp-form">✎</a> <form method="post" action="<?= url('crm', ['tab' => 'winloss']) ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_cmp_delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="period" value="<?= e($period) ?>"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="<?= e(t('crm.cmp_del_q', ['n' => (string)$c['name']])) ?>" data-confirm-title="<?= tt('dlg.title') ?>">🗑</button></form></td><?php endif; ?></tr><?php endforeach; ?>
  </tbody></table></div><?php else: ?><div class="empty"><?= tt('crm.cmp_none') ?></div><?php endif; ?>
  <?php if ($mg): ?>
  <details id="cmp-form" style="margin-top:12px;"<?= $E ? ' open' : '' ?>><summary class="btn btn--gold btn--sm" style="display:inline-block;cursor:pointer;"><?= $E ? '✎ ' . e($E['name']) : '+ ' . tt('crm.cmp_new') ?></summary>
  <form method="post" action="<?= url('crm', ['tab' => 'winloss']) ?>" data-lock style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_cmp_save"><input type="hidden" name="id" value="<?= (int)($E['id'] ?? 0) ?>"><input type="hidden" name="period" value="<?= e($period) ?>">
    <div class="form-grid"><label><?= tt('crm.cmp_name') ?> *<input name="name" maxlength="160" required value="<?= e((string)($E['name'] ?? '')) ?>"></label><label><?= tt('crm.cmp_country') ?><input name="country" maxlength="80" value="<?= e((string)($E['country'] ?? '')) ?>"></label>
      <label class="span2"><?= tt('crm.cmp_web') ?><input name="website" maxlength="190" value="<?= e((string)($E['website'] ?? '')) ?>"></label>
      <label><?= tt('crm.cmp_strong') ?><textarea name="strengths" rows="4" maxlength="4000" data-plain><?= e((string)($E['strengths'] ?? '')) ?></textarea></label><label><?= tt('crm.cmp_weak') ?><textarea name="weaknesses" rows="4" maxlength="4000" data-plain><?= e((string)($E['weaknesses'] ?? '')) ?></textarea></label>
      <label class="span2"><?= tt('crm.cmp_notes') ?><textarea name="notes" rows="3" maxlength="4000" data-plain><?= e((string)($E['notes'] ?? '')) ?></textarea></label>
      <?php if ($E): ?><label class="chk span2"><input type="checkbox" name="inactive" value="1"<?= (int)$E['is_active'] ? '' : ' checked' ?>> <?= tt('crm.cmp_inactive_chk') ?></label><?php endif; ?></div>
    <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.save') ?></button><?php if ($E): ?><a class="btn btn--ghost" href="<?= url('crm', ['tab' => 'winloss', 'period' => $period]) ?>#competitors"><?= tt('btn.cancel') ?></a><?php endif; ?></div>
  </form></details>
  <?php endif; ?>
</div>
