<?php
/** CRM › one opportunity (GAS-CP-R97-403): data, stage, follow-up with its log, link to the offer, lost / dropped, activities.   ?p=crm_opp&id=N[&oq=<offer search>] */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('crm_can') || !crm_can()) { http_response_code(403); layout_head(t('err.noaccess'), 'crm'); echo '<h1>' . tt('err.noaccess') . '</h1>'; layout_foot(); return; }
$id = (int)($_GET['id'] ?? 0); $o = crm_opp_load($id);
if (!$o) { http_response_code(404); layout_head(t('err.notfound'), 'crm'); echo '<h1>' . tt('err.notfound') . '</h1>'; layout_foot(); return; }
$self = url('crm_opp', ['id' => $id]); $edit = crm_opp_can_edit($o); $open = $o['status'] === 'open'; $P = crm_stage_prob();
$sel = fn($a, $b) => (string)$a === (string)$b ? ' selected' : ''; $money = fn($v, $c = 'EUR') => of_money((float)$v, (string)$c);
$staffList = function_exists('mt_staff') ? mt_staff() : []; $companies = function_exists('co_all') ? co_all() : []; $vessels = all('SELECT id, name FROM vessels WHERE merged_into IS NULL AND (is_active = 1 OR id = ?) ORDER BY name', [(int)$o['vessel_id']]);
$people = $o['company_id'] && function_exists('co_people') ? co_people((int)$o['company_id']) : [];
$oq = trim((string)($_GET['oq'] ?? '')); $offers = $open && $edit ? crm_offer_choices($o, $oq) : [];
$evLabel = fn(string $ev) => in_array($ev, ['created', 'edited', 'stage', 'followup_set', 'followup_done', 'converted', 'lost', 'dropped', 'reopened'], true) ? t('crm.ev_' . $ev) : $ev;
$rt = fn(?string $x) => function_exists('rt_html') ? rt_html((string)$x) : nl2br(e((string)$x));
$fu = array_values(array_filter($o['events'], fn($e) => in_array($e['event'], ['followup_set', 'followup_done'], true)));
layout_head($o['opp_no'] . ' — ' . $o['title'], 'crm');
?>
<p class="eyebrow"><a href="<?= url('crm') ?>"><?= tt('crm.title') ?></a> › <a href="<?= url('crm') ?>"><?= tt('crm.tab_opps') ?></a></p>
<div class="page-head">
  <div><h1>🎯 <span class="mono"><?= e($o['opp_no']) ?></span> — <?= e($o['title']) ?></h1>
    <p class="lede" style="margin-bottom:0;"><?= crm_status_pill($o) ?> <?= $open ? pill('mute', $o['prob'] . ' %') : '' ?>
      <?= $o['company_id'] ? ' · <a href="' . url('crm_account', ['id' => (int)$o['company_id']]) . '">🏛 ' . e((string)$o['company_name']) . '</a>' : '' ?><?= $o['vessel_id'] ? ' · <a href="' . url('vessel', ['id' => (int)$o['vessel_id']]) . '">⚓ ' . e((string)$o['vessel']) . '</a>' : '' ?><?= $o['contact_id'] ? ' · <a href="' . url('contact', ['id' => (int)$o['contact_id']]) . '">👤 ' . e((string)$o['contact_name']) . '</a>' : '' ?></p></div>
  <div class="btn-row"><?php if ($edit && !$open): ?><form method="post" action="<?= $self ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_opp_reopen"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn--ghost btn--sm" type="submit">↺ <?= tt('crm.reopen') ?></button></form><?php endif; ?></div>
</div>

<div class="kpi kpi--4" style="margin-bottom:16px;">
  <div class="stat gold"><b><?= $o['est_value'] !== null ? e($money($o['est_value'], $o['currency'])) : '—' ?></b><?= tt('crm.f_value') ?><span class="s"><?= $open ? e(t('pp.weighted_short', ['v' => $money($o['weighted'], $o['currency'])])) : '' ?></span></div>
  <div class="stat<?= $o['close_passed'] ? ' red' : '' ?>"><b><?= $o['expected_close'] ? e(fmt_date($o['expected_close'])) : '—' ?></b><?= tt('crm.f_close') ?></div>
  <div class="stat<?= $o['stage_late'] ? ' red' : '' ?>"><b><?= (int)$o['days_in_stage'] ?></b><?= tt('crm.days_in_stage') ?><span class="s"><?= e(crm_source_label((string)$o['source'])) ?><?= $o['source_ref'] ? ' · ' . e((string)$o['source_ref']) : '' ?></span></div>
  <div class="stat"><b><?= e((string)($o['owner_name'] ?: '—')) ?></b><?= tt('crm.f_owner') ?><span class="s"><?= $o['last_contact_at'] ? e(t('crm.last_contact', ['d' => fmt_date($o['last_contact_at'])])) : '' ?></span></div>
</div>

<?php if ($o['status'] === 'converted' && $o['offer_id']): ?>
<div class="flash flash--good">€ <?= tt('crm.converted_to') ?> <a class="mono" href="<?= url('offer', ['id' => (int)$o['offer_id']]) ?>#followup"><b><?= e(trim($o['offer_no'] . ' ' . $o['offer_rev'])) ?></b></a> — <?= function_exists('of_status_pill') ? of_status_pill((string)$o['offer_status']) : e((string)$o['offer_status']) ?> · <?= e($money($o['offer_amount'], $o['offer_currency'] ?: 'EUR')) ?></div>
<?php elseif ($o['status'] === 'lost' || $o['status'] === 'dropped'): ?>
<div class="flash flash--warn"><?= tt('crm.s_' . $o['status']) ?><?= $o['lost_reason'] ? ' — ' . e(crm_lost_label((string)$o['lost_reason'])) : '' ?><?= $o['lost_note'] ? ' — ' . e((string)$o['lost_note']) : '' ?></div>
<?php endif; ?>

<?php if ($open && $edit): ?>
<div class="card card--tight">
  <div class="btn-row" style="align-items:center;"><span class="hint"><?= tt('crm.f_stage') ?>:</span>
  <?php foreach (CRM_STAGES as $s): ?><form method="post" action="<?= $self ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_opp_stage"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="stage" value="<?= $s ?>"><button class="btn <?= $o['stage'] === $s ? 'btn--navy' : 'btn--ghost' ?> btn--sm" type="submit"<?= $o['stage'] === $s ? ' disabled' : '' ?>><?= e(crm_stage_label($s)) ?> · <?= (int)$P[$s] ?> %</button></form><?php endforeach; ?></div>
  <p class="hint" style="margin-bottom:0;"><?= tt('crm.stage_hint') ?></p>
</div>
<?php endif; ?>

<div class="grid grid-2">
  <div class="card" id="followup">
    <h2>📅 <?= tt('crm.fu_title') ?></h2>
    <?php if ($open): ?>
      <?php if ($o['next_action_type']): ?>
        <p><b><?= e(crm_action_label((string)$o['next_action_type'])) ?></b> · <?= $o['overdue'] > 0 ? pill('bad', fmt_date($o['next_action_at']) . ' · ' . t('pp.overdue_d', ['d' => $o['overdue']])) : ($o['overdue'] === 0 ? pill('gold', t('pp.today')) : e(fmt_date($o['next_action_at']))) ?></p><?= $o['next_action_note'] ? '<div>' . $rt($o['next_action_note']) . '</div>' : '' ?>
        <?php if ($edit): ?><form method="post" action="<?= $self ?>#followup" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_opp_done"><input type="hidden" name="id" value="<?= $id ?>">
          <div class="field"><label><?= tt('crm.fu_outcome') ?> *</label><textarea name="outcome" rows="5" maxlength="6000" required style="width:100%;"></textarea></div>
          <div class="form-grid"><label><?= tt('crm.fu_then') ?><select name="next_action_type" data-nosearch><option value="">—</option><?php foreach (CRM_ACTIONS as $k): ?><option value="<?= $k ?>"><?= e(crm_action_label($k)) ?></option><?php endforeach; ?></select></label><label><?= tt('crm.f_next_at') ?><input type="date" name="next_action_at" min="<?= date('Y-m-d') ?>"></label>
          <label class="span2"><?= tt('crm.fu_note') ?><textarea name="next_action_note" rows="3" maxlength="2000"></textarea></label></div>
          <div class="btn-row"><button class="btn btn--navy" type="submit">✓ <?= tt('crm.mark_done') ?></button></div></form><?php endif; ?>
      <?php else: ?>
        <div class="flash flash--warn"><?= tt('crm.fu_missing') ?></div>
        <?php if ($edit): ?><form method="post" action="<?= $self ?>#followup" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_opp_action"><input type="hidden" name="id" value="<?= $id ?>">
          <div class="form-grid"><label><?= tt('crm.f_next') ?><select name="next_action_type" data-nosearch required><?php foreach (CRM_ACTIONS as $k): ?><option value="<?= $k ?>"><?= e(crm_action_label($k)) ?></option><?php endforeach; ?></select></label><label><?= tt('crm.f_next_at') ?><input type="date" name="next_action_at" min="<?= date('Y-m-d') ?>" required></label>
          <label class="span2"><?= tt('crm.fu_note') ?><textarea name="next_action_note" rows="3" maxlength="2000"></textarea></label></div>
          <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.save') ?></button></div></form><?php endif; ?>
      <?php endif; ?>
    <?php else: ?><p class="hint"><?= tt('crm.fu_closed') ?></p><?php endif; ?>
    <?php if ($fu): ?><h3 style="margin-top:14px;"><?= tt('crm.fu_log') ?></h3><ul class="timeline"><?php foreach (array_slice($fu, 0, 8) as $e_): ?><li><span class="hint"><?= e(fmt_datetime($e_['created_at'], false)) ?> · <?= e((string)$e_['user_name']) ?></span><br><b><?= e($evLabel((string)$e_['event'])) ?></b><div><?= $rt($e_['note']) ?></div></li><?php endforeach; ?></ul>
      <?php if (count($fu) > 8): ?><details><summary class="hint" style="cursor:pointer;"><?= e(t('crm.tl_older', ['n' => count($fu) - 8])) ?></summary><ul class="timeline"><?php foreach (array_slice($fu, 8) as $e_): ?><li><span class="hint"><?= e(fmt_datetime($e_['created_at'], false)) ?> · <?= e((string)$e_['user_name']) ?></span><br><b><?= e($evLabel((string)$e_['event'])) ?></b><div><?= $rt($e_['note']) ?></div></li><?php endforeach; ?></ul></details><?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="card" id="close">
    <h2>€ <?= tt('crm.cv_title') ?></h2>
    <?php if ($open && $edit): ?>
      <p class="hint"><?= tt('crm.cv_hint') ?></p>
      <form method="get" action="index.php" class="btn-row" style="margin-bottom:8px;"><input type="hidden" name="p" value="crm_opp"><input type="hidden" name="id" value="<?= $id ?>"><input name="oq" value="<?= e($oq) ?>" placeholder="<?= tt('crm.cv_search_ph') ?>" style="flex:1;"><button class="btn btn--ghost btn--sm" type="submit"><?= tt('pr.search') ?></button></form>
      <?php if ($offers): ?><form method="post" action="<?= $self ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_opp_convert"><input type="hidden" name="id" value="<?= $id ?>">
        <div class="field"><label><?= tt('crm.cv_offer') ?></label><select name="offer_id" required><?php foreach ($offers as $f_): ?><option value="<?= (int)$f_['id'] ?>"><?= e(trim($f_['offer_no'] . ' ' . $f_['revision'])) ?> — <?= e(mb_substr((string)$f_['title'], 0, 70)) ?><?= $f_['vessel'] ? ' · ' . e((string)$f_['vessel']) : '' ?> · <?= e(function_exists('of_status_label') ? of_status_label((string)$f_['status']) : (string)$f_['status']) ?></option><?php endforeach; ?></select></div>
        <div class="btn-row"><button class="btn btn--navy" type="submit">€ <?= tt('crm.cv_btn') ?></button></div></form>
      <?php else: ?><div class="empty"><?= tt($oq !== '' ? 'crm.cv_none_q' : 'crm.cv_none') ?></div><?php endif; ?>
      <h3 style="margin-top:16px;"><?= tt('crm.cl_title') ?></h3>
      <form method="post" action="<?= $self ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_opp_close"><input type="hidden" name="id" value="<?= $id ?>">
        <div class="form-grid"><label><?= tt('crm.cl_how') ?><select name="how" data-nosearch><option value="lost"><?= tt('crm.s_lost') ?></option><option value="dropped"><?= tt('crm.s_dropped') ?></option></select></label>
        <label><?= tt('sl.lost_reason') ?><select name="lost_reason" data-nosearch><option value="">—</option><?php foreach (CRM_LOST as $k): ?><option value="<?= $k ?>"><?= e(crm_lost_label($k)) ?></option><?php endforeach; ?></select></label>
        <?php if (function_exists('crm_cmp_has') && crm_cmp_has()): ?><label class="span2"><?= tt('crm.cmp_one') ?><select name="competitor_id"><option value="">—</option><?php foreach (crm_competitors() as $c_): ?><option value="<?= (int)$c_['id'] ?>"><?= e($c_['name']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <label class="span2"><?= tt('crm.cl_note') ?><input name="lost_note" maxlength="600"></label></div>
        <p class="hint"><?= tt('crm.cl_hint') ?></p>
        <div class="btn-row"><button class="btn btn--ghost" type="submit"><?= tt('crm.cl_btn') ?></button></div></form>
    <?php elseif ($open): ?><p class="hint"><?= tt('crm.readonly') ?></p>
    <?php else: ?><p class="hint"><?= tt('crm.fu_closed') ?></p><?php endif; ?>
  </div>
</div>

<?php $crmCtx = ['opp' => $id]; $crmBack = ['crm_opp', $id]; $crmLinks = ['opp_id' => $id, 'company_id' => (int)$o['company_id'], 'vessel_id' => (int)$o['vessel_id']]; $crmPeople = $people; require __DIR__ . '/_crm_card.php'; ?>

<div class="card" id="data">
  <h2>✎ <?= tt('crm.data_title') ?></h2>
  <?php if ($edit): ?>
  <form method="post" action="<?= $self ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_opp_save"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="form-grid">
      <label class="span2"><?= tt('crm.f_title') ?> *<input name="title" maxlength="200" required value="<?= e($o['title']) ?>"></label>
      <label><?= tt('crm.f_company') ?><select name="company_id"><option value="">—</option><?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $sel($o['company_id'], $c['id']) ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('v.one') ?><select name="vessel_id"><option value="">—</option><?php foreach ($vessels as $v): ?><option value="<?= (int)$v['id'] ?>"<?= $sel($o['vessel_id'], $v['id']) ?>><?= e($v['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('crm.a_person') ?><select name="contact_id"><option value="">—</option><?php $seen_ = false; foreach ($people as $p_): if ((int)$p_['id'] === (int)$o['contact_id']) $seen_ = true; ?><option value="<?= (int)$p_['id'] ?>"<?= $sel($o['contact_id'], $p_['id']) ?>><?= e($p_['full_name']) ?><?= !empty($p_['position']) ? ' — ' . e((string)$p_['position']) : '' ?></option><?php endforeach; if ($o['contact_id'] && !$seen_): ?><option value="<?= (int)$o['contact_id'] ?>" selected><?= e((string)$o['contact_name']) ?></option><?php endif; ?></select></label>
      <label><?= tt('crm.f_source') ?><select name="source" data-nosearch><?php foreach (CRM_SOURCES as $s): ?><option value="<?= $s ?>"<?= $sel($o['source'], $s) ?>><?= e(crm_source_label($s)) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('crm.f_value') ?><span style="display:flex;gap:6px;"><input name="est_value" inputmode="decimal" value="<?= $o['est_value'] !== null ? e(number_format((float)$o['est_value'], 2, ',', '.')) : '' ?>" style="flex:1;"><input name="currency" value="<?= e($o['currency']) ?>" maxlength="3" style="width:70px;"></span></label>
      <label><?= tt('crm.f_close') ?><input type="date" name="expected_close" value="<?= e((string)$o['expected_close']) ?>"></label>
      <label><?= tt('crm.f_owner') ?><select name="owner_id"><?php foreach ($staffList as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $sel($o['owner_id'], $x['id']) ?>><?= e($x['name']) ?></option><?php endforeach; ?></select></label>
      <?php if (function_exists('br_has') && br_has() && br_multi()): ?><label><?= tt('br.one') ?><select name="branch_id" data-nosearch><?= br_options((int)$o['branch_id'] ?: (int)br_default()['id']) ?></select></label><?php else: ?><span></span><?php endif; ?>
      <label class="span2"><?= tt('crm.f_descr') ?><textarea name="description" rows="5" maxlength="8000"><?= e((string)$o['description']) ?></textarea></label>
    </div>
    <p class="hint"><?= tt('crm.person_hint') ?></p>
    <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.save') ?></button></div>
  </form>
  <?php else: ?><div><?= $o['description'] ? $rt($o['description']) : '—' ?></div><p class="hint"><?= tt('crm.readonly') ?></p><?php endif; ?>
</div>

<div class="card"><details><summary><b><?= tt('crm.log') ?></b> <span class="count"><?= count($o['events']) ?></span></summary>
  <div class="table-scroll" style="margin-top:8px;"><table class="tbl tbl--compact tbl--wrap" data-nosort><tbody><?php foreach ($o['events'] as $e_): ?><tr><td class="date" style="width:150px;"><?= e(fmt_datetime($e_['created_at'], false)) ?></td><td style="width:170px;"><?= e((string)$e_['user_name']) ?></td><td><b><?= e($evLabel((string)$e_['event'])) ?></b><?= $e_['note'] ? ' — ' . e(function_exists('rt_plain') ? rt_plain((string)$e_['note']) : (string)$e_['note']) : '' ?></td></tr><?php endforeach; ?></tbody></table></div></details>
  <?php if (crm_manage() && $o['status'] !== 'converted'): ?><form method="post" action="<?= $self ?>" data-lock style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_opp_delete"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="<?= tt('crm.del_q') ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-danger>🗑 <?= tt('crm.del_btn') ?></button></form><?php endif; ?>
</div>
<?php layout_foot(); ?>
