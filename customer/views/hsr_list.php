<?php
/** Health and safety incidents reported to the customer — awaiting, acknowledged, with remarks, with follow-up.   GAS-CP-R97-346
 *  ?p=hsr_list[&status=&stage=&q=&fu=due|unsent]     ·     &src=qhsinc|sf&sid=<id>  = confirm making the report of that incident */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('hsr_can') || !hsr_can()) { http_response_code(403); layout_head(t('hsr.title'), 'hsr_list'); echo '<div class="card"><div class="empty">' . tt('err.noaccess') . '</div></div>'; layout_foot(); return; }
layout_head(t('hsr.title'), 'hsr_list');
$f = ['status' => (string)($_GET['status'] ?? ''), 'stage' => (string)($_GET['stage'] ?? ''), 'q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80), 'fu' => (string)($_GET['fu'] ?? '')];
$C = hsr_counts(); $rows = hsr_list($f); $keep = array_filter($f, fn($x) => $x !== '');
[$pageRows, $pager] = page_list($rows, 'hsr_list', $keep);
$tile = fn(string $lab, int $n, array $q, string $tone) => '<a href="' . url('hsr_list', $q) . '" style="display:block;text-decoration:none;color:inherit;background:var(--card,#fff);border:1px solid var(--line,#E3E7EE);border-top:3px solid ' . $tone . ';border-radius:10px;padding:10px 14px;"><div style="font-size:24px;font-weight:800;">' . $n . '</div><div class="hint">' . e($lab) . '</div></a>';
$newSrc = (string)($_GET['src'] ?? ''); $S = $newSrc !== '' ? hsr_source($newSrc, (int)($_GET['sid'] ?? 0)) : null;
?>
<div class="page-head"><div><h1>📣 <?= tt('hsr.title') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('hsr.lede_list') ?></p></div>
  <div class="btn-row"><?php if (function_exists('qh_can') && qh_can()): ?><a class="btn btn--ghost" href="<?= url('qhse', ['reg' => 'qhsinc']) ?>">🚑 <?= tt('ism.r_qhsinc') ?></a><?php endif; ?><a class="btn btn--ghost" href="<?= url('project_ms') ?>">🦺 <?= tt('sf.title') ?></a></div></div>
<?php if ($newSrc !== ''): ?>
<div class="card" style="border-left:4px solid var(--gold,#C9A227);" id="make">
  <?php if (!$S): ?><div class="empty"><?= tt('err.notfound') ?></div>
  <?php elseif (!$S['customer_id']): ?><div class="flash flash--warn">⚠ <?= tt('hsr.e_customer') ?> <a href="<?= e($S['back']) ?>"><?= tt('hsr.to_incident') ?></a></div>
  <?php else: $openId = (int) scalar("SELECT id FROM hsr_docs WHERE src = ? AND src_id = ? AND status = 'awaiting' ORDER BY id DESC LIMIT 1", [$S['src'], $S['src_id']]); ?>
  <h2>📣 <?= tt('hsr.make_title') ?></h2>
  <?php if ($openId): ?><p><?= tt('hsr.make_open') ?> <a class="btn btn--gold btn--sm" href="<?= url('hsr_doc', ['id' => $openId]) ?>"><?= tt('hsr.open_report') ?></a></p><?php else: ?>
  <table class="tbl tbl--wrap" data-nosort><tbody>
    <?php foreach ([['hsr.f_ref', $S['code'] . ' — ' . $S['title']], ['hsr.f_kind', hsr_kind_label($S['kind'])], ['hsr.f_date', $S['occurred_on'] !== '' ? fmt_date($S['occurred_on']) : ''], ['hsr.f_place', $S['location']], ['rp.customer', $S['customer']], ['v.one', $S['vessel']], ['hsr.f_project', $S['project']], ['hsr.h_what', $S['description']], ['hsr.h_immediate', $S['containment']], ['hsr.h_cause', $S['root_cause']], ['hsr.h_action', $S['action']]] as [$k_, $v_]): ?>
    <tr><td class="hint" style="width:26%;"><?= tt($k_) ?></td><td style="white-space:pre-wrap;"><?= trim((string)$v_) !== '' ? e((string)$v_) : '<span class="hint">—</span>' ?></td></tr><?php endforeach; ?>
  </tbody></table>
  <p class="hint" style="margin-top:8px;">🔒 <?= tt('hsr.make_hint') ?> <a href="<?= e($S['back']) ?>"><?= tt('hsr.to_incident') ?></a></p>
  <?php if (trim($S['description']) === ''): ?><div class="flash flash--warn">⚠ <?= tt('hsr.e_desc') ?></div><?php else: ?>
  <form method="post" action="<?= url('hsr_list') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="hsr_make"><input type="hidden" name="src" value="<?= e($S['src']) ?>"><input type="hidden" name="src_id" value="<?= (int)$S['src_id'] ?>">
    <div class="form-grid"><div class="field"><label><?= tt('hsr.c_stage') ?></label><select name="stage" data-nosearch><?php foreach (HSR_STAGES as $s_): ?><option value="<?= $s_ ?>"<?= $s_ === 'final' && $S['closed_on'] !== '' ? ' selected' : '' ?>><?= tt('hsr.st_' . $s_) ?></option><?php endforeach; ?></select></div>
      <div class="field" style="grid-column: 1 / -1;"><label><?= tt('hsr.h_note') ?></label><textarea name="note" rows="2" maxlength="1500" data-plain placeholder="<?= tt('hsr.note_ph') ?>"></textarea></div></div>
    <div class="btn-row"><button class="btn btn--gold" type="submit"><?= tt('hsr.make_go') ?></button><a class="btn btn--ghost" href="<?= e($S['back']) ?>"><?= tt('btn.cancel') ?></a></div>
  </form>
  <?php endif; endif; endif; ?>
</div>
<?php endif; ?>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:12px;">
  <?= $tile(t('hsr.s_awaiting'), $C['awaiting'], ['status' => 'awaiting'], '#C9A227') ?><?= $tile(t('acd.t_unsent'), $C['unsent'], ['fu' => 'unsent'], '#9B2C2C') ?><?= $tile(t('hsr.s_disputed'), $C['disputed'], ['status' => 'disputed'], '#9B2C2C') ?><?= $tile(t('acd.t_due'), $C['due'], ['fu' => 'due'], '#1F3A5F') ?><?= $tile(t('hsr.s_accepted'), $C['accepted'], ['status' => 'accepted'], '#2E7D32') ?>
</div>
<div class="card">
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: 2fr 1fr 1fr 1fr auto auto; margin-bottom:8px;"><input type="hidden" name="p" value="hsr_list">
    <div class="field"><label for="q"><?= tt('supn.q') ?></label><input id="q" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="<?= tt('hsr.q_ph') ?>"></div>
    <div class="field"><label><?= tt('th.status') ?></label><select name="status" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php foreach (HSR_STATES as $s): ?><option value="<?= $s ?>"<?= $f['status'] === $s ? ' selected' : '' ?>><?= tt('hsr.s_' . $s) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('hsr.c_stage') ?></label><select name="stage" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php foreach (HSR_STAGES as $s): ?><option value="<?= $s ?>"<?= $f['stage'] === $s ? ' selected' : '' ?>><?= tt('hsr.st_' . $s) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('acd.c_fu') ?></label><select name="fu" data-nosearch><option value=""><?= tt('flt.any') ?></option><option value="due"<?= $f['fu'] === 'due' ? ' selected' : '' ?>><?= tt('acd.t_due') ?></option><option value="unsent"<?= $f['fu'] === 'unsent' ? ' selected' : '' ?>><?= tt('acd.t_unsent') ?></option></select></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit">🔎 <?= tt('pr.search') ?></button></div>
    <div class="field"><label>&nbsp;</label><a class="btn btn--ghost" href="<?= url('hsr_list') ?>"><?= tt('btn.clear') ?></a></div>
  </form>
  <?php if (!$rows): ?><div class="empty"><?= tt('hsr.none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl">
    <thead><tr><th><?= tt('hsr.c_report') ?></th><th><?= tt('hsr.c_incident') ?></th><th><?= tt('rp.customer') ?> · <?= tt('v.one') ?></th><th><?= tt('acd.c_made') ?></th><th><?= tt('acd.c_mail') ?></th><th><?= tt('th.status') ?></th><th><?= tt('acd.c_fu') ?></th></tr></thead>
    <tbody><?php foreach ($pageRows as $r): [$lt, $ltxt] = hsr_link_state($r); $wait = $r['status'] === 'awaiting' ? (int) floor((time() - strtotime((string)$r['created_at'])) / 86400) : 0; $fuDue = $r['fu_next'] && $r['fu_next'] <= date('Y-m-d') && in_array($r['status'], ['awaiting', 'disputed'], true); ?>
      <tr>
        <td><a href="<?= url('hsr_doc', ['id' => (int)$r['id']]) ?>"><b class="mono"><?= e((string)$r['doc_no']) ?></b></a><br><span class="hint"><?= tt('hsr.st_' . $r['stage']) ?></span></td>
        <td><span class="mono"><?= e((string)$r['src_code']) ?></span> <?= e(mb_strimwidth((string)$r['title'], 0, 70, '…')) ?><br><span class="hint"><?= e(hsr_kind_label((string)$r['hs_kind'])) ?><?= $r['occurred_on'] ? ' · ' . e(fmt_date((string)$r['occurred_on'])) : '' ?></span></td>
        <td><?= e((string)$r['customer_name']) ?><br><span class="hint"><?= e((string)$r['vessel']) ?></span></td>
        <td class="hint" style="white-space:nowrap;"><?= e(fmt_date((string)$r['created_at'])) ?><br><?= e((string)$r['created_name']) ?></td>
        <td><?= pill($lt, $ltxt) ?><?= (int)$r['n_links'] > 1 ? ' <span class="hint">+' . ((int)$r['n_links'] - 1) . '</span>' : '' ?></td>
        <td><?= hsr_pill((string)$r['status']) ?><?php if ($r['status'] === 'awaiting' && $wait > 0): ?><br><span class="hint"><?= e(t('acd.wait_days', ['n' => $wait])) ?></span><?php elseif ($r['decided_at']): ?><br><span class="hint"><?= e((string)$r['decided_name']) ?> · <?= e(fmt_date((string)$r['decided_at'])) ?></span><?php endif; ?></td>
        <td><?php if ($r['fu_next']): ?><?= pill($fuDue ? 'bad' : 'navy', fmt_date((string)$r['fu_next'])) ?><?php endif; ?><?= $r['fu_note'] ? '<br><span class="hint">' . e(mb_strimwidth((string)$r['fu_note'], 0, 60, '…')) . '</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?= $pager ?>
  <?php endif; ?>
</div>
<?php layout_foot();
