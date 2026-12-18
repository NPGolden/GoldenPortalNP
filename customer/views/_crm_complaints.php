<?php
/** CRM › Complaints (GAS-CP-R97-405): the complaints, feedback and praise of customers kept in the quality register of QHSE, and the complaint tickets
 *  of the service desk — seen from the CRM; a new one is written into the quality register from here.   &open=1 &kind=complaint|feedback|praise &q= · &from_survey=<id> &new_company= */
if (!function_exists('crm_cpl_has') || !crm_cpl_has()) { echo '<div class="card"><div class="empty">' . tt('crm.cpl_no_register') . '</div></div>'; return; }
$f = ['open' => !empty($_GET['open']) ? 1 : 0, 'kind' => in_array($_GET['kind'] ?? '', ['complaint', 'feedback', 'praise'], true) ? (string)$_GET['kind'] : '', 'q' => trim((string)($_GET['q'] ?? ''))];
$rows = crm_complaints(null, $f, 400); $tks = crm_complaint_tickets(null, 100); $qh = function_exists('qh_can') && qh_can(); $today = date('Y-m-d');
$openN = count(array_filter($rows, fn($r) => $r['status'] !== 'closed' && $r['fb_kind'] === 'complaint')); $lateN = count(array_filter($rows, fn($r) => $r['status'] !== 'closed' && $r['due_date'] && $r['due_date'] < $today));
$yN = count(array_filter($rows, fn($r) => $r['fb_kind'] === 'complaint' && substr((string)($r['received_on'] ?: $r['created_at']), 0, 4) === date('Y'))); $praise = count(array_filter($rows, fn($r) => $r['fb_kind'] === 'praise' && substr((string)($r['received_on'] ?: $r['created_at']), 0, 4) === date('Y')));
$sv = (int)($_GET['from_survey'] ?? 0); $SV = $sv && function_exists('crm_sat_get') ? crm_sat_get($sv) : null; $preCo = (int)($_GET['new_company'] ?? ($SV['company_id'] ?? 0)); $preVe = (int)($SV['vessel_id'] ?? 0);
$companies = function_exists('co_all') ? co_all() : []; $vessels = all('SELECT id, name FROM vessels WHERE merged_into IS NULL AND is_active = 1 ORDER BY name'); [$pageRows, $pager] = page_list($rows, 'crm', ['tab' => 'complaints'] + array_filter($f));
$supOn_ = function_exists('ism_suplink') && ism_suplink('qcomplaint');   // R97-430
$kPill = fn(string $k) => pill(['complaint' => 'bad', 'feedback' => 'gold', 'praise' => 'green'][$k] ?? 'mute', t('crm.cpl_k_' . $k));
?>
<div class="kpi kpi--4" style="margin-bottom:16px;">
  <a class="stat<?= $openN ? ' red' : '' ?>" href="<?= url('crm', ['tab' => 'complaints', 'open' => 1, 'kind' => 'complaint']) ?>"><b><?= $openN ?></b><?= tt('crm.cpl_k_open') ?></a>
  <div class="stat<?= $lateN ? ' red' : '' ?>"><b><?= $lateN ?></b><?= tt('crm.cpl_k_late') ?></div>
  <div class="stat"><b><?= $yN ?></b><?= e(t('crm.cpl_k_year', ['y' => date('Y')])) ?></div>
  <div class="stat green"><b><?= $praise ?></b><?= e(t('crm.cpl_k_praise', ['y' => date('Y')])) ?></div>
</div>
<div class="card card--tight" id="cpl-new">
  <details<?= $SV || $preCo || isset($_GET['new']) ? ' open' : '' ?>><summary class="btn btn--gold btn--sm" style="display:inline-block;cursor:pointer;">+ <?= tt('crm.cpl_new') ?></summary>
  <form method="post" action="<?= url('crm', ['tab' => 'complaints']) ?>" data-lock style="margin-top:12px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_cpl_new"><?php if ($SV): ?><input type="hidden" name="survey_id" value="<?= $sv ?>"><?php endif; ?>
    <div class="form-grid">
      <label><?= tt('crm.cpl_kind') ?><select name="fb_kind" data-nosearch><?php foreach (['complaint', 'feedback', 'praise'] as $k): ?><option value="<?= $k ?>"><?= tt('crm.cpl_k_' . $k) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('crm.cpl_received') ?><input type="date" name="received_on" value="<?= $SV && $SV['answered_at'] ? e(substr((string)$SV['answered_at'], 0, 10)) : date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></label>
      <label><?= tt('crm.f_company') ?><select name="company_id"><option value="">—</option><?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $sel($preCo, $c['id']) ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('v.one') ?><select name="vessel_id"><option value="">—</option><?php foreach ($vessels as $v): ?><option value="<?= (int)$v['id'] ?>"<?= $sel($preVe, $v['id']) ?>><?= e($v['name']) ?></option><?php endforeach; ?></select></label>
      <?php if ($supOn_): ?><label class="span2">🤝 <?= tt('ism.cpl_sup') ?><select name="supplier_id"><option value="">— <?= tt('ism.cpl_sup_none') ?> —</option><?php foreach (ism_supplier_options() as $x_): ?><option value="<?= (int)$x_['id'] ?>"><?= e($x_['name'] . ($x_['city'] || $x_['country'] ? ' · ' . trim($x_['city'] . ' ' . $x_['country']) : '') . ($x_['is_active'] ? '' : ' (' . t('v.inactive') . ')')) ?></option><?php endforeach; ?></select><span class="hint"><?= tt('ism.cpl_sup_hint') ?></span></label><?php endif; ?>
      <label class="span2"><?= tt('crm.f_title') ?> *<input name="title" maxlength="255" required value="<?= $SV ? e(t('crm.cpl_from_survey', ['n' => (string)$SV['to_name']])) : '' ?>"></label>
      <label class="span2"><?= tt('crm.cpl_descr') ?> *<textarea name="description" rows="5" maxlength="8000" required data-plain><?= $SV ? e((string)$SV['comment']) : '' ?></textarea></label>
    </div>
    <p class="hint"><?= tt('crm.cpl_new_hint') ?></p>
    <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('crm.cpl_register') ?></button></div>
  </form></details>
</div>
<form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1.6fr 1fr 1fr auto;">
  <input type="hidden" name="p" value="crm"><input type="hidden" name="tab" value="complaints">
  <div class="field"><label><?= tt('pr.search') ?></label><input name="q" value="<?= e($f['q']) ?>" placeholder="<?= tt('crm.cpl_search_ph') ?>"></div>
  <div class="field"><label><?= tt('crm.cpl_kind') ?></label><select name="kind" data-nosearch><option value=""><?= tt('flt.all') ?></option><?php foreach (['complaint', 'feedback', 'praise'] as $k): ?><option value="<?= $k ?>"<?= $sel($f['kind'], $k) ?>><?= tt('crm.cpl_k_' . $k) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('th.status') ?></label><select name="open" data-nosearch><option value=""><?= tt('flt.all') ?></option><option value="1"<?= $sel($f['open'], 1) ?>><?= tt('crm.cpl_f_open') ?></option></select></div>
  <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.filter') ?></button><a class="btn btn--ghost" href="<?= url('crm', ['tab' => 'complaints']) ?>"><?= tt('btn.clear') ?></a></div>
</form>
<div class="card">
  <div class="card-head"><h2>📣 <?= tt('crm.cpl_title') ?> <span class="count"><?= count($rows) ?></span></h2><?php if ($qh): ?><a class="btn btn--ghost btn--sm" href="<?= url('qhse') ?>"><?= tt('crm.cpl_open_qhse') ?> →</a><?php endif; ?></div>
  <p class="hint"><?= tt($qh ? 'crm.cpl_hint_qh' : 'crm.cpl_hint') ?></p>
  <?php if (!$rows): ?><div class="empty"><?= tt('crm.cpl_none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--wrap" data-nosort><thead><tr><th><?= tt('crm.c_no') ?></th><th><?= tt('crm.f_title') ?></th><th><?= tt('crm.wl_c_customer') ?></th><th><?= tt('crm.cpl_received') ?></th><th><?= tt('crm.cpl_c_owner') ?></th><th><?= tt('crm.cpl_c_due') ?></th><th><?= tt('th.status') ?></th></tr></thead><tbody>
  <?php foreach ($pageRows as $r): $late = $r['status'] !== 'closed' && $r['due_date'] && $r['due_date'] < $today; ?><tr>
    <td><?= $qh ? '<a class="mono" href="' . url('isms_rec', ['id' => (int)$r['id']]) . '"><b>' . e((string)$r['code']) . '</b></a>' : '<span class="mono"><b>' . e((string)$r['code']) . '</b></span>' ?><br><?= $kPill((string)$r['fb_kind']) ?></td>
    <td><?= e((string)$r['title']) ?><?= !empty($r['supplier']) ? '<br><span class="hint">🤝 ' . e((string)$r['supplier']) . '</span>' : '' ?></td><td><?= e((string)($r['customer'] ?: '—')) ?><?= $r['vessel'] ? '<br><span class="hint">⚓ ' . e((string)$r['vessel']) . '</span>' : '' ?></td>
    <td class="date"><?= $r['received_on'] ? e(fmt_date((string)$r['received_on'])) : e(fmt_date(substr((string)$r['created_at'], 0, 10))) ?><br><span class="hint"><?= e((string)$r['created_name']) ?></span></td>
    <td class="hint"><?= e((string)($r['owner_name'] ?: '—')) ?></td><td class="date"><?= $r['due_date'] ? ($late ? pill('bad', fmt_date((string)$r['due_date'])) : e(fmt_date((string)$r['due_date']))) : '—' ?></td>
    <td><?= function_exists('ism_status_pill') ? ism_status_pill('qcomplaint', (string)$r['status']) : e((string)$r['status']) ?></td>
  </tr><?php endforeach; ?></tbody></table></div><?= $pager ?><?php endif; ?>
</div>
<div class="card">
  <h2>🎫 <?= tt('crm.cpl_tickets') ?> <span class="count"><?= count($tks) ?></span></h2><p class="hint"><?= tt('crm.cpl_tickets_hint') ?></p>
  <?php if (!$tks): ?><div class="empty"><?= tt('crm.acc_none') ?></div><?php else: ?><div class="table-scroll"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach ($tks as $t_): ?><tr><td><a class="mono" href="<?= url('ticket', ['id' => (int)$t_['id']]) ?>"><?= e((string)$t_['ticket_no']) ?></a></td><td><?= e((string)$t_['title']) ?></td><td><?= e((string)($t_['vessel'] ?: '')) ?></td><td class="date hint"><?= e(fmt_date(substr((string)$t_['created_at'], 0, 10))) ?></td><td><?= function_exists('tk_status_pill') ? tk_status_pill((string)$t_['status']) : e((string)$t_['status']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
