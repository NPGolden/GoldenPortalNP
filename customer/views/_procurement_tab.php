<?php /** Sub-project › Procurement — parts budget line and the requisitions of this sub-project (GAS-CP-R80-001; POs and receipts follow in R80-003/004). Expects $id, $pid, $sp. */
$B = prq_budget($id); $reqs = prq_list(['subproject_id' => $id]); $priced = stk_price_visible(); $mon = fn(?float $v) => $v === null ? '—' : prq_money($v);
$S = prq_sub_summary($id);
?>
<?php if ($priced): ?>
<div class="kpi kpi--4" style="margin-bottom:10px;">
  <div class="stat"><b><?= e($mon($B['parts_budget'])) ?></b><?= tt('prq.b_parts') ?><span class="s"><?= function_exists('bg_can') && bg_can() ? '<a href="' . url('subproject', ['id' => $id, 'tab' => 'budget']) . '">' . tt('tab.budget') . '</a>' : tt('prq.b_parts_hint') ?></span></div>
  <div class="stat gold"><b><?= e($mon($B['committed'])) ?></b><?= tt('prq.b_committed') ?><span class="s"><?= e(t('prq.b_committed_hint', ['n' => $S['open']])) ?></span></div>
  <div class="stat"><b><?= e($mon($B['actual'])) ?></b><?= tt('prq.b_actual') ?><span class="s"><?= tt('prq.b_actual_hint') ?></span></div>
  <div class="stat<?= $B['available'] !== null && $B['available'] < 0 ? ' red' : '' ?>"><b><?= e($mon($B['available'])) ?></b><?= tt('prq.b_avail') ?><span class="s"><?= $S['to_buy'] ? e(t('prq.to_buy_n', ['n' => $S['to_buy']])) : tt('prq.b_avail_hint') ?></span></div>
</div>
<?php endif; ?>
<?php if (function_exists('bom_has') && bom_has()): $bomEng = bom_eng_can($id); $boms = bom_revisions($id); $bomCur = null; foreach ($boms as $bb) if ($bb['status'] === 'approved') { $bomCur = $bb; break; } ?>
<div class="card">
  <div class="page-head" style="margin-bottom:6px;"><div><h2 style="margin:0;">📐 <?= tt('bom.title') ?> <span class="hint" style="font-weight:400;">(<?= count($boms) ?>)</span></h2><p class="hint"><?= tt('bom.tab_lede') ?></p></div>
    <div class="btn-row"><a class="btn btn--ghost btn--sm" href="<?= url('bom_template') ?>" title="<?= tt('bom.tpl_hint') ?>">⤓ <?= tt('bom.tpl_btn') ?></a><?php if ($bomEng): ?><button class="btn btn--gold btn--sm" type="button" data-toggle="#bom-new">+ <?= tt('bom.new') ?></button><?php endif; ?></div></div>
  <?php if ($bomEng): ?>
  <form method="post" action="<?= url('subproject', ['id' => $id, 'tab' => 'procurement']) ?>" id="bom-new" class="is-hidden" enctype="multipart/form-data" data-lock style="margin-bottom:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="bom_create"><input type="hidden" name="subproject_id" value="<?= $id ?>">
    <div class="form-grid">
      <div class="field field--full"><label><?= tt('prq.r_title') ?></label><input name="title" maxlength="160" placeholder="<?= tt('bom.title_ph') ?>"></div>
      <div class="field"><label><?= tt('bom.copy_from') ?></label><select name="copy_from"><option value="">—</option><?php foreach ($boms as $bb): ?><option value="<?= (int)$bb['id'] ?>">R<?= (int)$bb['revision'] ?> · <?= e($bb['title'] ?: '') ?> (<?= (int)$bb['n_lines'] ?>)</option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('bom.import') ?></label><input type="file" name="file" accept=".xlsx,.xls,.csv"></div>
      <div class="field field--full"><label><?= tt('prq.note') ?></label><input name="note" maxlength="400"></div>
    </div>
    <div class="btn-row"><button class="btn btn--sm" type="submit"><?= tt('bom.create') ?></button><a class="btn btn--ghost btn--sm" href="<?= url('bom_template') ?>">⤓ <?= tt('bom.imp_template') ?></a><span class="hint"><?= tt('bom.import_hint') ?></span></div>
  </form>
  <?php endif; ?>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('bom.rev') ?></th><th><?= tt('prq.r_title') ?></th><th><?= tt('prq.who') ?></th><th><?= tt('bom.issued') ?></th><th class="num"><?= tt('prq.lines') ?></th><?php if ($priced): ?><th class="num"><?= tt('prq.estimate') ?></th><?php endif; ?><th><?= tt('prq.status') ?></th></tr></thead><tbody>
  <?php if (!$boms): ?><tr><td colspan="7" class="hint"><?= tt('bom.none') ?></td></tr><?php endif; ?>
  <?php foreach ($boms as $bb): ?><tr><td><a href="<?= url('bom', ['id' => (int)$bb['id']]) ?>" style="font-family:var(--mono);">R<?= (int)$bb['revision'] ?></a></td><td><?= e($bb['title'] ?: '') ?></td><td><?= e($bb['created_name'] ?? '') ?></td><td><?= fmt_date($bb['issued_at']) ?></td><td class="num"><?= (int)$bb['n_lines'] ?></td><?php if ($priced): ?><td class="num"><?= e($mon($bb['est_total'] !== null ? (float)$bb['est_total'] : null)) ?></td><?php endif; ?><td><?= bom_pill($bb['status']) ?><?= (int)$bb['n_pending'] ? ' ' . pill('gold', (int)$bb['n_pending'] . ' ' . t('bom.pending')) : '' ?></td></tr><?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>
<div class="card">
  <div class="page-head" style="margin-bottom:6px;"><div><h2 style="margin:0;"><?= tt('prq.title') ?> <span class="hint" style="font-weight:400;">(<?= count($reqs) ?>)</span></h2><p class="hint"><?= tt('prq.tab_lede') ?></p></div>
    <div class="btn-row"><?php if (prq_can()): ?><a class="btn btn--gold btn--sm" href="<?= url('requisition', ['id' => 0, 'project_id' => $pid, 'subproject_id' => $id]) ?>">+ <?= tt('prq.new') ?></a><?php endif; ?></div></div>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('prq.no') ?></th><th><?= tt('prq.r_title') ?></th><th><?= tt('prq.requester') ?></th><th><?= tt('prq.need') ?></th><th class="num"><?= tt('prq.lines') ?></th><?php if ($priced): ?><th class="num"><?= tt('prq.estimate') ?></th><?php endif; ?><th><?= tt('prq.status') ?></th></tr></thead><tbody>
  <?php if (!$reqs): ?><tr><td colspan="7" class="hint"><?= tt('prq.none') ?></td></tr><?php endif; ?>
  <?php foreach ($reqs as $r): ?><tr><td><a href="<?= url('requisition', ['id' => (int)$r['id']]) ?>" style="font-family:var(--mono);"><?= e($r['pr_no']) ?></a></td><td><?= e($r['title'] ?: tt('prq.p_' . $r['purpose'])) ?></td><td><?= e($r['requester_name'] ?? '') ?></td><td><?= fmt_date($r['need_date']) ?></td><td class="num"><?= (int)$r['n_lines'] ?><?= (int)$r['n_to_buy'] ? ' <span class="pill pill--gold">' . (int)$r['n_to_buy'] . '</span>' : '' ?></td><?php if ($priced): ?><td class="num"><?= e($mon($r['est_total'] !== null ? (float)$r['est_total'] : null)) ?></td><?php endif; ?><td><?= prq_pill($r['status']) ?><?= (int)$r['over_budget'] && in_array($r['status'], ['submitted', 'mgmt', 'approved'], true) ? ' ' . pill('warn', '!') : '' ?></td></tr><?php endforeach; ?>
  </tbody></table>
</div>
<?php if (function_exists('po_has') && po_has()): if (function_exists('po_expected_backfill')) po_expected_backfill(); $pos = po_list(['kind' => 'po', 'subproject_id' => $id, 'status' => '']); $polL = function_exists('pol_of') ? pol_of(array_column($pos, 'id')) : []; $PS = po_sub_summary($id); ?>
<div class="card">
  <div class="page-head" style="margin-bottom:6px;"><div><h2 style="margin:0;">🛒 <?= tt('po.pos') ?> <span class="hint" style="font-weight:400;">(<?= count($pos) ?>)</span></h2><p class="hint"><?= $priced ? e(t('po.sub_lede', ['o' => prq_money($PS['ordered']), 'r' => prq_money($PS['received'])])) : tt('po.sub_lede_np') ?><?php if (function_exists('po_progress') && ($pp = po_progress($id)) !== null): ?> · <b><?= tt('st.procurement') ?> <?= $pp ?>%</b> <span class="hint"><?= tt('po.progress_hint') ?></span><?php endif; ?><?php if (function_exists('po_r4') && po_r4() && ($lg = (float) scalar("SELECT COALESCE(SUM(logistics_total),0) FROM po_orders WHERE subproject_id = ? AND kind = 'po' AND status <> 'cancelled'", [$id])) > 0 && $priced): ?> · <?= e(t('po.sub_logistics', ['v' => prq_money($lg)])) ?><?php endif; ?></p></div>
    <div class="btn-row"><?php if (po_admin()): ?><a class="btn btn--ghost btn--sm" href="<?= url('purchase_orders', ['tab' => 'tobuy']) ?>">🧺 <?= tt('po.tobuy') ?></a><?php if (function_exists('whr_rows') && function_exists('dn_can') && dn_can()): ?><a class="btn btn--ghost btn--sm" href="<?= url('warehouse_ready', ['project_id' => $pid, 'subproject_id' => $id, 'show' => 'open']) ?>">📦 <?= tt('whr.link') ?></a><?php endif; ?><a class="btn btn--gold btn--sm" href="<?= url('purchase_order', ['id' => 0, 'kind' => 'po', 'project_id' => $pid, 'subproject_id' => $id]) ?>">+ <?= tt('po.new_po') ?></a><?php endif; ?></div></div>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('po.no') ?></th><th><?= tt('po.supplier') ?></th><th><?= tt('po.delivery') ?></th><th class="num"><?= tt('prq.lines') ?></th><?php if ($priced): ?><th class="num"><?= tt('po.net') ?></th><?php endif; ?><th><?= tt('prq.status') ?></th></tr></thead><tbody>
  <?php if (!$pos): ?><tr><td colspan="6" class="hint"><?= tt('po.none') ?></td></tr><?php endif; ?>
  <?php foreach ($pos as $r): ?><tr><td><a href="<?= url('purchase_order', ['id' => (int)$r['id']]) ?>" style="font-family:var(--mono);"><?= e($r['po_no']) ?></a></td><td><?= e($r['supplier']) ?></td><?php $exp_ = ($r['expected_date'] ?? null) ?: $r['delivery_date']; /* R97-144: the expected date (promised lines, planned Delivered step), else the delivery date of the order */ ?><?php if (!empty($polL[(int)$r['id']])): /* R97-146: one line per delivery lot */ ?><td><?= pol_cell($polL[(int)$r['id']], $exp_, in_array($r['status'], PO_OPEN, true)) ?></td><?php else: ?><td<?= $exp_ && in_array($r['status'], PO_OPEN, true) && $exp_ < date('Y-m-d') ? ' style="color:var(--red)"' : '' ?>><?= fmt_date($exp_) ?></td><?php endif; ?><td class="num"><?= (int)$r['n_lines'] ?></td><?php if ($priced): ?><td class="num"><?= e(po_money((float)$r['subtotal'], $r['currency'])) ?></td><?php endif; ?><td><?= po_pill($r['status']) ?></td></tr><?php endforeach; ?>
  <?php foreach (po_list(['kind' => 'rfq', 'subproject_id' => $id, 'status' => '']) as $r): /* R97-108: the RFQs of the sub-project are listed with its orders */ ?><tr><td><a href="<?= url('purchase_order', ['id' => (int)$r['id']]) ?>" style="font-family:var(--mono);"><?= e($r['po_no']) ?></a> <?= pill('navy', 'RFQ') ?></td><td><?= e($r['supplier']) ?></td><td><?= fmt_date($r['delivery_date']) ?></td><td class="num"><?= (int)$r['n_lines'] ?></td><?php if ($priced): ?><td class="num hint">—</td><?php endif; ?><td><?= po_pill($r['status']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>
<?php if (function_exists('dn_has') && dn_has() && function_exists('dn_can') && dn_can()): $dnRows = dn_list(['sub_or_project' => [$id, $pid], 'limit' => 1000]); $dnPer = 25; $dnPg = max(1, (int)($_GET['dnp'] ?? 1)); $dnTot = count($dnRows); $dnOpen = count(array_filter($dnRows, fn($d) => $d['status'] === 'issued' && function_exists('dns_state') && dns_state($d) === 'ready')); /* R97-374: the delivery notes of the sub-project with their status */ ?>
<div class="card" id="dnotes">
  <div class="page-head" style="margin-bottom:6px;"><div><h2 style="margin:0;">🚚 <?= tt('dn.title') ?> <span class="hint" style="font-weight:400;">(<?= $dnTot ?>)</span></h2><p class="hint"><?= e(t('dn.tab_lede', ['n' => $dnOpen])) ?></p></div>
    <div class="btn-row"><a class="btn btn--ghost btn--sm" href="<?= url('delivery_notes', ['project_id' => $pid]) ?>"><?= tt('dn.tab_all') ?></a></div></div>
  <?php if (!$dnRows): ?><p class="hint"><?= tt('dn.none') ?></p><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--wrap"><thead><tr><th><?= tt('dn.no') ?></th><th><?= tt('th.date') ?></th><th><?= tt('dn.kind') ?></th><th><?= tt('dn.recipient') ?></th><th><?= tt('po.ref') ?></th><th class="num"><?= tt('prq.lines') ?></th><th><?= tt('prq.status') ?></th></tr></thead><tbody>
  <?php foreach (array_slice($dnRows, ($dnPg - 1) * $dnPer, $dnPer) as $d): ?><tr class="<?= $d['status'] === 'cancelled' ? 'is-retired' : '' ?>"><td><a href="<?= url('delivery_note', ['id' => (int)$d['id']]) ?>" class="mono"><b><?= e($d['dn_no']) ?></b></a><?= $d['po_no'] ? '<br><small class="hint">' . e((string)$d['po_no']) . '</small>' : '' ?></td><td class="date"><?= e(fmt_date($d['issued_at'])) ?></td><td><?= dn_kind_icon($d['kind']) ?> <?= e(t('dn.k_' . $d['kind'])) ?></td>
    <td><?= $d['sub_code'] ? e((string)$d['sub_code']) : '<span class="hint">' . tt('dn.tab_whole') . '</span>' ?><?= $d['company'] ? ' · ' . e((string)$d['company']) : '' ?><?= $d['vessel'] ? ' <span class="hint">· ' . e((string)$d['vessel']) . '</span>' : '' ?><?= !empty($d['attention']) ? '<br><span class="hint">' . e((string)$d['attention']) . '</span>' : '' ?></td>
    <td class="hint"><?= e((string)($d['ref_no'] ?? '')) ?><?= $d['carrier'] ? ' · ' . e((string)$d['carrier']) : '' ?><?= !empty($d['vehicle_plate']) ? ' · ' . e((string)$d['vehicle_plate']) : '' ?></td><td class="num"><?= (int)$d['n_lines'] ?></td>
    <td><?= dn_pill($d['status']) ?> <?= $d['status'] === 'issued' && function_exists('dns_pill') ? dns_pill($d) : '' ?> <?= dn_delivery_pill($d) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?= pager_html('subproject', $dnPg, $dnTot, $dnPer, ['id' => $id, 'tab' => 'procurement'], 'dnp') ?>
  <?php endif; ?>
</div>
<?php endif; ?>
