<?php
/** RFO block of an RFQ (GAS-CP-R88-001): invited suppliers, quotation entry for the selected supplier, comparison and award.
 *  Included by purchase_order.php with $o, $id, $lines, $admin, $priced, $self, $sups, $rsAll, $rsSel, $cmp, $sel. */
$openRfq = in_array($o['status'], ['draft', 'sent', 'quoted'], true); $Q = $cmp['quotes']; $act = $cmp['lines']; $quoted = array_filter($rsAll, fn($r) => in_array($r['status'], ['quoted', 'awarded', 'lost'], true) && (int)$r['n_quoted'] > 0);
$invitedIds = array_map(fn($r) => (int)$r['supplier_id'], $rsAll); $mq = fn(?float $v, string $c) => $v === null ? '—' : po_money($v, $c);
?>
<div class="card" id="rfo">
  <div class="page-head" style="margin-bottom:6px;"><div><h2 style="margin:0;">📨 <?= tt('rfo.title') ?> <span class="hint" style="font-weight:400;">(<?= count($rsAll) ?>)</span></h2><p class="hint" style="margin:2px 0 0;"><?= tt('rfo.lede') ?></p></div></div>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('po.supplier') ?></th><th><?= tt('prq.status') ?></th><th><?= tt('po.sent') ?></th><th class="num"><?= tt('rfo.quote_total') ?></th><th><?= tt('po.lead') ?></th><th><?= tt('po.delivery') ?></th><th><?= tt('po.supplier_ref') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($rsAll as $r): $t = $cmp['totals'][(int)$r['id']] ?? null; $isSel = $rsSel && (int)$rsSel['id'] === (int)$r['id']; ?>
    <tr<?= $isSel ? ' style="background:var(--navy-soft,rgba(11,30,45,.05))"' : '' ?>>
      <td><a href="<?= url('suppliers', ['id' => (int)$r['supplier_id']]) ?>"><b><?= e($r['supplier']) ?></b></a><?= $cmp['cheapest'] === (int)$r['id'] ? ' ' . pill('ok', t('rfo.cheapest')) : '' ?><?= $cmp['fastest'] === (int)$r['id'] && $cmp['fastest'] !== $cmp['cheapest'] ? ' ' . pill('navy', t('rfo.fastest')) : '' ?><?= $r['note'] ? '<br><small class="hint">' . e($r['note']) . '</small>' : '' ?></td>
      <td><?= rfo_pill($r['status']) ?></td>
      <td class="hint"><?= $r['sent_at'] ? e(fmt_datetime($r['sent_at'])) . ($r['sent_to'] ? '<br><small>' . e($r['sent_to']) . '</small>' : '') : '—' ?><?php if ($r['status'] === 'sent' && function_exists('prf_reply_due') && ($due_ = prf_reply_due($r))): $lt_ = $due_ < date('Y-m-d'); /* R97-343 */ ?><br><small<?= $lt_ ? ' style="color:var(--red);font-weight:600;"' : '' ?>><?= tt('prf.c_due') ?> <?= e(fmt_date($due_)) ?></small><?= (int)($r['reminders'] ?? 0) ? '<br><small>🔔 ' . (int)$r['reminders'] . ' · ' . e(fmt_date(substr((string)$r['reminded_at'], 0, 10))) . '</small>' : '' ?><?php endif; ?></td>
      <td class="num"><?php if ($t && (int)$r['n_quoted'] > 0): ?><b><?= e($mq($t['total'], $r['currency'] ?: $o['currency'])) ?></b><?= $t['missing'] ? '<br><small class="hint" style="color:var(--red)">' . e(t('rfo.missing_n', ['n' => $t['missing']])) . '</small>' : '<br><small class="hint">' . e(t('rfo.wins_n', ['n' => $t['wins'], 'm' => count($act)])) . '</small>' ?><?php else: ?>—<?php endif; ?></td>
      <td><?= $t && $t['lead'] !== null ? (int)$t['lead'] . ' ' . tt('po.days') : '—' ?></td><td><?= fmt_date($r['delivery_date']) ?></td><td class="hint"><?= e($r['supplier_ref'] ?? '') ?></td>
      <td class="num" style="white-space:nowrap;">
        <?php if ($admin && $openRfq): ?>
          <?php if (!in_array($r['status'], ['declined'], true)): ?><a class="btn btn--ghost btn--sm" href="<?= url('purchase_order', ['id' => $id, 'sup' => (int)$r['id']]) ?>#send" title="<?= tt('em.send') ?>">✉</a>
          <form method="post" action="<?= $self ?>" style="display:inline" data-lock data-confirm="<?= e(t('po.send_rfq_q')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="rfo_send"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="rs_id" value="<?= (int)$r['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit" title="<?= tt('po.mark_sent') ?>"<?= $lines ? '' : ' disabled' ?>>➤</button></form>
          <a class="btn btn--ghost btn--sm" href="<?= url('purchase_order', ['id' => $id, 'sup' => (int)$r['id']]) ?>#quote" title="<?= tt('rfo.type_quote') ?>">💶</a><?php endif; ?>
          <?php if ($r['status'] === 'quoted'): ?><form method="post" action="<?= $self ?>" style="display:inline" data-lock data-confirm="<?= e(t('rfo.award_q', ['n' => $r['supplier']])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="po_award"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="rs_id" value="<?= (int)$r['id'] ?>"><button class="btn btn--gold btn--sm" type="submit">🏆 <?= tt('po.award') ?></button></form><?php endif; ?>
          <?php if (!in_array($r['status'], ['declined', 'awarded', 'lost'], true)): ?><form method="post" action="<?= $self ?>" style="display:inline" data-lock data-prompt="<?= e(t('rfo.decline_q')) ?>" data-prompt-field="note"><?= csrf_field() ?><input type="hidden" name="action" value="rfo_decline"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="rs_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="note" value=""><button class="btn btn--ghost btn--sm" type="submit" title="<?= tt('rfo.decline') ?>">⊘</button></form><?php endif; ?>
          <?php if (in_array($r['status'], ['invited', 'declined'], true) && count($rsAll) > 1): ?><form method="post" action="<?= $self ?>" style="display:inline" data-lock data-confirm="<?= e(t('rfo.remove_q')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="rfo_uninvite"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="rs_id" value="<?= (int)$r['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit" title="<?= tt('btn.delete') ?>">🗑</button></form><?php endif; ?>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php if ($admin && $openRfq): ?>
  <form method="post" action="<?= $self ?>#rfo" class="btn-row" style="margin-top:10px;" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="rfo_invite"><input type="hidden" name="id" value="<?= $id ?>">
    <select name="supplier_id" required style="min-width:280px;"><option value=""><?= tt('rfo.pick_supplier') ?></option><?php foreach ($sups as $s): if (in_array((int)$s['id'], $invitedIds, true)) continue; ?><option value="<?= (int)$s['id'] ?>"><?= e(function_exists('sup_opt_label') ? sup_opt_label($s) : $s['name']) ?></option><?php endforeach; ?></select>
    <button class="btn btn--sm" type="submit">+ <?= tt('rfo.invite') ?></button><span class="hint"><?= tt('rfo.invite_hint') ?></span>
  </form>
  <?php endif; ?>
</div>

<?php if ($admin && $openRfq && $rsSel && $rsSel['status'] === 'sent' && in_array($o['status'], ['sent', 'quoted'], true) && function_exists('prf_follow_has') && prf_follow_has()): /* R97-343: the operator records the follow-up */ ?>
<div class="card card--tight" id="follow">
  <form method="post" action="<?= $self ?>#rfo" data-lock class="btn-row" style="align-items:flex-end;"><?= csrf_field() ?><input type="hidden" name="action" value="prf_follow"><input type="hidden" name="rs_id" value="<?= (int)$rsSel['id'] ?>">
    <b>⏱ <?= tt('prf.follow_of') ?> <?= e($rsSel['supplier']) ?></b>
    <div class="field" style="margin:0;"><label><?= tt('prf.c_due') ?></label><input type="date" name="reply_by" value="<?= e((string) prf_reply_due($rsSel)) ?>"></div>
    <div class="field" style="margin:0;flex:1;min-width:200px;"><label><?= tt('prf.f_note') ?></label><input name="note" maxlength="200" placeholder="<?= tt('prf.f_note_ph') ?>"></div>
    <button class="btn btn--ghost btn--sm" type="submit">💾 <?= tt('prf.b_due') ?></button><button class="btn btn--sm" type="submit" name="reminded" value="1">🔔 <?= tt('prf.b_remind') ?></button>
  </form>
</div>
<?php endif; ?>

<?php $rqrOn = $admin && $openRfq && $rsSel && function_exists('rqr_open') && rqr_open($o, $rsSel) && $act; $RC = $rqrOn ? rqr_current($id, (int)$rsSel['id']) : null; if ($RC && $RC['status'] === 'reading') { rqr_stale($id); $RC = rqr_current($id, (int)$rsSel['id']); }
if ($RC): /* R97-343: the supplier's document, read */ ?>
<div class="card" id="qread">
  <?php if ($RC['status'] === 'reading'): ?>
  <h2>⏳ <?= tt('rqr.reading') ?></h2><p><?= e((string)$RC['file_name']) ?> · <?= e($RC['supplier']) ?></p><p class="hint"><?= tt('rqr.reading_hint') ?></p>
  <?php if ($RC['ai_notes'] === null): ?><form method="post" action="<?= $self ?>" data-bg-post hidden><?= csrf_field() ?><input type="hidden" name="action" value="rqr_run"><input type="hidden" name="id" value="<?= (int)$RC['id'] ?>"></form><?php endif; ?>
  <div data-reload-in="6"></div>
  <form method="post" action="<?= $self ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="rqr_discard"><input type="hidden" name="read_id" value="<?= (int)$RC['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit"><?= tt('rqr.discard') ?></button></form>
  <?php elseif ($RC['status'] === 'failed'): ?>
  <h2>⚠️ <?= tt('rqr.failed') ?></h2><p><?= e((string)$RC['file_name']) ?></p><p><?= e((string)$RC['ai_notes']) ?></p><p class="hint"><?= tt('rqr.failed_hint') ?></p>
  <form method="post" action="<?= $self ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="rqr_discard"><input type="hidden" name="read_id" value="<?= (int)$RC['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit"><?= tt('rqr.discard') ?></button></form>
  <?php else: $rcur = $RC['currency'] ?: ($rsSel['currency'] ?: $o['currency']); $prob = rqr_problems($RC); $nm = count(array_filter($RC['lines'], fn($l) => $l['po_line_id'] && (int)$l['use_it'])); $answered = array_filter(array_map(fn($l) => (int)$l['use_it'] ? (int)$l['po_line_id'] : 0, $RC['lines'])); $miss = array_filter($act, fn($l) => !in_array((int)$l['id'], $answered, true)); ?>
  <div class="page-head" style="margin-bottom:6px;"><div><h2 style="margin:0;">📄 <?= tt('rqr.title') ?> — <?= e($RC['supplier']) ?></h2>
    <p class="hint" style="margin:2px 0 0;"><?= e((string)$RC['file_name']) ?><?= $RC['doc_no'] ? ' · ' . e((string)$RC['doc_no']) : '' ?><?= $RC['doc_date'] ? ' · ' . e(fmt_date($RC['doc_date'])) : '' ?><?= $RC['valid_until'] ? ' · ' . tt('rqr.valid') . ' ' . e(fmt_date($RC['valid_until'])) : '' ?> · <?= e(t('rqr.sum', ['n' => count($RC['lines']), 'm' => $nm, 'k' => count($act)])) ?></p></div>
    <div class="btn-row"><a class="btn btn--ghost btn--sm" href="<?= url('purchase_order', ['id' => $id, 'qread' => (int)$RC['id']]) ?>">⤓ <?= tt('rqr.as_excel') ?></a></div></div>
  <?php if ($RC['pay_terms'] || $RC['del_terms'] || $RC['notes']): ?><p class="hint"><?= e(implode(' · ', array_filter([(string)$RC['pay_terms'], (string)$RC['del_terms'], (string)$RC['notes']]))) ?></p><?php endif; ?>
  <form method="post" action="<?= $self ?>#qread" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="rqr_save"><input type="hidden" name="read_id" value="<?= (int)$RC['id'] ?>">
  <div class="table-scroll"><table class="tbl tbl--wrap"><thead><tr><th><?= tt('rqr.c_use') ?></th><th><?= tt('rqr.c_doc') ?></th><th class="num"><?= tt('prq.qty') ?></th><th class="num"><?= tt('rqr.c_list') ?></th><th class="num"><?= tt('rqr.c_net') ?> (<?= e($rcur) ?>)</th><th><?= tt('po.lead') ?></th><th><?= tt('rqr.c_line') ?></th><th><?= tt('rqr.c_why') ?></th></tr></thead><tbody>
  <?php $byL = []; foreach ($act as $l) $byL[(int)$l['id']] = $l; foreach ($RC['lines'] as $l): $lid = (int)$l['id']; $pl = $byL[(int)$l['po_line_id']] ?? null; $dq = $pl && $l['doc_qty'] !== null && abs((float)$l['doc_qty'] - (float)$pl['qty']) > 0.0005; ?>
    <tr<?= !$pl ? ' style="background:var(--warn-soft,rgba(201,162,39,.10))"' : '' ?>>
      <td><input type="checkbox" name="use[<?= $lid ?>]" value="1"<?= (int)$l['use_it'] && $pl ? ' checked' : '' ?> style="width:auto;" aria-label="<?= tt('rqr.c_use') ?>"></td>
      <td><?= $l['doc_code'] ? '<b style="font-family:var(--mono);">' . e((string)$l['doc_code']) . '</b><br>' : '' ?><?= e((string)$l['doc_desc']) ?></td>
      <td class="num"<?= $dq ? ' style="color:var(--red);font-weight:600;" title="' . e(t('rqr.qty_diff', ['q' => stk_qty((float)$pl['qty'])])) . '"' : '' ?>><?= $l['doc_qty'] !== null ? stk_qty((float)$l['doc_qty']) : '—' ?> <?= e((string)$l['doc_unit']) ?></td>
      <td class="num hint"><?= $l['list_price'] !== null ? e(number_format((float)$l['list_price'], 2, ',', '.')) : '—' ?><?= $l['discount_pct'] !== null && (float)$l['discount_pct'] > 0 ? '<br><small>−' . e(rtrim(rtrim(number_format((float)$l['discount_pct'], 2, ',', ''), '0'), ',')) . ' %</small>' : '' ?></td>
      <td class="num"><input name="net[<?= $lid ?>]" value="<?= $l['net_price'] !== null ? e((string)(float)$l['net_price']) : '' ?>" inputmode="decimal" style="width:7.5em;text-align:right;"></td>
      <td><input name="lead[<?= $lid ?>]" type="number" min="0" max="999" value="<?= e((string)($l['lead_days'] ?? '')) ?>" style="width:4.5em;"></td>
      <td><select name="pl[<?= $lid ?>]" data-nosearch style="min-width:220px;max-width:340px;"><option value="0">— <?= tt('rqr.not_ours') ?> —</option><?php foreach ($act as $a): ?><option value="<?= (int)$a['id'] ?>"<?= $pl && (int)$pl['id'] === (int)$a['id'] ? ' selected' : '' ?>><?= (int)$a['seq'] ?>. <?= e(mb_strimwidth(($a['item_code'] ? $a['item_code'] . ' · ' : '') . ($a['part_no'] ? $a['part_no'] . ' · ' : '') . $a['description'], 0, 70, '…')) ?> (<?= stk_qty((float)$a['qty']) ?>)</option><?php endforeach; ?></select></td>
      <td class="hint"><?= e((string)$l['reason']) ?><?= (int)$l['conf'] && $RC['src'] === 'doc' ? ' <small>(' . (int)$l['conf'] . ' %)</small>' : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php if ($miss): ?><p class="hint" style="margin-top:8px;">⚠ <?= e(t('rqr.missing', ['n' => count($miss)])) ?> <?= e(implode(', ', array_map(fn($l) => (string)(int)$l['seq'], array_slice($miss, 0, 30)))) ?></p><?php endif; ?>
  <?php if ($prob): ?><p style="color:var(--red);margin-top:6px;"><?= e(implode(' · ', $prob)) ?></p><?php endif; ?>
  <div class="form-grid" style="margin-top:10px;"><div class="field"><label><?= tt('po.currency') ?></label><input name="currency" maxlength="3" value="<?= e($rcur) ?>" pattern="[A-Za-z]{3}"></div><div class="field"><label><?= tt('po.supplier_ref') ?></label><input name="doc_no" maxlength="80" value="<?= e((string)$RC['doc_no']) ?>"></div></div>
  <div class="btn-row"><button class="btn btn--ghost btn--sm" type="submit">💾 <?= tt('rqr.save') ?></button><button class="btn btn--gold btn--sm" type="submit" name="apply" value="1" data-confirm="<?= e(t('rqr.apply_q', ['n' => $RC['supplier']])) ?>">✔ <?= tt('rqr.apply') ?></button><span class="hint"><?= tt('rqr.apply_hint') ?></span></div>
  </form>
  <form method="post" action="<?= $self ?>" class="inline" style="margin-top:8px;" data-confirm="<?= e(t('rqr.discard_q')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="rqr_discard"><input type="hidden" name="read_id" value="<?= (int)$RC['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit">✕ <?= tt('rqr.discard') ?></button></form>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($admin && $openRfq && $rsSel && !in_array($rsSel['status'], ['declined', 'awarded', 'lost'], true) && $act): $rsId = (int)$rsSel['id']; $cur = $rsSel['currency'] ?: $o['currency']; ?>
<div class="card" id="quote">
  <h2>💶 <?= tt('rfo.quote_of') ?> <?= e($rsSel['supplier']) ?></h2>
  <?php if ($rqrOn): /* R97-343: the answer from the supplier's own document */ ?>
  <div style="border:1px dashed var(--line,#c8ced6);border-radius:10px;padding:10px 12px;margin-bottom:12px;">
    <form method="post" action="<?= $self ?>" enctype="multipart/form-data" data-lock class="btn-row" style="align-items:flex-end;"><?= csrf_field() ?><input type="hidden" name="action" value="rqr_upload"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="rs_id" value="<?= $rsId ?>">
      <div class="field" style="margin:0;flex:1;min-width:260px;"><label>📄 <?= tt('rqr.upload') ?></label><input type="file" name="file" required accept=".xlsx,<?= rqr_ai_ok() ? '.pdf,image/jpeg,image/png,image/webp' : '' ?>"></div>
      <button class="btn btn--gold btn--sm" type="submit"><?= tt('rqr.read') ?></button>
      <a class="btn btn--ghost btn--sm" href="<?= url('purchase_order', ['id' => $id, 'qsheet' => $rsId]) ?>">⤓ <?= tt('rqr.sheet') ?></a>
    </form>
    <p class="hint" style="margin:6px 0 0;"><?= tt(rqr_ai_ok() ? 'rqr.upload_hint' : 'rqr.upload_hint_xl') ?></p>
  </div>
  <?php endif; ?>
  <p class="hint"><?= tt('rfo.quote_hint') ?> <?= count($rsAll) > 1 ? '· ' . tt('rfo.switch') . ' ' . implode(' · ', array_map(fn($r) => '<a href="' . url('purchase_order', ['id' => $id, 'sup' => (int)$r['id']]) . '#quote">' . e($r['supplier']) . '</a>', array_filter($rsAll, fn($r) => (int)$r['id'] !== $rsId && !in_array($r['status'], ['declined', 'awarded', 'lost'], true)))) : '' ?></p>
  <form method="post" action="<?= $self ?>#rfo" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="rfo_quote"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="rs_id" value="<?= $rsId ?>">
    <table class="tbl tbl--wrap"><thead><tr><th>#</th><th><?= tt('prq.desc') ?></th><th class="num"><?= tt('prq.qty') ?></th><th class="num"><?= tt('po.unit_price') ?> (<?= e($cur) ?>)</th><th class="num"><?= tt('po.line_total') ?></th><th><?= tt('po.lead') ?></th><th><?= tt('prq.note') ?></th></tr></thead><tbody>
    <?php foreach ($act as $l): $q = $Q[$rsId][(int)$l['id']] ?? null; ?>
      <tr><td><?= (int)$l['seq'] ?></td><td><?= e($l['item_code'] ? $l['item_code'] . ' · ' : '') . e($l['description']) ?><?= $l['maker'] || $l['part_no'] ? '<br><small class="hint">' . e(trim(($l['maker'] ?? '') . ' ' . ($l['part_no'] ?? ''))) . '</small>' : '' ?></td><td class="num"><?= stk_qty((float)$l['qty']) ?> <?= e($l['unit']) ?></td>
        <td class="num"><input name="price[<?= (int)$l['id'] ?>]" type="number" step="0.0001" min="0" value="<?= $q && $q['unit_price'] !== null ? e((string)(float)$q['unit_price']) : '' ?>" style="width:7.5em;"></td>
        <td class="num hint"><?= $q && $q['unit_price'] !== null ? e(po_money((float)$l['qty'] * (float)$q['unit_price'], $cur)) : '—' ?></td>
        <td><input name="lead[<?= (int)$l['id'] ?>]" type="number" min="0" max="999" value="<?= e((string)($q['lead_days'] ?? '')) ?>" style="width:4.5em;"> <?= tt('po.days') ?></td>
        <td><input name="qnote[<?= (int)$l['id'] ?>]" maxlength="160" value="<?= e($q['note'] ?? '') ?>" style="width:12em;"></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <div class="form-grid" style="margin-top:10px;"><div class="field"><label><?= tt('po.currency') ?></label><input name="currency" maxlength="3" value="<?= e($cur) ?>" pattern="[A-Z]{3}"></div><div class="field"><label><?= tt('po.supplier_ref') ?></label><input name="supplier_ref" maxlength="80" value="<?= e($rsSel['supplier_ref'] ?? '') ?>"></div><div class="field"><label><?= tt('po.delivery') ?></label><input name="delivery_date" type="date" value="<?= e($rsSel['delivery_date'] ?? '') ?>"></div><div class="field field--full"><label><?= tt('prq.note') ?></label><input name="note" maxlength="400" value="<?= e($rsSel['note'] ?? '') ?>"></div></div>
    <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit">💾 <?= tt('po.save_quote') ?></button><span class="hint"><?= tt('po.quote_hint') ?></span></div>
  </form>
</div>
<?php endif; ?>

<?php if (count($quoted) >= 1 && $act): ?>
<div class="card" id="compare">
  <h2>⚖ <?= tt('rfo.compare') ?></h2><p class="hint"><?= tt('rfo.compare_hint') ?></p>
  <div class="table-scroll"><table class="tbl"><thead><tr><th>#</th><th><?= tt('prq.desc') ?></th><th class="num"><?= tt('prq.qty') ?></th><?php foreach ($quoted as $r): ?><th class="num"><?= e($r['supplier']) ?><br><small class="hint"><?= e($r['currency'] ?: $o['currency']) ?></small></th><?php endforeach; ?></tr></thead><tbody>
  <?php foreach ($act as $l): $lid = (int)$l['id']; $best = $cmp['best'][$lid]; ?>
    <tr><td><?= (int)$l['seq'] ?></td><td><?= e($l['item_code'] ? $l['item_code'] . ' · ' : '') . e(mb_substr($l['description'], 0, 60)) ?></td><td class="num"><?= stk_qty((float)$l['qty']) ?></td>
    <?php foreach ($quoted as $r): $q = $Q[(int)$r['id']][$lid] ?? null; $p = $q['unit_price'] ?? null; $win = $p !== null && $best !== null && abs((float)$p - $best) < 0.00005 && count($quoted) > 1; ?><td class="num<?= $win ? ' is-best' : '' ?>"<?= $win ? ' style="background:var(--ok-soft,rgba(46,125,50,.10));font-weight:600;"' : '' ?>><?= $p !== null ? e(number_format((float)$p, 2, ',', '.')) . ($q['lead_days'] !== null ? '<br><small class="hint">' . (int)$q['lead_days'] . ' ' . tt('po.days') . '</small>' : '') : '<span class="hint">—</span>' ?></td><?php endforeach; ?></tr>
  <?php endforeach; ?>
  <tr><td colspan="3" class="num"><b><?= tt('po.net') ?></b></td><?php foreach ($quoted as $r): $t = $cmp['totals'][(int)$r['id']]; ?><td class="num"<?= $cmp['cheapest'] === (int)$r['id'] ? ' style="background:var(--ok-soft,rgba(46,125,50,.10))"' : '' ?>><b><?= e($mq($t['total'], $r['currency'] ?: $o['currency'])) ?></b><?= $t['missing'] ? '<br><small style="color:var(--red)">' . e(t('rfo.missing_n', ['n' => $t['missing']])) . '</small>' : '' ?><?= $t['lead'] !== null ? '<br><small class="hint">' . tt('po.lead') . ' ' . (int)$t['lead'] . ' ' . tt('po.days') . '</small>' : '' ?></td><?php endforeach; ?></tr>
  </tbody></table></div>
</div>
<?php endif; ?>
