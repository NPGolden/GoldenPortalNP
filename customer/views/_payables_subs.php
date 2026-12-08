<?php
/** Payables › Subcontracting (GAS-CP-R97-353): every subcontract order with its amount and its approval — project manager, then Accounting.
 *  ?p=payables&tab=subs[&ap=wait|pm|acc|ok|rej|none|all&q=]   Included by payables.php (the account has passed si_can()). */
$fa = ['ap' => in_array($_GET['ap'] ?? '', array_merge(PSA_STATES, ['wait', 'all']), true) ? (string)$_GET['ap'] : 'wait', 'q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80)];
$C = psa_counts(); $rows = psa_list($fa); [$pageRows, $pager] = page_list($rows, 'payables', ['tab' => 'subs'] + array_filter($fa, fn($x) => $x !== ''));
$back = url('payables', ['tab' => 'subs', 'ap' => $fa['ap']]);
$tile = fn(string $k, string $lab, string $tone) => '<a class="stat' . $tone . '" href="' . url('payables', ['tab' => 'subs', 'ap' => $k]) . '"><b>' . (int)$C[$k]['n'] . '</b><span class="s">' . e($lab) . '<br>' . e(psa_money($C[$k]['amt'])) . '</span></a>';
?>
<div id="subs"></div>
<p class="lede"><?= tt('psa.lede') ?></p>
<div class="kpi kpi--4"><?= $tile('acc', t('psa.k_acc'), $C['acc']['n'] ? ' gold' : '') ?><?= $tile('pm', t('psa.k_pm'), '') ?><?= $tile('ok', t('psa.k_ok'), ' green') ?><?= $tile('rej', t('psa.k_rej'), $C['rej']['n'] ? ' red' : '') ?></div>
<div class="card">
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: 2fr 1fr auto auto; margin-bottom:8px;"><input type="hidden" name="p" value="payables"><input type="hidden" name="tab" value="subs">
    <div class="field"><label><?= tt('pr.search') ?></label><input type="search" name="q" value="<?= e($fa['q']) ?>" placeholder="<?= tt('psa.q_ph') ?>"></div>
    <div class="field"><label><?= tt('psa.col') ?></label><select name="ap" data-nosearch><option value="wait"<?= $fa['ap'] === 'wait' ? ' selected' : '' ?>><?= tt('psa.f_wait') ?></option><?php foreach (['acc', 'pm', 'ok', 'rej', 'none'] as $s_): ?><option value="<?= $s_ ?>"<?= $fa['ap'] === $s_ ? ' selected' : '' ?>><?= tt('psa.s_' . $s_) ?></option><?php endforeach; ?><option value="all"<?= $fa['ap'] === 'all' ? ' selected' : '' ?>><?= tt('flt.all') ?></option></select></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit">🔎 <?= tt('pr.search') ?></button></div>
    <div class="field"><label>&nbsp;</label><a class="btn btn--ghost" href="<?= url('payables', ['tab' => 'subs']) ?>"><?= tt('btn.clear') ?></a></div>
  </form>
  <?php if (!$rows): ?><div class="empty"><?= tt('psa.none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl"><thead><tr><th><?= tt('ps.supplier') ?></th><th><?= tt('ps.scope') ?></th><th><?= tt('pd.order') ?></th><th><?= tt('pr.one') ?></th><th><?= tt('ps.po_no') ?></th><th><?= tt('th.status') ?></th><th class="num"><?= tt('ps.amount') ?></th><th><?= tt('psa.col') ?></th></tr></thead><tbody>
  <?php foreach ($pageRows as $r): ?><tr>
    <td><b><?= e((string)$r['supplier']) ?></b></td><td><?= e((string)$r['scope']) ?><?= $r['note'] ? '<br><span class="hint">' . e((string)$r['note']) . '</span>' : '' ?></td>
    <td><a class="mono" href="<?= url('production_order', ['id' => (int)$r['order_id']]) ?>#subs"><b><?= e((string)$r['order_no']) ?></b></a><br><span class="hint"><?= e((string)$r['order_title']) ?></span></td>
    <td class="mono"><?= e((string)$r['project_code']) ?><?= $r['vessel'] ? '<br><span class="hint">' . e((string)$r['vessel']) . '</span>' : '' ?></td>
    <td class="mono"><?= e((string)($r['po_no'] ?: '—')) ?></td><td><?= ps_status_pill((string)$r['status']) ?><?= $r['due_at'] ? '<br><span class="hint">' . tt('ps.due') . ' ' . e(fmt_date((string)$r['due_at'])) . '</span>' : '' ?></td>
    <td class="num"><b><?= $r['amount'] !== null ? e(number_format((float)$r['amount'], 2, ',', '.') . ' ' . $r['currency']) : '—' ?></b></td>
    <td style="min-width:220px;"><?= psa_cell($r, $back . '#subs', 'payables') ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?= $pager ?>
  <?php endif; ?>
  <p class="hint" style="margin-top:8px;"><?= tt('psa.list_hint') ?></p>
</div>
