<?php
/** Procurement › Inventory › Equipment (GAS-CP-R97-290): the register of the company equipment — one line per unit, with its place or holder and, for measuring equipment, the state of its calibration from the ISO 9001 register.
 *   ?p=inv_equipment[&q=&state=wh|person|retired|out|all&person=ID&cal=measuring|valid|soon|expired|out&cat=ID&pg=N][&format=xlsx] */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('eqp_can_view') || !eqp_can_view()) { http_response_code(403); layout_head(t('eqp.title'), 'inventory'); echo '<h1>' . tt('err.noaccess') . '</h1>'; layout_foot(); return; }
$f = ['q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60), 'state' => in_array($_GET['state'] ?? '', array_merge(EQP_STATES, ['all']), true) ? (string)$_GET['state'] : '', 'person' => (int)($_GET['person'] ?? 0), 'project' => (int)($_GET['project'] ?? 0), 'cal' => in_array($_GET['cal'] ?? '', EQP_CALS, true) ? (string)$_GET['cal'] : '', 'cat' => (int)($_GET['cat'] ?? 0)];
$rows = eqp_rows($f);
if (($_GET['format'] ?? '') === 'xlsx') { while (ob_get_level()) ob_end_clean(); eqp_export($rows); exit; }
$S = eqp_stats(); $per = 200; $pg = max(1, (int)($_GET['pg'] ?? 1)); $total = count($rows); $pages = (int) ceil($total / $per); $page = array_slice($rows, ($pg - 1) * $per, $per);
$qh = eqp_qh(); $ptl = function_exists('ptl_has') && ptl_has(); $send = $ptl && eqp_can_stock(); $sel = fn($a, $b) => (string)$a === (string)$b ? ' selected' : ''; $link = fn(array $x = []) => url('inv_equipment', array_filter(array_merge($f, $x)));
layout_head(t('eqp.title'), 'inventory');
?>
<p class="eyebrow"><a href="<?= url('inventory') ?>"><?= tt('stk.title') ?></a></p>
<div class="page-head"><div><h1>🧰 <?= tt('eqp.title') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('eqp.lede') ?></p></div>
  <div class="btn-row"><a class="btn btn--ghost btn--sm" href="<?= e($link(['format' => 'xlsx'])) ?>">⤓ Excel</a><?php if (eqp_import_can()): ?><a class="btn btn--gold btn--sm" href="<?= url('inv_equipment', ['new' => 1]) ?>#eqp-new">＋ <?= tt('eqp.new_btn') ?></a><a class="btn btn--ghost btn--sm" href="<?= url('inv_equipment_import') ?>">⤒ <?= tt('eqp.imp_title') ?></a><?php endif; ?><?php if (function_exists('eqp_holders_can') && eqp_holders_can()): ?><a class="btn btn--ghost btn--sm" href="<?= url('inv_equipment_holders') ?>">👤 <?= tt('eqp.hold_title') ?></a><?php endif; ?><?php if ($qh): ?><a class="btn btn--ghost btn--sm" href="<?= url('qhse', ['std' => '9001', 'reg' => 'qequip']) ?>">📏 <?= tt('eqp.to_iso') ?></a><?php endif; ?></div></div>
<?php $eqrBack = 'inv'; include __DIR__ . '/_eqr_inbox.php'; ?>
<?php if (eqp_import_can() && function_exists('eqp_new_from_post')): $nqh_ = eqp_qh() && function_exists('ism_can_reg') && ism_can_reg('qequip'); /* R97-303: a new tool is added here */ ?>
<details class="card" id="eqp-new"<?= isset($_GET['new']) ? ' open' : '' ?>><summary style="cursor:pointer;font-weight:700;">＋ <?= tt('eqp.new_h') ?></summary>
  <p class="hint" style="margin-top:8px;"><?= tt('eqp.new_hint') ?></p>
  <form method="post" action="<?= url('inv_equipment') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="eqp_new">
    <div class="grid grid-3">
      <div class="field"><label><?= tt('eqp.c_no') ?> *</label><input name="code" maxlength="40" required placeholder="ET-000" autocomplete="off"></div>
      <div class="field" style="grid-column: span 2;"><label><?= tt('stk.desc') ?> *</label><input name="description" maxlength="255" required></div>
      <div class="field"><label><?= tt('eqp.c_sn') ?></label><input name="serial" maxlength="80" autocomplete="off"></div>
      <div class="field"><label><?= tt('eqp.c_maker') ?></label><input name="maker" maxlength="80"></div>
      <div class="field"><label><?= tt('eqp.c_model') ?></label><input name="model" maxlength="80"></div>
      <div class="field"><label><?= tt('stk.category') ?></label><select name="category" data-nosearch><?php foreach (eqp_cat_names() as $c_): ?><option value="<?= e($c_) ?>"><?= e($c_) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('eqp.cat_new') ?></label><input name="category_new" maxlength="120" autocomplete="off" placeholder="<?= tt('eqp.cat_new_ph') ?>"></div>
      <div class="field"><label><?= tt('stk.warehouse') ?> *</label><select name="warehouse_id" data-nosearch required><?php foreach (stk_warehouses() as $w_): ?><option value="<?= (int)$w_['id'] ?>"<?= !empty($w_['is_default']) ? ' selected' : '' ?>><?= e($w_['code'] . ' — ' . $w_['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('eqp.c_area') ?></label><input name="area" maxlength="80"></div>
      <div class="field"><label><?= tt('eqp.c_supplier') ?></label><input name="supplier" maxlength="160"></div>
      <div class="field"><label><?= tt('eqp.c_purchased') ?></label><input type="date" name="purchased_on" max="<?= date('Y-m-d') ?>"></div>
      <div class="field"><label><?= tt('eqp.c_warranty') ?></label><input type="date" name="warranty"></div>
      <div class="field"><label><?= tt('eqp.new_value') ?></label><input type="number" name="value" min="0" step="0.01" inputmode="decimal"></div>
      <div class="field" style="grid-column: span 2;"><label><?= tt('eqp.c_note') ?></label><input name="note" maxlength="255"></div>
    </div>
    <div class="grid grid-3" style="align-items:end;">
      <div class="field"><label class="chk" style="margin:0;"><input type="checkbox" name="measuring" value="1"> 📏 <?= tt('eqp.new_meas') ?></label></div>
      <div class="field"><label><?= tt('ism.f_last_cal') ?></label><input type="date" name="last_cal" max="<?= date('Y-m-d') ?>"></div>
      <div class="field"><label><?= tt('ism.f_valid_until') ?></label><input type="date" name="cal_due"></div>
    </div><p class="hint"><?= tt('eqp.new_meas_hint') ?> <?= tt('eqp.new_qh_hint') ?></p>
    <div class="btn-row"><button class="btn btn--gold" type="submit">＋ <?= tt('eqp.new_btn') ?></button></div>
  </form>
</details>
<?php endif; ?>
<?php $qhw_ = function_exists('eqp_qh_waiting') ? eqp_qh_waiting() : []; if ($qhw_): $qhc_ = eqp_qh() && function_exists('ism_can_reg') && ism_can_reg('qequip'); /* R97-304 */ ?>
<div class="card" id="qhwait" style="border-left:4px solid var(--gold);">
  <h2>🔎 <?= tt('eqp.qh_h') ?> <span class="pill gold"><?= count($qhw_) ?></span></h2>
  <p class="hint"><?= tt($qhc_ ? 'eqp.qh_hint_qh' : 'eqp.qh_hint_wh') ?></p>
  <div class="table-scroll"><table class="tbl tbl--compact" data-nosort><thead><tr><th><?= tt('eqp.c_no') ?></th><th><?= tt('stk.desc') ?></th><th><?= tt('stk.category') ?></th><th><?= tt('eqp.c_sn') ?></th><th></th></tr></thead><tbody>
  <?php foreach (array_slice($qhw_, 0, 40) as $w_): ?><tr><td class="mono"><b><?= e(eqp_no($w_)) ?></b></td><td><?= e($w_['description']) ?></td><td class="hint"><?= e((string)$w_['category']) ?><?= eqp_is_meas($w_) ? ' · 📏' : '' ?></td><td class="mono hint"><?= e((string)$w_['serial_no']) ?></td><td style="text-align:right;"><a class="btn btn--<?= $qhc_ ? 'gold' : 'ghost' ?> btn--sm" href="<?= url('inv_equipment_unit', ['id' => (int)$w_['id']]) ?>#qhcheck"><?= tt($qhc_ ? 'eqp.qh_btn' : 'btn.open') ?></a></td></tr><?php endforeach; ?>
  </tbody></table></div>
</div>
<?php endif; ?>
<div class="kpi kpi--4" style="margin-bottom:6px;">
  <a class="stat" href="<?= url('inv_equipment') ?>"><b><?= (int)$S['all'] ?></b><?= tt('eqp.k_all') ?></a>
  <a class="stat green" href="<?= url('inv_equipment', ['state' => 'wh']) ?>"><b><?= (int)$S['wh'] ?></b><?= tt('eqp.s_wh') ?></a>
  <a class="stat gold" href="<?= url('inv_equipment', ['state' => 'person']) ?>"><b><?= (int)$S['person'] ?></b><?= tt('eqp.s_person') ?></a>
  <a class="stat" href="<?= url($ptl ? 'project_tools' : 'inv_equipment', $ptl ? [] : ['state' => 'project']) ?>"><b><?= (int)$S['project'] ?></b><?= tt('eqp.s_project') ?></a>
</div>
<p class="hint" style="margin-bottom:12px;">📏 <a href="<?= url('inv_equipment', ['cal' => 'measuring']) ?>"><?= tt('eqp.k_measuring') ?>: <b><?= (int)$S['measuring'] ?></b></a><?php if ($S['expired'] || $S['soon']): ?> · <a href="<?= url('inv_equipment', ['cal' => 'expired']) ?>"><?= e(t('eqp.k_cal', ['e' => (int)$S['expired'], 's' => (int)$S['soon']])) ?></a><?php endif; ?></p>
<div class="card">
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1.4fr 1fr 1fr 1fr 1fr auto; margin-bottom:10px;"><input type="hidden" name="p" value="inv_equipment">
    <div class="field"><label><?= tt('pr.search') ?></label><input name="q" value="<?= e($f['q']) ?>" maxlength="60" placeholder="<?= tt('eqp.q_ph') ?>"></div>
    <div class="field"><label><?= tt('th.status') ?></label><select name="state" data-nosearch><option value=""><?= tt('eqp.f_in_use') ?></option><?php foreach (EQP_STATES as $s): if ($s === 'project' && !$ptl) continue; ?><option value="<?= $s ?>"<?= $sel($f['state'], $s) ?>><?= tt('eqp.s_' . $s) ?></option><?php endforeach; ?><option value="all"<?= $sel($f['state'], 'all') ?>><?= tt('eqp.f_all') ?></option></select></div>
    <div class="field"><label><?= tt('eqp.c_holder') ?></label><select name="person"><option value="0">— <?= tt('eqp.f_any') ?> —</option><?php foreach (eqp_people() as $p): ?><option value="<?= (int)$p['id'] ?>"<?= $sel($f['person'], $p['id']) ?>><?= e($p['name_en']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('qh.cal') ?></label><select name="cal" data-nosearch><option value="">— <?= tt('eqp.f_any') ?> —</option><option value="measuring"<?= $sel($f['cal'], 'measuring') ?>><?= tt('eqp.k_measuring') ?></option><?php foreach (['valid', 'soon', 'expired', 'out'] as $c): ?><option value="<?= $c ?>"<?= $sel($f['cal'], $c) ?>><?= tt('qh.cal_' . $c) ?></option><?php endforeach; ?><option value="qhwait"<?= $sel($f['cal'], 'qhwait') ?>><?= tt('eqp.f_qhwait') ?></option></select></div>
    <div class="field"><label><?= tt('stk.category') ?></label><select name="cat"><option value="0">— <?= tt('eqp.f_any') ?> —</option><?php foreach (eqp_cats() as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $sel($f['cat'], $c['id']) ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.apply') ?></button><a class="btn btn--ghost" href="<?= url('inv_equipment') ?>"><?= tt('btn.clear') ?></a></div>
  </form>
  <p class="hint"><?= e(t('eqp.n_units', ['n' => $total])) ?></p>
  <?php if (!$page): ?><div class="empty"><?= tt('eqp.none') ?><?php if (eqp_import_can() && !$S['all'] && !$S['retired']): ?> <a href="<?= url('inv_equipment_import') ?>"><?= tt('eqp.imp_title') ?></a><?php endif; ?></div><?php else: ?>
  <?php if ($send): ?><form method="post" data-lock id="ptl-send"><?= csrf_field() ?><input type="hidden" name="action" value="ptl_send"><?php endif; ?>
  <div class="table-scroll"><table class="tbl tbl--compact"><thead><tr><?php if ($send): ?><th style="width:26px;" data-nosort></th><?php endif; ?><th><?= tt('eqp.c_no') ?></th><th><?= tt('stk.desc') ?></th><th><?= tt('eqp.c_maker') ?> · <?= tt('eqp.c_model') ?></th><th><?= tt('eqp.c_sn') ?></th><th><?= tt('eqp.c_where') ?></th><th><?= tt('qh.cal') ?></th><th><?= tt('eqp.c_warranty') ?></th><th><?= tt('th.status') ?></th></tr></thead><tbody>
  <?php foreach ($page as $r): $c = eqp_cal($r); $qw_ = eqp_qh_pending($r); $one = url('inv_equipment_unit', ['id' => (int)$r['id']]); ?><tr>
    <?php if ($send): ?><td><?php if ($r['status'] === 'in_stock'): ?><input type="checkbox" name="units[]" value="<?= (int)$r['id'] ?>"><?php endif; ?></td><?php endif; ?>
    <td style="white-space:nowrap;"><a class="mono" href="<?= $one ?>"><b><?= e(eqp_no($r)) ?></b></a></td>
    <td><a href="<?= $one ?>"><?= e($r['description']) ?></a><?= $qw_ ? ' ' . pill('gold', t('eqp.qh_pill')) : '' ?><?= (string)$r['category'] !== '' ? '<br><span class="hint">' . e($r['category']) . '</span>' : '' ?></td>
    <td class="hint"><?= e(trim((string)$r['maker'] . ' ' . (string)$r['factory_code'])) ?></td>
    <td class="mono hint"><?= (string)$r['serial_no'] !== (string)$r['asset_tag'] ? e($r['serial_no']) : '—' ?></td>
    <td><?= e(eqp_where($r)) ?><?= eqp_state($r) === 'person' && in_array($r['eq_status'], ['draft', 'pending'], true) ? '<br><span class="hint">' . tt('hre.st_' . $r['eq_status']) . '</span>' : '' ?></td>
    <td><?php if ($c): ?><?= pill($c[1], t('qh.cal_' . $c[0])) ?><?= $r['ism_until'] && $c[0] !== 'na' ? '<br><span class="hint">' . e(fmt_date($r['ism_until'])) . '</span>' : '' ?><?php else: ?><span class="hint">—</span><?php endif; ?></td>
    <td class="hint"><?= $r['warranty_until'] ? e(fmt_date($r['warranty_until'])) : '' ?></td>
    <td><?= eqp_state_pill($r) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php if ($send): ?>
  <div class="card card--tight" style="margin-top:10px;border-left:4px solid var(--cp-gold,#C9A227);">
    <h3 style="margin-top:0;">📍 <?= tt('ptl.send_h') ?></h3>
    <div class="grid grid-3">
      <div class="field"><label><?= tt('ptl.project') ?></label><select name="project_id" required><option value="">—</option><?php foreach (ptl_open_projects() as $pj): ?><option value="<?= (int)$pj['id'] ?>"><?= e($pj['project_code'] . ' — ' . $pj['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('ptl.supervisor') ?></label><select name="site_user_id" required><option value="">—</option><?php foreach (ptl_staff() as $su): ?><option value="<?= (int)$su['id'] ?>"><?= e($su['full_name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('ptl.due') ?></label><input type="date" name="site_due" min="<?= date('Y-m-d') ?>"></div>
    </div>
    <?php if (function_exists('dn_can') && dn_can()): ?><div class="grid grid-3">
      <div class="field"><label class="chk"><input type="checkbox" name="with_dn" value="1" checked> <b><?= tt('ptl.dn_h') ?></b></label></div>
      <div class="field"><label><?= tt('ptl.dn_name') ?></label><input name="dn_name" maxlength="120"></div>
      <div class="field"><label><?= tt('ptl.dn_email') ?></label><input type="email" name="dn_email" maxlength="190" autocomplete="off"></div>
    </div><p class="hint"><?= tt('ptl.dn_hint') ?></p><?php endif; ?>
    <p class="hint"><?= tt('ptl.send_hint') ?></p>
    <div class="btn-row"><button class="btn btn--gold" type="submit" data-confirm="<?= tt('ptl.send_confirm') ?>">📍 <?= tt('ptl.send_btn') ?></button></div>
  </div></form><?php endif; ?>
  <?php if ($pages > 1): ?><div class="btn-row" style="margin-top:8px;"><?php for ($i = 1; $i <= $pages; $i++): ?><a class="btn btn--sm <?= $i === $pg ? 'btn--navy' : 'btn--ghost' ?>" href="<?= e($link(['pg' => $i])) ?>"><?= $i ?></a><?php endfor; ?></div><?php endif; ?>
  <?php endif; ?>
</div>
<?php layout_foot(); ?>
