<?php
/** One accounting document sent for acceptance: what was sent, to whom, the answer, the follow-up and the history.   GAS-CP-R97-341
 *  ?p=acd_doc&id=    ·    &pdf=1 the document as it was sent */
require __DIR__ . '/_layout.php';
$u = require_staff();
$id = (int)($_GET['id'] ?? 0); $d = function_exists('acd_can') && acd_can() ? acd_load($id) : null;
if (!$d) { http_response_code(function_exists('acd_can') && acd_can() ? 404 : 403); layout_head(t('acd.title'), 'acd_list'); echo '<div class="card"><div class="empty">' . tt('err.notfound') . '</div></div>'; layout_foot(); return; }
if (!empty($_GET['pdf'])) { $b = acd_pdf($id); if ($b === null) { http_response_code(404); exit; } header('Content-Type: application/pdf'); header('Cache-Control: no-store'); header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', (string)$d['doc_no']) . '.pdf"'); header('Content-Length: ' . strlen($b)); echo $b; exit; }
layout_head($d['doc_no'] . ' · ' . t('acd.title'), 'acd_list');
$open = $d['status'] === 'awaiting'; $people = $open ? acd_recipients($d) : []; $hasAcc = (bool) array_filter($people, fn($p) => $p['on']);
$src = $d['kind'] === 'soa' ? null : ($d['kind'] === 'ssoa' ? url('payables', ['tab' => 'statement', 'supplier_id' => (int)$d['ref_id']]) : url('proforma', ['id' => (int)$d['ref_id']]));
?>
<p class="eyebrow"><a href="<?= url('acd_list') ?>"><?= tt('acd.title') ?></a> › <?= e((string)$d['doc_no']) ?></p>
<div class="page-head"><div><h1><?= e(acd_kind_label((string)$d['kind'])) ?> <span class="mono" style="color:var(--gold-text);"><?= e((string)$d['doc_no']) ?></span> <?= acd_pill((string)$d['status']) ?></h1>
    <p class="lede" style="margin-bottom:0;"><?= e((string)$d['customer_name']) ?><?= $d['vessel'] ? ' · ' . e((string)$d['vessel']) : '' ?> · <?= e((string)$d['title']) ?><?= $d['amount'] !== null && !in_array($d['kind'], ['soa', 'ssoa'], true) ? ' · <b>' . e(col_money((float)$d['amount'], (string)$d['currency'])) . '</b>' : '' ?></p></div>
  <div class="btn-row"><a class="btn btn--gold" href="<?= url('acd_doc', ['id' => $id, 'pdf' => 1]) ?>" target="_blank">⤓ <?= tt('acd.as_sent') ?></a><?php if ($src): ?><a class="btn btn--ghost" href="<?= $src ?>"><?= tt('acd.open_src') ?></a><?php endif; ?></div></div>
<?php if ($d['decided_at']): ?>
<div class="card" style="border-left:4px solid <?= $d['status'] === 'accepted' ? '#2E7D32' : '#9B2C2C' ?>;">
  <h2><?= $d['status'] === 'accepted' ? '✔ ' . tt('acd.s_accepted') : '✖ ' . tt('acd.s_disputed') ?></h2>
  <p style="margin:0;"><b><?= e((string)$d['decided_name']) ?></b><?= $d['decided_role'] ? ', ' . e((string)$d['decided_role']) : '' ?> · <?= e((string)$d['decided_email']) ?> · <?= e(fmt_datetime((string)$d['decided_at'])) ?> · <span class="hint">IP <?= e((string)$d['decided_ip']) ?></span></p>
  <?php if ($d['remark']): ?><p style="white-space:pre-wrap;margin:8px 0 0;"><?= e((string)$d['remark']) ?></p><?php endif; ?>
  <?php if ($d['status'] === 'disputed'): ?><p class="hint" style="margin:8px 0 0;"><?= tt('acd.disputed_next') ?></p><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($open): ?>
<div class="card" id="send">
  <div class="card-head"><h2>✉ <?= tt('acd.send_title') ?></h2><span class="hint"><?= tt('acd.send_hint') ?></span></div>
  <form method="post" action="<?= url('acd_doc', ['id' => $id]) ?>#dl" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="acd_send"><input type="hidden" name="id" value="<?= $id ?>">
    <?php if (!$people): ?><p class="hint"><?= tt('acd.no_people') ?></p><?php elseif (!$hasAcc): ?><div class="flash flash--warn" style="margin-bottom:8px;">⚠ <?= tt('acd.no_acc') ?><?php if ($d['customer_name']): ?> <a href="<?= url('contacts', ['q' => (string)$d['customer_name']]) ?>"><?= tt('acd.to_contacts') ?></a><?php endif; ?></div><?php endif; ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(420px,1fr));gap:6px 20px;margin-bottom:12px;">
      <?php foreach ($people as $p): ?><label style="display:flex;gap:8px;align-items:center;margin:0;cursor:pointer;"><input type="checkbox" name="to[]" value="<?= e($p['email']) ?>"<?= $p['on'] ? ' checked' : '' ?> style="flex:none;width:auto;"><span><b><?= e($p['name']) ?></b> <span class="hint"><?= e($p['email']) ?><?= $p['role'] !== '' && !$p['on'] ? ' · ' . e($p['role']) : '' ?></span><?= $p['on'] ? ' ' . pill('gold', t('ct.cat_accounting')) : '' ?></span></label><?php endforeach; ?>
    </div>
    <div class="form-grid"><div class="field"><label for="acd_email"><?= tt('acd.other_email') ?></label><input id="acd_email" name="email" type="email" maxlength="190" autocomplete="off"></div><div class="field"><label for="acd_name"><?= tt('dl.f_name') ?></label><input id="acd_name" name="name" maxlength="120"></div><?php if (function_exists('dl_cc_has') && dl_cc_has()): /* R97-347 */ ?><div class="field" style="grid-column: 1 / -1;"><label for="acd_cc"><?= tt('dl.f_cc') ?></label><input id="acd_cc" name="cc" maxlength="1000" autocomplete="off" placeholder="<?= tt('dl.cc_ph') ?>"><span class="hint"><?= tt('dl.cc_hint') ?></span></div><?php endif; ?></div>
    <div class="btn-row"><button class="btn btn--gold" type="submit" data-confirm="<?= tt('dl.send_q') ?>">✉ <?= tt('dl.send') ?></button><span class="hint"><?= tt('dl.send_hint2') ?></span></div>
  </form>
</div>
<?php endif; ?>
<?php $dlDoc = 'acd'; $dlId = $id; $dlNoForm = true; require __DIR__ . '/_dl_card.php'; ?>
<div class="cols" style="grid-template-columns: 1fr 1fr;">
<div class="card" id="fu">
  <h2>📌 <?= tt('acd.fu_title') ?></h2>
  <?php if ($d['fu_at']): ?><p><?= $d['fu_next'] ? pill($d['fu_next'] <= date('Y-m-d') ? 'bad' : 'navy', t('acd.fu_next', ['d' => fmt_date((string)$d['fu_next'])])) . ' ' : '' ?><?= e((string)$d['fu_note']) ?><br><span class="hint"><?= e((string)$d['fu_by']) ?> · <?= e(fmt_datetime((string)$d['fu_at'])) ?></span></p><?php else: ?><p class="hint"><?= tt('acd.fu_none') ?></p><?php endif; ?>
  <form method="post" action="<?= url('acd_doc', ['id' => $id]) ?>#fu" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="acd_followup"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="field"><label><?= tt('acd.fu_note') ?></label><textarea name="note" rows="2" maxlength="500" data-plain placeholder="<?= tt('acd.fu_ph') ?>"></textarea></div>
    <div class="field" style="max-width:220px;"><label><?= tt('acd.fu_date') ?></label><input type="date" name="next" min="<?= date('Y-m-d') ?>"></div>
    <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit"><?= tt('btn.save') ?></button><?php if ($d['fu_next']): ?><button class="btn btn--ghost btn--sm" type="submit" name="done" value="1">✔ <?= tt('acd.fu_done') ?></button><?php endif; ?></div>
  </form>
  <?php if (in_array($d['status'], ['awaiting', 'disputed'], true)): ?>
  <details style="margin-top:12px;"><summary class="hint" style="cursor:pointer;"><?= tt('acd.withdraw') ?></summary>
    <form method="post" action="<?= url('acd_doc', ['id' => $id]) ?>" data-lock style="margin-top:8px;"><?= csrf_field() ?><input type="hidden" name="action" value="acd_withdraw"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="field"><label><?= tt('acd.withdraw_why') ?> *</label><input type="text" name="note" maxlength="500" required></div>
      <button class="btn btn--ghost btn--sm" type="submit" data-confirm="<?= tt('acd.withdraw_q') ?>"><?= tt('acd.withdraw') ?></button></form>
  </details>
  <?php endif; ?>
</div>
<div class="card">
  <h2>🕘 <?= tt('acd.history') ?></h2>
  <?php foreach (acd_log_of($id) as $l): ?><div style="padding:4px 0;border-bottom:1px solid var(--line,#E3E7EE);"><b><?= e(t('acd.ev_' . (in_array($l['event'], ['created', 'sent', 'accepted', 'disputed', 'followup', 'fu_done', 'withdrawn'], true) ? $l['event'] : 'created'))) ?></b><?= $l['note'] ? ' — ' . e((string)$l['note']) : '' ?><br><span class="hint"><?= e(fmt_datetime((string)$l['created_at'])) ?><?= $l['user_name'] ? ' · ' . e((string)$l['user_name']) : '' ?></span></div><?php endforeach; ?>
  <p class="hint" style="margin-top:8px;"><?= tt('acd.history_hint') ?></p>
</div>
</div>
<?php layout_foot();
