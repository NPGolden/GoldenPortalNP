<?php
/** Delivery note card — lines, movements, PDF, ✉ card, cancel (GAS-CP-R88-001); acceptance by e-mail link, signed copy, transfer between warehouses and the log (GAS-CP-R97-279).  ?p=delivery_note&id=N[&format=pdf] */
require __DIR__ . '/_layout.php';
$u = require_staff();
$id = (int)($_GET['id'] ?? 0); $d = function_exists('dn_load') ? dn_load($id) : null;
if (!function_exists('dn_can_view') || !dn_can_view($d)) { http_response_code(403); layout_head(t('dn.title'), 'inventory'); echo '<h1>' . tt('err.noaccess') . '</h1>'; layout_foot(); return; }   // R97-279: also the holder of a warehouse of a transfer, for that note
if (!$d) { http_response_code(404); layout_head(t('err.notfound'), 'inventory'); echo '<h1>' . tt('err.notfound') . '</h1>'; layout_foot(); return; }
if (($_GET['format'] ?? '') === 'pdf') { $pdf = dn_pdf($d); header('Content-Type: application/pdf'); header('Content-Disposition: inline; filename="' . $d['dn_no'] . '.pdf"'); header('Content-Length: ' . strlen($pdf)); header('Cache-Control: no-store'); echo $pdf; exit; }
$L = dn_lines($id); $wh = dn_wh(); $self = url('delivery_note', ['id' => $id]); $full = dn_can(); $x = dn_x_has(); $isX = $d['kind'] === 'transfer'; $dv = (string)($d['delivery'] ?? 'open'); $live = $d['status'] === 'issued';
$x2 = dn_x2_has(); $meFor = $x2 && dn_is_for($d, (int)$u['id']) && dn_waits($d);
$fwSent = $isX ? dn_fwd_sent($id) : [];   // R97-281: what went on from each line
$ev = $x ? dn_events($id) : []; $onward = $isX ? dn_onward($id) : []; $rsvN = $isX && $x ? (int) scalar('SELECT COUNT(*) FROM inv_dn_rsv WHERE dn_id = ?', [$id]) : 0;
$people = []; if ($d['company_id'] && function_exists('co_people')) { foreach (co_people((int)$d['company_id']) as $c) if ($c['email']) $people[] = ['name' => (string)$c['full_name'], 'email' => (string)$c['email'], 'role' => (string)($c['position'] ?? ''), 'on' => false]; }
layout_head($d['dn_no'] . ' · ' . t('dn.title'), 'inventory');
?>
<p class="eyebrow"><?php if ($full): ?><a href="<?= url('inventory') ?>"><?= tt('stk.title') ?></a> › <a href="<?= url('delivery_notes') ?>"><?= tt('dn.title') ?></a> › <?php endif; ?><?= e($d['dn_no']) ?></p>
<div class="page-head">
  <div><h1><?= $isX ? '🔁' : '🚚' ?> <?= e($d['dn_no']) ?> <?= dn_pill($d['status']) ?> <?= dn_delivery_pill($d) ?> <?= function_exists('dns_pill') ? dns_pill($d) : '' ?></h1>
    <p class="lede" style="margin-bottom:0;"><?= dn_kind_icon($d['kind']) ?> <?= e(t('dn.k_' . $d['kind'])) ?> · <?= e(fmt_date($d['issued_at'])) ?><?= $d['project_code'] ? ' · ' . pr_link((int)$d['project_id'], $d['project_code'], $d['project_name']) : '' ?><?= $d['sub_code'] ? ' › <a href="' . url('subproject', ['id' => (int)$d['subproject_id'], 'tab' => 'procurement']) . '">' . e($d['sub_code'] . ' · ' . $d['sub_name']) . '</a>' : '' ?><?= $d['company'] ? ' · <a href="' . url('companies', ['id' => (int)$d['company_id']]) . '">' . e($d['company']) . '</a>' : '' ?><?= $d['vessel'] ? ' · ' . e($d['vessel']) : '' ?><?= $isX ? ' · <b>' . e(dn_wh_label((string)$d['wh_code'], (string)$d['warehouse'], (string)($d['wh_kind'] ?? ''))) . ' → ' . e(dn_wh_label((string)$d['to_wh_code'], (string)$d['to_warehouse'], (string)($d['to_wh_kind'] ?? ''))) . '</b>' : '' ?></p></div>
  <div class="btn-row">
    <a class="btn btn--ghost btn--sm" href="<?= url('delivery_note', ['id' => $id, 'format' => 'pdf']) ?>" target="_blank">PDF</a>
    <?php if ($full && !$isX && function_exists('em_card_html') && $d['status'] === 'issued'): ?><button class="btn btn--gold btn--sm" type="button" data-open-email>✉ <?= tt('em.send') ?></button><?php endif; ?>
    <?php if ($wh && $d['status'] === 'issued' && $d['kind'] !== 'back'): ?><form method="post" action="<?= $self ?>" data-lock data-prompt="<?= e(t('dn.cancel_q')) ?>" data-prompt-field="note"><?= csrf_field() ?><input type="hidden" name="action" value="dn_cancel"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="note" value=""><button class="btn btn--ghost btn--sm" type="submit">✕ <?= tt('dn.cancel') ?></button></form><?php endif; ?>
  </div>
</div>
<?php if ($meFor && !($isX && dn_can_receive($d) && $full)): /* R97-280: the receiver answers here as well as in the Service app */ ?>
<div class="card" id="dnme" style="border-left:4px solid #C9A227;">
  <div class="card-head"><h2>📱 <?= tt('dn.me_title') ?></h2><span class="hint"><?= tt('dn.me_hint') ?></span></div>
  <form method="post" action="<?= $self ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="dn_user_decide"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="field"><label for="dnme_note"><?= tt('dn.me_note') ?></label><input id="dnme_note" name="note" maxlength="2000"></div>
    <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit" name="decision" value="accepted">✓ <?= tt('dn.me_ok') ?></button><button class="btn btn--ghost btn--sm" type="submit" name="decision" value="disputed">↩ <?= tt('dn.acc_dispute') ?></button></div>
  </form>
</div>
<?php endif; ?>
<?= function_exists('dns_card') ? dns_card($d) : '' /* R97-364 */ ?>
<?= function_exists('drv_dn_block') ? drv_dn_block($d) : '' ?>
<div class="grid grid-2">
<div class="card">
  <h2><?= tt('dn.details') ?></h2>
  <div class="kv-grid">
    <div class="kv"><span><?= tt($isX ? 'dn.from_wh' : 'stk.warehouse') ?></span><b><?= e($x ? dn_wh_label((string)($d['wh_code'] ?? ''), (string)($d['warehouse'] ?? ''), (string)($d['wh_kind'] ?? '')) : ($d['warehouse'] ?: '—')) ?></b></div><?php if ($isX): ?><div class="kv"><span><?= tt('stk.to_wh') ?></span><b><?= e(dn_wh_label((string)$d['to_wh_code'], (string)$d['to_warehouse'], (string)($d['to_wh_kind'] ?? ''))) ?></b></div><?php endif; ?><div class="kv"><span><?= tt('po.ref') ?></span><b><?= e($d['ref_no'] ?: '—') ?></b></div>
    <div class="kv"><span><?= tt('po.carrier') ?></span><b><?= e($d['carrier'] ?: '—') ?></b></div><div class="kv"><span><?= tt('dn.attention') ?></span><b><?= e($d['attention'] ?: '—') ?></b></div>
    <div class="kv kv--full"><span><?= tt('dn.address') ?></span><b style="font-weight:400;"><?= implode('<br>', array_map('e', dn_recipient($d))) ?></b></div>
    <?php if ($d['receipt_no']): ?><div class="kv kv--full"><span><?= tt('po.receipt_no') ?></span><b><?= e($d['receipt_no']) ?><?= $d['po_no'] ? ' · <a href="' . url('purchase_order', ['id' => (int)$d['order_id']]) . '">' . e($d['po_no']) . '</a>' : '' ?></b></div><?php endif; ?>
    <?php if ($x2 && (!empty($d['to_user_id']) || ($full && dn_waits($d)))): /* R97-280 */ ?><div class="kv kv--full"><span>📱 <?= tt('dn.to_user') ?></span><b><?= e((string)($d['to_user_name'] ?? '') ?: '—') ?></b>
      <?php if ($full && dn_waits($d)): ?><form method="post" action="<?= $self ?>" data-lock style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px;"><?= csrf_field() ?><input type="hidden" name="action" value="dn_to_user"><input type="hidden" name="id" value="<?= $id ?>"><select name="to_user_id" style="min-width:220px;"><option value="0">—</option><?php foreach (staff_users() as $su): ?><option value="<?= (int)$su['id'] ?>"<?= (int)$su['id'] === (int)($d['to_user_id'] ?? 0) ? ' selected' : '' ?>><?= e((string)$su['full_name']) ?></option><?php endforeach; ?></select><button class="btn btn--ghost btn--sm" type="submit"><?= tt('btn.save') ?></button></form><span class="hint"><?= tt('dn.to_user_hint') ?></span><?php endif; ?></div><?php endif; ?>
    <?php if ($x && !empty($d['from_dn_no'])): ?><div class="kv kv--full"><span><?= tt('dn.from_dn') ?></span><b><a class="mono" href="<?= url('delivery_note', ['id' => (int)$d['from_dn_id']]) ?>"><?= e((string)$d['from_dn_no']) ?></a></b></div><?php endif; ?>
    <?php $retOf_ = function_exists('dn_ret_has') && dn_ret_has() && !empty($d['return_of_id']) ? one('SELECT id, dn_no FROM inv_delivery_notes WHERE id = ?', [(int)$d['return_of_id']]) : null; $rets_ = function_exists('dn_returns') ? dn_returns($id) : [];   /* R97-302 */
    if ($retOf_): ?><div class="kv kv--full"><span><?= tt('dn.ret_of_l') ?></span><b><a class="mono" href="<?= url('delivery_note', ['id' => (int)$retOf_['id']]) ?>"><?= e((string)$retOf_['dn_no']) ?></a></b></div><?php endif; ?>
    <?php if ($rets_): ?><div class="kv kv--full"><span><?= tt('dn.ret_notes') ?></span><b><?php foreach ($rets_ as $o): ?><a class="mono" href="<?= url('delivery_note', ['id' => (int)$o['id']]) ?>"><?= e((string)$o['dn_no']) ?></a> <span class="hint" style="display:inline;font-weight:400;">→ <?= e((string)($o['kind'] === 'transfer' ? $o['to_wh_code'] : $o['wh_code'])) ?> · <?= e(fmt_date($o['issued_at'])) ?></span> <?= dn_pill((string)$o['status']) ?> <?php endforeach; ?></b></div><?php endif; ?>
    <?php if ($onward): ?><div class="kv kv--full"><span><?= tt('dn.onward') ?></span><b><?php foreach ($onward as $o): ?><a class="mono" href="<?= url('delivery_note', ['id' => (int)$o['id']]) ?>"><?= e((string)$o['dn_no']) ?></a> <?= dn_pill((string)$o['status']) ?> <?php endforeach; ?></b></div><?php endif; ?>
    <?php if ($d['note']): ?><div class="kv kv--full"><span><?= tt('prq.note') ?></span><b style="white-space:pre-wrap;font-weight:400;"><?= e($d['note']) ?></b></div><?php endif; ?>
    <div class="kv"><span><?= tt('th.by') ?></span><b><?= e($d['user_name'] ?? '') ?></b></div><div class="kv"><span><?= tt('th.date') ?></span><b><?= e(fmt_datetime($d['created_at'])) ?></b></div>
  </div>
</div>
<div class="card">
  <?php if ($isX): /* R97-279: a transfer — on the way until the destination confirms, then onwards to the project */ ?>
  <h2>🔁 <?= tt('dn.xf_title') ?></h2><p class="hint"><?= tt('dn.xf_hint') ?></p>
  <div class="kv-grid">
    <div class="kv"><span><?= tt('prq.status') ?></span><b><?= $live ? dn_delivery_pill($d) : dn_pill($d['status']) ?></b></div>
    <?php if (in_array($dv, ['received', 'disputed'], true) && $d['accepted_at']): ?><div class="kv"><span><?= tt($dv === 'received' ? 'dn.recv_by' : 'dn.acc_answer_by') ?></span><b><?= e((string)$d['accepted_name']) ?> · <?= e(fmt_datetime((string)$d['accepted_at'])) ?> · <?= e(t('dn.via_' . ($d['accepted_via'] ?: 'portal'))) ?></b></div><?php if ($d['accepted_remark']): ?><div class="kv kv--full"><span><?= tt('prq.note') ?></span><b style="font-weight:400;white-space:pre-wrap;"><?= e((string)$d['accepted_remark']) ?></b></div><?php endif; endif; ?>
    <?php if (!empty($d['to_holder_id'])): ?><div class="kv"><span><?= tt('stk.wh_holder') ?></span><b><?= e((string) scalar('SELECT full_name FROM customer_users WHERE id = ?', [(int)$d['to_holder_id']])) ?></b></div><?php endif; ?>
    <?php if (!empty($d['to_vehicle'])): ?><div class="kv"><span><?= tt('stk.wh_vehicle') ?></span><b><?= e((string)$d['to_vehicle']) ?></b></div><?php endif; ?>
  </div>
  <?php if (dn_can_receive($d)): ?><form method="post" action="<?= $self ?>" data-lock style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="dn_receive"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="field"><label for="dn_rnote"><?= tt('dn.recv_note') ?></label><input id="dn_rnote" name="note" maxlength="600" placeholder="<?= tt('dn.recv_note_ph') ?>"></div>
    <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit">✓ <?= tt('dn.recv_btn') ?></button></div></form><?php endif; ?>
  <?php if ($live && $wh && ($d['project_id'] || dn_x3_has())): ?><h3 style="margin-top:14px;">🏗 <?= tt('dn.xf_next') ?></h3><p class="hint"><?= tt(dn_x3_has() ? 'dn.fw_next' : ($rsvN ? 'dn.xf_next_rsv' : 'dn.xf_next_free')) ?></p>
    <div class="btn-row"><?php if ($rsvN && $d['project_id'] && function_exists('whr_rows')): ?><a class="btn btn--ghost btn--sm" href="<?= url('warehouse_ready', ['project_id' => (int)$d['project_id']]) ?>">📦 <?= tt('whr.link') ?></a><?php endif; ?><?php if (dn_x3_has()): ?><a class="btn btn--gold btn--sm" href="<?= url('dn_forward', ['from' => $id]) ?>">🧩 <?= tt('dn.fw_btn') ?></a><?php else: ?><a class="btn <?= $rsvN ? 'btn--ghost' : 'btn--gold' ?> btn--sm" href="<?= url('delivery_notes', ['new' => 1, 'from_dn' => $id]) ?>">🚚 <?= tt('dn.xf_next_btn') ?></a><?php endif; ?></div><?php endif; ?>
  <?php elseif (!$full): ?><h2><?= tt('prq.flow') ?></h2><p class="hint"><?= tt('dn.flow') ?></p>
  <?php elseif (function_exists('em_card_html') && $d['status'] === 'issued'): ?>
  <h2><?= tt('dn.send_title') ?></h2><p class="hint"><?= tt('dn.send_hint') ?></p>
  <?= em_card_html(['kind' => 'dn', 'kinds' => ['dn' => t('et.k_dn')], 'company_id' => (int)($d['company_id'] ?? 0), 'ctx' => ['no' => $d['dn_no'], 'title' => (string)($d['ref_no'] ?: ''), 'vessel' => (string)($d['vessel'] ?? ''), 'customer' => (string)($d['company'] ?? ''), 'project' => (string)($d['project_code'] ?? ''), 'doc' => t('em.w_dn', ['no' => $d['dn_no']]), 'project_id' => (int)($d['project_id'] ?? 0)], 'people' => $people, 'atts' => [['dn:' . $id, $d['dn_no'] . '.pdf']], 'back' => $self]) ?>
  <?php else: ?><h2><?= tt('prq.flow') ?></h2><p class="hint"><?= tt('dn.flow') ?></p><?php endif; ?>
</div>
</div>
<?php if ($x && !$isX && $full): /* R97-279: where the note stands with its recipient */ ?>
<div class="grid grid-2">
<div class="card" id="dnacc">
  <div class="card-head"><h2>📬 <?= tt('dn.acc_title') ?></h2><span class="hint"><?= tt('dn.acc_hint') ?></span></div>
  <div class="kv-grid">
    <div class="kv"><span><?= tt('prq.status') ?></span><b><?= $live ? (dn_delivery_pill($d) ?: pill('mute', t('dn.d_open'))) : dn_pill($d['status']) ?></b></div>
    <?php if (in_array($dv, ['accepted', 'disputed'], true) && $d['accepted_at']): ?><div class="kv"><span><?= tt($dv === 'accepted' ? 'dn.recv_by' : 'dn.acc_answer_by') ?></span><b><?= e(trim((string)$d['accepted_name'] . ($d['accepted_role'] ? ', ' . $d['accepted_role'] : ''))) ?></b></div>
    <div class="kv"><span><?= tt('th.date') ?></span><b><?= e(fmt_datetime((string)$d['accepted_at'])) ?></b></div><div class="kv"><span><?= tt('dn.acc_how') ?></span><b><?= e(t('dn.via_' . ($d['accepted_via'] ?: 'portal'))) ?><?= $d['accepted_email'] ? ' · ' . e((string)$d['accepted_email']) : '' ?></b></div>
    <?php if ($d['accepted_remark']): ?><div class="kv kv--full"><span><?= tt('fsr.remark') ?></span><b style="font-weight:400;white-space:pre-wrap;"><?= e((string)$d['accepted_remark']) ?></b></div><?php endif; ?><?php endif; ?>
  </div>
  <?php if ($live && $dv !== 'accepted'): ?><details style="margin-top:10px;"><summary style="cursor:pointer;">🖊 <?= tt('dn.paper_title') ?></summary><p class="hint"><?= tt('dn.paper_hint') ?></p>
    <form method="post" action="<?= $self ?>" class="form-grid" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="dn_paper"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="field"><label for="dnp_name"><?= tt('sgn.name') ?> *</label><input id="dnp_name" name="name" required minlength="3" maxlength="90"></div>
      <div class="field"><label for="dnp_role"><?= tt('sgn.role') ?></label><input id="dnp_role" name="role" maxlength="80"></div>
      <div class="field field--full"><label for="dnp_note"><?= tt('prq.note') ?></label><input id="dnp_note" name="note" maxlength="600"></div>
      <div class="span2 btn-row"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="<?= tt('dn.paper_q') ?>">✓ <?= tt('dn.paper_btn') ?></button></div>
    </form></details><?php endif; ?>
</div>
<?php $dlDoc = 'dn'; $dlId = $id; require __DIR__ . '/_dl_card.php'; ?>
</div>
<?php endif; ?>
<div class="card">
  <h2><?= tt('prq.lines') ?> <span class="count"><?= count($L) ?></span></h2>
  <table class="tbl tbl--wrap"><thead><tr><th>#</th><th><?= tt('prq.item') ?></th><th><?= tt('prq.desc') ?></th><th class="num"><?= tt('prq.qty') ?></th><th><?= tt('stk.moves') ?></th><th><?= tt('prq.note') ?></th></tr></thead><tbody>
  <?php foreach ($L as $l): ?><tr><td><?= (int)$l['seq'] ?></td><td><?= $l['item_id'] ? ($full ? '<a href="' . url('inventory_item', ['id' => (int)$l['item_id']]) . '" class="mono">' . e($l['item_code']) . '</a>' : '<span class="mono">' . e($l['item_code']) . '</span>') : '<span class="hint">' . tt('prq.free_text') . '</span>' ?></td><td><?= e($l['description']) ?><?= $l['maker'] || $l['factory_code'] ? '<br><small class="hint">' . e(trim(($l['maker'] ?? '') . ' ' . ($l['factory_code'] ?? ''))) . '</small>' : '' ?><?= !empty($l['lots']) ? '<br><small class="mono">🧵 ' . e((string)$l['lots']) . '</small>' : '' ?></td><td class="num"><b><?= e(stk_qty((float)$l['qty'])) ?></b> <?= e($l['unit']) ?><?= !empty($fwSent[(int)$l['id']]) ? '<br><small class="hint">→ ' . e(t('dn.fw_sent_on', ['q' => stk_qty($fwSent[(int)$l['id']])])) . '</small>' : '' ?></td><td class="hint"><?= $l['move_id'] ? '↓ #' . (int)$l['move_id'] . (!empty($l['move_in_id']) ? ' · ↑ #' . (int)$l['move_in_id'] : '') : '—' ?><?= $l['pr_line_id'] ? ' · ' . 'PR #' . (int)$l['pr_line_id'] : '' ?><?php if ($l['item_id'] && $l['move_id'] && function_exists('sn_tracked') && sn_tracked((int)$l['item_id'])): $got = sn_of_move((int)$l['move_id']); $need = (int) round((float)$l['qty']) - count($got); $mvW = (int) scalar('SELECT warehouse_id FROM inv_moves WHERE id = ?', [(int)$l['move_id']]); $free = $need > 0 ? sn_in_stock((int)$l['item_id'], $mvW) : []; /* R97-252: the numbers that left on this note */ ?>
    <?= $got ? '<br><span class="mono" style="font-size:12px;color:inherit;">🔢 ' . e(implode(', ', $got)) . '</span>' : '' ?>
    <?php if ($need > 0 && $d['status'] === 'issued' && $full && function_exists('sn_can') && sn_can()): ?><details style="margin-top:4px;" open><summary style="cursor:pointer;color:#9A6B00;">🔢 <?= e(t('sn.to_write', ['n' => $need])) ?></summary><form method="post" action="<?= $self ?>" data-lock style="margin-top:4px;text-align:left;"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $isX ? 'dn_sn_xfer' : 'sn_attach' ?>"><input type="hidden" name="dn_id" value="<?= $id ?>"><input type="hidden" name="move_id" value="<?= (int)$l['move_id'] ?>">
      <?php if ($free): ?><div style="max-height:140px;overflow:auto;border:1px solid #E3E7EE;border-radius:6px;padding:4px 8px;margin-bottom:4px;"><?php foreach ($free as $fs): ?><label class="chk" style="display:block;"><input type="checkbox" name="pick[]" value="<?= e($fs['serial_no']) ?>"> <span class="mono"><?= e($fs['serial_no']) ?></span><?= $fs['asset_tag'] ? ' <span class="hint" style="display:inline;">' . e($fs['asset_tag']) . '</span>' : '' ?></label><?php endforeach; ?></div><?php endif; ?>
      <textarea name="serials" rows="2" data-plain placeholder="<?= tt('sn.numbers_ph') ?>" style="width:100%;min-width:200px;"></textarea><button class="btn btn--ghost btn--sm" type="submit"><?= tt('btn.save') ?></button></form></details><?php endif; ?><?php endif; ?></td><td class="hint"><?= e($l['note'] ?? '') ?></td></tr><?php endforeach; ?>
  </tbody><?php if ($L): $dnTot = dn_qty_totals($L); $dnFirst = true; /* R97-278 */ ?><tfoot><?php foreach ($dnTot as $dnU => $dnQ): ?><tr><th colspan="3" style="text-align:right;"><?= $dnFirst ? tt('dn.total_qty') . ' <span class="hint" style="display:inline;font-weight:400;">(' . e(t('dn.total_lines', ['n' => count($L)])) . ')</span>' : '' ?></th><th class="num"><?= e(trim(stk_qty((float)$dnQ) . ' ' . $dnU)) ?></th><th colspan="2"></th></tr><?php $dnFirst = false; endforeach; ?></tfoot><?php endif; ?></table>
</div>
<?php if (function_exists('dn_can_return') && dn_can_return($d)): $retDone_ = dn_returned($id); $retLeft_ = 0; foreach ($L as $l) if ((float)$l['qty'] - ($retDone_[(int)$l['id']] ?? 0) > 0.0005) $retLeft_++; $retSn_ = function_exists('sn_of_moves') ? sn_of_moves(array_column($L, 'move_id')) : []; $retHasPr_ = !$isX && (bool) array_filter($L, fn($l) => !empty($l['pr_line_id'])); /* R97-302 */ ?>
<div class="card" id="dnret" style="border-left:4px solid var(--cp-gold,#C9A227);">
  <div class="card-head"><h2>⤵ <?= tt('dn.ret_title') ?></h2><span class="hint"><?= tt($isX ? 'dn.ret_hint_x' : 'dn.ret_hint') ?></span></div>
  <?php if (!$retLeft_): ?><div class="empty"><?= tt('dn.ret_all_back') ?></div><?php else: ?>
  <form method="post" action="<?= $self ?>" id="dnret-f" autocomplete="off" data-lock data-confirm="<?= tt('dn.ret_confirm') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="dn_return"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="rpick_on" value="1">
  <div class="table-scroll"><table class="tbl tbl--wrap" data-nosort><thead><tr><th style="width:34px;" title="<?= tt('dn.ret_c_pick') ?>">✓</th><th>#</th><th><?= tt('prq.item') ?></th><th><?= tt('prq.desc') ?></th><th class="num"><?= tt('dn.ret_c_del') ?></th><th class="num"><?= tt('dn.ret_c_back') ?></th><th class="num" style="width:130px;"><?= tt('dn.ret_c_now') ?></th></tr></thead><tbody>
  <?php foreach ($L as $l): $rd_ = (float)($retDone_[(int)$l['id']] ?? 0); $lf_ = round((float)$l['qty'] - $rd_, 3); $sns_ = $l['move_id'] ? ($retSn_[(int)$l['move_id']] ?? []) : []; ?><tr><td><?php if ($lf_ > 0.0005): ?><input type="checkbox" class="ret-pick" name="rpick[<?= (int)$l['id'] ?>]" value="1" autocomplete="off" aria-label="<?= tt('dn.ret_c_pick') ?> <?= (int)$l['seq'] ?>" style="width:17px;height:17px;"><?php endif; ?></td><td><?= (int)$l['seq'] ?></td><td class="mono"><?= $l['item_id'] ? e((string)$l['item_code']) : '<span class="hint">' . tt('prq.free_text') . '</span>' ?></td><td><?= e($l['description']) ?>
      <?php if ($sns_ && $lf_ > 0.0005): ?><details style="margin-top:4px;"><summary style="cursor:pointer;color:#9A6B00;">🔢 <?= tt('dn.ret_sn') ?></summary><div style="max-height:140px;overflow:auto;border:1px solid #E3E7EE;border-radius:6px;padding:4px 8px;"><?php foreach ($sns_ as $sx_): ?><label class="chk" style="display:block;"><input type="checkbox" name="retsn[<?= (int)$l['id'] ?>][]" value="<?= e($sx_) ?>"> <span class="mono"><?= e($sx_) ?></span></label><?php endforeach; ?></div></details><?php endif; ?></td>
    <td class="num"><?= e(stk_qty((float)$l['qty'])) ?> <?= e($l['unit']) ?></td><td class="num"><?= $rd_ > 0 ? '<b>' . e(stk_qty($rd_)) . '</b>' : '<span class="hint">—</span>' ?></td>
    <td class="num"><?php if ($lf_ > 0.0005): ?><input type="number" class="ret-qty" name="ret[<?= (int)$l['id'] ?>]" min="0" max="<?= e((string)$lf_) ?>" step="any" inputmode="decimal" autocomplete="off" placeholder="<?= e(stk_qty($lf_)) ?>" style="width:110px;text-align:right;"><?php else: ?><span class="hint">✓</span><?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <div class="grid grid-3" style="margin-top:10px;">
    <div class="field"><label><?= tt('dn.ret_wh') ?> *</label><select name="to_warehouse_id" required data-nosearch><option value="">—</option><?php foreach (stk_warehouses() as $w_): if ($isX && (int)$w_['id'] === (int)$d['to_warehouse_id']) continue; ?><option value="<?= (int)$w_['id'] ?>"><?= e($w_['code'] . ' — ' . $w_['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('th.date') ?></label><input type="date" name="issued_at" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
    <div class="field"><label><?= tt('dn.ret_from') ?></label><input name="attention" maxlength="120" autocomplete="off" placeholder="<?= tt('dn.ret_from_ph') ?>"></div>
  </div>
  <div class="field"><label><?= tt('prq.note') ?></label><input name="note" maxlength="500" autocomplete="off" placeholder="<?= tt('dn.ret_note_ph') ?>"></div>
  <p class="hint" id="dnret-sum" data-t="<?= tt('dn.ret_sum') ?>" data-none="<?= tt('dn.ret_sum_none') ?>" style="margin:8px 0 0;font-weight:600;"></p>
  <?php if ($retHasPr_): ?><label class="chk"><input type="checkbox" name="rereserve" value="1"> <?= tt('dn.ret_rereserve') ?></label><?php endif; ?>
  <?php if ($d['kind'] === 'test'): /* R97-305: after testing — stay in stock, or on to a project or to production with a new note */ $nxP_ = all("SELECT id, project_code, name FROM projects WHERE status IN ('active','quoted','onhold','planned') OR id = ? ORDER BY project_code DESC LIMIT 400", [(int)$d['project_id']]); $nxS_ = all("SELECT sp.id, sp.project_id, sp.code, sp.name FROM subprojects sp WHERE sp.status IN ('active','quoted','onhold') OR sp.id = ? ORDER BY sp.sort_order, sp.code LIMIT 1500", [(int)$d['subproject_id']]); ?>
  <div class="grid grid-3" style="margin-top:6px;">
    <div class="field"><label><?= tt('dn.next') ?></label><select name="next" data-nosearch><option value=""><?= tt('dn.next_stock') ?></option><option value="project"><?= tt('dn.next_project') ?></option><option value="production"><?= tt('dn.next_production') ?></option></select></div>
    <div class="field"><label><?= tt('dn.next_p') ?></label><select name="next_project_id"><option value="">—</option><?php foreach ($nxP_ as $p_): ?><option value="<?= (int)$p_['id'] ?>"<?= (int)$p_['id'] === (int)$d['project_id'] ? ' selected' : '' ?>><?= e(($p_['project_code'] ?: '') . ' · ' . $p_['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('prq.subproject') ?></label><select name="next_subproject_id"><option value="">—</option><?php foreach ($nxS_ as $s_): ?><option value="<?= (int)$s_['id'] ?>"<?= (int)$s_['id'] === (int)$d['subproject_id'] ? ' selected' : '' ?>><?= e(($s_['code'] ?: '') . ' · ' . $s_['name']) ?></option><?php endforeach; ?></select></div>
  </div><p class="hint"><?= tt('dn.next_hint') ?></p>
  <?php endif; ?>
  <div class="btn-row" style="margin-top:8px;"><button class="btn btn--gold" type="submit">⤵ <?= tt('dn.ret_btn') ?></button></div>
  </form>
  <script nonce="<?= csp_nonce() ?>">(function(){ var f=document.getElementById('dnret-f'); if(!f) return; var sum=document.getElementById('dnret-sum');   /* R97-427: only the ticked lines can take a quantity, so nothing (the browser filling the form, the mouse wheel) can put a quantity on another line */
    function row(c){ var tr=c.closest('tr'), q=tr.querySelector('.ret-qty'), on=c.checked; tr.querySelectorAll('.ret-qty, input[name^="retsn["]').forEach(function(i){ i.disabled=!on; if(!on){ if(i.type==='checkbox') i.checked=false; else i.value=''; } }); tr.style.background=on?'rgba(201,162,39,.10)':''; return q; }
    function total(){ if(!sum) return; var n=0; f.querySelectorAll('.ret-pick:checked').forEach(function(c){ var q=c.closest('tr').querySelector('.ret-qty'); if(q&&parseFloat(q.value)>0) n++; }); sum.textContent=n?sum.dataset.t.replace('{n}',n):sum.dataset.none; }
    f.querySelectorAll('.ret-pick').forEach(function(c){ row(c); c.addEventListener('change',function(){ var q=row(c); if(c.checked&&q){ try{ q.focus(); }catch(e){} } total(); }); });
    f.addEventListener('input',total); f.addEventListener('wheel',function(e){ var t=e.target; if(t&&t.type==='number'&&document.activeElement===t) t.blur(); },{passive:true}); total(); })();</script><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($ev): /* R97-279: the log of the note */ $evTone = ['ship_edit' => 'gold', 'shipped' => 'green', 'ship_ready' => 'gold', 'transport' => 'navy', 'issued' => 'mute', 'sent' => 'gold', 'accepted' => 'green', 'paper' => 'green', 'received' => 'green', 'disputed' => 'bad', 'cancelled' => 'mute']; ?>
<div class="card" id="dnlog">
  <h2>🕓 <?= tt('dn.log') ?> <span class="count"><?= count($ev) ?></span></h2>
  <div class="table-scroll"><table class="tbl tbl--wrap"><thead><tr><th><?= tt('th.date') ?></th><th><?= tt('prq.status') ?></th><th><?= tt('th.by') ?></th><th><?= tt('prq.note') ?></th></tr></thead><tbody>
    <?php foreach ($ev as $x1): ?><tr><td class="date"><?= e(fmt_datetime((string)$x1['created_at'])) ?></td><td><?= pill($evTone[$x1['event']] ?? 'mute', t('dn.ev_' . $x1['event'])) ?></td><td><?= e((string)($x1['user_name'] ?? '')) ?><?= !$x1['user_id'] && in_array($x1['event'], ['accepted', 'disputed'], true) ? ' <span class="hint" style="display:inline;">(' . tt('dn.via_email') . ')</span>' : '' ?></td><td class="hint" style="white-space:pre-wrap;"><?= e((string)($x1['note'] ?? '')) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</div>
<?php endif; ?>
<?php layout_foot(); ?>
