<?php
/** Procurement › Requisitions — list with filters (GAS-CP-R80-001).  ?p=requisitions[&status=&mine=1&q=&project_id=] */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('prq_can') || !prq_can()) { http_response_code(403); layout_head(t('prq.title'), 'requisitions'); echo '<h1>' . tt('err.noaccess') . '</h1><p class="hint">' . tt('prq.noaccess_hint') . '</p>'; layout_foot(); return; }
$f = ['status' => (string)($_GET['status'] ?? ''), 'mine' => (int)($_GET['mine'] ?? 0), 'q' => trim((string)($_GET['q'] ?? '')), 'project_id' => (int)($_GET['project_id'] ?? 0), 'priority' => (string)($_GET['priority'] ?? ''), 'stage' => (string)($_GET['stage'] ?? ''), 'subproject_id' => (int)($_GET['subproject_id'] ?? 0)];
$prf = function_exists('prf_has') && prf_has() && function_exists('hrf_html'); if (!$prf || !in_array($f['stage'], array_merge(PRF_STAGES, ['late']), true)) $f['stage'] = '';
if ($f['status'] === '' && !isset($_GET['status'])) $f['status'] = 'open';
$rows = prq_list($f); $FL = $prf ? prf_flows($rows) : []; $stN = array_fill_keys(array_merge(PRF_STAGES, ['late']), 0);   // R97-343: where each requisition stands, read for the whole list in four statements
foreach ($FL as $x) { if ($x['stage'] !== '') $stN[$x['stage']]++; if ($x['late']) $stN['late']++; }
if ($f['stage'] !== '') $rows = array_values(array_filter($rows, fn($r) => $f['stage'] === 'late' ? !empty($FL[(int)$r['id']]['late']) : ($FL[(int)$r['id']]['stage'] ?? '') === $f['stage']));
[$rows, $pg] = page_list($rows, 'requisitions', array_filter($f));
$cnt = prq_counts(); $admin = pr_admin(); $priced = stk_price_visible(); $sel = fn($a, $b) => (string)$a === (string)$b ? ' selected' : '';
layout_head(t('prq.title'), 'requisitions');
?>
<div class="page-head">
  <div><h1>🧾 <?= tt('prq.title') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('prq.lede') ?></p></div>
  <div class="btn-row"><?php if (function_exists('prq_reserve_audit') && ((function_exists('pr_wh') && pr_wh()) || prq_is_pm())): ?><a class="btn btn--ghost btn--sm" href="<?= url('stock_reservations') ?>">■ <?= tt('prq.rsv_title') ?></a><?php endif; ?><a class="btn btn--gold btn--sm" href="<?= url('requisition', ['id' => 0]) ?>">+ <?= tt('prq.new') ?></a></div>
</div>
<?= function_exists('pjb_scope_banner') ? pjb_scope_banner($f['project_id'], $f['subproject_id'], url('requisitions', ['status' => $f['status']])) : '' ?>
<div class="kpi kpi--4" style="margin-bottom:10px;">
  <a class="stat<?= $cnt['pending'] ? ' gold' : '' ?>" href="<?= url('requisitions', ['status' => 'pending']) ?>"><b><?= $cnt['pending'] ?></b><?= tt('prq.k_pending') ?><span class="s"><?= tt('prq.k_pending_hint') ?></span></a>
  <a class="stat<?= $cnt['mgmt'] ? ' red' : '' ?>" href="<?= url('requisitions', ['status' => 'mgmt']) ?>"><b><?= $cnt['mgmt'] ?></b><?= tt('prq.k_mgmt') ?><span class="s"><?= tt('prq.k_mgmt_hint') ?></span></a>
  <a class="stat" href="<?= url('requisitions', ['status' => 'approved']) ?>"><b><?= $cnt['approved'] ?></b><?= tt('prq.k_approved') ?><span class="s"><?= tt('prq.k_approved_hint') ?></span></a>
  <a class="stat" href="<?= url('requisitions', ['mine' => 1, 'status' => '']) ?>"><b><?= $cnt['mine'] ?></b><?= tt('prq.k_mine') ?><span class="s"><?= tt('prq.k_mine_hint') ?></span></a>
</div>
<?php if ($prf): $ff = array_filter(['status' => $f['status'], 'mine' => $f['mine'], 'q' => $f['q'], 'project_id' => $f['project_id'], 'subproject_id' => $f['subproject_id'], 'priority' => $f['priority']]); ?>
<div class="btn-row" style="margin-bottom:10px;gap:6px;"><span class="hint"><?= tt('prf.waiting_in') ?></span>
  <?php foreach (array_merge(array_diff(PRF_STAGES, ['done']), ['late']) as $sk): if (!$stN[$sk] && $f['stage'] !== $sk) continue; ?><a class="pill pill--<?= $sk === 'late' ? 'bad' : ($f['stage'] === $sk ? 'navy' : ($sk === 'approve' || $sk === 'award' ? 'gold' : 'mute')) ?>" style="text-decoration:none;<?= $f['stage'] === $sk ? 'outline:2px solid var(--gold,#C9A227);' : '' ?>" href="<?= url('requisitions', $ff + ($f['stage'] === $sk ? [] : ['stage' => $sk])) ?>"><?= tt('prf.g_' . $sk) ?> · <?= (int)$stN[$sk] ?></a><?php endforeach; ?>
  <?php if (!array_sum($stN)): ?><span class="hint">—</span><?php endif; ?>
</div>
<?php endif; ?>
<form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1fr 1fr <?= $prf ? '1.2fr ' : '' ?>auto 1.6fr auto;">
  <input type="hidden" name="p" value="requisitions"><?= function_exists('pjb_scope_fields') ? pjb_scope_fields(['project_id' => $f['project_id'], 'subproject_id' => $f['subproject_id']]) : '' ?>
  <div class="field"><label><?= tt('si.priority') ?></label><select name="priority" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php foreach (PRQ_PRIORITIES as $pp): ?><option value="<?= $pp ?>"<?= $sel($f['priority'], $pp) ?>><?= tt('si.prio_' . $pp) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('prq.status') ?></label><select name="status"><option value=""<?= $sel($f['status'], '') ?>><?= tt('prq.all') ?></option><option value="open"<?= $sel($f['status'], 'open') ?>><?= tt('prq.open') ?></option><option value="pending"<?= $sel($f['status'], 'pending') ?>><?= tt('prq.k_pending') ?></option><?php foreach (PRQ_STATES as $s): ?><option value="<?= $s ?>"<?= $sel($f['status'], $s) ?>><?= tt('prq.s_' . $s) ?></option><?php endforeach; ?></select></div>
  <?php if ($prf): ?><div class="field"><label><?= tt('prf.stage') ?></label><select name="stage" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php foreach (array_merge(PRF_STAGES, ['late']) as $sk): ?><option value="<?= $sk ?>"<?= $sel($f['stage'], $sk) ?>><?= tt('prf.g_' . $sk) ?></option><?php endforeach; ?></select></div><?php endif; ?>
  <div class="field"><label>&nbsp;</label><label class="chk"><input type="checkbox" name="mine" value="1"<?= $f['mine'] ? ' checked' : '' ?>> <?= tt('prq.mine') ?></label></div>
  <div class="field"><label><?= tt('pr.search') ?></label><input name="q" value="<?= e($f['q']) ?>" placeholder="<?= tt('prq.search_ph') ?>"></div>
  <div class="field"><label>&nbsp;</label><div class="btn-row" style="flex-wrap:nowrap;"><button class="btn btn--sm" type="submit"><?= tt('btn.apply') ?></button><a class="btn btn--ghost btn--sm" href="<?= url('requisitions', ['reset' => 1]) ?>"><?= tt('btn.clear') ?></a></div></div>
</form>
<?= function_exists('flt_hint') ? flt_hint('requisitions') : '' ?>
<div class="card">
<table class="tbl tbl--wrap">
  <thead><tr><th><?= tt('prq.no') ?></th><th><?= tt('prq.project') ?></th><th><?= tt('prq.purpose') ?></th><th><?= tt('prq.requester') ?></th><th><?= tt('prq.need') ?></th><th class="num"><?= tt('prq.lines') ?></th><?php if ($priced): ?><th class="num"><?= tt('prq.estimate') ?></th><?php endif; ?><?php if ($prf): ?><th><?= tt('pof.col') ?></th><?php endif; ?><th><?= tt('prq.status') ?></th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="10" class="hint"><?= tt('prq.none') ?></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><a href="<?= url('requisition', ['id' => (int)$r['id']]) ?>" style="font-family:var(--mono);"><?= e($r['pr_no']) ?></a><?= prq_prio_has() && ($r['priority'] ?? 'normal') !== 'normal' ? ' ' . prq_prio_pill($r['priority']) : '' ?><?php if ($r['title']): ?><br><small class="hint"><?= e($r['title']) ?></small><?php endif; ?></td>
      <td><?php if (!empty($r['vessel'])): ?><small class="hint">🚢 <?= e((string)$r['vessel']) ?></small><br><?php endif; ?><?= pr_link((int)$r['project_id'], $r['project_code'], $r['project_name']) ?><?php if ($r['subproject_id']): ?><br><small><a href="<?= url('subproject', ['id' => (int)$r['subproject_id'], 'tab' => 'procurement']) ?>"><?= e($r['sub_code'] . ' · ' . $r['sub_name']) ?></a></small><?php endif; ?></td>
      <td><?= tt('prq.p_' . $r['purpose']) ?></td>
      <td><?= e($r['requester_name'] ?? '') ?><?php if ($r['discipline']): ?><br><small class="hint"><?= e($r['discipline']) ?></small><?php endif; ?></td>
      <td><?= fmt_date($r['need_date']) ?></td>
      <td class="num"><?= (int)$r['n_lines'] ?><?php if ((int)$r['n_to_buy']): ?> <span class="pill pill--gold" title="<?= tt('prq.l_to_buy') ?>"><?= (int)$r['n_to_buy'] ?></span><?php endif; ?></td>
      <?php if ($priced): ?><td class="num"><?= prq_money($r['est_total'] !== null ? (float)$r['est_total'] : null, $r['currency']) ?></td><?php endif; ?>
      <?php if ($prf): $fx = $FL[(int)$r['id']] ?? null; ?><td style="white-space:nowrap;"><?= $fx ? hrf_html($fx['steps'], true) : '' ?><?= $fx && $fx['stage'] !== '' && $fx['stage'] !== 'done' ? '<br><small class="hint"' . ($fx['late'] ? ' style="color:var(--red);font-weight:600;"' : '') . '>' . tt('prf.g_' . $fx['stage']) . '</small>' : '' ?></td><?php endif; ?>
      <td><?= prq_pill($r['status']) ?><?php if ((int)$r['over_budget'] && in_array($r['status'], ['submitted', 'mgmt', 'approved'], true)): ?> <span class="pill pill--warn" title="<?= tt('prq.over') ?>">!</span><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?= $pg ?>
<?php if ($prf): ?><p class="hint" style="margin-top:8px;"><?= tt('prf.legend') ?> <?= tt('pof.legend') ?></p><?php endif; ?>
</div>
<?php if (function_exists('procdel_card')) echo procdel_card(['pr', 'bom']);   // R97-105 ?>
<?php layout_foot();
