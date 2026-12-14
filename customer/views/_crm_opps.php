<?php
/** CRM › Opportunities (GAS-CP-R97-403): board by stage or list, filters, new opportunity.
 *   &view=board|list &status=open|converted|lost|dropped|all &stage= &owner= &company= &vessel= &source= &due=late|none|week &q= &page= */
$view = ($_GET['view'] ?? 'board') === 'list' ? 'list' : 'board';
$f = ['status' => (string)($_GET['status'] ?? 'open'), 'stage' => (string)($_GET['stage'] ?? ''), 'owner' => (int)($_GET['owner'] ?? 0), 'company' => (int)($_GET['company'] ?? 0), 'vessel' => (int)($_GET['vessel'] ?? 0), 'source' => (string)($_GET['source'] ?? ''), 'due' => (string)($_GET['due'] ?? ''), 'q' => trim((string)($_GET['q'] ?? ''))];
if (!in_array($f['status'], ['open', 'converted', 'lost', 'dropped', 'all'], true)) $f['status'] = 'open';
if ($f['status'] !== 'open') $view = 'list';
$S = crm_stats(); $P = crm_stage_prob(); $keep = array_filter($f, fn($v) => $v !== '' && $v !== 0) + ['view' => $view]; if (($keep['status'] ?? '') === 'open') unset($keep['status']);
$companies = function_exists('co_all') ? co_all() : []; $vessels = all('SELECT id, name FROM vessels WHERE merged_into IS NULL AND is_active = 1 ORDER BY name');
$preCo = (int)($_GET['new_company'] ?? 0); $preVe = (int)($_GET['new_vessel'] ?? 0); $preCt = (int)($_GET['new_contact'] ?? 0); $openNew = $preCo || $preVe || $preCt || isset($_GET['new']);
if ($preCt && !$preCo) $preCo = (int) scalar('SELECT company_id FROM contacts WHERE id = ?', [$preCt]);
?>
<div class="kpi kpi--5" style="margin-bottom:16px;">
  <a class="stat gold" href="<?= url('crm') ?>"><b><?= (int)$S['n'] ?></b><?= tt('crm.k_open') ?><span class="s"><?= e($money($S['value'])) ?></span></a>
  <div class="stat green"><b><?= e($money($S['weighted'])) ?></b><?= tt('crm.k_weighted') ?></div>
  <a class="stat<?= $S['overdue'] ? ' red' : '' ?>" href="<?= url('crm', ['view' => 'list', 'due' => 'late']) ?>"><b><?= (int)$S['overdue'] ?></b><?= tt('crm.k_overdue') ?></a>
  <a class="stat<?= $S['none'] ? ' gold' : '' ?>" href="<?= url('crm', ['view' => 'list', 'due' => 'none']) ?>"><b><?= (int)$S['none'] ?></b><?= tt('crm.k_none') ?></a>
  <div class="stat<?= $S['stuck'] ? ' red' : '' ?>"><b><?= (int)$S['stuck'] ?></b><?= tt('crm.k_stuck') ?><span class="s"><?= e(t('crm.k_close_passed', ['n' => (int)$S['close_passed']])) ?></span></div>
</div>

<div class="card card--tight" id="crm-new">
  <details<?= $openNew ? ' open' : '' ?>><summary class="btn btn--gold btn--sm" style="display:inline-block;cursor:pointer;">+ <?= tt('crm.opp_new') ?></summary>
  <form method="post" action="<?= url('crm') ?>" data-lock style="margin-top:12px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_opp_save"><?php if ($preCt): ?><input type="hidden" name="contact_id" value="<?= $preCt ?>"><?php endif; ?>
    <div class="form-grid">
      <label class="span2"><?= tt('crm.f_title') ?> *<input name="title" maxlength="200" required placeholder="<?= tt('crm.f_title_ph') ?>" value="<?= e(mb_substr((string)($_GET['new_title'] ?? ''), 0, 200)) ?>"></label>
      <label><?= tt('crm.f_company') ?><select name="company_id"><option value="">—</option><?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $sel($preCo, $c['id']) ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('v.one') ?><select name="vessel_id"><option value="">—</option><?php foreach ($vessels as $v): ?><option value="<?= (int)$v['id'] ?>"<?= $sel($preVe, $v['id']) ?>><?= e($v['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('crm.f_source') ?><select name="source" data-nosearch><?php foreach (CRM_SOURCES as $s): ?><option value="<?= $s ?>"<?= $sel(in_array($_GET['new_source'] ?? '', CRM_SOURCES, true) ? $_GET['new_source'] : 'customer', $s) ?>><?= e(crm_source_label($s)) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('crm.f_stage') ?><select name="stage" data-nosearch><?php foreach (CRM_STAGES as $s): ?><option value="<?= $s ?>"><?= e(crm_stage_label($s)) ?> · <?= (int)$P[$s] ?> %</option><?php endforeach; ?></select></label>
      <label><?= tt('crm.f_value') ?> (EUR)<input name="est_value" inputmode="decimal" placeholder="0"></label>
      <label><?= tt('crm.f_close') ?><input type="date" name="expected_close"></label>
      <label><?= tt('crm.f_owner') ?><select name="owner_id"><?php foreach ($staffList as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $sel(crm_me(), $x['id']) ?>><?= e($x['name']) ?></option><?php endforeach; ?></select></label>
      <?php if (function_exists('br_has') && br_has() && br_multi()): ?><label><?= tt('br.one') ?><select name="branch_id" data-nosearch><?= br_options((int)br_default()['id']) ?></select></label><?php else: ?><span></span><?php endif; ?>
      <label><?= tt('crm.f_next') ?><select name="next_action_type" data-nosearch><option value="">—</option><?php foreach (CRM_ACTIONS as $k): ?><option value="<?= $k ?>"><?= e(crm_action_label($k)) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('crm.f_next_at') ?><input type="date" name="next_action_at" min="<?= date('Y-m-d') ?>"></label>
      <label class="span2"><?= tt('crm.f_descr') ?><textarea name="description" rows="3" maxlength="8000"></textarea></label>
    </div>
    <p class="hint"><?= tt('crm.opp_new_hint') ?></p>
    <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.save') ?></button></div>
  </form></details>
</div>

<form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1.4fr 1fr 1fr 1fr 1fr 1fr auto;">
  <input type="hidden" name="p" value="crm"><input type="hidden" name="view" value="<?= $view ?>">
  <div class="field"><label><?= tt('pr.search') ?></label><input name="q" value="<?= e($f['q']) ?>" placeholder="<?= tt('crm.search_ph') ?>"></div>
  <div class="field"><label><?= tt('th.status') ?></label><select name="status" data-nosearch><?php foreach (['open', 'converted', 'lost', 'dropped', 'all'] as $s): ?><option value="<?= $s ?>"<?= $sel($f['status'], $s) ?>><?= $s === 'all' ? tt('flt.all') : tt('crm.s_' . $s) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('crm.f_owner') ?></label><select name="owner"><option value=""><?= tt('flt.any') ?></option><?php foreach ($staffList as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $sel($f['owner'], $x['id']) ?>><?= e($x['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('crm.f_company') ?></label><select name="company"><option value=""><?= tt('flt.any') ?></option><?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $sel($f['company'], $c['id']) ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('crm.f_source') ?></label><select name="source" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php foreach (CRM_SOURCES as $s): ?><option value="<?= $s ?>"<?= $sel($f['source'], $s) ?>><?= e(crm_source_label($s)) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('crm.f_due') ?></label><select name="due" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php foreach (['late', 'week', 'none'] as $d): ?><option value="<?= $d ?>"<?= $sel($f['due'], $d) ?>><?= tt('crm.due_' . $d) ?></option><?php endforeach; ?></select></div>
  <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.filter') ?></button><a class="btn btn--ghost" href="<?= url('crm', ['view' => $view]) ?>"><?= tt('btn.clear') ?></a>
    <a class="btn btn--ghost btn--sm<?= $view === 'board' ? ' is-on' : '' ?>" href="<?= url('crm', ['view' => 'board'] + array_diff_key($keep, ['view' => 1, 'status' => 1])) ?>" title="<?= tt('pp.board') ?>">▦</a><a class="btn btn--ghost btn--sm<?= $view === 'list' ? ' is-on' : '' ?>" href="<?= url('crm', ['view' => 'list'] + array_diff_key($keep, ['view' => 1])) ?>" title="<?= tt('pp.list') ?>">☰</a></div>
</form>

<?php if ($view === 'board'): $rows = crm_opps(['status' => 'open'] + $f); $by = []; foreach (CRM_STAGES as $s) $by[$s] = []; foreach ($rows as $o) $by[$o['stage']][] = $o; ?>
<div class="pp-board" style="margin-top:14px;">
<?php foreach ($by as $s => $list): $sum = 0.0; foreach ($list as $o) $sum += (float)$o['est_value']; ?>
  <div class="pp-col">
    <div class="pp-colhead"><span><?= crm_status_pill(['status' => 'open', 'stage' => $s]) ?> <b><?= count($list) ?></b></span><span class="hint"><?= e($money($sum)) ?> · <?= (int)$P[$s] ?> %</span></div>
    <?php foreach ($list as $o): $cls = ($o['overdue'] > 0 || $o['stage_late']) ? 'is-late' : ($o['close_passed'] || empty($o['next_action_at']) ? 'is-warn' : ''); ?>
    <div class="pp-card <?= $cls ?>">
      <div class="pp-top"><a href="<?= url('crm_opp', ['id' => (int)$o['id']]) ?>"><b><?= e($o['opp_no']) ?></b></a><span class="hint"><?= e((string)$o['owner_name']) ?></span></div>
      <div class="pp-title"><?= e($o['title']) ?></div>
      <div class="hint"><?= e(implode(' · ', array_filter([(string)$o['company_name'], (string)$o['vessel']]))) ?></div>
      <div class="pp-row"><b><?= $o['est_value'] !== null ? e($money($o['est_value'], $o['currency'])) : '—' ?></b><span class="hint"><?= $o['expected_close'] ? ($o['close_passed'] ? pill('bad', fmt_date($o['expected_close'])) : e(fmt_date($o['expected_close']))) : '' ?></span></div>
      <div class="pp-row"><?= $o['next_action_type'] ? '<span>' . e(crm_action_label((string)$o['next_action_type'])) . ' · ' . ($o['overdue'] > 0 ? pill('bad', fmt_date($o['next_action_at']) . ' · ' . t('pp.overdue_d', ['d' => $o['overdue']])) : ($o['overdue'] === 0 ? pill('gold', t('pp.today')) : e(fmt_date($o['next_action_at'])))) . '</span>' : pill('gold', t('pp.none_short')) ?><?= $o['stage_late'] ? pill('bad', t('pp.stage_late')) : '' ?></div>
    </div>
    <?php endforeach; if (!$list): ?><div class="hint" style="padding:6px;"><?= tt('crm.col_empty') ?></div><?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<p class="hint"><?= tt('crm.board_hint') ?></p>
<?php else: $pg = max(1, (int)($_GET['page'] ?? 1)); $total = crm_opps_count($f); $rows = crm_opps($f, CRM_PER_PAGE, ($pg - 1) * CRM_PER_PAGE); ?>
<div class="card">
  <h2><?= tt('crm.tab_opps') ?> <span class="count"><?= $total ?></span></h2>
  <?php if (!$rows): ?><div class="empty"><?= tt('crm.none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--wrap"><thead><tr><th><?= tt('crm.c_no') ?></th><th><?= tt('crm.f_title') ?></th><th><?= tt('crm.f_company') ?></th><th class="num"><?= tt('crm.f_value') ?></th><th><?= tt('crm.f_close') ?></th><th><?= tt('crm.f_next') ?></th><th><?= tt('crm.f_owner') ?></th><th><?= tt('th.status') ?></th></tr></thead><tbody>
  <?php foreach ($rows as $o): ?><tr>
    <td><a class="mono" href="<?= url('crm_opp', ['id' => (int)$o['id']]) ?>"><b><?= e($o['opp_no']) ?></b></a><br><span class="hint"><?= e(crm_source_label((string)$o['source'])) ?></span></td>
    <td><?= e($o['title']) ?><?= $o['offer_no'] ? '<br><a class="hint mono" href="' . url('offer', ['id' => (int)$o['offer_id']]) . '">€ ' . e(trim($o['offer_no'] . ' ' . $o['offer_rev'])) . '</a>' : '' ?></td>
    <td><?= $o['company_id'] ? '<a href="' . url('crm_account', ['id' => (int)$o['company_id']]) . '">' . e((string)$o['company_name']) . '</a>' : '—' ?><?= $o['vessel'] ? '<br><span class="hint">⚓ ' . e((string)$o['vessel']) . '</span>' : '' ?></td>
    <td class="num"><?= $o['est_value'] !== null ? e($money($o['est_value'], $o['currency'])) : '—' ?><?= $o['status'] === 'open' ? '<br><span class="hint">' . (int)$o['prob'] . ' %</span>' : '' ?></td>
    <td class="date"><?= $o['expected_close'] ? ($o['close_passed'] ? pill('bad', fmt_date($o['expected_close'])) : e(fmt_date($o['expected_close']))) : '—' ?></td>
    <td><?= $o['next_action_type'] ? e(crm_action_label((string)$o['next_action_type'])) . ' · ' . ($o['overdue'] > 0 ? pill('bad', fmt_date($o['next_action_at'])) : e(fmt_date($o['next_action_at']))) : ($o['status'] === 'open' ? pill('gold', t('pp.none_short')) : '—') ?></td>
    <td class="hint"><?= e((string)$o['owner_name']) ?></td>
    <td><?= crm_status_pill($o) ?><?= $o['status'] === 'lost' && $o['lost_reason'] ? '<br><span class="hint">' . e(crm_lost_label((string)$o['lost_reason'])) . '</span>' : '' ?></td>
  </tr><?php endforeach; ?></tbody></table></div>
  <?= pager_html('crm', $pg, $total, CRM_PER_PAGE, $keep) ?>
  <?php endif; ?>
</div>
<?php endif; ?>
