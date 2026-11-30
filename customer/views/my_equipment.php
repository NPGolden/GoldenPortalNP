<?php
/** Work › My equipment — what the company has given me, lists to accept, handing over (GAS-CP-R97-124).  ?p=my_equipment[&doc=ID&format=pdf] */
require __DIR__ . '/_layout.php';
$u = require_staff(); $ok = function_exists('hre_has') && hre_has();
if ($ok && ($_GET['format'] ?? '') === 'pdf') { $d = hre_doc((int)($_GET['doc'] ?? 0)); if (!$d || !hre_can_view($d)) { http_response_code(403); layout_head(t('hre.mine'), 'my_equipment'); echo '<h1>' . tt('err.noaccess') . '</h1>'; layout_foot(); return; } hre_pdf_out($d); }
$P = $ok ? hre_my_person() : null;
layout_head(t('hre.mine'), 'my_equipment');
?>
<div class="page-head"><div><h1>🧰 <?= tt('hre.mine') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('hre.mine_lede') ?></p></div></div>
<?php $tMine_ = function_exists('dn_test_lines') ? dn_test_lines((int)$u['id']) : []; if ($tMine_): $tBy_ = []; foreach ($tMine_ as $tl_) $tBy_[(int)$tl_['dn_id']][] = $tl_; /* R97-305: parts of the inventory given to me for testing */ ?>
<div class="card" id="eq-test" style="border-left:4px solid var(--cp-gold,#C9A227);">
  <h2>🧪 <?= tt('dn.test_mine_h') ?> <span class="count"><?= count($tMine_) ?></span></h2>
  <p class="hint"><?= tt('dn.test_mine_hint') ?></p>
  <?php foreach ($tBy_ as $tid_ => $tls_): $t0_ = $tls_[0]; ?>
  <div style="border-top:1px solid var(--line,#E3E7EE);padding-top:8px;margin-top:8px;">
    <p style="margin:0 0 6px;"><a class="mono" href="<?= url('delivery_note', ['id' => $tid_]) ?>"><b><?= e($t0_['dn_no']) ?></b></a> · <?= e(fmt_date($t0_['issued_at'])) ?><?= $t0_['project_code'] ? ' · ' . e($t0_['project_code'] . ' ' . $t0_['project_name']) . ($t0_['sub_code'] ? ' › ' . e($t0_['sub_code']) : '') : '' ?><?= in_array($t0_['delivery'], ['open', 'sent'], true) ? ' ' . pill('gold', t('dn.test_wait_acc')) : '' ?></p>
    <div class="table-scroll"><table class="tbl tbl--compact tbl--wrap" data-nosort><thead><tr><th><?= tt('prq.item') ?></th><th><?= tt('prq.desc') ?></th><th class="num"><?= tt('dn.ret_c_del') ?></th><th class="num"><?= tt('dn.ret_c_back') ?></th><th class="num"><?= tt('dn.test_c_left') ?></th></tr></thead><tbody>
    <?php foreach ($tls_ as $tl_): ?><tr><td class="mono"><?= e((string)$tl_['item_code']) ?></td><td><?= e($tl_['description']) ?></td><td class="num"><?= e(stk_qty((float)$tl_['qty'])) ?> <?= e($tl_['unit']) ?></td><td class="num"><?= (float)$tl_['back'] > 0 ? e(stk_qty((float)$tl_['back'])) : '—' ?></td><td class="num"><b><?= e(stk_qty((float)$tl_['left'])) ?></b></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <form method="post" action="<?= url('my_equipment') ?>" data-lock class="btn-row" style="margin-top:6px;"><?= csrf_field() ?><input type="hidden" name="action" value="dn_test_back"><input type="hidden" name="id" value="<?= $tid_ ?>"><input name="note" maxlength="300" placeholder="<?= tt('dn.test_back_ph') ?>" style="flex:1;min-width:200px;"><button class="btn btn--gold btn--sm" type="submit">↩ <?= tt('dn.test_back_btn') ?></button></form>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if (!$ok): ?><div class="flash flash--warn"><?= tt('hre.need_db') ?></div>
<?php elseif (!$P): ?><div class="empty"><?= tt('hre.mine_noperson') ?></div>
<?php else: $pid = (int)$P['id']; $docs = hre_docs($pid); $with = hre_items($pid, HRE_WITH); $free = array_values(array_filter($with, 'hre_free'));
  $toDo = array_values(array_filter($docs, fn($d) => ($d['kind'] === 'issue' && in_array($d['status'], ['sent', 'disputed'], true)) || ($d['kind'] === 'return' && $d['status'] === 'open' && !$d['emp_at']))); ?>
<?php foreach ($toDo as $d): $isRet = $d['kind'] === 'return'; $items = hre_doc_items($d); ?>
<div class="card" style="border-left:4px solid var(--cp-gold,#C9A227);" id="eq-doc-<?= (int)$d['id'] ?>">
  <div class="page-head" style="margin-bottom:4px;"><h2 style="margin:0;"><?= $isRet ? '↩' : '✉' ?> <?= e(t($isRet ? 'hre.return_list' : 'hre.issue_list') . ' ' . $d['doc_no']) ?> <?= hre_doc_pill($d) ?></h2><div class="btn-row"><a class="btn btn--ghost btn--sm" target="_blank" rel="noopener" href="<?= url('my_equipment', ['doc' => (int)$d['id'], 'format' => 'pdf']) ?>">⤓ PDF</a></div></div>
  <p class="hint"><?= e(fmt_date($d['doc_date']) . ' · ' . $d['created_name']) ?><?= (string)$d['note'] !== '' ? ' · ' . e($d['note']) : '' ?></p>
  <?php if (!$isRet): $pend = array_values(array_filter($items, fn($i) => $i['status'] === 'pending')); ?>
  <?php if ($d['status'] === 'disputed'): ?><div class="flash flash--warn"><b><?= tt('hre.ds_disputed') ?>:</b> <?= e((string)$d['emp_remark']) ?></div><?php endif; ?>
  <form method="post" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="hre_accept_lines"><input type="hidden" name="doc_id" value="<?= (int)$d['id'] ?>">
  <div class="table-scroll"><table class="tbl tbl--wrap" data-nosort><thead><tr><th style="width:90px;"><?= tt('hre.accept_col') ?></th><th><?= tt('hre.category') ?></th><th><?= tt('hre.description') ?></th><th><?= tt('hre.serial') ?> / <?= tt('hre.tag') ?></th><th class="num"><?= tt('hre.qty') ?></th><th><?= tt('hre.cond_out') ?></th><th style="min-width:220px;"><?= tt('hre.refuse_why') ?></th></tr></thead><tbody>
  <?php foreach ($pend as $i): ?><tr><td><input type="hidden" name="line[]" value="<?= (int)$i['id'] ?>"><label class="chk" style="margin:0;"><input type="checkbox" name="ok[]" value="<?= (int)$i['id'] ?>" checked> ✔</label></td><td><?= e(hre_cat_icon((string)$i['category']) . ' ' . hre_cat_label((string)$i['category'])) ?></td><td><b><?= e($i['description']) ?></b><?= (string)$i['size'] !== '' ? ' <span class="hint">' . e(t('hre.size') . ' ' . $i['size']) . '</span>' : '' ?><?= (string)$i['note'] !== '' ? '<br><span class="hint">' . e($i['note']) . '</span>' : '' ?></td><td><?= e(trim((string)$i['serial_no'] . ((string)$i['asset_tag'] !== '' ? ' / ' . $i['asset_tag'] : ''), ' /')) ?></td><td class="num"><?= e(hre_qty($i['qty'])) ?></td><td><?= tt('hre.k_' . $i['cond_out']) ?></td><td><input name="no[<?= (int)$i['id'] ?>]" maxlength="300" placeholder="<?= tt('hre.refuse_ph') ?>" style="width:100%;"></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <p class="hint"><?= tt('hre.lines_hint') ?></p>
  <ul class="hint" style="margin:8px 0;"><?php foreach (range(1, 4) as $k): ?><li><?= tt('hre.decl_' . $k) ?></li><?php endforeach; ?></ul>
    <label class="chk"><input type="checkbox" name="agree" value="1" required> <b><?= tt('hre.agree_lines') ?></b></label>
    <div class="btn-row" style="margin-top:6px;"><button class="btn btn--gold" type="submit">✔ <?= tt('hre.lines_btn') ?></button></div></form>
  <?php else: ?>
  <div class="table-scroll"><table class="tbl" data-nosort><thead><tr><th>#</th><th><?= tt('hre.category') ?></th><th><?= tt('hre.description') ?></th><th><?= tt('hre.serial') ?> / <?= tt('hre.tag') ?></th><th class="num"><?= tt('hre.qty') ?></th><th><?= tt('hre.cond_out') ?></th></tr></thead><tbody>
  <?php foreach ($items as $n => $i): ?><tr><td><?= $n + 1 ?></td><td><?= e(hre_cat_icon((string)$i['category']) . ' ' . hre_cat_label((string)$i['category'])) ?></td><td><b><?= e($i['description']) ?></b><?= (string)$i['size'] !== '' ? ' <span class="hint">' . e(t('hre.size') . ' ' . $i['size']) . '</span>' : '' ?><?= (string)$i['note'] !== '' ? '<br><span class="hint">' . e($i['note']) . '</span>' : '' ?></td><td><?= e(trim((string)$i['serial_no'] . ((string)$i['asset_tag'] !== '' ? ' / ' . $i['asset_tag'] : ''), ' /')) ?></td><td class="num"><?= e(hre_qty($i['qty'])) ?></td><td><?= tt('hre.k_' . $i['cond_out']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <ul class="hint" style="margin:8px 0;"><?php foreach (range(1, $isRet ? 2 : 4) as $k): ?><li><?= tt(($isRet ? 'hre.decl_r' : 'hre.decl_') . $k) ?></li><?php endforeach; ?></ul>
  <form method="post" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="hre_accept"><input type="hidden" name="doc_id" value="<?= (int)$d['id'] ?>">
    <label class="chk"><input type="checkbox" name="agree" value="1" required> <b><?= tt($isRet ? 'hre.agree_r' : 'hre.agree') ?></b></label>
    <div class="btn-row" style="margin-top:6px;"><button class="btn btn--gold" type="submit">✔ <?= tt($isRet ? 'hre.confirm_btn' : 'hre.accept_btn') ?></button></div></form>

  <?php endif; ?>
</div>
<?php endforeach; ?>

<?php $eqpPid = $pid; include __DIR__ . '/_eqp_person.php'; ?>
<div class="card" id="eq-mine">
  <h2><?= tt('hre.mine_with') ?> <span class="count"><?= count($with) ?></span></h2>
  <?php if (!$with): ?><div class="empty"><?= tt('hre.mine_none') ?></div><?php else: ?>
  <form method="post" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="hre_handover">
  <div class="table-scroll"><table class="tbl" data-nosort><thead><tr><th style="width:28px;"></th><th><?= tt('hre.category') ?></th><th><?= tt('hre.description') ?></th><th><?= tt('hre.serial') ?> / <?= tt('hre.tag') ?></th><th class="num"><?= tt('hre.qty') ?></th><th><?= tt('hre.issued_on') ?></th><th><?= tt('th.status') ?></th></tr></thead><tbody>
  <?php foreach ($with as $i): $fr = hre_free($i); ?><tr><td><?php if ($fr): ?><label class="chk" style="margin:0;"><input type="checkbox" name="it[]" value="<?= (int)$i['id'] ?>"></label><?php endif; ?></td>
    <td><?= e(hre_cat_icon((string)$i['category']) . ' ' . hre_cat_label((string)$i['category'])) ?></td><td><b><?= e($i['description']) ?></b><?= (string)$i['size'] !== '' ? ' <span class="hint">' . e(t('hre.size') . ' ' . $i['size']) . '</span>' : '' ?></td><td><?= e(trim((string)$i['serial_no'] . ((string)$i['asset_tag'] !== '' ? ' / ' . $i['asset_tag'] : ''), ' /')) ?></td><td class="num"><?= e(hre_qty($i['qty'])) ?></td><td><?= $i['issued_on'] ? e(fmt_date($i['issued_on'])) : '—' ?></td><td><?= hre_item_pill($i) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php if ($free): ?><div class="btn-row" style="margin-top:8px;"><input name="note" maxlength="500" placeholder="<?= tt('hre.note_ph') ?>" style="flex:1;min-width:200px;"><button class="btn btn--sm" type="submit" data-confirm="<?= tt('hre.mine_handover_confirm') ?>">↩ <?= tt('hre.mine_handover_btn') ?></button></div><p class="hint"><?= tt('hre.mine_handover_hint') ?></p><?php endif; ?>
  </form><?php endif; ?>
</div>

<?php if (function_exists('eqr_has') && eqr_has()): $myRep = eqr_of_person($pid); ?>
<div class="card" id="eq-reports">
  <h2>📨 <?= tt('eqr.h') ?></h2>
  <p class="hint"><?= tt('eqr.lede') ?></p>
  <details<?= $myRep ? '' : ' open' ?>><summary class="btn btn--ghost btn--sm" style="display:inline-block;cursor:pointer;">+ <?= tt('eqr.new') ?></summary>
  <form method="post" data-lock style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="hre_report_new">
    <div class="grid grid-2">
      <div class="field"><label><?= tt('hre.category') ?></label><select name="category" data-nosearch><?php foreach (HRE_CATS as $k): ?><option value="<?= $k ?>"<?= $k === 'tool' ? ' selected' : '' ?>><?= e(hre_cat_icon($k) . ' ' . hre_cat_label($k)) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('hre.description') ?> *</label><input name="description" maxlength="200" required placeholder="<?= tt('eqr.desc_ph') ?>"></div>
      <div class="field"><label><?= tt('hre.tag') ?></label><input name="asset_tag" maxlength="40" placeholder="ET-000"></div>
      <div class="field"><label><?= tt('hre.serial') ?></label><input name="serial_no" maxlength="80"></div>
      <div class="field"><label><?= tt('eqr.since') ?></label><input type="date" name="since_on" max="<?= date('Y-m-d') ?>"></div>
      <div class="field"><label><?= tt('eqr.note') ?></label><input name="note" maxlength="500" placeholder="<?= tt('eqr.note_ph') ?>"></div>
    </div>
    <div class="btn-row"><button class="btn btn--gold" type="submit">📨 <?= tt('eqr.send') ?></button></div>
  </form></details>
  <?php if ($myRep): ?><div class="table-scroll" style="margin-top:10px;"><table class="tbl tbl--wrap" data-nosort><thead><tr><th><?= tt('th.date') ?></th><th><?= tt('hre.category') ?></th><th><?= tt('hre.description') ?></th><th><?= tt('hre.serial') ?> / <?= tt('hre.tag') ?></th><th><?= tt('th.status') ?></th></tr></thead><tbody>
  <?php foreach ($myRep as $x): ?><tr><td style="white-space:nowrap;"><?= e(fmt_date(substr((string)$x['created_at'], 0, 10))) ?></td><td><?= e(hre_cat_icon((string)$x['category']) . ' ' . hre_cat_label((string)$x['category'])) ?></td><td><b><?= e($x['description']) ?></b><?= (string)$x['note'] !== '' ? '<br><span class="hint">' . e($x['note']) . '</span>' : '' ?></td><td class="mono"><?= e(trim((string)$x['serial_no'] . ((string)$x['asset_tag'] !== '' ? ' / ' . $x['asset_tag'] : ''), ' /')) ?></td><td><?= eqr_pill($x) ?><?= $x['closed_at'] ? '<br><span class="hint">' . e(fmt_date(substr((string)$x['closed_at'], 0, 10)) . ' · ' . (string)$x['closed_name']) . '</span>' : '' ?><?= (string)$x['answer'] !== '' ? '<br><span class="hint">' . e($x['answer']) . '</span>' : '' ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>
<?php endif; ?>

<?php if ($docs): ?>
<div class="card" id="eq-docs"><h2>📑 <?= tt('hre.docs_title') ?> <span class="count"><?= count($docs) ?></span></h2>
  <div class="table-scroll"><table class="tbl"><thead><tr><th><?= tt('th.date') ?></th><th><?= tt('hre.doc') ?></th><th class="num"><?= tt('hre.lines') ?></th><th><?= tt('th.status') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($docs as $d): ?><tr><td><?= e(fmt_date($d['doc_date'])) ?></td><td><?= e(t($d['kind'] === 'return' ? 'hre.return_list' : 'hre.issue_list') . ' ' . $d['doc_no']) ?><?= $d['status'] === 'disputed' ? '<br><span class="hint">' . e((string)$d['emp_remark']) . '</span>' : '' ?></td><td class="num"><?= (int)$d['n_items'] ?></td><td><?= hre_doc_pill($d) ?></td><td class="row-actions"><a class="btn btn--ghost btn--sm" target="_blank" rel="noopener" href="<?= url('my_equipment', ['doc' => (int)$d['id'], 'format' => 'pdf']) ?>">⤓ PDF</a></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
<?php endif; ?>
<?php endif; ?>
<?php layout_foot(); ?>
