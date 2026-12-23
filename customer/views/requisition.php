<?php
/** Procurement › Requisition — header, lines, budget check, approvals, issues, log (GAS-CP-R80-001).  ?p=requisition&id=N (0 = new) */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('prq_can') || !prq_can()) { http_response_code(403); layout_head(t('prq.title'), 'requisitions'); echo '<h1>' . tt('err.noaccess') . '</h1><p class="hint">' . tt('prq.noaccess_hint') . '</p>'; layout_foot(); return; }
$id = (int)($_GET['id'] ?? 0); $r = $id ? prq_load($id) : null;
if ($id && (!$r || !prq_can_view($r))) { http_response_code(404); layout_head(t('err.notfound'), 'requisitions'); echo '<h1>' . tt('err.notfound') . '</h1>'; layout_foot(); return; }
$edit = !$r || prq_can_edit($r); $admin = pr_admin(); $wh = pr_wh(); $mgmt = mgmt_can(); $priced = stk_price_visible();
$projects = all("SELECT id, project_code, name FROM projects WHERE status IN ('active','quoted','onhold','planned') OR id = ? ORDER BY project_code DESC LIMIT 400", [(int)($r['project_id'] ?? 0)]);
$subs = all("SELECT sp.id, sp.project_id, sp.code, sp.name FROM subprojects sp WHERE sp.status IN ('active','quoted','onhold') OR sp.id = ? ORDER BY sp.sort_order, sp.code LIMIT 1500", [(int)($r['subproject_id'] ?? 0)]);
$itOnly = function_exists('it_buyer') && it_buyer() && !is_cp_admin() && !prq_is_pm();   // R97-084: the IT department sees only the sub-projects opened for IT purchases
if ($itOnly) { $itS = array_map('intval', array_column(all('SELECT id FROM subprojects WHERE it_purchase = 1'), 'id')); $subs = array_values(array_filter($subs, fn($s) => in_array((int)$s['id'], $itS, true))); $itP = array_unique(array_map(fn($s) => (int)$s['project_id'], $subs)); $projects = array_values(array_filter($projects, fn($p) => in_array((int)$p['id'], $itP, true))); }
$preP = (int)($_GET['project_id'] ?? ($r['project_id'] ?? 0)); $preS = (int)($_GET['subproject_id'] ?? ($r['subproject_id'] ?? 0));
if (!$r && $preS && !$preP) $preP = (int) scalar('SELECT project_id FROM subprojects WHERE id = ?', [$preS]);
$lines = $r ? prq_lines($id) : []; $events = $r ? prq_events($id) : []; $B = $r && $r['subproject_id'] ? prq_budget((int)$r['subproject_id'], $id) : null;
$back = url('requisitions'); $sel = fn($a, $b) => (string)$a === (string)$b ? ' selected' : ''; $m = fn(?float $v) => prq_money($v, $r['currency'] ?? 'EUR');
$est = $r ? (float)($r['est_total'] ?? 0) : 0.0; $overNow = $B && ($B['parts_budget'] === null || $B['parts_budget'] <= 0 || $est > (float)$B['available']);
layout_head(($r ? $r['pr_no'] : t('prq.new')) . ' · ' . t('prq.title'), 'requisitions');
?>
<style>.prq-pick{position:relative}.prq-list{position:absolute;left:0;right:0;top:100%;z-index:20;background:var(--card,#fff);border:1px solid var(--line,#d9dee5);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);max-height:280px;overflow:auto}.prq-opt{padding:7px 10px;cursor:pointer;border-bottom:1px solid var(--line,#eef1f5);font-size:.92em}.prq-opt:hover{background:var(--navy-soft,#eef2f8)}.prq-opt small{color:var(--muted,#6b7280);display:block}.steps{list-style:none;padding:0;margin:0;display:grid;grid-template-columns:repeat(5,1fr);gap:4px;text-align:center}.steps li{padding:6px 4px;border-radius:8px;background:var(--line,#eef1f5);font-size:.85em}.steps li.done{background:var(--green,#2e7d32);color:#fff}.steps li.now{background:var(--gold,#c9a227);color:#1f3a5f;font-weight:600}.steps li.skip{opacity:.45;text-decoration:line-through}</style>
<p class="eyebrow"><a href="<?= $back ?>"><?= tt('prq.title') ?></a> › <?= $r ? e($r['pr_no']) : tt('prq.new') ?></p>
<div class="page-head">
  <div><h1>🧾 <?= $r ? e($r['pr_no']) : tt('prq.new') ?> <?= $r ? prq_pill($r['status']) : '' ?><?= $r && prq_prio_has() ? ' ' . prq_prio_pill($r['priority'] ?? 'normal') : '' ?><?= $r && (int)$r['over_budget'] && in_array($r['status'], ['submitted', 'mgmt', 'approved'], true) ? ' ' . pill('warn', t('prq.over')) : '' ?></h1>
    <?php if ($r && !empty($r['offer_id']) && function_exists('of_load') && ($rqO = of_load((int)$r['offer_id']))): /* R97-446 */ ?><p style="margin:0 0 4px;"><?= pill('navy', t('ob.proc_w_' . (($r['wanted'] ?? '') === 'po' ? 'po' : 'rfq'))) ?> <span class="hint"><?= tt('ob.proc_from') ?></span> <a href="<?= url('offer', ['id' => (int)$rqO['id']]) ?>"><b><?= e((string)$rqO['offer_no']) ?></b></a></p><?php endif; ?>
    <?php if ($r): ?><p class="lede" style="margin-bottom:0;"><?= pr_link((int)$r['project_id'], $r['project_code'], $r['project_name']) ?><?= $r['subproject_id'] ? ' › <a href="' . url('subproject', ['id' => (int)$r['subproject_id'], 'tab' => 'procurement']) . '">' . e($r['sub_code'] . ' · ' . $r['sub_name']) . '</a>' : '' ?> · <?= tt('prq.p_' . $r['purpose']) ?> · <?= e($r['requester_name'] ?? '') ?><?= $r['discipline'] ? ' (' . e($r['discipline']) . ')' : '' ?></p><?php endif; ?></div>
  <div class="btn-row">
    <?php if ($r && $r['status'] === 'draft' && $edit): ?><form method="post" action="<?= url('requisition', ['id' => $id]) ?>" data-lock data-confirm="<?= e(t('prq.submit_q')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="prq_submit"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn--gold btn--sm" type="submit"<?= $lines ? '' : ' disabled' ?>>➤ <?= tt('prq.submit') ?></button></form><?php endif; ?>
    <?php if ($r && (($r['requester_id'] == $u['id'] && in_array($r['status'], ['draft', 'submitted'], true)) || ($admin && in_array($r['status'], ['draft', 'submitted', 'mgmt', 'approved'], true)))): ?><form method="post" action="<?= url('requisition', ['id' => $id]) ?>" data-lock data-confirm="<?= e(t('prq.cancel_q')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="prq_cancel"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn--ghost btn--sm" type="submit">✕ <?= tt('prq.cancel') ?></button></form><?php endif; ?>
    <?php if ($r && function_exists('prq_delete_block') && prq_delete_block($r) === null): ?><form method="post" action="<?= url('requisition', ['id' => $id]) ?>" data-lock data-prompt="<?= e(t('po.delete_q', ['no' => $r['pr_no']])) ?>" data-prompt-field="note"><?= csrf_field() ?><input type="hidden" name="action" value="prq_delete"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="note" value=""><button class="btn btn--ghost btn--sm" type="submit" style="color:#9B2C2C;">🗑 <?= tt('btn.delete') ?></button></form><?php elseif ($r && $admin && function_exists('prq_delete_block') && in_array($r['status'], ['draft', 'rejected', 'cancelled'], true)): ?><span class="hint">🗑 <?= e((string)prq_delete_block($r)) ?></span><?php endif; ?>
  </div>
</div>

<?php $prfOn = $r && function_exists('prf_has') && prf_has() && function_exists('hrf_html'); $prfX = $prfOn ? prf_flow($r) : null; if ($prfX): /* R97-343: where this requisition stands */ ?>
<div class="card card--tight" id="prf-flow" style="margin-bottom:12px;"><?= hrf_html($prfX['steps']) ?></div>
<?php endif; ?>
<?php if ($r && $priced): ?>
<div class="kpi kpi--4" style="margin-bottom:10px;">
  <div class="stat gold"><b><?= e($m($est)) ?></b><?= tt('prq.estimate') ?><span class="s"><?= tt('prq.estimate_hint') ?></span></div>
  <div class="stat"><b><?= e($B && $B['parts_budget'] !== null ? $m($B['parts_budget']) : '—') ?></b><?= tt('prq.b_parts') ?><span class="s"><?= $r['subproject_id'] ? tt('prq.b_parts_hint') : tt('prq.b_nosub') ?></span></div>
  <div class="stat"><b><?= e($B ? $m($B['committed'] + $B['actual']) : '—') ?></b><?= tt('prq.b_used') ?><span class="s"><?= $B ? e(t('prq.b_used_hint', ['c' => $m($B['committed']), 'a' => $m($B['actual'])])) : '' ?></span></div>
  <div class="stat<?= $B && $B['available'] !== null && $est > $B['available'] ? ' red' : '' ?>"><b><?= e($B && $B['available'] !== null ? $m($B['available']) : '—') ?></b><?= tt('prq.b_avail') ?><span class="s"><?= $B && $B['available'] !== null && $est > $B['available'] ? e(t('prq.over_by', ['v' => $m($est - $B['available'])])) : tt('prq.b_avail_hint') ?></span></div>
</div>
<?php endif; ?>

<div class="grid grid-2">
<div class="card">
  <h2><?= tt('prq.header') ?></h2>
  <?php if ($edit): ?>
  <form method="post" action="<?= url('requisition', ['id' => $id]) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="prq_save"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="form-grid">
      <div class="field"><label><?= tt('prq.project') ?> *</label><select name="project_id" id="prq-p" required><option value=""><?= tt('flt.any') ?></option><?php foreach ($projects as $p): ?><option value="<?= (int)$p['id'] ?>"<?= $sel($p['id'], $preP) ?>><?= e(($p['project_code'] ?: '') . ' · ' . $p['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('prq.subproject') ?></label><select name="subproject_id" id="prq-s"><option value="">—</option><?php foreach ($subs as $s): ?><option value="<?= (int)$s['id'] ?>" data-p="<?= (int)$s['project_id'] ?>"<?= $sel($s['id'], $preS) ?>><?= e(($s['code'] ?: '') . ' · ' . $s['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('prq.purpose') ?></label><select name="purpose"><?php foreach (PRQ_PURPOSE as $pp): ?><option value="<?= $pp ?>"<?= $sel($pp, $r['purpose'] ?? 'project') ?>><?= tt('prq.p_' . $pp) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('prq.need') ?></label><input type="date" name="need_date" value="<?= e($r['need_date'] ?? '') ?>"></div>
      <?php if (prq_prio_has()): ?><div class="field"><label><?= tt('si.priority') ?> *</label><select name="priority" required data-nosearch><?php if (!$r): ?><option value="">…</option><?php endif; ?><?php foreach (PRQ_PRIORITIES as $pp): ?><option value="<?= $pp ?>"<?= $r && ($r['priority'] ?? 'normal') === $pp ? ' selected' : '' ?>><?= tt('si.prio_' . $pp) ?></option><?php endforeach; ?></select></div><?php endif; ?>
      <div class="field field--full"><label><?= tt('prq.r_title') ?></label><input name="title" maxlength="160" value="<?= e($r['title'] ?? '') ?>" placeholder="<?= tt('prq.r_title_ph') ?>"></div>
      <div class="field field--full"><label><?= tt('prq.note') ?></label><textarea name="note" rows="2"><?= e($r['note'] ?? '') ?></textarea></div>
    </div>
    <div class="btn-row"><button class="btn btn--sm" type="submit"><?= $r ? tt('prq.save') : tt('prq.create') ?></button><?php if (!$r): ?><span class="hint"><?= tt('prq.create_hint') ?></span><?php endif; ?></div>
  </form>
  <script nonce="<?= csp_nonce() ?>">(function(){var p=document.getElementById('prq-p'),s=document.getElementById('prq-s');if(!p||!s)return;function f(){var v=p.value;Array.prototype.forEach.call(s.options,function(o){if(!o.value)return;var on=!v||o.getAttribute('data-p')===v;o.hidden=!on;o.disabled=!on;});if(s.selectedOptions[0]&&s.selectedOptions[0].disabled)s.value='';}p.addEventListener('change',f);f();})();</script>
  <?php else: ?>
  <div class="kv-grid">
    <div class="kv"><span><?= tt('prq.purpose') ?></span><b><?= tt('prq.p_' . $r['purpose']) ?></b></div><div class="kv"><span><?= tt('prq.need') ?></span><b><?= fmt_date($r['need_date']) ?></b></div>
    <?php if (!empty($r['vessel'])): ?><div class="kv"><span><?= tt('th.vessel') ?></span><b><?= e((string)$r['vessel']) ?></b></div><?php endif; ?>
    <?php if (prq_prio_has()): ?><div class="kv"><span><?= tt('si.priority') ?></span><b><?= prq_prio_pill($r['priority'] ?? 'normal') ?></b><?php if (in_array($r['status'], ['submitted', 'mgmt', 'approved'], true) && ((int)$r['requester_id'] === (int)current_user()['id'] || pr_admin() || (function_exists('mgmt_can') && mgmt_can()))): ?> <form method="post" action="<?= url('requisition', ['id' => (int)$r['id']]) ?>" class="inline" data-lock style="display:inline-flex;gap:4px;"><?= csrf_field() ?><input type="hidden" name="action" value="prq_priority"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><select name="priority" data-nosearch><?php foreach (PRQ_PRIORITIES as $pp): ?><option value="<?= $pp ?>"<?= ($r['priority'] ?? 'normal') === $pp ? ' selected' : '' ?>><?= tt('si.prio_' . $pp) ?></option><?php endforeach; ?></select><button class="btn btn--ghost btn--sm" type="submit"><?= tt('si.prio_set') ?></button></form><?php endif; ?></div><?php endif; ?>
    <div class="kv"><span><?= tt('prq.requester') ?></span><b><?= e($r['requester_name'] ?? '') ?></b></div><div class="kv"><span><?= tt('prq.submitted') ?></span><b><?= fmt_datetime($r['submitted_at']) ?></b></div>
    <?php if ($r['approved_at']): ?><div class="kv"><span><?= tt('prq.procurement') ?></span><b><?= e($r['approved_name']) ?> · <?= fmt_datetime($r['approved_at']) ?></b></div><div class="kv"><span><?= tt('prq.reason') ?></span><b><?= e($r['approval_note'] ?: '—') ?></b></div><?php endif; ?>
    <?php if ($r['mgmt_at']): ?><div class="kv"><span><?= tt('prq.management') ?></span><b><?= e($r['mgmt_name']) ?> · <?= fmt_datetime($r['mgmt_at']) ?></b></div><div class="kv"><span><?= tt('prq.reason') ?></span><b><?= e($r['mgmt_note'] ?: '—') ?></b></div><?php endif; ?>
    <?php if ($r['title']): ?><div class="kv kv--full"><span><?= tt('prq.r_title') ?></span><b><?= e($r['title']) ?></b></div><?php endif; ?>
    <?php if ($r['note']): ?><div class="kv kv--full"><span><?= tt('prq.note') ?></span><b style="white-space:pre-wrap;font-weight:400;"><?= e($r['note']) ?></b></div><?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<div class="card">
  <?php if ($r && $r['status'] === 'submitted' && $admin): ?>
  <h2><?= tt('prq.decide') ?></h2>
  <p class="hint"><?= $overNow ? ($B && $B['parts_budget'] !== null && $B['parts_budget'] > 0 ? tt('prq.decide_over') : ($r['purpose'] === 'project' ? tt('prq.decide_nobudget') : tt('prq.decide_nonproject'))) : tt('prq.decide_ok') ?></p>
  <form method="post" action="<?= url('requisition', ['id' => $id]) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="prq_decide"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="field"><label><?= tt('prq.reason') ?><?= $overNow && $r['purpose'] === 'project' ? ' *' : '' ?></label><textarea name="note" rows="2" maxlength="400" placeholder="<?= tt('prq.reason_ph') ?>"></textarea></div>
    <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit" name="decision" value="approve">✓ <?= $overNow && $r['purpose'] === 'project' ? tt('prq.to_mgmt') : tt('prq.approve') ?></button><button class="btn btn--ghost btn--sm" type="submit" name="decision" value="reject" data-confirm="<?= e(t('prq.reject_q')) ?>">✕ <?= tt('prq.reject') ?></button></div>
  </form>
  <?php elseif ($r && $r['status'] === 'mgmt' && $mgmt): ?>
  <h2><?= tt('prq.mgmt_decide') ?></h2>
  <p class="hint"><?= e(t('prq.mgmt_lede', ['who' => $r['approved_name'] ?? '', 'why' => $r['approval_note'] ?? ''])) ?></p>
  <form method="post" action="<?= url('requisition', ['id' => $id]) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="prq_mgmt"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="field"><label><?= tt('prq.reason') ?></label><textarea name="note" rows="2" maxlength="400"></textarea></div>
    <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit" name="decision" value="approve">✓ <?= tt('prq.approve') ?></button><button class="btn btn--ghost btn--sm" type="submit" name="decision" value="reject" data-confirm="<?= e(t('prq.reject_q')) ?>">✕ <?= tt('prq.reject') ?></button></div>
  </form>
  <?php else: ?>
  <h2><?= tt('prq.flow') ?></h2>
  <ol class="steps">
    <?php $st = $r['status'] ?? 'draft'; $order = ['draft', 'submitted', 'mgmt', 'approved', 'closed']; $pos = array_search($st, $order, true); if ($pos === false) $pos = -1;
    foreach ([['draft', 'prq.f_draft'], ['submitted', 'prq.f_submitted'], ['mgmt', 'prq.f_mgmt'], ['approved', 'prq.f_approved'], ['closed', 'prq.f_closed']] as [$k, $lbl]): $i = array_search($k, $order, true); $cls = $i < $pos ? 'done' : ($i === $pos ? 'now' : ''); if ($k === 'mgmt' && $r && !(int)$r['over_budget'] && $pos > 2) $cls = 'skip'; ?>
      <li class="<?= $cls ?>"><?= tt($lbl) ?></li>
    <?php endforeach; ?>
  </ol>
  <?php if ($r && in_array($r['status'], ['rejected', 'cancelled'], true)): ?><p><?= prq_pill($r['status']) ?> <?= e($r['status'] === 'rejected' ? ($r['mgmt_note'] ?: $r['approval_note'] ?: '') : '') ?></p><?php endif; ?>
  <p class="hint"><?= tt('prq.flow_hint') ?></p>
  <?php endif; ?>
</div>
</div>

<?php if ($r): ?>
<div class="card">
  <div class="page-head" style="margin-bottom:6px;"><div><h2 style="margin:0;"><?= tt('prq.lines') ?> <span class="hint" style="font-weight:400;">(<?= count($lines) ?>)</span></h2></div></div>
  <?= function_exists('bom_price_bar') ? bom_price_bar('pr', $r, $lines) : '' ?>
  <table class="tbl tbl--wrap">
    <thead><tr><th>#</th><th><?= tt('prq.item') ?></th><th><?= tt('prq.desc') ?></th><th class="num"><?= tt('prq.qty') ?></th><th class="num"><?= tt('prq.stock') ?></th><th class="num"><?= tt('prq.reserved') ?></th><th class="num"><?= tt('prq.issued') ?></th><?php if ($priced): ?><th class="num"><?= tt('prq.est_unit') ?></th><th class="num"><?= tt('prq.est_line') ?></th><?php endif; ?><th><?= tt('prq.need') ?></th><th><?= tt('prq.status') ?></th><th></th></tr></thead>
    <tbody>
    <?php if (!$lines): ?><tr><td colspan="12" class="hint"><?= tt('prq.no_lines') ?></td></tr><?php endif; ?>
    <?php foreach ($lines as $l): $free = (float)$l['on_hand'] - (float)$l['reserved_all']; $left = (float)$l['qty_reserved'];   /* received quantities are moved into the reservation at goods receipt (R80-004) */ ?>
      <tr>
        <td><?= (int)$l['seq'] ?></td>
        <td><?php if ($l['item_id']): ?><a href="<?= url('inventory_item', ['id' => (int)$l['item_id']]) ?>" style="font-family:var(--mono);"><?= e($l['item_code']) ?></a><?php else: ?><span class="hint"><?= tt('prq.free_text') ?></span><?php endif; ?><?php if ($l['maker'] || $l['part_no']): ?><br><small class="hint"><?= e(trim(($l['maker'] ?? '') . ' ' . ($l['part_no'] ?? ''))) ?></small><?php endif; ?></td>
        <td><?= e($l['description']) ?><?php if ($l['note']): ?><br><small class="hint"><?= e($l['note']) ?></small><?php endif; ?></td>
        <td class="num"><?= stk_qty((float)$l['qty']) ?> <?= e($l['unit']) ?></td>
        <td class="num"><?= $l['item_id'] ? stk_qty((float)$l['on_hand']) . ' <small class="hint">(' . stk_qty($free) . ')</small>' : '—' ?></td>
        <td class="num"><?= (float)$l['qty_reserved'] > 0 ? stk_qty((float)$l['qty_reserved']) : '—' ?></td>
        <td class="num"><?= (float)$l['qty_issued'] > 0 ? stk_qty((float)$l['qty_issued']) : '—' ?></td>
        <?php if ($priced): ?><td class="num"><?= $l['est_price'] !== null ? e(number_format((float)$l['est_price'], 2, ',', '.')) : '—' ?><?php if ($l['price_origin']): ?><br><small class="hint"><?= e($l['price_origin']) ?></small><?php endif; ?><?= function_exists('bom_price_hint') ? bom_price_hint($l, $r) : '' ?></td><td class="num"><?= $l['est_price'] !== null ? e($m((float)$l['qty'] * (float)$l['est_price'])) : '—' ?></td><?php endif; ?>
        <td><?= fmt_date($l['need_date']) ?></td>
        <td><?= prq_line_pill($l['status']) ?></td>
        <td class="num" style="white-space:nowrap;">
          <?php if ($edit): ?><button class="btn btn--ghost btn--sm" type="button" data-edit-line='<?= e(json_encode(['id' => (int)$l['id'], 'item_id' => (int)$l['item_id'], 'code' => $l['item_code'], 'description' => $l['description'], 'maker' => $l['maker'], 'part_no' => $l['part_no'], 'unit' => $l['unit'], 'qty' => (float)$l['qty'], 'est_price' => $l['est_price'], 'need_date' => $l['need_date'], 'note' => $l['note']])) ?>'>✎</button>
            <form method="post" action="<?= url('requisition', ['id' => $id]) ?>" style="display:inline" data-lock data-confirm="<?= e(t('prq.del_line_q')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="prq_line_del"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="line_id" value="<?= (int)$l['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit">🗑</button></form><?php endif; ?>
          <?php if (pr_admin() && $r['status'] === 'approved' && (float)$l['qty_reserved'] > 0.0005): /* R97-213 */ ?><form method="post" action="<?= url('requisition', ['id' => $id]) ?>" style="display:inline" data-lock data-prompt="<?= e(t('prq.rel_q', ['q' => stk_qty((float)$l['qty_reserved'])])) ?>" data-prompt-field="note"><?= csrf_field() ?><input type="hidden" name="action" value="prq_line_release"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="line_id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="note" value=""><button class="btn btn--ghost btn--sm" type="submit" title="<?= e(t('prq.rel_hint')) ?>">↩ <?= tt('prq.rel_btn') ?></button></form><?php endif; ?>
          <?php if ($wh && $r['status'] === 'approved' && $l['item_id'] && $left > 0.0005 && in_array($l['status'], ['reserved', 'to_buy', 'received'], true)): ?>
            <form method="post" action="<?= url('requisition', ['id' => $id]) ?>" style="display:inline-flex;gap:4px;align-items:center;" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="prq_issue"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="line_id" value="<?= (int)$l['id'] ?>"><input name="qty" type="number" step="0.001" min="0.001" max="<?= $left ?>" value="<?= $left ?>" style="width:5.5em;" title="<?= tt('prq.issue_qty') ?>"><button class="btn btn--sm" type="submit" title="<?= tt('prq.issue_hint') ?>">📤 <?= tt('prq.issue') ?></button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <?php /* R97-108: the approved requisition goes to draft purchase orders, one per supplier — the same step as from a BOM */
  $rPos = $r && function_exists('prq_pos') ? prq_pos($id) : []; $rCan = $r && function_exists('prq_po_can') && prq_po_can($r); $rPlan = $rCan ? prq_po_plan($id) : null;
  if ($rPos || ($rPlan && ($rPlan['groups'] || $rPlan['none']))): ?>
  <div id="to-po" style="margin-top:14px;">
    <h3 style="margin:0 0 6px;">🛒 <?= tt('prq.po_title') ?></h3>
    <?php if ($rPos): ?><p style="margin:0 0 6px;"><?php foreach ($rPos as $x): ?><a href="<?= url('purchase_order', ['id' => (int)$x['id']]) ?>" style="font-family:var(--mono);"><?= e($x['po_no']) ?></a> <?= po_pill($x['status']) ?> <span class="hint"><?= e((string)$x['supplier']) ?> · <?= (int)$x['n_lines'] ?></span> &nbsp; <?php endforeach; ?></p><?php endif; ?>
    <?php if ($rPlan && ($rPlan['groups'] || $rPlan['none'])): ?>
    <p class="hint" style="margin:0 0 6px;"><?= tt('prq.po_hint') ?></p>
    <form method="post" action="<?= url('requisition', ['id' => $id]) ?>#to-po" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="prq_to_po"><input type="hidden" name="id" value="<?= $id ?>">
      <table class="tbl tbl--compact"><thead><tr><th><?= tt('po.supplier') ?></th><th><?= tt('prq.lines') ?></th><th><?= tt('bom.po_what') ?></th></tr></thead><tbody>
        <?php foreach ($rPlan['groups'] as $g): ?><tr><td><b><?= e($g['name']) ?></b></td><td><?= count($g['lines']) ?></td><td class="hint"><?= e(mb_strimwidth(implode(' · ', array_map(fn($l) => (string)($l['item_code'] ?: $l['part_no'] ?: $l['description']), $g['lines'])), 0, 160, '…')) ?></td></tr><?php endforeach; ?>
        <?php if ($rPlan['none']): ?><tr><td><select name="supplier_id" style="max-width:260px;"><option value=""><?= tt('bom.po_later') ?></option><?php foreach (sup_options('active') as $sx): ?><option value="<?= (int)$sx['id'] ?>"><?= e(function_exists('sup_opt_label') ? sup_opt_label($sx) : $sx['name']) ?></option><?php endforeach; ?></select><p class="hint" style="margin:2px 0 0;"><?= tt('bom.po_nosup') ?></p></td><td><?= count($rPlan['none']) ?></td><td class="hint"><?= e(mb_strimwidth(implode(' · ', array_map(fn($l) => (string)($l['item_code'] ?: $l['part_no'] ?: $l['description']), $rPlan['none'])), 0, 160, '…')) ?></td></tr><?php endif; ?>
      </tbody></table>
      <div class="btn-row" style="margin-top:6px;"><button class="btn btn--gold btn--sm" type="submit"><?= tt('prq.po_btn') ?></button></div>
    </form>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <?php if ($r && $edit && function_exists('prq_import_bom')): ?>
  <form method="post" action="<?= url('requisition', ['id' => $id]) ?>" enctype="multipart/form-data" data-lock style="margin-top:14px;"><?= csrf_field() ?><input type="hidden" name="action" value="prq_import_bom"><input type="hidden" name="id" value="<?= $id ?>">
    <h3 style="margin:0 0 6px;">📑 <?= tt('prq.imp_title') ?></h3>
    <div class="btn-row"><input type="file" name="file" accept=".xlsx" required><button class="btn btn--sm" type="submit">⤒ <?= tt('po.imp_btn') ?></button><a class="btn btn--ghost btn--sm" href="<?= url('bom_template') ?>">⤓ <?= tt('bom.imp_template') ?></a></div>
    <p class="hint" style="margin:6px 0 0;"><?= tt('po.imp_hint') ?></p>
  </form>
  <?php endif; ?>
  <?php if ($r && function_exists('line_sim_card')) echo line_sim_card('pr', $id, url('requisition', ['id' => $id]));   // R97-107 ?>
  <?php if ($edit): ?>
  <h3 id="line-form-title" style="margin-top:14px;"><?= tt('prq.add_line') ?></h3>
  <form method="post" action="<?= url('requisition', ['id' => $id]) ?>" id="line-form" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="prq_line_save"><input type="hidden" name="request_id" value="<?= $id ?>"><input type="hidden" name="line_id" id="lf-id" value="0"><input type="hidden" name="item_id" id="lf-item" value="">
    <div class="form-grid">
      <div class="field field--full prq-pick"><label><?= tt('prq.item') ?> <span class="hint"><?= tt('prq.item_pick_hint') ?></span></label><input id="lf-q" autocomplete="off" placeholder="<?= tt('po.item_ph') ?>"><div id="lf-list" class="prq-list is-hidden"></div><div id="lf-chosen" class="hint"></div></div>
      <?php if (pr_admin()): ?><div id="lf-new" class="field field--full is-hidden" style="background:var(--bg-soft,#F6F7F9); border:1px dashed var(--line,#D9DEE5); border-radius:8px; padding:8px 10px;"><input type="hidden" name="new_item" id="lf-newflag" value=""><b>➕ <?= tt('po.new_item') ?></b> <span class="hint"><?= tt('prq.new_item_hint') ?></span>
        <div class="grid grid-2" style="margin-top:6px;"><div class="field"><label><?= tt('stk.code') ?> *</label><input name="new_code" id="lf-newcode" maxlength="60" placeholder="<?= tt('po.new_code_ph') ?>"></div><div class="field"><label><?= tt('stk.category') ?></label><select name="new_category_id"><option value="">—</option><?php foreach (stk_categories() as $cc): ?><option value="<?= (int)$cc['id'] ?>"><?= e($cc['name']) ?></option><?php endforeach; ?></select></div></div>
        <button class="btn btn--ghost btn--sm" type="button" id="lf-newcancel">✕ <?= tt('btn.cancel') ?></button></div><?php endif; ?>
      <div class="field field--full"><label><?= tt('prq.desc') ?> *</label><input name="description" id="lf-desc" maxlength="255" required></div>
      <div class="field"><label><?= tt('stk.maker') ?></label><input name="maker" id="lf-maker" maxlength="80"></div>
      <div class="field"><label><?= tt('stk.factory_code') ?></label><input name="part_no" id="lf-pn" maxlength="80"></div>
      <div class="field"><label><?= tt('prq.qty') ?> *</label><input name="qty" id="lf-qty" type="number" step="0.001" min="0.001" required></div>
      <div class="field"><label><?= tt('stk.unit') ?></label><select name="unit" id="lf-unit"><?php foreach (STK_UNITS as $un): ?><option value="<?= $un ?>"><?= $un ?></option><?php endforeach; ?></select></div>
      <?php if ($priced): ?><div class="field"><label><?= tt('prq.est_unit') ?> <span class="hint"><?= tt('prq.est_unit_hint') ?></span></label><input name="est_price" id="lf-price" type="number" step="0.0001" min="0"></div><?php endif; ?>
      <div class="field"><label><?= tt('prq.need') ?></label><input name="need_date" id="lf-need" type="date"></div>
      <div class="field field--full"><label><?= tt('prq.note') ?></label><input name="note" id="lf-note" maxlength="255"></div>
    </div>
    <div class="btn-row"><button class="btn btn--sm" type="submit" id="lf-btn"><?= tt('prq.add_line') ?></button><button class="btn btn--ghost btn--sm" type="button" id="lf-reset"><?= tt('prq.clear') ?></button></div>
  </form>
  <script nonce="<?= csp_nonce() ?>">
  (function(){
    var q=document.getElementById('lf-q'),list=document.getElementById('lf-list'),ch=document.getElementById('lf-chosen'),item=document.getElementById('lf-item'),desc=document.getElementById('lf-desc'),mk=document.getElementById('lf-maker'),pn=document.getElementById('lf-pn'),un=document.getElementById('lf-unit'),pr=document.getElementById('lf-price'),t=null,url=<?= json_encode(url('prq_items')) ?>;
    function esc(s){return String(s==null?'':s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
    var NEWI=<?= json_encode(t('po.new_item')) ?>,nw=document.getElementById('lf-new'),nwf=document.getElementById('lf-newflag'),nwc=document.getElementById('lf-newcode');
    function newItem(){clear();if(!nw)return;nw.classList.remove('is-hidden');nwf.value='1';item.value='';mk.readOnly=pn.readOnly=false;desc.value=q.value.trim();mk.value='';pn.value='';nwc.value='';if(un)un.value='pcs';ch.textContent=NEWI;list.classList.add('is-hidden');nwc.focus();}
    if(nw){document.getElementById('lf-newcancel').addEventListener('click',function(){nw.classList.add('is-hidden');nwf.value='';ch.textContent='';});[mk,pn].forEach(function(f){f.addEventListener('input',function(){if(nwf.value==='1'&&!nwc.dataset.typed)nwc.value=((mk.value?mk.value.slice(0,3).toUpperCase()+'.':'')+pn.value).replace(/[^A-Za-z0-9._\-\/+ ]+/g,'');});});nwc.addEventListener('input',function(){nwc.dataset.typed='1';});}
    function render(rows){list.innerHTML='';rows.forEach(function(it){var d=document.createElement('div');d.className='prq-opt';d.innerHTML='<b>'+esc(it.code)+'</b> '+esc(it.desc)+' <small>'+esc(it.maker||'')+' '+esc(it.pn||'')+' · <?= e(t('prq.free')) ?> '+it.free+' '+esc(it.unit)+(it.price!=null?' · '+it.price+' '+esc(it.cur):'')+'</small>';d.addEventListener('click',function(){choose(it);});list.appendChild(d);});if(nw){var n=document.createElement('div');n.className='prq-opt';n.innerHTML='<b>➕ '+esc(NEWI)+'</b>';n.addEventListener('click',newItem);list.appendChild(n);}if(list.children.length)list.classList.remove('is-hidden');else list.classList.add('is-hidden');}
    q.addEventListener('focus',function(){if(q.value.trim().length<2){fetch(url+'&recent=1&q=',{credentials:'same-origin'}).then(function(r){return r.json();}).then(render).catch(function(){});}});
    function choose(it){if(nw){nw.classList.add('is-hidden');nwf.value='';}item.value=it.id;desc.value=it.desc||'';mk.value=it.maker||'';pn.value=it.pn||'';if(un)un.value=it.unit||'pcs';if(pr&&it.price!=null)pr.value=it.price;q.value=it.code;ch.textContent=it.code+' · '+(it.desc||'')+' · <?= e(t('prq.free')) ?> '+it.free;list.classList.add('is-hidden');mk.readOnly=pn.readOnly=true;}
    function clear(){item.value='';ch.textContent='';mk.readOnly=pn.readOnly=false;}
    var _rs=document.getElementById('lf-reset');if(_rs)_rs.addEventListener('click',function(){if(nw){nw.classList.add('is-hidden');nwf.value='';}});
    q.addEventListener('change',function(){var v=q.value.trim();if(v.length<2||item.value)return;fetch(url+'&q='+encodeURIComponent(v),{credentials:'same-origin'}).then(function(r){return r.json();}).then(function(rows){if(item.value||q.value.trim()!==v)return;var lv=v.toLowerCase(),m=rows.filter(function(it){return String(it.code||'').toLowerCase()===lv;});if(!m.length)m=rows.filter(function(it){return String(it.pn||'').toLowerCase()===lv;});if(m.length===1)choose(m[0]);}).catch(function(){});});   /* R97-115: a code typed in full picks its item */
    q.addEventListener('input',function(){clear();var v=q.value.trim();clearTimeout(t);if(v.length<2){list.classList.add('is-hidden');return;}t=setTimeout(function(){fetch(url+'&q='+encodeURIComponent(v),{credentials:'same-origin'}).then(function(r){return r.json();}).then(render).catch(function(){});},220);});
    document.addEventListener('click',function(e){if(!list.contains(e.target)&&e.target!==q)list.classList.add('is-hidden');});
    document.querySelectorAll('[data-edit-line]').forEach(function(b){b.addEventListener('click',function(){var d=JSON.parse(b.getAttribute('data-edit-line'));document.getElementById('lf-id').value=d.id;item.value=d.item_id||'';q.value=d.code||'';desc.value=d.description||'';mk.value=d.maker||'';pn.value=d.part_no||'';if(un)un.value=d.unit||'pcs';document.getElementById('lf-qty').value=d.qty;if(pr)pr.value=d.est_price==null?'':d.est_price;document.getElementById('lf-need').value=d.need_date||'';document.getElementById('lf-note').value=d.note||'';ch.textContent=d.code?d.code:'';mk.readOnly=pn.readOnly=!!d.item_id;document.getElementById('lf-btn').textContent=<?= json_encode(t('prq.save_line')) ?>;document.getElementById('line-form-title').textContent=<?= json_encode(t('prq.edit_line')) ?>+' #'+d.id;document.getElementById('line-form').scrollIntoView({behavior:'smooth',block:'center'});});});
    document.getElementById('lf-reset').addEventListener('click',function(){document.getElementById('line-form').reset();document.getElementById('lf-id').value='0';clear();q.value='';document.getElementById('lf-btn').textContent=<?= json_encode(t('prq.add_line')) ?>;document.getElementById('line-form-title').textContent=<?= json_encode(t('prq.add_line')) ?>;});
  })();
  </script>
  <?php endif; ?>
</div>

<?php if ($prfOn && function_exists('po_can') && po_can()): $PD = prf_docs($id); $poAdm = po_admin(); $openL = $r['status'] === 'approved' ? prf_open_lines($id) : []; $canAsk = $poAdm && $openL && function_exists('rfo_has') && rfo_has(); if ($PD['rfq'] || $PD['po'] || $canAsk): $today = date('Y-m-d'); ?>
<div class="card" id="prf">
  <h2>📨 <?= tt('prf.docs') ?></h2><p class="hint"><?= tt('prf.docs_hint') ?></p>
  <?php if ($PD['rfq']): ?>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('po.rfq_one') ?></th><th><?= tt('po.supplier') ?></th><th><?= tt('prq.status') ?></th><th><?= tt('po.sent') ?></th><th><?= tt('prf.c_due') ?></th><th class="num"><?= tt('prf.c_wait') ?></th><?php if ($priced): ?><th class="num"><?= tt('rfo.quote_total') ?></th><?php endif; ?></tr></thead><tbody>
  <?php foreach ($PD['rfq'] as $q): $ss = $q['sups'] ?: [['supplier' => $q['supplier'], 'status' => 'invited', 'sent_at' => $q['sent_at'], 'n_quoted' => 0, 'quote_total' => 0, 'currency' => $q['currency'], 'id' => 0]]; foreach ($ss as $i => $s): $due = $s['status'] === 'sent' ? prf_reply_due($s) : null; $lt = $due && $due < $today && in_array($q['status'], ['sent', 'quoted'], true); $w = $s['status'] === 'sent' && !empty($s['sent_at']) ? (int) floor((strtotime($today) - strtotime(substr((string)$s['sent_at'], 0, 10))) / 86400) : null; ?>
    <tr><td><?php if (!$i): ?><a href="<?= url('purchase_order', ['id' => (int)$q['id']]) ?>#rfo" style="font-family:var(--mono);"><?= e($q['po_no']) ?></a> <?= po_pill($q['status']) ?><?php endif; ?></td>
      <td><a href="<?= url('purchase_order', ['id' => (int)$q['id'], 'sup' => (int)$s['id']]) ?>#quote"><?= e($s['supplier']) ?></a></td><td><?= rfo_pill($s['status']) ?><?= (int)($s['reminders'] ?? 0) ? ' <small class="hint">🔔 ' . (int)$s['reminders'] . '</small>' : '' ?></td>
      <td class="hint"><?= !empty($s['sent_at']) ? e(fmt_date(substr((string)$s['sent_at'], 0, 10))) : '—' ?></td><td<?= $lt ? ' style="color:var(--red);font-weight:600;"' : '' ?>><?= $due ? e(fmt_date($due)) : '—' ?></td><td class="num"<?= $lt ? ' style="color:var(--red);"' : '' ?>><?= $w !== null ? $w : '—' ?></td>
      <?php if ($priced): ?><td class="num"><?= (int)($s['n_quoted'] ?? 0) > 0 ? '<b>' . e(po_money((float)$s['quote_total'], ($s['currency'] ?? '') ?: $q['currency'])) . '</b>' : '—' ?></td><?php endif; ?></tr>
  <?php endforeach; endforeach; ?>
  </tbody></table>
  <?php endif; ?>
  <?php if ($PD['po']): $pfd = po_flow_data(array_column($PD['po'], 'id')); ?>
  <table class="tbl tbl--wrap" style="margin-top:10px;"><thead><tr><th><?= tt('po.one') ?></th><th><?= tt('po.supplier') ?></th><th><?= tt('po.delivery') ?></th><?php if ($priced): ?><th class="num"><?= tt('po.net') ?></th><?php endif; ?><th><?= tt('pof.col') ?></th><th><?= tt('prq.status') ?></th></tr></thead><tbody>
  <?php foreach ($PD['po'] as $q): ?><tr><td><a href="<?= url('purchase_order', ['id' => (int)$q['id']]) ?>" style="font-family:var(--mono);"><?= e($q['po_no']) ?></a></td><td><?= e($q['supplier']) ?></td><td<?= $q['exp'] && $q['exp'] < $today && in_array($q['status'], PO_OPEN, true) ? ' style="color:var(--red)"' : '' ?>><?= fmt_date($q['exp']) ?></td><?php if ($priced): ?><td class="num"><?= e(po_money((float)$q['subtotal'], $q['currency'])) ?></td><?php endif; ?><td><?= hrf_html(po_flow($q, $pfd[(int)$q['id']] ?? []), true) ?></td><td><?= po_pill($q['status']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
  <?php if ($canAsk): $supsAll = sup_options('active'); ?>
  <?php $busy = array_filter($PD['rfq'], fn($q) => in_array($q['status'], ['draft', 'sent', 'quoted'], true)) || array_filter($PD['po'], fn($q) => $q['status'] === 'draft'); ?>
  <details<?= $busy ? '' : ' open' ?> style="margin-top:14px;border-top:1px solid var(--line,#e3e7ec);padding-top:12px;"><summary style="cursor:pointer;font-weight:700;">📨 <?= tt('prf.ask') ?><?= $busy ? ' <small class="hint" style="font-weight:400;">' . tt('prf.ask_busy') . '</small>' : '' ?></summary>
  <form method="post" action="<?= url('requisition', ['id' => $id]) ?>" data-lock style="margin-top:8px;"><?= csrf_field() ?><input type="hidden" name="action" value="prf_rfq"><input type="hidden" name="id" value="<?= $id ?>">
    <p class="hint" style="margin-top:0;"><?= e(t('prf.ask_hint', ['n' => count($openL)])) ?></p>
    <div class="form-grid">
      <div class="field" style="grid-column:span 2;"><label><?= tt('prf.ask_sups') ?> *</label><select name="suppliers[]" multiple required size="6" data-search><?php foreach ($supsAll as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field" style="grid-column:span 2;"><label><?= tt('prf.ask_lines') ?></label><div style="max-height:170px;overflow:auto;border:1px solid var(--line,#d9dee5);border-radius:8px;padding:6px 10px;"><?php foreach ($openL as $l): ?><label style="display:flex;gap:8px;align-items:flex-start;margin:2px 0;cursor:pointer;"><input type="checkbox" name="pr_line[]" value="<?= (int)$l['id'] ?>" checked style="flex:none;width:auto;margin-top:3px;"><span><?= (int)$l['seq'] ?>. <?= e(($l['item_code'] ? $l['item_code'] . ' · ' : '') . $l['description']) ?> <small class="hint"><?= stk_qty((float)$l['qty'] - (float)$l['qty_reserved'] - (float)$l['qty_ordered']) ?> <?= e($l['unit']) ?></small></span></label><?php endforeach; ?></div></div>
    </div>
    <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit">📨 <?= tt('prf.ask_btn') ?></button><a class="btn btn--ghost btn--sm" href="<?= url('purchase_orders', ['tab' => 'tobuy']) ?>"><?= tt('po.k_tobuy') ?></a></div>
  </form></details>
  <?php endif; ?>
</div>
<?php endif; endif; ?>

<details class="card card--details">
  <summary><h2><?= tt('prq.log') ?></h2></summary>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('prq.when') ?></th><th><?= tt('prq.who') ?></th><th><?= tt('prq.event') ?></th><th><?= tt('prq.note') ?></th></tr></thead><tbody>
  <?php foreach ($events as $ev): ?><tr><td><?= fmt_datetime($ev['created_at']) ?></td><td><?= e($ev['user_name'] ?? '') ?></td><td><?= tt('prq.ev_' . $ev['event']) ?></td><td><?= e($ev['note'] ?? '') ?></td></tr><?php endforeach; ?>
  </tbody></table>
</details>
<?php endif; ?>
<?php layout_foot();
