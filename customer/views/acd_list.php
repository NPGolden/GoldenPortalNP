<?php
/** Accounting documents for acceptance — the list of Accounting: awaiting, accepted, disputed, with follow-up.   GAS-CP-R97-341
 *  ?p=acd_list[&status=&kind=&q=&fu=due]     ·     &new_soa=1&party=&v[]=&asof=&from=  /  &new_pi=<id>  = confirm making the document */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('acd_can') || !acd_can()) { http_response_code(403); layout_head(t('acd.title'), 'acd_list'); echo '<div class="card"><div class="empty">' . tt('err.noaccess') . '</div></div>'; layout_foot(); return; }
layout_head(t('acd.title'), 'acd_list');
$f = ['status' => (string)($_GET['status'] ?? ''), 'kind' => (string)($_GET['kind'] ?? ''), 'q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80), 'fu' => (string)($_GET['fu'] ?? '')];
$C = acd_counts(); $rows = acd_list($f); $keep = array_filter($f, fn($x) => $x !== '');
[$pageRows, $pager] = page_list($rows, 'acd_list', $keep);
$tile = fn(string $lab, int $n, array $q, string $tone) => '<a href="' . url('acd_list', $q) . '" style="display:block;text-decoration:none;color:inherit;background:var(--card,#fff);border:1px solid var(--line,#E3E7EE);border-top:3px solid ' . $tone . ';border-radius:10px;padding:10px 14px;"><div style="font-size:24px;font-weight:800;">' . $n . '</div><div class="hint">' . e($lab) . '</div></a>';
?>
<div class="page-head"><div><h1>📨 <?= tt('acd.title') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('acd.lede_list') ?></p></div>
  <div class="btn-row"><a class="btn btn--ghost" href="<?= url('collections') ?>#soa"><?= tt('acd.new_soa') ?></a><a class="btn btn--ghost" href="<?= url('proformas') ?>"><?= tt('pi.title') ?></a></div></div>
<?php if (!empty($_GET['new_soa'])): $D = col_statement((array)($_GET['v'] ?? []), (string)($_GET['asof'] ?? ''), (string)($_GET['from'] ?? ''), (int)($_GET['party'] ?? 0) ?: null); ?>
<div class="card" style="border-left:4px solid var(--gold,#C9A227);">
  <?php if (!$D || $D['totals']['n'] < 1): ?><div class="empty"><?= tt('acd.e_soa') ?></div><?php else: ?>
  <h2>✉ <?= tt('acd.make_soa') ?></h2>
  <p><b><?= e($D['doc_no']) ?></b> · <?= e((string)$D['customer_name']) ?> · <?= e(implode(', ', array_map(fn($v) => (string)$v['name'], $D['vessels']))) ?> · <?= e(t('soa.as_of', ['d' => fmt_date($D['as_of'])])) ?> · <?= e(t('acd.open_amt', ['o' => col_money((float)$D['totals']['open'], (string)$D['cur'])])) ?></p>
  <p class="hint"><?= tt('acd.make_hint') ?></p>
  <form method="post" action="<?= url('acd_list') ?>" data-lock class="btn-row"><?= csrf_field() ?><input type="hidden" name="action" value="acd_new_soa"><input type="hidden" name="asof" value="<?= e($D['as_of']) ?>"><input type="hidden" name="from" value="<?= e((string)$D['from']) ?>"><input type="hidden" name="party" value="<?= (int)($_GET['party'] ?? 0) ?>"><?php foreach ((array)($_GET['v'] ?? []) as $vv): ?><input type="hidden" name="v[]" value="<?= (int)$vv ?>"><?php endforeach; ?>
    <button class="btn btn--gold" type="submit"><?= tt('acd.make_go') ?></button><a class="btn btn--ghost" href="<?= url('collections') ?>"><?= tt('btn.cancel') ?></a></form>
  <?php endif; ?>
</div>
<?php elseif (!empty($_GET['new_ssoa'])): $sid = (int)($_GET['supplier_id'] ?? 0); $sf = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : null; $st = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : null; $SD = function_exists('si_statement_doc') ? si_statement_doc($sid, $sf, $st) : null; ?>
<div class="card" style="border-left:4px solid var(--gold,#C9A227);">
  <?php if (!$SD || !$SD['ST']['rows']): ?><div class="empty"><?= tt('acd.e_ssoa') ?></div><?php else: ?>
  <h2>✉ <?= tt('acd.make_ssoa') ?></h2>
  <p><b><?= e($SD['doc_no']) ?></b> · <?= e((string)$SD['S']['name']) ?> · <?= e(t('soa.as_of', ['d' => fmt_date((string)$SD['ST']['to'])])) ?> · <?= e(t('acd.bal_amt', ['o' => col_money((float)$SD['ST']['balance'], (string)$SD['cur'])])) ?></p>
  <p class="hint"><?= tt('acd.make_hint') ?></p>
  <form method="post" action="<?= url('acd_list') ?>" data-lock class="btn-row"><?= csrf_field() ?><input type="hidden" name="action" value="acd_new_ssoa"><input type="hidden" name="supplier_id" value="<?= $sid ?>"><input type="hidden" name="from" value="<?= e((string)$sf) ?>"><input type="hidden" name="to" value="<?= e((string)$st) ?>"><button class="btn btn--gold" type="submit"><?= tt('acd.make_go') ?></button><a class="btn btn--ghost" href="<?= url('payables', ['tab' => 'statement', 'supplier_id' => $sid]) ?>"><?= tt('btn.cancel') ?></a></form>
  <?php endif; ?>
</div>
<?php elseif (!empty($_GET['new_pi'])): $pid = (int)$_GET['new_pi']; $P = one(COL_SELECT . ' WHERE pi.id = ?', [$pid]); ?>
<div class="card" style="border-left:4px solid var(--gold,#C9A227);">
  <?php if (!$P || in_array((string)$P['status'], ['draft', 'cancelled'], true)): ?><div class="empty"><?= tt('acd.e_draft') ?></div><?php else: ?>
  <h2>✉ <?= tt('acd.make_pi') ?></h2>
  <p><b><?= e((string)$P['pi_no']) ?></b> · <?= e((string)$P['customer_name']) ?> · <?= e((string)$P['vessel']) ?> · <?= e(col_money((float)$P['gross'], (string)$P['currency'])) ?></p>
  <p class="hint"><?= tt('acd.make_hint') ?></p>
  <form method="post" action="<?= url('acd_list') ?>" data-lock class="btn-row"><?= csrf_field() ?><input type="hidden" name="action" value="acd_new_pi"><input type="hidden" name="pi" value="<?= $pid ?>"><button class="btn btn--gold" type="submit"><?= tt('acd.make_go') ?></button><a class="btn btn--ghost" href="<?= url('proforma', ['id' => $pid]) ?>"><?= tt('btn.cancel') ?></a></form>
  <?php endif; ?>
</div>
<?php endif; ?>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:12px;">
  <?= $tile(t('acd.s_awaiting'), $C['awaiting'], ['status' => 'awaiting'], '#C9A227') ?><?= $tile(t('acd.t_unsent'), $C['unsent'], ['status' => 'awaiting'], '#9B2C2C') ?><?= $tile(t('acd.s_disputed'), $C['disputed'], ['status' => 'disputed'], '#9B2C2C') ?><?= $tile(t('acd.t_due'), $C['due'], ['fu' => 'due'], '#1F3A5F') ?><?= $tile(t('acd.s_accepted'), $C['accepted'], ['status' => 'accepted'], '#2E7D32') ?>
</div>
<div class="card">
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: 2fr 1fr 1fr 1fr auto auto; margin-bottom:8px;"><input type="hidden" name="p" value="acd_list">
    <div class="field"><label for="q"><?= tt('supn.q') ?></label><input id="q" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="<?= tt('acd.q_ph') ?>"></div>
    <div class="field"><label><?= tt('th.status') ?></label><select name="status" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php foreach (ACD_STATES as $s): ?><option value="<?= $s ?>"<?= $f['status'] === $s ? ' selected' : '' ?>><?= tt('acd.s_' . $s) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('acd.c_kind') ?></label><select name="kind" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php foreach (ACD_KINDS as $k): ?><option value="<?= $k ?>"<?= $f['kind'] === $k ? ' selected' : '' ?>><?= e(acd_kind_label($k)) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('acd.c_fu') ?></label><select name="fu" data-nosearch><option value=""><?= tt('flt.any') ?></option><option value="due"<?= $f['fu'] === 'due' ? ' selected' : '' ?>><?= tt('acd.t_due') ?></option></select></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit">🔎 <?= tt('pr.search') ?></button></div>
    <div class="field"><label>&nbsp;</label><a class="btn btn--ghost" href="<?= url('acd_list') ?>"><?= tt('btn.clear') ?></a></div>
  </form>
  <?php if (!$rows): ?><div class="empty"><?= tt('acd.none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl">
    <thead><tr><th><?= tt('soa.c_doc') ?></th><th><?= tt('acd.c_kind') ?></th><th><?= tt('rp.customer') ?> · <?= tt('v.one') ?></th><th class="num"><?= tt('pt.amount') ?></th><th><?= tt('acd.c_made') ?></th><th><?= tt('acd.c_mail') ?></th><th><?= tt('th.status') ?></th><th><?= tt('acd.c_fu') ?></th></tr></thead>
    <tbody><?php foreach ($pageRows as $r): [$lt, $ltxt] = acd_link_state($r); $wait = $r['status'] === 'awaiting' ? (int) floor((time() - strtotime((string)$r['created_at'])) / 86400) : 0; $fuDue = $r['fu_next'] && $r['fu_next'] <= date('Y-m-d') && in_array($r['status'], ['awaiting', 'disputed'], true); ?>
      <tr>
        <td><a href="<?= url('acd_doc', ['id' => (int)$r['id']]) ?>"><b class="mono"><?= e((string)$r['doc_no']) ?></b></a><br><span class="hint"><?= e(mb_strimwidth((string)$r['title'], 0, 70, '…')) ?></span></td>
        <td><?= e(acd_kind_label((string)$r['kind'])) ?></td>
        <td><?= e((string)$r['customer_name']) ?><br><span class="hint"><?= e((string)$r['vessel']) ?></span></td>
        <td class="num"><?= $r['amount'] !== null ? e(col_money((float)$r['amount'], (string)$r['currency'])) : '—' ?></td>
        <td class="hint" style="white-space:nowrap;"><?= e(fmt_date((string)$r['created_at'])) ?><br><?= e((string)$r['created_name']) ?></td>
        <td><?= pill($lt, $ltxt) ?><?= (int)$r['n_links'] > 1 ? ' <span class="hint">+' . ((int)$r['n_links'] - 1) . '</span>' : '' ?></td>
        <td><?= acd_pill((string)$r['status']) ?><?php if ($r['status'] === 'awaiting' && $wait > 0): ?><br><span class="hint"><?= e(t('acd.wait_days', ['n' => $wait])) ?></span><?php elseif ($r['decided_at']): ?><br><span class="hint"><?= e((string)$r['decided_name']) ?> · <?= e(fmt_date((string)$r['decided_at'])) ?></span><?php endif; ?></td>
        <td><?php if ($r['fu_next']): ?><?= pill($fuDue ? 'bad' : 'navy', fmt_date((string)$r['fu_next'])) ?><?php endif; ?><?= $r['fu_note'] ? '<br><span class="hint">' . e(mb_strimwidth((string)$r['fu_note'], 0, 60, '…')) . '</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?= $pager ?>
  <?php endif; ?>
</div>
<?php layout_foot();
