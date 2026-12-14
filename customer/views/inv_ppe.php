<?php
/** Inventory › PPE & working clothes — what is with the people, and charging to a person (GAS-CP-R97-389).
 *   ?p=inv_ppe[&view=lines|items&q=&person=ID&cat=ppe|clothes&st=with|draft|exp|missing|returned|all][&export=xlsx] */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('ppe_can') || !ppe_can()) { http_response_code(403); layout_head(t('ppe.title'), 'inventory'); echo '<h1>' . tt('err.noaccess') . '</h1>'; layout_foot(); return; }
$mine = ppe_my_cats(); $hr = hre_can();
$f = ['view' => ($_GET['view'] ?? '') === 'items' ? 'items' : 'lines', 'q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80), 'person' => (int)($_GET['person'] ?? 0), 'cat' => in_array($_GET['cat'] ?? '', PPE_CATS, true) ? (string)$_GET['cat'] : '', 'st' => in_array($_GET['st'] ?? '', ['with', 'draft', 'exp', 'missing', 'returned', 'all'], true) ? (string)$_GET['st'] : 'with'];
$rows = hre_register(['cats' => PPE_CATS, 'cat' => $f['cat'], 'st' => $f['st'], 'q' => $f['q'], 'person' => $f['person']]);
if (($_GET['export'] ?? '') === 'xlsx') { require_once __DIR__ . '/../app/xlsxw.php'; while (ob_get_level()) ob_end_clean(); xlsx_download('GAS-PPE-clothes-' . date('Ymd') . '.xlsx', hre_register_sheets($rows)); }
$with = $f['st'] === 'with' && $f['q'] === '' && !$f['person'] && $f['cat'] === '' ? $rows : hre_register(['cats' => PPE_CATS, 'st' => 'with']);
$K = ['lines' => count($with), 'people' => count(array_unique(array_column($with, 'person_id'))), 'draft' => count(hre_register(['cats' => PPE_CATS, 'st' => 'draft'])), 'pending' => count(array_filter($with, fn($i) => $i['status'] === 'pending')), 'exp' => count(hre_register(['cats' => PPE_CATS, 'st' => 'exp']))];
$keep = array_filter(['view' => $f['view'] === 'items' ? 'items' : '', 'q' => $f['q'], 'person' => $f['person'], 'cat' => $f['cat'], 'st' => $f['st'] === 'with' ? '' : $f['st']]);
$list = $f['view'] === 'items' ? ppe_totals($rows) : $rows; $nList = count($list); [$list, $pager] = page_list($list, 'inv_ppe', $keep);
$people = array_values(array_filter(hr_people(true), fn($p) => $p['is_active'])); $fPeople = hre_register_people(PPE_CATS); $sug = ppe_suggest(); $sel = fn($a, $b) => (string)$a === (string)$b ? ' selected' : '';
$pre = 0; foreach ($people as $x) if ((int)$x['id'] === $f['person']) $pre = $f['person'];
$pLink = fn(int $pid) => $hr ? url('hr_person', ['id' => $pid, 'tab' => 'eq']) : url('inv_ppe', ['person' => $pid]);
layout_head(t('ppe.title'), 'inventory');
?>
<p class="eyebrow"><a href="<?= url('inventory') ?>"><?= tt('stk.title') ?></a></p>
<div class="page-head"><div><h1>🦺 <?= tt('ppe.title') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('ppe.lede') ?></p></div>
  <div class="btn-row"><?php if (function_exists('eqp_can_view') && eqp_can_view()): ?><a class="btn btn--ghost btn--sm" href="<?= url('inv_equipment') ?>">🧰 <?= tt('eqp.title') ?></a><?php endif; ?><?php if ($hr): ?><a class="btn btn--ghost btn--sm" href="<?= url('hr_equipment', ['cat' => $f['cat'] ?: 'ppe']) ?>">👥 <?= tt('hre.title') ?></a><?php endif; ?><a class="btn btn--gold btn--sm" href="#ppe-charge">＋ <?= tt('ppe.charge_h') ?></a><a class="btn btn--ghost btn--sm" href="<?= url('inv_ppe', $keep + ['export' => 'xlsx']) ?>">⤓ Excel</a></div></div>
<div class="kpi kpi--5" style="margin-bottom:12px;">
  <a class="stat" href="<?= url('inv_ppe') ?>"><b><?= (int)$K['lines'] ?></b><?= tt('ppe.k_lines') ?><span class="s"><?= e(t('ppe.k_people', ['n' => (int)$K['people']])) ?></span></a>
  <a class="stat" href="<?= url('inv_ppe', ['view' => 'items']) ?>"><b><?= count(ppe_totals($with)) ?></b><?= tt('ppe.k_items') ?><span class="s"><?= tt('ppe.k_items_s') ?></span></a>
  <a class="stat<?= $K['pending'] ? ' gold' : '' ?>" href="<?= url('inv_ppe') ?>"><b><?= (int)$K['pending'] ?></b><?= tt('ppe.k_pending') ?><span class="s"><?= tt('ppe.k_pending_s') ?></span></a>
  <a class="stat<?= $K['draft'] ? ' gold' : '' ?>" href="<?= url('inv_ppe', ['st' => 'draft']) ?>"><b><?= (int)$K['draft'] ?></b><?= tt('hre.f_draft') ?><span class="s"><?= tt('ppe.k_draft_s') ?></span></a>
  <a class="stat<?= $K['exp'] ? ' red' : '' ?>" href="<?= url('inv_ppe', ['st' => 'exp']) ?>"><b><?= (int)$K['exp'] ?></b><?= tt('hre.f_exp') ?><span class="s"><?= tt('ppe.k_exp_s') ?></span></a>
</div>

<div class="card" id="ppe-lines">
  <nav class="tabs" style="margin-bottom:10px;"><a class="tab<?= $f['view'] === 'lines' ? ' is-on' : '' ?>" href="<?= url('inv_ppe', array_diff_key($keep, ['view' => 1])) ?>">👤 <?= tt('ppe.v_lines') ?></a><a class="tab<?= $f['view'] === 'items' ? ' is-on' : '' ?>" href="<?= url('inv_ppe', ['view' => 'items'] + $keep) ?>">📦 <?= tt('ppe.v_items') ?></a></nav>
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1.5fr 1.2fr 1fr 1fr auto; margin-bottom:10px;"><input type="hidden" name="p" value="inv_ppe"><?php if ($f['view'] === 'items'): ?><input type="hidden" name="view" value="items"><?php endif; ?>
    <div class="field"><label><?= tt('pr.search') ?></label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="<?= tt('ppe.q_ph') ?>"></div>
    <div class="field"><label><?= tt('hr.person') ?></label><select name="person" data-search><option value=""><?= tt('hre.all_people') ?></option><?php foreach ($fPeople as $fp): ?><option value="<?= (int)$fp['id'] ?>"<?= $sel($fp['id'], $f['person']) ?>><?= e((string)$fp['name_en']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('hre.category') ?></label><select name="cat" data-nosearch><option value=""><?= tt('ppe.both') ?></option><?php foreach (PPE_CATS as $c): ?><option value="<?= $c ?>"<?= $sel($c, $f['cat']) ?>><?= e(hre_cat_icon($c) . ' ' . hre_cat_label($c)) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('th.status') ?></label><select name="st" data-nosearch><?php foreach (['with', 'draft', 'exp', 'missing', 'returned', 'all'] as $s): ?><option value="<?= $s ?>"<?= $sel($s, $f['st']) ?>><?= tt('hre.f_' . $s) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>&nbsp;</label><div class="btn-row" style="flex-wrap:nowrap;"><button class="btn btn--sm" type="submit"><?= tt('btn.apply') ?></button><a class="btn btn--ghost btn--sm" href="<?= url('inv_ppe', $f['view'] === 'items' ? ['view' => 'items'] : []) ?>"><?= tt('btn.clear') ?></a></div></div>
  </form>
  <?php if (!$list): ?><div class="empty"><?= tt('ppe.none') ?></div>
  <?php elseif ($f['view'] === 'items'): ?>
  <div class="table-scroll"><table class="tbl"><thead><tr><th><?= tt('hre.category') ?></th><th><?= tt('hre.description') ?></th><th><?= tt('hre.size') ?></th><th class="num"><?= tt('hre.qty') ?></th><th class="num"><?= tt('ppe.c_people') ?></th><th><?= tt('ppe.c_first_exp') ?></th></tr></thead><tbody>
  <?php foreach ($list as $x): ?><tr><td><?= e(hre_cat_icon($x['category']) . ' ' . hre_cat_label($x['category'])) ?></td><td><a href="<?= url('inv_ppe', ['q' => $x['description']] + array_diff_key($keep, ['view' => 1, 'q' => 1])) ?>"><b><?= e($x['description']) ?></b></a></td><td><?= e($x['size']) ?></td><td class="num"><?= e(hre_qty($x['qty'])) ?></td><td class="num"><?= count($x['people']) ?></td><td<?= $x['exp'] && $x['exp'] <= date('Y-m-d', strtotime('+60 days')) ? ' style="color:var(--red)"' : '' ?>><?= $x['exp'] ? e(fmt_date($x['exp'])) : '' ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?= $pager ?>
  <?php else: ?>
  <div class="table-scroll"><table class="tbl"><thead><tr><th><?= tt('hr.person') ?></th><th><?= tt('hre.category') ?></th><th><?= tt('hre.description') ?></th><th><?= tt('hre.size') ?></th><th class="num"><?= tt('hre.qty') ?></th><th><?= tt('hre.issued_on') ?></th><th><?= tt('hre.issue_list') ?></th><th><?= tt('hre.expires') ?></th><th><?= tt('th.status') ?></th></tr></thead><tbody>
  <?php foreach ($list as $i): ?><tr><td><a href="<?= $pLink((int)$i['person_id']) ?>"><b><?= e($i['name_en']) ?></b></a><?= !$i['person_active'] ? ' ' . pill('mute', t('hr.left')) : '' ?></td><td><?= e(hre_cat_icon((string)$i['category']) . ' ' . hre_cat_label((string)$i['category'])) ?></td><td><?= e($i['description']) ?></td><td><?= e((string)$i['size']) ?></td><td class="num"><?= e(hre_qty($i['qty'])) ?></td><td><?= $i['issued_on'] ? e(fmt_date($i['issued_on'])) : '' ?></td><td class="mono"><?= e((string)$i['issue_no']) ?></td><td<?= $i['expires_on'] && $i['expires_on'] <= date('Y-m-d', strtotime('+60 days')) && in_array($i['status'], ['pending', 'held'], true) ? ' style="color:var(--red)"' : '' ?>><?= $i['expires_on'] ? e(fmt_date($i['expires_on'])) : '' ?></td><td><?= hre_item_pill($i) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?= $pager ?>
  <?php endif; ?>
  <p class="hint" style="margin-top:8px;"><?= e(t('ppe.count', ['n' => $nList])) ?> <?= tt($hr ? 'ppe.return_hr' : 'ppe.return_hint') ?></p>
</div>

<div class="card" id="ppe-charge">
  <h2>＋ <?= tt('ppe.charge_h') ?></h2><p class="hint"><?= tt('ppe.charge_lede') ?></p>
  <form method="post" action="<?= url('inv_ppe') ?>#ppe-lines" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="hre_ppe_charge">
    <div class="form-grid"><div class="field field--full"><label><?= tt('hr.person') ?> *</label><select name="person_id" required data-search><option value=""><?= tt('hre.prep_pick') ?></option><?php foreach ($people as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $sel($x['id'], $pre) ?>><?= e($x['name_en'] . ((string)($x['department'] ?? '') !== '' ? ' — ' . $x['department'] : '')) ?></option><?php endforeach; ?></select></div></div>
    <datalist id="ppe-sug"><?php foreach ($sug as $sg): ?><option value="<?= e($sg) ?>"><?php endforeach; ?></datalist>
    <div class="table-scroll"><table class="tbl tbl--compact" data-nosort><thead><tr><th>#</th><th><?= tt('hre.category') ?></th><th style="min-width:240px;"><?= tt('hre.description') ?></th><th><?= tt('hre.size') ?></th><th><?= tt('hre.qty') ?></th><th><?= tt('hre.cond_out') ?></th><th><?= tt('hre.expires') ?></th></tr></thead><tbody>
    <?php for ($n = 0; $n < 6; $n++): ?><tr><td><?= $n + 1 ?></td>
      <td><select name="row[<?= $n ?>][category]" data-nosearch><?php foreach ($mine as $c): ?><option value="<?= $c ?>"><?= e(hre_cat_icon($c) . ' ' . hre_cat_label($c)) ?></option><?php endforeach; ?></select></td>
      <td><input name="row[<?= $n ?>][description]" maxlength="200" list="ppe-sug" autocomplete="off" style="width:100%;"<?= $n === 0 ? ' required placeholder="' . tt('ppe.desc_ph') . '"' : '' ?>></td>
      <td><input name="row[<?= $n ?>][size]" maxlength="20" placeholder="<?= tt('hre.size_ph') ?>" style="width:7em;"></td>
      <td><input name="row[<?= $n ?>][qty]" value="1" inputmode="decimal" style="width:5em;"></td>
      <td><select name="row[<?= $n ?>][cond_out]" data-nosearch><?php foreach (HRE_CONDS as $c): ?><option value="<?= $c ?>"><?= tt('hre.k_' . $c) ?></option><?php endforeach; ?></select></td>
      <td><input type="date" name="row[<?= $n ?>][expires_on]" style="width:10em;"></td></tr><?php endfor; ?>
    </tbody></table></div>
    <div class="form-grid" style="margin-top:8px;"><div class="field field--full"><label><?= tt('hr.notes') ?></label><input name="note" maxlength="300"></div>
      <div class="field field--full"><label class="chk"><input type="checkbox" name="send" value="1" checked> <?= tt('ppe.send') ?></label><p class="hint"><?= tt('ppe.send_hint') ?></p></div></div>
    <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit">🦺 <?= tt('ppe.charge_btn') ?></button></div>
  </form>
</div>
<?php layout_foot();
