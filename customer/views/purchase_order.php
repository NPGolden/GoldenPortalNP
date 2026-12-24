<?php
/** Procurement › Purchase order / RFQ — header, lines (inventory picker, approved alternatives), quote entry, PDF, ✉ card, states, log (GAS-CP-R80-003).  ?p=purchase_order&id=N[&kind=po|rfq][&format=pdf] */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('po_can') || !po_can()) { http_response_code(403); layout_head(t('po.title'), 'purchase_orders'); echo '<h1>' . tt('err.noaccess') . '</h1>'; layout_foot(); return; }
$id = (int)($_GET['id'] ?? 0); $o = $id ? po_load($id) : null;
if ($id && !$o) { http_response_code(404); layout_head(t('err.notfound'), 'purchase_orders'); echo '<h1>' . tt('err.notfound') . '</h1>'; layout_foot(); return; }
if ($o && ($_GET['format'] ?? '') === 'pdf') { if (!in_array($o['status'], ['closed', 'cancelled'], true)) { po_recalc($id); $o = po_load($id); }   /* R97-112: the document always carries totals worked out from the lines and the VAT rate as they are now */ $pdf = po_pdf($o); header('Content-Type: application/pdf'); header('Content-Disposition: inline; filename="' . $o['po_no'] . '.pdf"'); header('Content-Length: ' . strlen($pdf)); header('Cache-Control: no-store'); echo $pdf; exit; }
if ($o && $o['kind'] === 'rfq' && function_exists('rqr_has') && rqr_has() && po_admin() && (isset($_GET['qsheet']) || isset($_GET['qread']))) {   // R97-343: the quotation sheet of a supplier, or a reading as Excel
    try { if (isset($_GET['qread'])) { $qc = rqr_load((int)$_GET['qread']); if (!$qc || (int)$qc['rfq_id'] !== $id) throw new RuntimeException(t('err.notfound')); rqr_excel_download((int)$qc['id']); } else { $qrs = rfo_supplier($id, (int)$_GET['qsheet']); if (!$qrs) throw new RuntimeException(t('err.notfound')); rqr_sheet_download($o, $qrs); } exit; }
    catch (Throwable $e) { flash('bad', $e->getMessage()); redirect('purchase_order', ['id' => $id]); }
}
$kind = $o ? $o['kind'] : (($_GET['kind'] ?? 'po') === 'rfq' ? 'rfq' : 'po'); $isRfq = $kind === 'rfq'; $admin = po_admin(); $edit = !$o ? $admin : po_editable($o); $priced = stk_price_visible();
$amend = $o && function_exists('po_amending') && po_amending($o); $svc = function_exists('po_is_service') && po_is_service($o); $lockHead = $o && !$isRfq && $o['status'] !== 'draft'; $typeOn = function_exists('po_amend_has') && po_amend_has(); $supVat = $o && function_exists('sup_opt_label') ? trim((string)(sup_load((int)$o['supplier_id'])['vat_no'] ?? '')) : '';   // R97-387
if ($o && function_exists('po_delivered_backfill')) po_delivered_backfill();   // R97-345: once
if ($o && $o['status'] === 'draft' && function_exists('po_unit_sync')) po_unit_sync($id);   // R97-387: the unit of the inventory item
$lines = $o ? po_lines($id) : []; $events = $o ? po_events($id) : [];
$sups = sup_options('active'); $whs = stk_warehouses(); $sel = fn($a, $b) => (string)$a === (string)$b ? ' selected' : ''; $cur = $o['currency'] ?? 'EUR'; $m = fn(?float $v) => po_money($v, $cur);
$projects = all("SELECT id, project_code, name FROM projects WHERE status IN ('active','quoted','onhold','planned') OR id = ? ORDER BY project_code DESC LIMIT 400", [(int)($o['project_id'] ?? 0)]);
$subs = all("SELECT sp.id, sp.project_id, sp.code, sp.name FROM subprojects sp WHERE sp.status IN ('active','quoted','onhold') OR sp.id = ? ORDER BY sp.sort_order, sp.code LIMIT 1500", [(int)($o['subproject_id'] ?? 0)]);
$itOnly = function_exists('it_buyer') && it_buyer();   // R97-084: the IT department sees only the sub-projects opened for IT purchases
if ($itOnly) { $itS = array_map('intval', array_column(all('SELECT id FROM subprojects WHERE it_purchase = 1'), 'id')); $subs = array_values(array_filter($subs, fn($s) => in_array((int)$s['id'], $itS, true))); $itP = array_unique(array_map(fn($s) => (int)$s['project_id'], $subs)); $projects = array_values(array_filter($projects, fn($p) => in_array((int)$p['id'], $itP, true))); }
$preP = (int)($_GET['project_id'] ?? ($o['project_id'] ?? 0)); $preS = (int)($_GET['subproject_id'] ?? ($o['subproject_id'] ?? 0)); $preSup = (int)($_GET['supplier_id'] ?? ($o['supplier_id'] ?? 0));
$back = url('purchase_orders', ['tab' => $isRfq ? 'rfq' : 'po']); $self = url('purchase_order', ['id' => $id]);
$r4 = function_exists('po_r4') && po_r4(); $expected = $o ? ($r4 ? ($o['expected_date'] ?: $o['delivery_date']) : $o['delivery_date']) : null;
$late = $o && $expected && in_array($o['status'], PO_OPEN, true) && $expected < date('Y-m-d');
$rfo = $isRfq && $o && function_exists('rfo_has') && rfo_has(); $rsAll = []; $rsSel = null; $cmp = null; $oSel = $o;   // R88-001: RFO to several suppliers
if ($rfo) { rfo_ensure($o); $rsAll = rfo_suppliers($id); $supQ = (int)($_GET['sup'] ?? 0); foreach ($rsAll as $r) if ((int)$r['id'] === $supQ) $rsSel = $r; if (!$rsSel) foreach ($rsAll as $r) if ((int)$r['supplier_id'] === (int)$o['supplier_id']) $rsSel = $r; if (!$rsSel && $rsAll) $rsSel = $rsAll[0]; $cmp = rfo_compare($id, $lines); if ($rsSel) $oSel = rfo_order_for($o, (int)$rsSel['supplier_id']); }
$showPrice = $rfo ? $o['status'] === 'awarded' && $priced : ($priced || $isRfq); $dnHas = function_exists('dn_has') && dn_has();
$wh = function_exists('pr_wh') && pr_wh(); $receipts = $o && $r4 ? po_receipts($id) : []; $ncrs = $o && $r4 ? po_ncr_open($id) : []; $lcosts = $o && $r4 && !$isRfq ? po_costs($id) : []; $timeline = $o && $r4 && !$isRfq && $o['status'] !== 'draft' ? po_timeline($o) : [];
layout_head(($o ? $o['po_no'] : ($isRfq ? t('po.new_rfq') : t('po.new_po'))) . ' · ' . t('po.title'), 'purchase_orders');
?>
<style>.prq-pick{position:relative}.prq-list{position:absolute;left:0;right:0;top:100%;z-index:20;background:var(--card,#fff);border:1px solid var(--line,#d9dee5);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);max-height:280px;overflow:auto}.prq-opt{padding:7px 10px;cursor:pointer;border-bottom:1px solid var(--line,#eef1f5);font-size:.92em}.prq-opt:hover{background:var(--navy-soft,#eef2f8)}.prq-opt small{color:var(--muted,#6b7280);display:block}.alts{margin:6px 0 0;padding:6px 10px;border:1px dashed var(--gold,#c9a227);border-radius:8px;font-size:.9em}.alts button{margin:2px 4px 2px 0}</style>
<p class="eyebrow"><a href="<?= $back ?>"><?= tt('po.title') ?></a> › <?= $o ? e($o['po_no']) : ($isRfq ? tt('po.new_rfq') : tt('po.new_po')) ?></p>
<div class="page-head">
  <div><h1><?= $isRfq ? '📨' : '🛒' ?> <?= $o ? e($o['po_no']) : ($isRfq ? tt('po.new_rfq') : tt('po.new_po')) ?> <?= $o ? po_pill($o['status']) . (function_exists('po_tags') ? po_tags($o) : '') . (function_exists('drv_po_pill') ? drv_po_pill((int)$o['id'], (string)$o['status']) : '') : '' ?><?= $o && function_exists('prq_po_priority') && in_array($poPrio = prq_po_priority((int)$o['id']), ['urgent', 'high', 'low'], true) ? ' ' . prq_prio_pill($poPrio) : '' ?><?= $o && function_exists('po_purpose_pill') ? ' ' . po_purpose_pill($o) : '' ?><?= $late ? ' ' . pill('bad', t('po.late')) : '' ?></h1>
    <?php if ($o): ?><p class="lede" style="margin-bottom:0;"><?php if ($rfo && count($rsAll) > 1): ?><?= implode(' · ', array_map(fn($r) => '<a href="' . url('suppliers', ['id' => (int)$r['supplier_id']]) . '">' . e($r['supplier']) . '</a>' . ($r['status'] === 'awarded' ? ' 🏆' : ''), $rsAll)) ?><?php else: ?><a href="<?= url('suppliers', ['id' => (int)$o['supplier_id']]) ?>"><?= e($o['supplier']) ?></a><?= $supVat !== '' ? ' <span class="hint">' . e(t('sup.vat') . ' ' . $supVat) . '</span>' : '' ?><?php endif; ?><?= $o['project_id'] ? ' · ' . pr_link((int)$o['project_id'], $o['project_code'], $o['project_name']) : '' ?><?= $o['subproject_id'] ? ' › <a href="' . url('subproject', ['id' => (int)$o['subproject_id'], 'tab' => 'procurement']) . '">' . e($o['sub_code'] . ' · ' . $o['sub_name']) . '</a>' : '' ?><?= !empty($o['vessel_name']) ? ' · ⚓ <a href="' . url('vessel', ['id' => (int)$o['vessel_id']]) . '">' . e($o['vessel_name']) . '</a>' : '' ?><?= $o['title'] ? ' · ' . e($o['title']) : '' ?><?= $o['rfq_id'] ? ' · ' . tt('po.from_rfq_lbl') . ' <a href="' . url('purchase_order', ['id' => (int)$o['rfq_id']]) . '">' . e((string) scalar('SELECT po_no FROM po_orders WHERE id = ?', [(int)$o['rfq_id']])) . '</a>' : '' ?></p><?php endif; ?></div>
  <div class="btn-row">
    <?php if ($o): ?><a class="btn btn--ghost btn--sm" href="<?= url('purchase_order', ['id' => $id, 'format' => 'pdf']) ?>" target="_blank">PDF</a><?php endif; ?>
    <?php if ($o && $admin && function_exists('po_copy') && !$itOnly): /* R97-387 */ ?><form method="post" action="<?= $self ?>" data-lock data-confirm="<?= e(t('po.copy_q', ['no' => $o['po_no']])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="po_copy"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn--ghost btn--sm" type="submit" title="<?= tt('po.copy_hint') ?>">⧉ <?= tt('po.copy_btn') ?></button></form><?php endif; ?>
    <?php if ($o && function_exists('po_amend_can') && po_amend_can($o)): ?><form method="post" action="<?= $self ?>" data-lock data-confirm="<?= e(t('po.am_start_q')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="po_amend_start"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn--gold btn--sm" type="submit">✎ <?= tt('po.am_btn') ?></button></form><?php endif; ?>
    <?php if ($o && function_exists('em_card_html') && $admin && in_array($o['status'], ['draft', 'sent', 'quoted', 'confirmed', 'partial'], true)): ?><button class="btn btn--gold btn--sm" type="button" data-open-email>✉ <?= tt('em.send') ?></button><?php endif; ?>
    <?php if ($o && $admin && in_array($o['status'], ['draft'], true) && !$rfo): ?><form method="post" action="<?= $self ?>" data-lock data-confirm="<?= e(t($isRfq ? 'po.send_rfq_q' : 'po.send_po_q')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="po_send"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn--gold btn--sm" type="submit"<?= $lines ? '' : ' disabled' ?>>➤ <?= tt('po.mark_sent') ?></button></form><?php endif; ?>
    <?php if ($o && $admin && $isRfq && $o['status'] === 'quoted' && !$rfo): ?><form method="post" action="<?= $self ?>" data-lock data-confirm="<?= e(t('po.award_q')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="po_award"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn--gold btn--sm" type="submit">🏆 <?= tt('po.award') ?></button></form><?php endif; ?>
    <?php if ($o && $admin && in_array($o['status'], ['received', 'partial', 'confirmed', 'sent'], true) && !$isRfq && !$amend): ?><form method="post" action="<?= $self ?>" data-lock data-confirm="<?= e(t('po.close_q')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="po_close"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn--ghost btn--sm" type="submit">✓ <?= tt('po.close') ?></button></form><?php endif; ?>
    <?php if ($o && $admin && !in_array($o['status'], ['received', 'closed', 'cancelled'], true) && !$amend): ?><form method="post" action="<?= $self ?>" data-lock data-prompt="<?= e(t('po.cancel_q')) ?>" data-prompt-field="note"><?= csrf_field() ?><input type="hidden" name="action" value="po_cancel"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="note" value=""><button class="btn btn--ghost btn--sm" type="submit">✕ <?= tt('po.cancel') ?></button></form><?php endif; ?>
    <?php if ($o && $admin && $o['status'] === 'cancelled' && function_exists('po_restore')): /* R97-142 */ ?><form method="post" action="<?= $self ?>" data-lock data-prompt="<?= e(t('po.restore_q', ['s' => t('po.s_' . po_restore_state($o))])) ?>" data-prompt-field="note"><?= csrf_field() ?><input type="hidden" name="action" value="po_restore"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="note" value=""><button class="btn btn--gold btn--sm" type="submit">↺ <?= tt('po.restore') ?></button></form><?php endif; ?>
    <?php if ($o && function_exists('po_delete_block') && po_delete_block($o) === null): ?><form method="post" action="<?= $self ?>" data-lock data-prompt="<?= e(t('po.delete_q', ['no' => $o['po_no']])) ?>" data-prompt-field="note"><?= csrf_field() ?><input type="hidden" name="action" value="po_delete"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="note" value=""><button class="btn btn--ghost btn--sm" type="submit" style="color:#9B2C2C;">🗑 <?= tt('btn.delete') ?></button></form><?php elseif ($o && $admin && function_exists('po_delete_block') && in_array($o['status'], ['draft', 'cancelled'], true)): ?><span class="hint" title="<?= e((string)po_delete_block($o)) ?>">🗑 <?= e((string)po_delete_block($o)) ?></span><?php endif; ?>
  </div>
</div>
<?php if ($amend): /* R97-387: the amendment that is open */ $amPay = po_pay_state($id); $amMust = (bool)$amPay['approved'] || $amPay['paid_any']; $amL = fn(array $x) => implode(', ', array_column($x, 'req_no')); ?>
<div class="card card--tight" id="po-amend" style="margin-bottom:12px;border-left:4px solid #C9A227;">
  <b>✎ <?= e(t('po.am_banner', ['who' => (string)$o['amend_name'], 'at' => strip_tags((string) fmt_datetime($o['amend_at']))])) ?></b>
  <p class="hint" style="margin:6px 0;"><?= tt('po.am_rules') ?></p>
  <?php if ($amPay['approved']): ?><div class="flash flash--warn" style="margin:6px 0;"><?= e(t('po.am_w_approved', ['l' => $amL($amPay['approved'])])) ?></div><?php elseif ($amPay['open']): ?><div class="flash flash--warn" style="margin:6px 0;"><?= e(t('po.am_w_open', ['l' => $amL($amPay['open'])])) ?></div><?php elseif ($amPay['paid_any']): ?><div class="flash flash--warn" style="margin:6px 0;"><?= tt('po.am_w_paid') ?></div><?php endif; ?>
  <form method="post" action="<?= $self ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="po_amend_finish"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="field"><label><?= tt('po.am_reason') ?><?= $amMust ? ' *' : '' ?></label><input name="reason" maxlength="400"<?= $amMust ? ' required minlength="5"' : '' ?> placeholder="<?= tt('po.am_reason_ph') ?>"></div>
    <div class="btn-row" style="margin-top:8px;"><button class="btn btn--gold btn--sm" type="submit">✓ <?= tt('po.am_finish') ?></button><button class="btn btn--ghost btn--sm" type="submit" form="po-am-discard" formnovalidate>↺ <?= tt('po.am_discard') ?></button></div>
  </form>
  <form method="post" action="<?= $self ?>" id="po-am-discard" data-lock data-confirm="<?= e(t('po.am_discard_q')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="po_amend_discard"><input type="hidden" name="id" value="<?= $id ?>"></form>
</div>
<?php endif; ?>
<?php if ($o && function_exists('po_purge_can') && po_purge_can() && !$isRfq && po_delete_block($o) !== null): /* R97-244: the order with its receipts, invoices and payments */
  $pg = po_purge_plan($o); $pgM = fn($a, $c) => function_exists('si_money') ? si_money((float)$a, (string)$c) : number_format((float)$a, 2) . ' ' . $c; ?>
<details class="card card--tight" id="po-purge" style="margin-bottom:12px;border-left:4px solid #9B2C2C;"<?= ($_GET['purge'] ?? '') === '1' ? ' open' : '' ?>>
  <summary style="cursor:pointer;color:#9B2C2C;font-weight:600;">🗑 <?= tt('po.pg_btn') ?></summary>
  <p class="hint" style="margin:8px 0;"><?= tt('po.pg_intro') ?></p>
  <div class="table-scroll"><table class="tbl tbl--compact"><tbody>
    <tr><th style="width:190px;"><?= tt('po.pg_receipts') ?> <span class="count"><?= count($pg['receipts']) ?></span></th><td><?= $pg['receipts'] ? e(implode(' · ', array_map(fn($r) => $r['receipt_no'] . ' (' . fmt_date($r['received_at']) . ')', $pg['receipts']))) : '<span class="hint">' . tt('po.pg_none') . '</span>' ?></td></tr>
    <tr><th><?= tt('po.pg_invoices') ?> <span class="count"><?= count($pg['invoices']) ?></span></th><td><?= $pg['invoices'] ? e(implode(' · ', array_map(fn($i) => $i['si_no'] . ' ' . trim((string)$i['inv_no'] . ' ' . (string)$i['proforma_no']) . ' — ' . $pgM($i['gross'], $i['currency']), $pg['invoices']))) : '<span class="hint">' . tt('po.pg_none') . '</span>' ?></td></tr>
    <tr><th><?= tt('po.pg_payments') ?> <span class="count"><?= count($pg['payments']) ?></span></th><td><?= $pg['payments'] ? e(implode(' · ', array_map(fn($p) => fmt_date($p['pay_date']) . ' ' . $pgM($p['amount'], $p['currency']) . ' (' . $p['si_no'] . ')', $pg['payments']))) : '<span class="hint">' . tt('po.pg_none') . '</span>' ?></td></tr>
    <tr><th><?= tt('po.pg_requests') ?> <span class="count"><?= count($pg['requests']) ?></span></th><td><?= $pg['requests'] ? e(implode(' · ', array_map(fn($r) => $r['req_no'] . ' ' . $pgM($r['amount'], $r['currency']) . ' — ' . t((int)$r['mixed'] ? 'po.pg_req_mixed' : 'po.pg_req_gone'), $pg['requests']))) : '<span class="hint">' . tt('po.pg_none') . '</span>' ?></td></tr>
    <tr><th><?= tt('po.pg_other') ?></th><td><?= e(t('po.pg_other_v', ['c' => (int)$pg['costs'], 'k' => (int)$pg['checks']])) ?></td></tr>
  </tbody></table></div>
  <?php if ($pg['blocks']): ?>
  <div class="flash flash--bad" style="margin:10px 0 0;"><b><?= tt('po.pg_blocked') ?></b><ul style="margin:6px 0 0 18px;"><?php foreach ($pg['blocks'] as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul></div>
  <?php else: ?>
  <form method="post" action="<?= $self ?>" data-lock data-confirm="<?= e(t('po.pg_q')) ?>" class="form-grid" style="margin-top:10px;" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="po_purge"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="field"><label><?= tt('po.pg_type_label') ?> — <span class="mono"><?= e($o['po_no']) ?></span></label><input name="po_no" required maxlength="40" autocomplete="off"></div>
    <div class="field"><label><?= tt('po.pg_reason') ?></label><input name="reason" required minlength="5" maxlength="250"></div>
    <?php if (!empty($u['totp_enabled'])): ?><div class="field"><label><?= tt('po.pg_totp_label') ?></label><input name="totp" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" style="max-width:140px;"></div><?php endif; ?>
    <div class="field" style="align-self:end;"><button class="btn btn--sm" type="submit" style="background:#9B2C2C;border-color:#9B2C2C;color:#fff;">🗑 <?= tt('po.pg_go') ?></button></div>
  </form>
  <?php endif; ?>
</details>
<?php endif; ?>
<?php if ($o && function_exists('po_flow') && function_exists('hrf_html')): /* R97-132: where this order stands */ ?>
<div class="card card--tight" id="po-flow" style="margin-bottom:12px;"><?= hrf_html(po_flow($o)) ?></div>
<?= function_exists('drv_po_block') ? drv_po_block($o) : '' ?>
<?php endif; ?>

<?php if ($o && $priced && !($rfo && $o['status'] !== 'awarded')): ?>
<?php $payAll = $r4 && !$isRfq; $lgT = (float)($o['logistics_total'] ?? 0);   /* R97-069: parts + logistics = what the order costs to pay in full */ ?>
<div class="kpi kpi--<?= $payAll ? 5 : 4 ?>" style="margin-bottom:10px;">
  <div class="stat gold"><b><?= e($m((float)$o['subtotal'])) ?></b><?= tt('po.net') ?><span class="s"><?= (float)$o['vat_pct'] > 0 ? e(t('po.vat_line', ['p' => rtrim(rtrim(number_format((float)$o['vat_pct'], 2, '.', ''), '0'), '.'), 'v' => $m((float)$o['vat_total'])])) : tt('po.no_vat') ?></span></div>
  <div class="stat"><b><?= e($m((float)$o['gross_total'])) ?></b><?= tt('po.gross') ?><span class="s"><?= $o['terms_days'] !== null ? e(t('po.terms_days_v', ['n' => (int)$o['terms_days']])) . ((float)$o['advance_pct'] > 0 ? ' · ' . e(t('po.advance_v', ['p' => rtrim(rtrim(number_format((float)$o['advance_pct'], 2, '.', ''), '0'), '.')])) : '') : tt('po.terms_none') ?></span></div>
  <?php if ($payAll): ?><div class="stat green"><b><?= e($m((float)$o['gross_total'] + $lgT)) ?></b><?= tt('po.pay_total') ?><span class="s"><?= $lgT != 0.0 ? e(t('po.pay_total_s', ['g' => $m((float)$o['gross_total']), 'l' => $m($lgT)])) : '<a href="#costs">' . tt('po.pay_total_none') . '</a>' ?></span></div><?php endif; ?>
  <div class="stat<?= $late ? ' red' : '' ?>"><b><?= fmt_date($expected) ?></b><?= $r4 && $o['expected_date'] && $o['expected_date'] !== $o['delivery_date'] ? tt('po.expected') : tt('po.delivery') ?><span class="s"><?= e($o['incoterms'] ?: '') ?><?= $o['warehouse'] ? ' · ' . e($o['warehouse']) : '' ?><?= $r4 && (float)$o['logistics_total'] > 0 ? ' · ' . e(t('po.landed', ['v' => $m((float)$o['subtotal'] + (float)$o['logistics_total'])])) : '' ?></span></div>
  <div class="stat"><b><?= count(array_filter($lines, fn($l) => $l['status'] !== 'cancelled')) ?></b><?= tt('prq.lines') ?><span class="s"><?= $isRfq ? tt('po.rfq_lines_hint') : e(t('po.received_n', ['n' => count(array_filter($lines, fn($l) => $l['status'] === 'received'))])) ?></span></div>
</div>
<?php endif; ?>

<div class="grid grid-2">
<div class="card">
  <h2><?= tt('po.header') ?></h2>
  <?php if ($edit): ?>
  <form method="post" action="<?= $self ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="po_save"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="kind" value="<?= $kind ?>">
    <div class="form-grid">
      <div class="field field--full"><label><?= tt('po.supplier') ?> *</label><select name="supplier_id" id="po-sup" required<?= $o && $o['status'] !== 'draft' ? ' disabled' : '' ?>><option value=""><?= tt('flt.any') ?></option><?php $supDup = function_exists('sup_same_names') ? sup_same_names() : []; $apOn = function_exists('sup_approval'); $apStrict = $apOn && sup_po_strict() && !$isRfq; $grp = ['a' => [], 'o' => [], 'b' => []]; foreach ($sups as $s) { $ap = $apOn ? sup_approval((int)$s['id'])[0] : 'none'; $grp[in_array($ap, ['approved', 'conditional'], true) ? 'a' : ($ap === 'blocked' ? 'b' : 'o')][] = $s + ['_ap' => $ap]; }
        foreach ([['a', 'qh.og_approved'], ['o', 'qh.og_other'], ['b', 'qh.og_blocked']] as [$gk, $gl]): if (!$grp[$gk]) continue; if ($apOn): ?><optgroup label="<?= tt($gl) ?>"><?php endif; foreach ($grp[$gk] as $s): $off = !$isRfq && ($gk === 'b' || ($apStrict && $gk === 'o')) && (int)$s['id'] !== (int)$preSup; ?><option value="<?= (int)$s['id'] ?>" data-cur="<?= e($s['sup_currency'] ?: '') ?>" data-inc="<?= e($s['incoterms'] ?: '') ?>" data-terms="<?= e((string)($s['terms_days'] ?? '')) ?>" data-adv="<?= e((string)($s['advance_pct'] ?? '')) ?>" data-email="<?= e($s['email'] ?: '') ?>"<?= $sel($s['id'], $preSup) ?><?= $off ? ' disabled' : '' ?><?= isset($supDup[sup_name_key((string)$s['name'])]) ? ' data-dup="1"' : '' ?>><?= e((function_exists('sup_opt_label') ? sup_opt_label($s) : $s['name']) . ($s['_ap'] === 'conditional' ? ' — ' . t('qh.ap_conditional') : '')) ?></option><?php endforeach; if ($apOn): ?></optgroup><?php endif; endforeach; ?></select><span class="hint"><?= tt('po.sup_vat_hint') ?></span><div class="flash flash--warn is-hidden" id="po-sup-dup" style="margin:6px 0 0;">⚠ <?= tt('po.sup_dup') ?></div><?php if ($apOn && !$isRfq): ?><span class="hint"><?= tt($apStrict ? 'qh.po_hint_strict' : 'qh.po_hint') ?></span><?php endif; ?></div>
      <?php if (function_exists('po_purpose_has') && po_purpose_has()): $curPu = (string)($o['purpose'] ?? (in_array($_GET['purpose'] ?? '', PO_PURPOSE, true) ? $_GET['purpose'] : 'project')); ?><div class="field field--full"><label><?= tt('po.purpose') ?> *</label><select name="purpose" id="po-purpose" data-nosearch<?= $lockHead ? ' disabled' : '' ?>><?php foreach (PO_PURPOSE as $pu): ?><option value="<?= $pu ?>"<?= $sel($pu, $curPu) ?>><?= tt('po.pu_' . $pu) ?> — <?= tt('po.pu_' . $pu . '_h') ?></option><?php endforeach; ?></select></div><?php endif; ?>
      <?php if ($typeOn): $curTy = $o ? ($svc ? 'service' : 'goods') : (($_GET['type'] ?? '') === 'service' ? 'service' : 'goods'); /* R97-387 */ ?><div class="field"><label><?= tt('po.ty_label') ?></label><select name="order_type" id="po-type" data-nosearch<?= $lockHead ? ' disabled' : '' ?>><?php foreach (PO_TYPES as $ty): ?><option value="<?= $ty ?>"<?= $sel($ty, $curTy) ?>><?= tt('po.ty_' . $ty) ?></option><?php endforeach; ?></select></div>
      <div class="field<?= $curTy === 'service' ? '' : ' is-hidden' ?>" id="po-svc-f"><label><?= tt('po.svc_kind') ?></label><select name="service_kind" data-nosearch<?= $lockHead ? ' disabled' : '' ?>><option value="">—</option><?php foreach (PO_SVC_KINDS as $sk): ?><option value="<?= $sk ?>"<?= $sel($sk, $o['service_kind'] ?? '') ?>><?= tt('po.svc_' . $sk) ?></option><?php endforeach; ?></select></div><?php endif; ?>
      <div class="field"><label><?= tt('prq.project') ?></label><select name="project_id" id="prq-p"<?= $lockHead ? ' disabled' : '' ?>><option value="">—</option><?php foreach ($projects as $p): ?><option value="<?= (int)$p['id'] ?>"<?= $sel($p['id'], $preP) ?>><?= e(($p['project_code'] ?: '') . ' · ' . $p['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('prq.subproject') ?></label><select name="subproject_id" id="prq-s"<?= $lockHead ? ' disabled' : '' ?>><option value="">—</option><?php foreach ($subs as $s): ?><option value="<?= (int)$s['id'] ?>" data-p="<?= (int)$s['project_id'] ?>"<?= $sel($s['id'], $preS) ?>><?= e(($s['code'] ?: '') . ' · ' . $s['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field field--full"><label><?= tt('prq.r_title') ?></label><input name="title" maxlength="160" value="<?= e($o['title'] ?? '') ?>" placeholder="<?= tt('po.title_ph') ?>"></div>
      <div class="field"><label><?= tt('po.currency') ?></label><input name="currency" id="po-cur" maxlength="3" value="<?= e($o['currency'] ?? 'EUR') ?>" pattern="[A-Z]{3}"<?= $lockHead ? ' readonly' : '' ?>></div>
      <div class="field"><label><?= tt('po.vat') ?> %</label><input name="vat_pct" type="number" step="0.01" min="0" max="30" value="<?= e((string)($o['vat_pct'] ?? '0')) ?>"></div>
      <div class="field"><label><?= tt('po.incoterms') ?></label><select name="incoterms" id="po-inc"><option value="">—</option><?php foreach (PO_INCOTERMS as $i): ?><option value="<?= $i ?>"<?= $sel($i, $o['incoterms'] ?? '') ?>><?= $i ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('po.ship_to') ?></label><select name="warehouse_id"><?php foreach ($whs as $w): ?><option value="<?= (int)$w['id'] ?>"<?= $sel($w['id'], $o['warehouse_id'] ?? stk_default_wh()) ?>><?= e($w['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('po.terms') ?> (<?= tt('po.days') ?>)</label><input name="terms_days" id="po-terms" type="number" min="0" max="365" value="<?= e((string)($o['terms_days'] ?? '')) ?>"></div>
      <div class="field"><label><?= tt('po.advance') ?> %</label><input name="advance_pct" id="po-adv" type="number" step="0.01" min="0" max="100" value="<?= e((string)($o['advance_pct'] ?? '')) ?>"></div>
      <div class="field"><label><?= $isRfq ? tt('po.quote_by') : tt('po.delivery') ?></label><input name="delivery_date" type="date" value="<?= e($o['delivery_date'] ?? '') ?>"></div>
      <div class="field"><label><?= tt('po.supplier_ref') ?></label><input name="supplier_ref" maxlength="80" value="<?= e($o['supplier_ref'] ?? '') ?>"></div>
      <div class="field"><label><?= tt('po.contact') ?></label><input name="supplier_contact" maxlength="120" value="<?= e($o['supplier_contact'] ?? '') ?>"></div>
      <div class="field"><label><?= tt('po.email') ?></label><input name="supplier_email" id="po-email" type="email" maxlength="190" value="<?= e($o['supplier_email'] ?? '') ?>"></div>
      <div class="field field--full"><label><?= tt('po.note_supplier') ?></label><textarea name="note" rows="2"><?= e($o['note'] ?? '') ?></textarea></div>
      <div class="field field--full"><label><?= tt('po.note_internal') ?></label><textarea name="internal_note" rows="2"><?= e($o['internal_note'] ?? '') ?></textarea></div>
    </div>
    <div class="btn-row"><button class="btn btn--sm" type="submit"><?= $o ? tt('prq.save') : tt('po.create') ?></button><?php if (!$o): ?><span class="hint"><?= tt('po.create_hint') ?></span><?php endif; ?></div>
  </form>
  <script nonce="<?= csp_nonce() ?>">(function(){var p=document.getElementById('prq-p'),s=document.getElementById('prq-s');function f(){var v=p.value;Array.prototype.forEach.call(s.options,function(o){if(!o.value)return;var on=!v||o.getAttribute('data-p')===v;o.hidden=!on;o.disabled=!on;});if(s.selectedOptions[0]&&s.selectedOptions[0].disabled)s.value='';}p.addEventListener('change',f);f();
  var sup=document.getElementById('po-sup');if(sup&&!<?= $o ? 'true' : 'false' ?>){sup.addEventListener('change',function(){var o=sup.selectedOptions[0];if(!o||!o.value)return;var g=function(id,v){var el=document.getElementById(id);if(el&&v)el.value=v;};g('po-cur',o.dataset.cur);g('po-inc',o.dataset.inc);g('po-terms',o.dataset.terms);g('po-adv',o.dataset.adv);g('po-email',o.dataset.email);});}
  var dup=document.getElementById('po-sup-dup');function dd(){var o=sup&&sup.selectedOptions[0];if(dup)dup.classList.toggle('is-hidden',!(o&&o.value&&o.dataset.dup));}if(sup){sup.addEventListener('change',dd);dd();}
  var ty=document.getElementById('po-type'),sf=document.getElementById('po-svc-f');if(ty&&sf)ty.addEventListener('change',function(){sf.classList.toggle('is-hidden',ty.value!=='service');});})();</script>
  <?php else: ?>
  <div class="kv-grid">
    <div class="kv"><span><?= tt('po.currency') ?></span><b><?= e($o['currency']) ?><?= (float)$o['vat_pct'] > 0 ? ' · ' . tt('po.vat') . ' ' . e(rtrim(rtrim(number_format((float)$o['vat_pct'], 2, '.', ''), '0'), '.')) . '%' : '' ?></b></div><div class="kv"><span><?= tt('po.incoterms') ?></span><b><?= e($o['incoterms'] ?: '—') ?></b></div>
    <?php if (function_exists('po_vat_can') && po_vat_can($o)): ?><form method="post" action="<?= $self ?>" data-lock class="kv" style="align-items:center;"><?= csrf_field() ?><input type="hidden" name="action" value="po_vat"><input type="hidden" name="id" value="<?= $id ?>"><span><?= tt('po.vat') ?> %</span><b style="display:flex;gap:6px;align-items:center;"><input name="vat_pct" type="number" step="0.01" min="0" max="30" value="<?= e(rtrim(rtrim(number_format((float)$o['vat_pct'], 2, '.', ''), '0'), '.')) ?>" style="width:80px;" aria-label="<?= tt('po.vat') ?> %"><button class="btn btn--ghost btn--sm" type="submit"><?= tt('po.vat_set') ?></button></b></form><?php endif; ?>
    <div class="kv"><span><?= tt('po.terms') ?></span><b><?= $o['terms_days'] !== null ? e(t('po.terms_days_v', ['n' => (int)$o['terms_days']])) : '—' ?><?= (float)$o['advance_pct'] > 0 ? ' · ' . e(t('po.advance_v', ['p' => rtrim(rtrim(number_format((float)$o['advance_pct'], 2, '.', ''), '0'), '.')])) : '' ?></b></div><div class="kv"><span><?= tt('po.ship_to') ?></span><b><?= e($o['warehouse'] ?: '—') ?></b></div>
    <div class="kv"><span><?= tt('po.contact') ?></span><b><?= e($o['supplier_contact'] ?: '—') ?><?= $o['supplier_email'] ? ' · ' . e($o['supplier_email']) : '' ?></b></div><div class="kv"><span><?= tt('po.supplier_ref') ?></span><b><?= e($o['supplier_ref'] ?: '—') ?></b></div>
    <div class="kv"><span><?= tt('po.sent') ?></span><b><?= fmt_datetime($o['sent_at']) ?><?= $o['sent_to'] ? '<br><small class="hint">' . e($o['sent_to']) . '</small>' : '' ?></b></div><div class="kv"><span><?= tt('po.confirmed') ?></span><b><?= fmt_datetime($o['confirmed_at']) ?></b></div>
    <?php if ($o['note']): ?><div class="kv kv--full"><span><?= tt('po.note_supplier') ?></span><b style="white-space:pre-wrap;font-weight:400;"><?= e($o['note']) ?></b></div><?php endif; ?>
    <?php if ($o['internal_note']): ?><div class="kv kv--full"><span><?= tt('po.note_internal') ?></span><b style="white-space:pre-wrap;font-weight:400;"><?= e($o['internal_note']) ?></b></div><?php endif; ?>
  </div>
  <?php if ($admin && $o['status'] === 'sent' && !$isRfq): ?>
  <h3 style="margin-top:12px;"><?= tt('po.confirm_title') ?></h3>
  <form method="post" action="<?= $self ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="po_confirm"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="form-grid"><div class="field"><label><?= tt('po.supplier_ref') ?></label><input name="supplier_ref" maxlength="80" value="<?= e($o['supplier_ref'] ?? '') ?>"></div><div class="field"><label><?= tt('po.delivery') ?></label><input name="delivery_date" type="date" value="<?= e($o['delivery_date'] ?? '') ?>"></div><div class="field field--full"><label><?= tt('prq.note') ?></label><input name="note" maxlength="400"></div></div>
    <?php if ($r4): ?><p class="hint" style="margin:6px 0 2px;"><?= tt('po.promised_hint') ?></p><div class="form-grid"><?php foreach ($lines as $l): if ($l['status'] === 'cancelled') continue; ?><div class="field"><label>#<?= (int)$l['seq'] ?> · <?= e(mb_substr($l['description'], 0, 28)) ?></label><input name="promised[<?= (int)$l['id'] ?>]" type="date" value="<?= e($l['promised_date'] ?? po_line_expected($o, $l) ?? '') ?>"></div><?php endforeach; ?></div><?php endif; ?>
    <div class="btn-row"><button class="btn btn--sm" type="submit">✓ <?= tt('po.confirm') ?></button></div>
  </form>
  <?php endif; ?>
  <?php endif; ?>
</div>

<div class="card" id="send">
  <?php if ($o && function_exists('em_card_html') && $admin && in_array($o['status'], ['draft', 'sent', 'quoted', 'confirmed', 'partial'], true)): ?>
    <h2><?= tt('po.send_title') ?></h2>
    <p class="hint"><?= $o['status'] === 'draft' ? tt('po.send_hint_draft') : tt('po.send_hint') ?></p>
    <?php $emKinds = $isRfq ? ['rfq' => t('et.k_rfq')] : (in_array($o['status'], ['confirmed', 'partial'], true) ? ['po_chase' => t('et.k_po_chase'), 'po' => t('et.k_po')] : ['po' => t('et.k_po')]); if ($ncrs) $emKinds['ncr'] = t('et.k_ncr');   // R84-001: procurement templates
    if ($rfo && $rsSel): ?><p class="hint" style="margin-top:-6px;"><?= tt('rfo.card_to') ?> <b><?= e($rsSel['supplier']) ?></b> · <?= implode(' · ', array_map(fn($r) => (int)$r['id'] === (int)$rsSel['id'] ? '' : '<a href="' . url('purchase_order', ['id' => $id, 'sup' => (int)$r['id']]) . '#send">' . e($r['supplier']) . '</a>', array_filter($rsAll, fn($r) => (int)$r['id'] !== (int)$rsSel['id']))) ?></p><?php endif;
    ?><?= em_card_html(['kind' => array_key_first($emKinds), 'kinds' => $emKinds, 'company_id' => (int)$oSel['supplier_id'], 'ctx' => ['no' => $o['po_no'], 'title' => (string)($o['title'] ?: ''), 'vessel' => '', 'customer' => (string)$oSel['supplier'], 'project' => (string)($o['project_code'] ?? ''), 'doc' => t($isRfq ? 'em.w_rfq' : 'em.w_po', ['no' => $o['po_no']]), 'project_id' => (int)($o['project_id'] ?? 0)], 'people' => po_people($oSel), 'atts' => [['po:' . $id . ($rfo && $rsSel ? ':' . (int)$rsSel['supplier_id'] : ''), $o['po_no'] . '.pdf']], 'back' => $self, 'hidden' => '<input type="hidden" name="po_id" value="' . $id . '">' . ($rfo && $rsSel ? '<input type="hidden" name="rfq_sup" value="' . (int)$rsSel['supplier_id'] . '">' : '')]) ?>
  <?php else: ?>
    <h2><?= tt('prq.flow') ?></h2>
    <p class="hint"><?= $isRfq ? tt('po.flow_rfq') : tt('po.flow_po') ?></p>
  <?php endif; ?>
</div>
</div>

<?php if ($o): ?>
<?php $pricing = $o && !$rfo && function_exists('po_prices_can') && po_prices_can($o); $inplace = $o && function_exists('po_inplace_can') && po_inplace_can($o); $aiCan = $o && function_exists('po_ai_can') && po_ai_can($o); $aiP = $o ? ($_SESSION['po_ai'][$id] ?? null) : null; if ($aiP && !$aiCan) $aiP = null;   /* R97-128 */
  $aiHint = function (int $lid) use ($aiP): string { $x = $aiP['lines'][$lid] ?? null; if (!$x) return ''; return '<br><small style="color:#8a6d00;" title="' . e((string)$x['found']) . '">✨ ' . e(t('po.ai_line', ['c' => (int)$x['conf']])) . ((string)$x['found'] !== '' ? ' · ' . e(mb_strimwidth((string)$x['found'], 0, 60, '…')) : '') . '</small>'; };
  $aiSt = fn(int $lid) => isset($aiP['lines'][$lid]) ? 'border:2px solid #C9A227;background:#FBF4DC;' : ''; ?>
<div class="card" id="lines">
  <div class="page-head" style="margin-bottom:6px;"><div><h2 style="margin:0;"><?= tt('prq.lines') ?> <span class="hint" style="font-weight:400;">(<?= count($lines) ?>)</span></h2></div>
    <?php if ($edit && $o['status'] === 'draft'): $tb = po_to_buy($o['subproject_id'] ? ['subproject_id' => (int)$o['subproject_id']] : ($o['project_id'] ? ['project_id' => (int)$o['project_id']] : [])); $have = array_filter(array_column($lines, 'pr_line_id')); $tb = array_filter($tb, fn($r) => !in_array((int)$r['id'], array_map('intval', $have), true)); if ($tb): ?>
    <form method="post" action="<?= $self ?>" data-lock class="btn-row"><?= csrf_field() ?><input type="hidden" name="action" value="po_pull"><input type="hidden" name="id" value="<?= $id ?>"><span class="hint" title="<?= tt('po.pull_hint') ?>"><?= tt('po.pull_label') ?></span><select name="pr_line_id" title="<?= tt('po.pull_hint') ?>"><?php foreach ($tb as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['pr_no'] . ' #' . $r['seq'] . ' · ' . mb_substr($r['description'], 0, 50) . ' × ' . stk_qty((float)$r['open_qty'])) ?></option><?php endforeach; ?></select><button class="btn btn--ghost btn--sm" type="submit" title="<?= tt('po.pull_hint') ?>">＋ <?= tt('po.pull_line') ?></button></form>
    <?php endif; endif; ?></div>
  <?php if ($isRfq && $admin && in_array($o['status'], ['sent', 'quoted'], true) && !$rfo): ?><form method="post" action="<?= $self ?>" data-lock id="quote-form"><?= csrf_field() ?><input type="hidden" name="action" value="po_quote"><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
  <?php if ($aiP): $aiLow = count(array_filter($aiP['lines'], fn($x) => $x['conf'] < 70)); ?><div class="flash flash--warn" style="margin-bottom:8px;"><b>✨ <?= e(t('po.ai_banner', ['n' => count($aiP['lines']), 'm' => (int)$aiP['total'], 'f' => (string)$aiP['file']])) ?></b> <?= tt($isRfq ? 'po.ai_banner_rfq' : 'po.ai_banner_po') ?>
    <?= $aiLow ? '<br>' . e(t('po.ai_low', ['n' => $aiLow])) : '' ?><?= $aiP['currency'] !== '' && $aiP['currency'] !== strtoupper((string)($o['currency'] ?? 'EUR')) ? '<br><b>' . e(t('po.ai_cur', ['a' => $aiP['currency'], 'b' => (string)($o['currency'] ?? 'EUR')])) . '</b>' : '' ?><?= $aiP['ref'] !== '' ? '<br>' . e(t('po.ai_ref', ['r' => $aiP['ref']])) : '' ?><?= $aiP['notes'] !== '' ? '<br>' . e($aiP['notes']) : '' ?><?= !empty($aiP['cut']) ? '<br>' . tt('po.ai_cut') : '' ?>
    <br><button class="btn btn--ghost btn--sm" type="submit" form="po-ai-clear" style="margin-top:6px;"><?= tt('po.ai_discard') ?></button></div><?php endif; ?>
  <?php $delForms = []; ?><div class="table-scroll"><table class="tbl tbl--wrap">
    <thead><tr><th>#</th><th><?= tt('prq.item') ?></th><th><?= tt('prq.desc') ?></th><th class="num"><?= tt('prq.qty') ?></th><?php if ($showPrice): ?><th class="num"><?= tt('po.unit_price') ?></th><th class="num"><?= tt('po.disc') ?></th><th class="num"><?= tt('po.line_total') ?></th><?php endif; ?><th><?= tt('po.lead') ?></th><th><?= tt('prq.need') ?></th><?php if (!$isRfq): ?><th><?= tt('po.expected') ?></th><th class="num"><?= tt('po.received') ?></th><?php endif; ?><th><?= tt('prq.status') ?></th><th></th></tr></thead>
    <tbody>
    <?php if (!$lines): ?><tr><td colspan="13" class="hint"><?= tt('po.no_lines') ?></td></tr><?php endif; ?>
    <?php foreach ($lines as $l): $quoting = $isRfq && !$rfo && $admin && in_array($o['status'], ['sent', 'quoted'], true) && $l['status'] !== 'cancelled'; ?>
      <tr<?= $l['status'] === 'cancelled' ? ' style="opacity:.5"' : '' ?>>
        <td><?= (int)$l['seq'] ?></td>
        <td><?php if ($l['item_id']): ?><a href="<?= url('inventory_item', ['id' => (int)$l['item_id']]) ?>" style="font-family:var(--mono);"><?= e($l['item_code']) ?></a><?php else: ?><span class="hint"><?= tt('prq.free_text') ?></span><?php endif; ?><?= $l['alt_of_code'] ? '<br><small class="hint">' . e(t('po.alt_of', ['c' => $l['alt_of_code']])) . '</small>' : '' ?><?= $l['pr_no'] ? '<br><small><a href="' . url('requisition', ['id' => (int)$l['pr_id']]) . '">' . e($l['pr_no']) . '</a></small>' : '' ?></td>
        <?php $ip_ = $inplace && $l['status'] !== 'cancelled'; if ($ip_): ?>
        <td style="min-width:230px;"><input form="po-prices" name="desc[<?= (int)$l['id'] ?>]" maxlength="255" value="<?= e($l['description']) ?>" style="width:100%;" aria-label="<?= tt('prq.desc') ?>"><?= $l['maker'] || $l['part_no'] ? '<small class="hint" style="display:block;margin:2px 0;">' . e(trim(($l['maker'] ?? '') . ' ' . ($l['part_no'] ?? ''))) . '</small>' : '' ?><input form="po-prices" name="note[<?= (int)$l['id'] ?>]" maxlength="255" value="<?= e((string)$l['note']) ?>" placeholder="<?= tt('prq.note') ?>" style="width:100%;font-size:12px;margin-top:2px;" aria-label="<?= tt('prq.note') ?>"></td>
        <td class="num" style="white-space:nowrap;"><input form="po-prices" name="qty[<?= (int)$l['id'] ?>]" inputmode="decimal" autocomplete="off" value="<?= e(rtrim(rtrim(number_format((float)$l['qty'], 3, '.', ''), '0'), '.')) ?>" style="width:5em;text-align:right;" aria-label="<?= tt('prq.qty') ?>"> <?= e($l['unit']) ?></td>
        <?php else: ?>
        <td><?= e($l['description']) ?><?= $l['maker'] || $l['part_no'] ? '<br><small class="hint">' . e(trim(($l['maker'] ?? '') . ' ' . ($l['part_no'] ?? ''))) . '</small>' : '' ?><?= $l['note'] ? '<br><small class="hint">' . e($l['note']) . '</small>' : '' ?></td>
        <td class="num"><?= stk_qty((float)$l['qty']) ?> <?= e($l['unit']) ?></td>
        <?php endif; ?>
        <?php if ($showPrice): ?>
        <td class="num"><?php $lid_ = (int)$l['id']; $ax_ = $aiP['lines'][$lid_] ?? null; $pv_ = $ax_ ? (string)(float)$ax_['price'] : ($l['unit_price'] !== null ? (string)(float)$l['unit_price'] : ''); if ($quoting): ?><input name="price[<?= $lid_ ?>]" type="number" step="0.0001" min="0" value="<?= e($pv_) ?>" style="width:7em;<?= $aiSt($lid_) ?>"><?= $aiHint($lid_) ?><?php elseif ($pricing && $l['status'] !== 'cancelled'): ?><input form="po-prices" name="price[<?= $lid_ ?>]" inputmode="decimal" autocomplete="off" value="<?= e($pv_) ?>" style="width:7.5em;text-align:right;<?= $aiSt($lid_) ?>" aria-label="<?= tt('po.unit_price') ?>"><?= $ax_ ? $aiHint($lid_) : ($l['price_origin'] ? '<br><small class="hint">' . e($l['price_origin']) . '</small>' : '') ?><?php else: ?><?= $l['unit_price'] !== null ? e(number_format((float)$l['unit_price'], 4, ',', '.')) : '—' ?><?= $l['price_origin'] ? '<br><small class="hint">' . e($l['price_origin']) . '</small>' : '' ?><?php endif; ?></td>
        <td class="num" style="white-space:nowrap;"><?php if ($pricing && $l['status'] !== 'cancelled'): $dv_ = $ax_ && $ax_['disc'] !== null ? (float)$ax_['disc'] : (float)$l['discount_pct']; ?><input form="po-prices" name="disc[<?= $lid_ ?>]" inputmode="decimal" autocomplete="off" value="<?= $dv_ > 0 ? e(rtrim(rtrim(number_format($dv_, 2, '.', ''), '0'), '.')) : '' ?>" style="width:4em;text-align:right;" aria-label="<?= tt('po.disc') ?>"> %<?php else: ?><?= (float)$l['discount_pct'] > 0 ? e(rtrim(rtrim(number_format((float)$l['discount_pct'], 2, '.', ''), '0'), '.')) . '%' : '—' ?><?php endif; ?></td>
        <td class="num"><?= $l['line_total'] !== null ? e($m((float)$l['line_total'])) : '—' ?></td>
        <?php endif; ?>
        <td style="white-space:nowrap;"><?php $axl_ = $aiP['lines'][(int)$l['id']] ?? null; $lv_ = $axl_ && $axl_['lead'] !== null ? (string)$axl_['lead'] : (string)($l['lead_days'] ?? ''); if ($quoting): ?><input name="lead[<?= (int)$l['id'] ?>]" type="number" min="0" max="999" value="<?= e($lv_) ?>" style="width:4.5em;"> <?= tt('po.days') ?><?php elseif ($ip_): ?><input form="po-prices" name="lead[<?= (int)$l['id'] ?>]" inputmode="numeric" autocomplete="off" value="<?= e($lv_) ?>" style="width:3.8em;text-align:right;" aria-label="<?= tt('po.lead') ?>"> <?= tt('po.days') ?><?php else: ?><?= $l['lead_days'] !== null ? (int)$l['lead_days'] . ' ' . tt('po.days') : '—' ?><?php endif; ?></td>
        <td><?php if ($ip_): ?><input form="po-prices" type="date" name="need[<?= (int)$l['id'] ?>]" value="<?= e((string)$l['need_date']) ?>" style="width:9.5em;" aria-label="<?= tt('prq.need') ?>"><?php else: ?><?= fmt_date($l['need_date']) ?><?php endif; ?></td>
        <?php if (!$isRfq): $lex = $r4 ? po_line_expected($o, $l) : null; $llate = $lex && in_array($l['status'], ['open', 'partial'], true) && in_array($o['status'], PO_OPEN, true) && $lex < date('Y-m-d'); ?><td<?= $llate ? ' style="color:var(--red)"' : '' ?>><?= fmt_date($lex) ?><?= $l['promised_date'] ? ' <small class="hint" title="' . tt('po.promised') . '">✓</small>' : '' ?></td><td class="num"><?= (float)$l['qty_received'] > 0 ? stk_qty((float)$l['qty_received']) . ((float)$l['qty_accepted'] < (float)$l['qty_received'] ? ' <small class="hint">(' . stk_qty((float)$l['qty_accepted']) . ' ✓)</small>' : '') : '—' ?></td><?php endif; ?>
        <td><?= pill(match ($l['status']) { 'received' => 'ok', 'partial' => 'gold', 'cancelled' => 'mute', default => 'navy' }, t('po.l_' . $l['status'])) ?></td>
        <td class="num" style="white-space:nowrap;"><?php if ($edit): ?><button class="btn btn--ghost btn--sm" type="button" data-edit-line='<?= e(json_encode(['id' => (int)$l['id'], 'item_id' => (int)$l['item_id'], 'alt_of' => (int)$l['alt_of_item_id'], 'code' => $l['item_code'], 'description' => $l['description'], 'maker' => $l['maker'], 'part_no' => $l['part_no'], 'unit' => $l['unit'], 'qty' => (float)$l['qty'], 'unit_price' => $l['unit_price'], 'discount_pct' => (float)$l['discount_pct'], 'lead_days' => $l['lead_days'], 'need_date' => $l['need_date'], 'note' => $l['note']])) ?>'>✎</button><button class="btn btn--ghost btn--sm" type="submit" form="dl<?= (int)$l['id'] ?>">🗑</button><?php $delForms[] = (int)$l['id']; endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($isRfq && $admin && in_array($o['status'], ['sent', 'quoted'], true) && !$rfo): ?>
    <div class="form-grid" style="margin-top:10px;"><div class="field"><label><?= tt('po.supplier_ref') ?></label><input name="supplier_ref" maxlength="80" value="<?= e($o['supplier_ref'] ?? '') ?>"></div><div class="field"><label><?= tt('po.delivery') ?></label><input name="delivery_date" type="date" value="<?= e($o['delivery_date'] ?? '') ?>"></div><div class="field field--full"><label><?= tt('prq.note') ?></label><input name="note" maxlength="400"></div></div>
    <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit">💾 <?= tt('po.save_quote') ?></button><span class="hint"><?= tt('po.quote_hint') ?></span></div>
  </form>
  <?php endif; ?>
  <?php if ($inplace && $lines): /* R97-128: what is typed in the table is saved together */ ?>
  <form method="post" action="<?= $self ?>#lines" id="po-prices" data-lock class="btn-row" style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="po_prices"><input type="hidden" name="id" value="<?= $id ?>">
    <button class="btn btn--gold btn--sm" type="submit">💾 <?= tt('po.lines_save') ?></button><span class="hint"><?= tt($pricing ? 'po.prices_hint' : 'po.lines_hint') ?></span></form>
  <?php endif; ?>
  <?php if ($pricing && ($estN_ = count(po_est_lines($id)))): /* R97-130 */ ?>
  <form method="post" action="<?= $self ?>#lines" data-lock class="btn-row" style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="po_prices_est"><input type="hidden" name="id" value="<?= $id ?>">
    <button class="btn btn--sm" type="submit">⤵ <?= e(t('po.est_btn', ['n' => $estN_])) ?></button><span class="hint"><?= tt('po.est_hint') ?></span></form>
  <?php endif; ?>
  <?php if ($aiCan && $lines): ?>
  <form method="post" action="<?= $self ?>#lines" enctype="multipart/form-data" data-lock class="btn-row" style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="po_prices_ai"><input type="hidden" name="id" value="<?= $id ?>">
    <b>✨ <?= tt('po.ai_title') ?></b><input type="file" name="file" accept=".pdf,.xlsx,.jpg,.jpeg,.png,.webp" required><button class="btn btn--sm" type="submit"><?= tt('po.ai_btn') ?></button></form>
  <p class="hint"><?= tt('po.ai_hint') ?></p>
  <form method="post" action="<?= $self ?>#lines" id="po-ai-clear"><?= csrf_field() ?><input type="hidden" name="action" value="po_prices_ai_clear"><input type="hidden" name="id" value="<?= $id ?>"></form>
  <?php elseif ($o && $lines && ($pricing || ($isRfq && $admin && in_array($o['status'], ['sent', 'quoted'], true))) && function_exists('ai_can') && ai_can() && !ai_can('purchase_order')): ?><p class="hint" style="margin-top:8px;">✨ <?= tt('po.ai_off') ?></p>
  <?php endif; ?>
  <?php foreach ($delForms ?? [] as $dl): /* R86-001: line deletion forms live outside the quote form (nested forms are dropped by browsers and would hijack "Save quotes") */ ?><form method="post" action="<?= $self ?>" id="dl<?= $dl ?>" data-lock data-confirm="<?= e(t('prq.del_line_q')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="po_line_del"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="line_id" value="<?= $dl ?>"></form><?php endforeach; ?>

  <?php if ($o && function_exists('line_sim_card') && !$svc) echo line_sim_card('po', $id, $self);   // R97-106 / R97-107: free-text lines → similar inventory items, new item by Procurement ?>
  <?php if ($o && function_exists('po_import_can') && po_import_can($o)): ?>
  <form method="post" action="<?= $self ?>" enctype="multipart/form-data" data-lock style="margin-top:14px;"><?= csrf_field() ?><input type="hidden" name="action" value="po_import_bom"><input type="hidden" name="id" value="<?= $id ?>">
    <h3 style="margin:0 0 6px;">📑 <?= tt('po.imp_title') ?></h3>
    <div class="btn-row"><input type="file" name="file" accept=".xlsx" required><button class="btn btn--sm" type="submit">⤒ <?= tt('po.imp_btn') ?></button><a class="btn btn--ghost btn--sm" href="<?= url('bom_template') ?>">⤓ <?= tt('bom.imp_template') ?></a></div>
    <p class="hint" style="margin:6px 0 0;"><?= tt('po.imp_hint') ?></p>
  </form>
  <?php endif; ?>
  <?php if ($edit): ?>
  <h3 id="line-form-title" style="margin-top:14px;"><?= tt('prq.add_line') ?></h3><?php if ($svc): ?><p class="hint" style="margin:0 0 6px;"><?= tt('po.svc_line_hint') ?></p><?php endif; ?>
  <form method="post" action="<?= $self ?>" id="line-form" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="po_line_save"><input type="hidden" name="order_id" value="<?= $id ?>"><input type="hidden" name="line_id" id="lf-id" value="0"><input type="hidden" name="item_id" id="lf-item" value=""><input type="hidden" name="alt_of_item_id" id="lf-altof" value="">
    <div class="form-grid">
      <div class="field field--full prq-pick"><label><?= tt('prq.item') ?> <span class="hint"><?= tt('po.item_pick_hint') ?></span></label><input id="lf-q" autocomplete="off" placeholder="<?= tt('po.item_ph') ?>"><div id="lf-list" class="prq-list is-hidden"></div><div id="lf-chosen" class="hint"></div><div id="lf-alts" class="alts is-hidden"></div></div>
      <div id="lf-new" class="field field--full is-hidden" style="background:var(--bg-soft,#F6F7F9); border:1px dashed var(--line,#D9DEE5); border-radius:8px; padding:8px 10px;"><input type="hidden" name="new_item" id="lf-newflag" value=""><b>➕ <?= tt('po.new_item') ?></b> <span class="hint"><?= tt('po.new_item_hint') ?></span>
        <div class="grid grid-2" style="margin-top:6px;"><div class="field"><label><?= tt('stk.code') ?> *</label><input name="new_code" id="lf-newcode" maxlength="60" placeholder="<?= tt('po.new_code_ph') ?>"></div><div class="field"><label><?= tt('stk.category') ?></label><select name="new_category_id" id="lf-newcat"><option value="">—</option><?php foreach (stk_categories() as $cc): ?><option value="<?= (int)$cc['id'] ?>"><?= e($cc['name']) ?></option><?php endforeach; ?></select></div></div>
        <button class="btn btn--ghost btn--sm" type="button" id="lf-newcancel">✕ <?= tt('btn.cancel') ?></button></div>
      <div class="field field--full"><label><?= tt('prq.desc') ?> *</label><input name="description" id="lf-desc" maxlength="255" required></div>
      <div class="field"><label><?= tt('stk.maker') ?></label><input name="maker" id="lf-maker" maxlength="80" list="lf-makers"><datalist id="lf-makers"><?php foreach (function_exists('sup_makers') && $o ? sup_makers((int)$o['supplier_id']) : [] as $mkr): ?><option value="<?= e($mkr['maker']) ?>"><?php endforeach; ?></datalist></div>
      <div class="field"><label><?= tt('stk.factory_code') ?> <span class="hint" id="lf-codes-h"></span></label><input name="part_no" id="lf-pn" maxlength="80" list="lf-codes"><datalist id="lf-codes"></datalist></div>
      <div class="field"><label><?= tt('prq.qty') ?> *</label><input name="qty" id="lf-qty" type="number" step="0.001" min="0.001" required></div>
      <div class="field"><label><?= tt('stk.unit') ?></label><select name="unit" id="lf-unit"><?php foreach ((function_exists('po_units') ? po_units($o) : STK_UNITS) as $un): ?><option value="<?= $un ?>"><?= $un ?></option><?php endforeach; ?></select></div>
      <?php if (!$isRfq): ?><div class="field"><label><?= tt('po.unit_price') ?> <span class="hint"><?= tt('po.price_hint') ?></span></label><input name="unit_price" id="lf-price" type="number" step="0.0001" min="0"><p class="hint" id="lf-price-h"></p></div>
      <div class="field"><label><?= tt('po.disc') ?> %</label><input name="discount_pct" id="lf-disc" type="number" step="0.01" min="0" max="100" value="0"></div><?php endif; ?>
      <div class="field"><label><?= tt('po.lead') ?> (<?= tt('po.days') ?>)</label><input name="lead_days" id="lf-lead" type="number" min="0" max="999"></div>
      <div class="field"><label><?= tt('prq.need') ?></label><input name="need_date" id="lf-need" type="date"></div>
      <div class="field field--full"><label><?= tt('prq.note') ?></label><input name="note" id="lf-note" maxlength="255"></div>
    </div>
    <div class="btn-row"><button class="btn btn--sm" type="submit" id="lf-btn"><?= tt('prq.add_line') ?></button><button class="btn btn--ghost btn--sm" type="button" id="lf-reset"><?= tt('prq.clear') ?></button></div>
  </form>
  <script nonce="<?= csp_nonce() ?>">
  (function(){
    var $=function(i){return document.getElementById(i);},q=$('lf-q'),list=$('lf-list'),ch=$('lf-chosen'),item=$('lf-item'),alt=$('lf-altof'),alts=$('lf-alts'),desc=$('lf-desc'),mk=$('lf-maker'),pn=$('lf-pn'),un=$('lf-unit'),pr=$('lf-price'),t=null,url=<?= json_encode(url('prq_items')) ?>,ALT=<?= json_encode(t('po.alts_lbl')) ?>,FREE=<?= json_encode(t('prq.free')) ?>;
    function esc(s){return String(s==null?'':s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
    var ISPO=<?= ($o['kind'] ?? '') === 'po' ? 'true' : 'false' ?>,PROP=<?= json_encode(t('po.price_prop')) ?>;
    var NEWI=<?= json_encode(t('po.new_item')) ?>,SUP=<?= (int)($o['supplier_id'] ?? 0) ?>,nw=$('lf-new'),nwf=$('lf-newflag'),nwc=$('lf-newcode');
    function codes(it){var dl=$('lf-codes');dl.innerHTML='';(it.codes||[]).forEach(function(c){var o=document.createElement('option');o.value=c.v;o.label=c.k;dl.appendChild(o);});$('lf-codes-h').textContent=(it.codes||[]).length>1?'▾ '+(it.codes.length)+' codes':'';}
    function newItem(){clear();nw.classList.remove('is-hidden');nwf.value='1';item.value='';mk.readOnly=pn.readOnly=false;var v=q.value.trim();desc.value=v;mk.value='';pn.value='';nwc.value='';if(un)un.selectedIndex=0;ch.textContent=NEWI;list.classList.add('is-hidden');nwc.focus();}
    [mk,pn].forEach(function(f){f.addEventListener('input',function(){if(nwf.value==='1'&&!nwc.dataset.typed)nwc.value=((mk.value?mk.value.slice(0,3).toUpperCase()+'.':'')+pn.value).replace(/[^A-Za-z0-9._\-\/+ ]+/g,'');});});nwc.addEventListener('input',function(){nwc.dataset.typed='1';});
    $('lf-newcancel').addEventListener('click',function(){nw.classList.add('is-hidden');nwf.value='';nwc.value='';ch.textContent='';});
    function render(rows){list.innerHTML='';rows.forEach(function(it){var d=document.createElement('div');d.className='prq-opt';d.innerHTML='<b>'+esc(it.code)+'</b> '+esc(it.desc)+' <small>'+esc(it.maker||'')+' '+esc(it.pn||'')+' · '+FREE+' '+it.free+' '+esc(it.unit)+(it.price!=null?' · '+it.price+' '+esc(it.cur):'')+(it.alts&&it.alts.length?' · '+ALT+' '+it.alts.length:'')+'</small>';d.addEventListener('click',function(){choose(it);});list.appendChild(d);});var n=document.createElement('div');n.className='prq-opt';n.innerHTML='<b>➕ '+esc(NEWI)+'</b>';n.addEventListener('click',newItem);list.appendChild(n);list.classList.remove('is-hidden');}
    q.addEventListener('focus',function(){if(q.value.trim().length<2&&SUP){fetch(url+'&alts=1&supplier='+SUP+'&q=',{credentials:'same-origin'}).then(function(r){return r.json();}).then(render).catch(function(e){console.error('pick',e);});}});
    function choose(it,altOf){nw.classList.add('is-hidden');nwf.value='';item.value=it.id;alt.value=altOf||'';desc.value=it.desc||'';mk.value=it.maker||'';pn.value=it.pn||'';codes(it);if(un)un.value=it.unit||'pcs';if(pr){pr.value='';var ph=$('lf-price-h');if(ph)ph.textContent='';if(ISPO)fetch(url+'&price_of='+it.id+'&supplier='+SUP,{credentials:'same-origin'}).then(function(r){return r.json();}).then(function(d){if(String(item.value)!==String(it.id)||pr.value!==''||d.price==null)return;pr.value=d.price;if(ph)ph.textContent=PROP+' '+d.origin;}).catch(function(){});}q.value=it.code;ch.textContent=it.code+' · '+(it.desc||'')+' · '+FREE+' '+it.free;list.classList.add('is-hidden');mk.readOnly=pn.readOnly=true;if(!altOf&&it.alts&&it.alts.length){alts.innerHTML='<b>'+ALT+'</b> ';it.alts.forEach(function(a){var b=document.createElement('button');b.type='button';b.className='btn btn--ghost btn--sm';b.textContent=(a.code||a.desc)+(a.maker?' · '+a.maker:'');b.title=a.note||'';b.addEventListener('click',function(){if(a.id){choose({id:a.id,code:a.code,desc:a.desc,maker:a.maker,pn:a.pn,unit:a.unit,free:a.free},it.id);}else{item.value='';alt.value=it.id;q.value='';desc.value=a.desc||'';mk.value=a.maker||'';pn.value=a.pn||'';mk.readOnly=pn.readOnly=false;ch.textContent=a.desc+' ('+ALT.toLowerCase()+' '+it.code+')';alts.classList.add('is-hidden');}});alts.appendChild(b);});alts.classList.remove('is-hidden');}else alts.classList.add('is-hidden');}
    function clear(){var ph=$('lf-price-h');if(ph)ph.textContent='';item.value='';alt.value='';ch.textContent='';alts.classList.add('is-hidden');mk.readOnly=pn.readOnly=false;$('lf-codes').innerHTML='';$('lf-codes-h').textContent='';}
    q.addEventListener('change',function(){var v=q.value.trim();if(v.length<2||item.value)return;fetch(url+'&alts=1&supplier='+SUP+'&q='+encodeURIComponent(v),{credentials:'same-origin'}).then(function(r){return r.json();}).then(function(rows){if(item.value||q.value.trim()!==v)return;var lv=v.toLowerCase(),m=rows.filter(function(it){return String(it.code||'').toLowerCase()===lv;});if(!m.length)m=rows.filter(function(it){return String(it.pn||'').toLowerCase()===lv;});if(m.length===1)choose(m[0]);}).catch(function(){});});   /* R97-115: a code typed in full picks its item */
    q.addEventListener('input',function(){clear();var v=q.value.trim();clearTimeout(t);if(v.length<2){list.classList.add('is-hidden');return;}t=setTimeout(function(){fetch(url+'&alts=1&supplier='+SUP+'&q='+encodeURIComponent(v),{credentials:'same-origin'}).then(function(r){return r.json();}).then(render).catch(function(){});},220);});
    document.addEventListener('click',function(e){if(!list.contains(e.target)&&e.target!==q)list.classList.add('is-hidden');});
    document.querySelectorAll('[data-edit-line]').forEach(function(b){b.addEventListener('click',function(){var d=JSON.parse(b.getAttribute('data-edit-line'));$('lf-id').value=d.id;item.value=d.item_id||'';alt.value=d.alt_of||'';q.value=d.code||'';desc.value=d.description||'';mk.value=d.maker||'';pn.value=d.part_no||'';if(un)un.value=d.unit||'pcs';$('lf-qty').value=d.qty;if(pr)pr.value=d.unit_price==null?'':d.unit_price;if($('lf-disc'))$('lf-disc').value=d.discount_pct||0;$('lf-lead').value=d.lead_days==null?'':d.lead_days;$('lf-need').value=d.need_date||'';$('lf-note').value=d.note||'';ch.textContent=d.code||'';mk.readOnly=pn.readOnly=!!d.item_id;$('lf-btn').textContent=<?= json_encode(t('prq.save_line')) ?>;$('line-form-title').textContent=<?= json_encode(t('prq.edit_line')) ?>+' #'+d.id;$('line-form').scrollIntoView({behavior:'smooth',block:'center'});});});
    $('lf-reset').addEventListener('click',function(){$('line-form').reset();$('lf-id').value='0';clear();nw.classList.add('is-hidden');nwf.value='';q.value='';$('lf-btn').textContent=<?= json_encode(t('prq.add_line')) ?>;$('line-form-title').textContent=<?= json_encode(t('prq.add_line')) ?>;});
  })();
  </script>
  <?php endif; ?>
</div>

<?php if ($rfo) require __DIR__ . '/_po_rfo.php'; ?>

<?php if ($o && $r4 && !$isRfq && $o['status'] !== 'draft'): ?>
<div class="grid grid-2">
<div class="card" id="timeline">
  <h2>🚚 <?= tt('po.timeline') ?></h2><p class="hint"><?= tt('po.timeline_lede') ?></p>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('po.milestone') ?></th><th><?= tt('po.planned') ?></th><th><?= tt('po.actual') ?></th><th><?= tt('po.details') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($timeline as $tl): $mm = $tl['m']; ?>
    <tr<?= $tl['actual'] ? ' style="background:var(--ok-soft,rgba(46,125,50,.06))"' : '' ?>>
      <td><b><?= tt('po.m_' . $tl['kind']) ?></b><?= isset($tl['n']) && $tl['n'] ? ' <span class="pill pill--navy">' . (int)$tl['n'] . '</span>' : '' ?><?php if ($tl['kind'] === 'delivered' && function_exists('pol_has') && pol_has() && ($nl_ = (int) scalar('SELECT COUNT(*) FROM po_lots WHERE order_id = ?', [$id])) > 0): ?> <a href="#lots" class="hint" title="<?= tt('pol.tl_hint') ?>">◐ <?= e(t('pol.n_lots', ['n' => $nl_])) ?></a><?php endif; ?></td>
      <td<?= $tl['late'] ? ' style="color:var(--red)"' : '' ?>><?= fmt_date($tl['planned']) ?><?= $tl['late'] ? ' <small>' . tt('po.late') . '</small>' : '' ?></td>
      <td><?= $tl['actual'] ? '<b>' . fmt_date($tl['actual']) . '</b>' : '—' ?><?= $tl['kind'] === 'delivered' && function_exists('po_delivered_sync') ? '<br><small class="hint">' . tt('po.dlv_hint') . '</small>' : '' ?></td>
      <td><?php if ($mm): ?><?= e(trim(implode(' · ', array_filter([$mm['carrier'], $mm['tracking'], $mm['ref'], $mm['packages'] ? $mm['packages'] . ' ' . t('po.packages') : '', $mm['weight_kg'] ? $mm['weight_kg'] . ' kg' : '', $mm['note']])))) ?><?= $mm['file_id'] ? ' <a href="' . url('file', ['id' => (int)$mm['file_id']]) . '" target="_blank">📎</a>' : '' ?><?php endif; ?></td>
      <td class="num"><?php if (!$tl['fixed'] && $admin && in_array($o['status'], PO_OPEN, true)): ?><button class="btn btn--ghost btn--sm" type="button" data-ms='<?= e(json_encode(['kind' => $tl['kind'], 'planned' => $tl['planned'], 'actual' => $tl['actual'], 'carrier' => $mm['carrier'] ?? '', 'tracking' => $mm['tracking'] ?? '', 'ref' => $mm['ref'] ?? '', 'packages' => $mm['packages'] ?? '', 'weight' => $mm['weight_kg'] ?? '', 'note' => $mm['note'] ?? ''])) ?>'>✎</button><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php if ($admin && in_array($o['status'], PO_OPEN, true)): ?>
  <form method="post" action="<?= $self ?>#timeline" enctype="multipart/form-data" data-lock id="ms-form" style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="po_milestone"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="form-grid">
      <div class="field"><label><?= tt('po.milestone') ?></label><select name="kind" id="ms-kind"><?php foreach (PO_MILESTONES as $k): ?><option value="<?= $k ?>"><?= tt('po.m_' . $k) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('po.planned') ?></label><input name="planned_date" id="ms-planned" type="date"></div>
      <div class="field"><label><?= tt('po.actual') ?></label><input name="actual_date" id="ms-actual" type="date"></div>
      <div class="field"><label><?= tt('po.carrier') ?></label><input name="carrier" id="ms-carrier" maxlength="120" placeholder="DHL, DSV, …"></div>
      <div class="field"><label><?= tt('po.tracking') ?></label><input name="tracking" id="ms-tracking" maxlength="120" placeholder="AWB / B/L / tracking"></div>
      <div class="field"><label><?= tt('po.ref') ?></label><input name="ref" id="ms-ref" maxlength="120" placeholder="<?= tt('po.ref_ph') ?>"></div>
      <div class="field"><label><?= tt('po.packages') ?></label><input name="packages" id="ms-packages" type="number" min="0"></div>
      <div class="field"><label><?= tt('po.weight') ?></label><input name="weight_kg" id="ms-weight" type="number" step="0.01" min="0"></div>
      <div class="field field--full"><label><?= tt('prq.note') ?></label><input name="note" id="ms-note" maxlength="400"></div>
      <div class="field field--full"><label><?= tt('po.doc') ?></label><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.xlsx,.docx"></div>
    </div>
    <div class="btn-row"><button class="btn btn--sm" type="submit">💾 <?= tt('po.save_milestone') ?></button></div>
  </form>
  <script nonce="<?= csp_nonce() ?>">document.querySelectorAll('[data-ms]').forEach(function(b){b.addEventListener('click',function(){var d=JSON.parse(b.getAttribute('data-ms'));var g=function(i,v){var el=document.getElementById(i);if(el)el.value=v==null?'':v;};g('ms-kind',d.kind);g('ms-planned',d.planned);g('ms-actual',d.actual);g('ms-carrier',d.carrier);g('ms-tracking',d.tracking);g('ms-ref',d.ref);g('ms-packages',d.packages);g('ms-weight',d.weight);g('ms-note',d.note);document.getElementById('ms-form').scrollIntoView({behavior:'smooth',block:'center'});});});</script>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/_po_lots.php';   // R97-146: delivery lots ?>

<div class="card" id="costs">
  <h2>🧾 <?= tt('po.lcosts') ?></h2><p class="hint"><?= tt('po.lcosts_lede') ?></p>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('po.c_date') ?></th><th><?= tt('po.c_kind') ?></th><th><?= tt('po.provider') ?></th><th><?= tt('po.ref') ?></th><th class="num"><?= tt('po.amount') ?></th><th></th></tr></thead><tbody>
  <?php if (!$lcosts): ?><tr><td colspan="6" class="hint"><?= tt('po.no_lcosts') ?></td></tr><?php endif; ?>
  <?php foreach ($lcosts as $c): ?><tr><td><?= fmt_date($c['cost_date']) ?></td><td><?= tt('po.c_' . $c['kind']) ?><?= $c['note'] ? '<br><small class="hint">' . e($c['note']) . '</small>' : '' ?></td><td><?= e($c['provider'] ?? '') ?><?php if (function_exists('si_lc_invoice') && ($lcI = si_lc_invoice((int)$c['id']))): /* R97-071 */ ?><br><small class="hint">🧾 <a href="<?= url('payable', ['id' => (int)$lcI['id']]) ?>"><?= e($lcI['si_no']) ?></a></small><?php endif; ?></td><td><?= e($c['ref'] ?? '') ?><?= $c['file_id'] ? ' <a href="' . url('file', ['id' => (int)$c['file_id']]) . '" target="_blank">📎</a>' : '' ?></td><td class="num"><?= e(po_money((float)$c['amount'], $c['currency'])) ?></td><td class="num"><?php if ($admin && !in_array($o['status'], ['closed', 'cancelled'], true)): ?><form method="post" action="<?= $self ?>#costs" style="display:inline" data-lock data-confirm="<?= e(t('po.del_cost_q')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="po_cost_del"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="cost_id" value="<?= (int)$c['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit">🗑</button></form><?php endif; ?></td></tr><?php endforeach; ?>
  <?php if ($lcosts): ?><tr><td colspan="4" class="num"><b><?= tt('po.lcosts_total') ?></b></td><td class="num"><b><?= e($m((float)$o['logistics_total'])) ?></b></td><td></td></tr><tr><td colspan="4" class="num"><?= tt('po.landed_total') ?></td><td class="num"><?= e($m((float)$o['subtotal'] + (float)$o['logistics_total'])) ?></td><td></td></tr><tr><td colspan="4" class="num"><b><?= tt('po.pay_total_long') ?></b></td><td class="num"><b><?= e($m((float)$o['gross_total'] + (float)$o['logistics_total'])) ?></b></td><td></td></tr><?php endif; ?>
  </tbody></table>
  <?php if ($admin && !in_array($o['status'], ['closed', 'cancelled'], true)): ?>
  <form method="post" action="<?= $self ?>#costs" enctype="multipart/form-data" data-lock style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="po_cost_add"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="form-grid">
      <div class="field"><label><?= tt('po.c_kind') ?></label><select name="kind"><?php foreach (PO_COST_KINDS as $k): ?><option value="<?= $k ?>"><?= tt('po.c_' . $k) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('po.c_date') ?></label><input name="cost_date" type="date" value="<?= date('Y-m-d') ?>"></div>
      <div class="field"><label><?= tt('po.amount') ?> *</label><input name="amount" type="number" step="0.01" required></div>
      <div class="field"><label><?= tt('po.currency') ?></label><input name="currency" maxlength="3" value="<?= e($o['currency']) ?>" pattern="[A-Z]{3}"></div>
      <div class="field"><label><?= tt('po.provider') ?></label><input name="provider" maxlength="120" placeholder="<?= tt('po.provider_ph') ?>"></div>
      <div class="field"><label><?= tt('po.ref') ?></label><input name="ref" maxlength="80"></div>
      <div class="field field--full"><label><?= tt('prq.note') ?></label><input name="note" maxlength="255"></div>
      <div class="field field--full"><label><?= tt('po.doc') ?></label><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.xlsx,.docx"></div>
    </div>
    <div class="btn-row"><button class="btn btn--sm" type="submit">+ <?= tt('po.add_cost') ?></button></div>
  </form>
  <?php endif; ?>
</div>
</div>

<?php if ($o && !$isRfq && function_exists('pdc_has') && pdc_has() && $wh && ($pdcs = pdc_list($id) or pdc_can_start($o))): /* R97-227 */ ?>
<div class="card" id="dchecks"><div class="card-head"><h2>📄 <?= tt('pdc.title') ?></h2><span class="hint"><?= tt('pdc.card_hint') ?></span></div>
  <?php if (!empty($pdcs)): ?><table class="tbl"><tbody><?php foreach ($pdcs as $x): ?><tr><td><a href="<?= url('po_delivery_check', ['id' => (int)$x['id']]) ?>"><b style="font-family:var(--mono);"><?= e($x['check_no']) ?></b></a></td><td><?= e((string)$x['doc_no']) ?></td><td><?= e(fmt_datetime($x['created_at'])) ?></td><td><?= e((string)$x['created_name']) ?></td><td class="num"><?= (int)$x['n_lines'] ?> <?= tt('prq.lines') ?></td><td><?= pdc_pill($x['status']) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
  <?php if (pdc_can_start($o)): ?><div class="btn-row" style="margin-top:8px;"><a class="btn btn--gold btn--sm" href="<?= url('po_delivery_check', ['order' => $id]) ?>">✨ <?= tt('pdc.start') ?></a></div><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($wh && in_array($o['status'], ['sent', 'confirmed', 'partial'], true) && !$amend): ?>
<div class="card" id="receipt">
  <h2>📥 <?= tt($svc ? 'po.svc_receipt' : 'po.receipt') ?></h2><p class="hint"><?= tt($svc ? 'po.svc_receipt_lede' : 'po.receipt_lede') ?></p>
  <form method="post" action="<?= $self ?>#receipt" enctype="multipart/form-data" data-lock data-confirm="<?= e(t('po.book_q')) ?>" data-confirm-sum="recv[" data-confirm-title="<?= e(t('po.book_q_title')) ?>" data-confirm-ok="<?= e(t('po.book_receipt')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="po_receive"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="form-grid" style="margin-bottom:8px;">
      <div class="field"><label><?= tt('po.received_on') ?></label><input name="received_at" type="date" value="<?= date('Y-m-d') ?>" required></div>
      <div class="field"><label><?= tt('po.delivery_note') ?></label><input name="delivery_note" maxlength="80"></div>
      <div class="field"><label><?= tt('po.ship_to') ?></label><select name="warehouse_id"><?php foreach ($whs as $w): ?><option value="<?= (int)$w['id'] ?>"<?= $sel($w['id'], $o['warehouse_id'] ?: stk_default_wh()) ?>><?= e($w['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('po.doc') ?></label><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png"></div>
    </div>
    <?php $subOk = function_exists('po_sub_has') && po_sub_has(); if ($subOk): ?><p class="hint" style="margin:0 0 6px;">⇄ <?= tt('po.sub_hint') ?></p><datalist id="po-sub-list"></datalist><?php endif; ?>
    <table class="tbl tbl--wrap"><thead><tr><th>#</th><th><?= tt('prq.desc') ?></th><th class="num"><?= tt('po.open_qty') ?></th><th class="num"><?= tt('po.recv_qty') ?></th><th class="num"><?= tt('po.rej_qty') ?></th><th><?= tt('po.ncr_action') ?></th><th><?= tt('po.ncr_reason') ?></th><th><?= tt('stk.location') ?></th><?php if ($dnHas && $o['project_id']): ?><th><?= tt('dn.dest') ?></th><?php endif; ?></tr></thead><tbody>
    <?php $poIt = function_exists('po_line_items') ? po_line_items($lines) : [];   /* R97-450: serial / asset / lot marks of the items of the order, once */
    foreach ($lines as $l): if ($l['status'] === 'cancelled') continue; $openQ = max(0.0, (float)$l['qty'] - (float)$l['qty_received']); ?>
      <tr><td><?= (int)$l['seq'] ?></td><td><?= e($l['item_code'] ? $l['item_code'] . ' · ' : '') . e($l['description']) ?><?php if ($l['item_id'] && function_exists('sn_tracked') && sn_tracked($poIt[(int)$l['item_id']] ?? (int)$l['item_id'])): /* R97-252 */ ?><br><label class="hint">🔢 <?= tt('sn.numbers') ?> <?= tt('sn.numbers_hint') ?></label><input type="hidden" name="sn_form" value="1"><textarea name="sn[<?= (int)$l['id'] ?>]" rows="2" data-plain placeholder="<?= tt('sn.numbers_ph') ?>" style="width:100%;min-width:220px;"></textarea><?php endif; ?><?php if ($l['item_id'] && function_exists('lot_tracked') && lot_tracked($poIt[(int)$l['item_id']] ?? (int)$l['item_id'])): /* R97-370: the drums that came in */ ?><input type="hidden" name="lots[<?= (int)$l['id'] ?>]" value=""><div data-lot-in hidden></div><?php $poLots = true; endif; ?><?php if ($subOk): /* R97-320 */ ?><details class="po-sub" style="margin-top:4px;"><summary class="hint" style="cursor:pointer;display:inline-block;">⇄ <?= tt('po.sub_link') ?></summary><div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px;"><input name="sub[<?= (int)$l['id'] ?>]" maxlength="60" list="po-sub-list" autocomplete="off" data-sub-code placeholder="<?= tt('po.sub_code_ph') ?>" style="width:14em;"><input name="subd[<?= (int)$l['id'] ?>]" maxlength="255" placeholder="<?= tt('po.sub_desc_ph') ?>" style="flex:1;min-width:16em;"></div><span class="hint" data-sub-info></span></details><?php endif; ?></td><td class="num"><?= stk_qty($openQ) ?> <?= e($l['unit']) ?></td>
        <td class="num"><input name="recv[<?= (int)$l['id'] ?>]" type="number" step="0.001" min="0" value="" data-open="<?= $openQ > 0 ? $openQ : '' ?>" style="width:6em;"></td>
        <td class="num"><input name="rej[<?= (int)$l['id'] ?>]" type="number" step="0.001" min="0" value="" style="width:5.5em;"></td>
        <td><select name="ncr[<?= (int)$l['id'] ?>]"><?php foreach (PO_NCR_ACTIONS as $a): ?><option value="<?= $a ?>"><?= tt('po.ncr_' . $a) ?></option><?php endforeach; ?></select></td>
        <td><input name="reason[<?= (int)$l['id'] ?>]" maxlength="400" placeholder="<?= tt('po.ncr_reason_ph') ?>"></td>
        <td><input name="loc[<?= (int)$l['id'] ?>]" maxlength="40" style="width:6em;"></td><?php if ($dnHas && $o['project_id']): ?><td><select name="dest[<?= (int)$l['id'] ?>]" data-nosearch><option value="stock"><?= tt('dn.dest_stock') ?></option><option value="project"><?= tt('dn.dest_project') ?></option></select> <input name="pq[<?= (int)$l['id'] ?>]" inputmode="decimal" autocomplete="off" placeholder="<?= tt('dn.dest_qty_ph') ?>" title="<?= tt('dn.dest_qty') ?>" aria-label="<?= tt('dn.dest_qty') ?>" style="width:5.5em;text-align:right;"></td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody></table>
    <div class="form-grid" style="margin-top:8px;"><div class="field field--full"><label><?= tt('prq.note') ?></label><input name="note" maxlength="400"></div></div>
    <p class="hint"><?= tt('po.recv_blank_hint') ?></p>
    <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit">📥 <?= tt($svc ? 'po.svc_book' : 'po.book_receipt') ?></button><button class="btn btn--ghost btn--sm" type="button" data-fill-open><?= tt('po.fill_open') ?></button><button class="btn btn--ghost btn--sm" type="button" data-fill-clear><?= tt('po.fill_clear') ?></button><label class="chk"><input type="checkbox" name="allow_over" value="1"> <?= tt('po.allow_over') ?></label><?php if ($dnHas && $o['project_id']): ?><span class="hint"><?= tt('dn.dest_hint') ?> <?= tt('dn.dest_qty_hint') ?></span><?php endif; ?></div>
  </form><?= !empty($poLots) && function_exists('lot_js') ? lot_js() : '' ?>
  <?php if (!empty($subOk)): /* R97-320: look the typed code up in the inventory */ ?><script nonce="<?= csp_nonce() ?>">(function(){var url=<?= json_encode(url('prq_items')) ?>,dl=document.getElementById('po-sub-list'),T={ok:<?= json_encode(t('po.sub_found')) ?>,no:<?= json_encode(t('po.sub_not_found')) ?>},t=null;
    function look(v,cb){fetch(url+'&q='+encodeURIComponent(v),{credentials:'same-origin'}).then(function(r){return r.json();}).then(cb).catch(function(e){console.error('sub',e);});}
    document.querySelectorAll('[data-sub-code]').forEach(function(inp){var box=inp.closest('details'),info=box.querySelector('[data-sub-info]'),desc=box.querySelector('input[name^="subd["]');
      function show(){var v=inp.value.trim();if(v.length<2){info.textContent='';return;}look(v,function(rows){if(inp.value.trim()!==v)return;var lv=v.toLowerCase(),hit=null;(rows||[]).forEach(function(r){if(!hit&&(String(r.code).toLowerCase()===lv||String(r.pn||'').toLowerCase()===lv))hit=r;});
        if(hit){info.textContent='✓ '+T.ok+' '+hit.code+' · '+(hit.desc||'');info.style.color='';desc.value='';desc.disabled=true;}else{info.textContent='➕ '+T.no;info.style.color='var(--gold-dark,#8a6d1a)';desc.disabled=false;}});}
      inp.addEventListener('input',function(){desc.disabled=false;var v=inp.value.trim();clearTimeout(t);if(v.length<2){info.textContent='';return;}t=setTimeout(function(){look(v,function(rows){dl.innerHTML='';(rows||[]).slice(0,25).forEach(function(r){var o=document.createElement('option');o.value=r.code;o.label=(r.desc||'')+(r.pn?' · '+r.pn:'');dl.appendChild(o);});});show();},250);});
      inp.addEventListener('change',show);});
  })();</script><?php endif; ?>
</div>
<?php endif; ?>

<?php $shipRows = $o && $o['kind'] === 'po' && function_exists('po_ship_rows') && in_array($o['status'], ['confirmed', 'partial', 'received', 'closed'], true) ? po_ship_rows($o) : []; if ($shipRows && array_sum(array_column($shipRows, 'received')) > 0): $shipReady = array_sum(array_map(fn($x) => $x['dup'] ? 0 : $x['ready'], $shipRows)) > 0.0005; /* R97-372: shipments of the order to the project, by item and quantity */ ?>
<div class="card" id="shipments">
  <h2>🚚 <?= tt('po.ship_h') ?> <span class="hint" style="font-weight:400;">(<?= count(array_unique(array_merge(...array_map(fn($x) => array_map(fn($n) => (int)$n['id'], $x['notes']), $shipRows)) ?: [])) ?>)</span></h2>
  <p class="hint"><?= tt('po.ship_lede') ?></p>
  <form method="post" action="<?= url('purchase_order', ['id' => $id]) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="whr_create"><input type="hidden" name="back_po" value="<?= $id ?>"><input type="hidden" name="split" value="project">
  <div class="table-scroll"><table class="tbl tbl--compact" data-nosort><thead><tr><?php if ($wh && $shipReady): ?><th></th><?php endif; ?><th>#</th><th style="min-width:220px;"><?= tt('prq.desc') ?></th><th class="num"><?= tt('po.ship_ordered') ?></th><th class="num"><?= tt('po.ship_received') ?></th><th class="num"><?= tt('whr.c_ready') ?></th><th class="num"><?= tt('whr.c_sent') ?></th><th><?= tt('po.ship_notes') ?></th><?php if ($wh && $shipReady): ?><th class="num"><?= tt('whr.c_send') ?></th><?php endif; ?></tr></thead><tbody>
  <?php foreach ($shipRows as $x): $can = $wh && $shipReady && !$x['dup'] && $x['ready'] > 0.0005; ?><tr>
    <?php if ($wh && $shipReady): ?><td><?php if ($can): ?><input type="checkbox" name="pick[<?= e($x['key']) ?>]" value="1" class="ship-pick" aria-label="<?= tt('whr.c_send') ?>"><?php endif; ?></td><?php endif; ?>
    <td><?= (int)$x['seq'] ?></td><td><?= $x['code'] !== '' ? '<span class="mono">' . e($x['code']) . '</span> · ' : '' ?><?= e($x['description']) ?><?= $x['pr_no'] !== '' ? ' <span class="hint">' . e($x['pr_no']) . '</span>' : '' ?></td>
    <td class="num"><?= e(stk_qty($x['qty'])) ?> <?= e($x['unit']) ?></td><td class="num"><?= e(stk_qty($x['received'])) ?></td><td class="num"><b><?= $x['ready'] > 0.0005 ? e(stk_qty($x['ready'])) : '—' ?></b></td><td class="num"><?= $x['sent'] > 0.0005 ? e(stk_qty($x['sent'])) : '—' ?></td>
    <td><?php foreach ($x['notes'] as $n): ?><div><a class="mono" href="<?= url('delivery_note', ['id' => (int)$n['id']]) ?>"><?= e((string)$n['dn_no']) ?></a> × <?= e(stk_qty((float)$n['qty'])) ?> <?= function_exists('dns_pill') ? dns_pill($n) : '' ?></div><?php endforeach; ?></td>
    <?php if ($wh && $shipReady): ?><td class="num"><?php if ($can): ?><input name="qty[<?= e($x['key']) ?>]" type="number" step="0.001" min="0" max="<?= $x['ready'] ?>" value="<?= $x['ready'] ?>" class="ship-qty" style="width:7em;"><?php endif; ?></td><?php endif; ?>
  </tr><?php endforeach; ?>
  </tbody></table></div>
  <?php if ($wh && $shipReady): ?>
  <div class="grid grid-3" style="margin-top:10px;">
    <div class="field"><label><?= tt('dn.issued_at') ?></label><input name="issued_at" type="date" value="<?= date('Y-m-d') ?>" required></div>
    <div class="field"><label><?= tt('dn.attention') ?></label><input name="attention" maxlength="120"></div>
    <div class="field"><label><?= tt('po.carrier') ?></label><?= function_exists('drv_carrier_field') ? drv_carrier_field() : '<input name="carrier" maxlength="120">' ?></div>
    <div class="field"><label><?= tt('po.ref') ?></label><input name="ref_no" maxlength="80"></div>
    <div class="field" style="grid-column:span 2;"><label><?= tt('dn.address') ?></label><input name="address" maxlength="240"></div>
  </div>
  <div class="btn-row" style="margin-top:8px;"><button class="btn btn--gold" type="submit">🚚 <?= tt('po.ship_btn') ?></button><span class="hint"><?= tt('po.ship_hint') ?></span></div>
  <script nonce="<?= csp_nonce() ?>">document.querySelectorAll('#shipments .ship-qty').forEach(function(q){var c=q.closest('tr').querySelector('.ship-pick');q.addEventListener('input',function(){if(c)c.checked=parseFloat(q.value)>0;});});</script>
  <?php elseif (!$wh): ?><p class="hint"><?= tt('po.ship_wh_only') ?></p><?php endif; ?>
  </form>
</div>
<?php endif; ?>

<?php if ($receipts || $ncrs): ?>
<div class="card" id="receipts">
  <h2><?= tt('po.receipts') ?> <span class="hint" style="font-weight:400;">(<?= count($receipts) ?>)</span></h2>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('po.receipt_no') ?></th><th><?= tt('po.received_on') ?></th><th><?= tt('po.delivery_note') ?></th><th><?= tt('prq.who') ?></th><th class="num"><?= tt('prq.lines') ?></th><th>NCR</th></tr></thead><tbody>
  <?php foreach ($receipts as $r): ?><tr><td style="font-family:var(--mono);"><?= e($r['receipt_no']) ?><?= $r['file_id'] ? ' <a href="' . url('file', ['id' => (int)$r['file_id']]) . '" target="_blank">📎</a>' : '' ?></td><td><?= fmt_date($r['received_at']) ?></td><td><?= e($r['delivery_note'] ?? '') ?><?= $r['note'] ? '<br><small class="hint">' . e($r['note']) . '</small>' : '' ?></td><td><?= e($r['user_name'] ?? '') ?></td><td class="num"><?= (int)$r['n_lines'] ?></td><td><?= (int)$r['n_ncr'] ? pill('bad', (int)$r['n_ncr'] . ' ' . t('po.ncr_open')) : '—' ?><?php if ($dnHas) foreach (dn_of_receipt((int)$r['id']) as $dd) echo ' <a class="pill pill--navy" href="', url('delivery_note', ['id' => (int)$dd['id']]), '">🚚 ', e($dd['dn_no']), '</a>'; ?>
      <?php if (function_exists('po_receipt_can_reverse') && po_receipt_can_reverse($r) && in_array($o['status'], ['partial', 'received'], true)): /* R97-223 */ ?><form method="post" action="<?= $self ?>#receipts" style="display:inline" data-lock data-prompt="<?= e(t('po.rev_q', ['no' => $r['receipt_no']])) ?>" data-prompt-field="note"><?= csrf_field() ?><input type="hidden" name="action" value="po_receipt_reverse"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="receipt_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="note" value=""><button class="btn btn--ghost btn--sm" type="submit" style="color:#b3261e;" title="<?= e(t('po.rev_hint')) ?>">↩ <?= tt('po.rev_btn') ?></button></form><?php endif; ?></td></tr>
    <?php foreach (po_receipt_lines((int)$r['id']) as $rl): ?><tr><td></td><td colspan="5"><small>#<?= (int)$rl['seq'] ?> <?= e($rl['item_code'] ? $rl['item_code'] . ' · ' : '') . e($rl['description']) ?><?= !empty($rl['sub_code']) ? ' ' . pill('gold', '⇄ ' . t('po.sub_as') . ' ' . $rl['sub_code']) . ' <span class="hint" style="display:inline;">' . e((string)$rl['sub_desc']) . '</span>' : '' ?> — <?= tt('po.recv_qty') ?> <b><?= stk_qty((float)$rl['qty_received']) ?></b><?= (float)$rl['qty_rejected'] > 0 ? ' · ' . tt('po.rej_qty') . ' <b style="color:var(--red)">' . stk_qty((float)$rl['qty_rejected']) . '</b> (' . tt('po.ncr_' . $rl['ncr_action']) . ($rl['ncr_reason'] ? ': ' . e($rl['ncr_reason']) : '') . ')' . ($rl['ncr_status'] === 'closed' ? ' ✓ ' . fmt_date($rl['ncr_closed_at']) . ($rl['ncr_closed_note'] ? ' · ' . e($rl['ncr_closed_note']) : '') : '') : '' ?><?= $rl['location'] ? ' · ' . e($rl['location']) : '' ?></small></td></tr><?php endforeach; ?>
  <?php endforeach; ?>
  </tbody></table>
  <?php if ($ncrs && $admin): ?>
  <h3 style="margin-top:12px;"><?= tt('po.ncr_open_title') ?></h3>
  <?php foreach ($ncrs as $n): ?><form method="post" action="<?= $self ?>" data-lock class="btn-row" style="margin-bottom:6px;"><?= csrf_field() ?><input type="hidden" name="action" value="po_ncr_close"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="rl_id" value="<?= (int)$n['id'] ?>"><span><?= e($n['receipt_no']) ?> · #<?= (int)$n['seq'] ?> <?= e($n['description']) ?> · <b><?= stk_qty((float)$n['qty_rejected']) ?></b> · <?= tt('po.ncr_' . $n['ncr_action']) ?></span><input name="note" maxlength="400" placeholder="<?= tt('po.ncr_close_ph') ?>" style="width:16em;"><button class="btn btn--sm" type="submit">✓ <?= tt('po.ncr_close') ?></button></form><?php endforeach; ?>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($o && !$isRfq && $o['status'] === 'draft') include __DIR__ . '/_po_lots.php';   // R97-148: delivery lots on a draft order ?>
<?php if ($o && !$isRfq && function_exists('si_can') && si_can() && $o['status'] !== 'draft'): $sis = si_list(['order_id' => $id, 'status' => '']); ?>
<div class="card" id="invoices">
  <div class="page-head" style="margin-bottom:6px;"><div><h2 style="margin:0;">💸 <?= tt('si.invoices') ?> <span class="hint" style="font-weight:400;">(<?= count($sis) ?>)</span></h2><p class="hint"><?= tt('si.po_block_lede') ?></p></div>
    <div class="btn-row"><?php if (in_array($o['status'], ['partial', 'received', 'closed', 'confirmed', 'sent'], true)): ?><a class="btn btn--gold btn--sm" href="<?= url('payable', ['id' => 0, 'order_id' => $id]) ?>">+ <?= tt('si.register') ?></a><?php endif; ?></div></div>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('si.no') ?></th><th><?= tt('si.inv_no') ?></th><th><?= tt('si.issue') ?></th><th><?= tt('si.due') ?></th><th class="num"><?= tt('po.net') ?></th><th class="num"><?= tt('po.gross') ?></th><th class="num"><?= tt('si.paid') ?></th><th><?= tt('si.match') ?></th><th><?= tt('prq.status') ?></th></tr></thead><tbody>
  <?php if (!$sis): ?><tr><td colspan="9" class="hint"><?= tt('si.none') ?></td></tr><?php endif; ?>
  <?php foreach ($sis as $si): ?><tr><td><a href="<?= url('payable', ['id' => (int)$si['id']]) ?>" style="font-family:var(--mono);"><?= e($si['si_no']) ?></a><?= $si['kind'] === 'credit' ? ' ' . pill('gold', t('si.credit')) : '' ?></td><td><?= e($si['inv_no']) ?></td><td><?= fmt_date($si['issue_date']) ?></td><td><?= fmt_date($si['due_date']) ?></td><td class="num"><?= e(si_money((float)$si['net'], $si['currency'])) ?></td><td class="num"><?= e(si_money((float)$si['gross'], $si['currency'])) ?></td><td class="num"><?= e(si_money((float)$si['paid'], $si['currency'])) ?></td><td><?= si_m_pill($si['match_status']) ?></td><td><?= si_pill($si['status']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>

<?php if ($o && !$isRfq && function_exists('po_revisions') && ($revs = po_revisions($id))): /* R97-387 */ ?>
<div class="card" id="revisions">
  <h2>✎ <?= tt('po.rev_h') ?> <span class="hint" style="font-weight:400;">(<?= count($revs) ?>)</span></h2><p class="hint"><?= tt('po.rev_lede') ?></p>
  <div class="table-scroll"><table class="tbl tbl--wrap"><thead><tr><th><?= tt('po.rev_no') ?></th><th><?= tt('prq.when') ?></th><th><?= tt('prq.who') ?></th><th><?= tt('po.am_reason') ?></th><th><?= tt('po.rev_changes') ?></th><th><?= tt('po.rev_pay') ?></th></tr></thead><tbody>
  <?php foreach ($revs as $rv): $rvD = json_decode((string)$rv['changes'], true) ?: []; ?>
    <tr><td><b>R<?= (int)$rv['rev_no'] ?></b></td><td style="white-space:nowrap;"><?= fmt_datetime($rv['created_at']) ?></td><td><?= e((string)$rv['user_name']) ?></td><td><?= e((string)$rv['reason']) ?></td>
      <td><?php foreach (po_amend_text($rvD, $priced, (string)$o['currency']) as $ln): ?><div><?= e($ln) ?></div><?php endforeach; ?></td>
      <td><?= $rv['pay_effect'] !== 'none' ? pill($rv['pay_effect'] === 'reapprove' ? 'bad' : 'gold', t('po.am_e_' . $rv['pay_effect'])) . ($rv['req_nos'] ? '<br><small class="hint">' . e((string)$rv['req_nos']) . '</small>' : '') : '—' ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</div>
<?php endif; ?>
<details class="card card--details">
  <summary><h2><?= tt('prq.log') ?></h2></summary>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('prq.when') ?></th><th><?= tt('prq.who') ?></th><th><?= tt('prq.event') ?></th><th><?= tt('prq.note') ?></th></tr></thead><tbody>
  <?php foreach ($events as $ev): ?><tr><td><?= fmt_datetime($ev['created_at']) ?></td><td><?= e($ev['user_name'] ?? '') ?></td><td><?= tt('po.ev_' . $ev['event']) ?></td><td><?= e($ev['note'] ?? '') ?></td></tr><?php endforeach; ?>
  </tbody></table>
</details>
<?php endif; ?>
<?php layout_foot();
