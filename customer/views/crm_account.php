<?php
/** CRM › the account of an organisation (GAS-CP-R97-403): one page with its people, vessels, opportunities, offers, projects, tickets,
 *  service reports, agreements and subscriptions, the account owner and class, and the timeline of the contacts with it.   ?p=crm_account&id=<organisation> */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('crm_can') || !crm_can()) { http_response_code(403); layout_head(t('err.noaccess'), 'crm'); echo '<h1>' . tt('err.noaccess') . '</h1>'; layout_foot(); return; }
$id = (int)($_GET['id'] ?? 0); $A = crm_account($id);
if (!$A) { http_response_code(404); layout_head(t('err.notfound'), 'crm'); echo '<h1>' . tt('err.notfound') . '</h1>'; layout_foot(); return; }
$co = $A['company']; $K = $A['K']; $acc = $A['acc']; $self = url('crm_account', ['id' => $id]);
$sel = fn($a, $b) => (string)$a === (string)$b ? ' selected' : ''; $money = fn($v, $c = 'EUR') => of_money((float)$v, (string)$c);
$staffList = function_exists('mt_staff') ? mt_staff() : []; $roleLabel = fn(string $r) => $r === 'customer' ? t('crm.vr_customer') : (function_exists('co_role_list') && isset(co_role_list()[$r]) ? co_role_list()[$r] : $r);
$openOffers = array_values(array_filter($A['offers'], fn($f) => (function_exists('of_status_behaves') ? of_status_behaves((string)$f['status']) : 'open') === 'open' && $f['status'] !== 'draft'));
$openOpps = array_values(array_filter($A['opps'], fn($o) => $o['status'] === 'open')); $oldOpps = array_values(array_filter($A['opps'], fn($o) => $o['status'] !== 'open'));
$openProj = array_values(array_filter($A['projects'], fn($p) => !in_array(strtolower((string)$p['status']), ['completed', 'closed', 'cancelled', 'finished'], true)));
$openTk = array_values(array_filter($A['tickets'], fn($t_) => !in_array($t_['status'], ['resolved', 'closed'], true)));
$tierTone = ['A' => 'gold', 'B' => 'navy', 'C' => 'mute'];
layout_head($co['name'], 'crm');
?>
<p class="eyebrow"><a href="<?= url('crm') ?>"><?= tt('crm.title') ?></a> › <a href="<?= url('crm', ['tab' => 'accounts']) ?>"><?= tt('crm.tab_accounts') ?></a></p>
<div class="page-head">
  <div><h1>🏛 <?= e($co['name']) ?> <?= !empty($acc['tier']) ? pill($tierTone[$acc['tier']] ?? 'mute', t('crm.tier') . ' ' . $acc['tier']) : '' ?></h1>
    <p class="lede" style="margin-bottom:0;"><?= function_exists('co_role_pills') ? co_role_pills($co) : '' ?> <?= e(implode(', ', array_filter([(string)$co['city'], (string)$co['country']]))) ?><?= $co['vat_no'] ? ' · ' . tt('crm.vat') . ' ' . e((string)$co['vat_no']) : '' ?><?= !empty($acc['owner_name']) ? ' · ' . tt('crm.acc_owner') . ': <b>' . e((string)$acc['owner_name']) . '</b>' : '' ?></p></div>
  <div class="btn-row"><a class="btn btn--gold btn--sm" href="<?= url('crm', ['new_company' => $id]) ?>#crm-new">+ <?= tt('crm.opp_new') ?></a><a class="btn btn--ghost btn--sm" href="<?= url('contacts', ['company' => $id, 'status' => 'all']) ?>">☎ <?= tt('nav.contacts') ?></a><?php if (function_exists('col_can') && col_can()): ?><a class="btn btn--ghost btn--sm" href="<?= url('collections') ?>">📥 <?= tt('col.title') ?></a><?php endif; ?></div>
</div>

<div class="kpi kpi--6" style="margin-bottom:16px;">
  <div class="stat gold"><b><?= (int)$K['offers_open'] ?></b><?= tt('crm.ak_offers') ?><span class="s"><?= e($money($K['offers_open_v'])) ?></span></div>
  <div class="stat"><b><?= (int)$K['opps_open'] ?></b><?= tt('crm.ak_opps') ?><span class="s"><?= e($money($K['opps_open_v'])) ?></span></div>
  <div class="stat green"><b><?= e($money($K['won12_v'])) ?></b><?= tt('crm.ak_won') ?><span class="s"><?= e(t('crm.ak_won_n', ['w' => (int)$K['won12'], 'l' => (int)$K['lost12']])) ?></span></div>
  <div class="stat"><b><?= (int)$K['projects_open'] ?> · <?= (int)$K['tickets_open'] ?></b><?= tt('crm.ak_work') ?></div>
  <div class="stat<?= $K['quiet_days'] !== null && $K['quiet_days'] > 90 ? ' red' : '' ?>"><b><?= $K['last_contact'] ? e(fmt_date($K['last_contact'])) : '—' ?></b><?= tt('crm.ak_last') ?><span class="s"><?= $K['quiet_days'] !== null ? e(t('crm.ak_days', ['n' => (int)$K['quiet_days']])) : '' ?></span></div>
  <div class="stat<?= $K['next_action'] && $K['next_action'] < date('Y-m-d') ? ' red' : '' ?>"><b><?= $K['next_action'] ? e(fmt_date($K['next_action'])) : '—' ?></b><?= tt('crm.ak_next') ?></div>
</div>

<div class="grid grid-2">
  <div class="card" style="min-width:0;">
    <div class="card-head"><h2>👤 <?= tt('crm.acc_people') ?> <span class="count"><?= count($A['people']) ?></span></h2></div>
    <?php if (!$A['people']): ?><div class="empty"><?= tt('crm.acc_no_people') ?></div><?php else: ?>
    <div class="table-scroll" style="max-height:340px;overflow:auto;"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach ($A['people'] as $p_): ?><tr><td><a href="<?= url('contact', ['id' => (int)$p_['id']]) ?>"><b><?= e($p_['full_name']) ?></b></a><?= !empty($p_['position']) ? '<br><span class="hint">' . e((string)$p_['position']) . '</span>' : '' ?></td><td><?= function_exists('ct_cat_pill') && $p_['category'] ? ct_cat_pill((string)$p_['category']) : '' ?></td><td class="hint"><?= $p_['email'] ? '<a href="mailto:' . e((string)$p_['email']) . '">' . e((string)$p_['email']) . '</a>' : '' ?><?= ($p_['mobile'] ?: $p_['phone']) ? '<br>' . e((string)($p_['mobile'] ?: $p_['phone'])) : '' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  </div>
  <div class="card" style="min-width:0;">
    <div class="card-head"><h2>⚓ <?= tt('nav.vessels') ?> <span class="count"><?= count($A['vessel_rows']) ?></span></h2></div>
    <?php if (!$A['vessel_rows']): ?><div class="empty"><?= tt('crm.acc_no_vessels') ?></div><?php else: ?>
    <div class="table-scroll" style="max-height:340px;overflow:auto;"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach ($A['vessel_rows'] as $v_): ?><tr><td><a href="<?= url('vessel', ['id' => (int)$v_['id']]) ?>"><b><?= e($v_['name']) ?></b></a><?= $v_['yard'] ? '<br><span class="hint">' . e((string)$v_['yard']) . '</span>' : '' ?></td><td><?= pill('mute', $roleLabel((string)($A['vessels'][(int)$v_['id']] ?? ''))) ?></td><td class="hint"><?= e((string)$v_['flag']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <?php if (crm_manage()): ?>
    <details style="margin-top:10px;"><summary class="btn btn--ghost btn--sm" style="display:inline-block;cursor:pointer;">✎ <?= tt('crm.acc_edit') ?></summary>
    <form method="post" action="<?= $self ?>" data-lock style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_account_save"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="form-grid"><label><?= tt('crm.acc_owner') ?><select name="owner_id"><option value="">—</option><?php foreach ($staffList as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $sel($acc['owner_id'] ?? 0, $x['id']) ?>><?= e($x['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('crm.tier') ?><select name="tier" data-nosearch><option value="">—</option><?php foreach (CRM_TIERS as $t_): ?><option value="<?= $t_ ?>"<?= $sel($acc['tier'] ?? '', $t_) ?>><?= $t_ ?> — <?= tt('crm.tier_' . strtolower($t_)) ?></option><?php endforeach; ?></select></label>
      <label class="span2"><?= tt('crm.acc_note') ?><input name="note" maxlength="600" value="<?= e((string)($acc['note'] ?? '')) ?>"></label></div>
      <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.save') ?></button></div></form></details>
    <?php endif; ?>
    <?php if (!empty($acc['note'])): ?><p class="hint" style="margin-top:8px;">📌 <?= e((string)$acc['note']) ?></p><?php endif; ?>
  </div>
</div>

<div class="card" id="acc-opps">
  <div class="card-head"><h2>🎯 <?= tt('crm.tab_opps') ?> <span class="count"><?= count($openOpps) ?></span></h2></div>
  <?php if (!$openOpps): ?><div class="empty"><?= tt('crm.acc_no_opps') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--compact tbl--wrap"><thead><tr><th><?= tt('crm.c_no') ?></th><th><?= tt('crm.f_title') ?></th><th class="num"><?= tt('crm.f_value') ?></th><th><?= tt('crm.f_close') ?></th><th><?= tt('crm.f_next') ?></th><th><?= tt('crm.f_owner') ?></th><th><?= tt('crm.f_stage') ?></th></tr></thead><tbody>
  <?php foreach ($openOpps as $o): ?><tr><td><a class="mono" href="<?= url('crm_opp', ['id' => (int)$o['id']]) ?>"><b><?= e($o['opp_no']) ?></b></a></td><td><?= e($o['title']) ?><?= $o['vessel'] ? ' <span class="hint">· ⚓ ' . e((string)$o['vessel']) . '</span>' : '' ?></td><td class="num"><?= $o['est_value'] !== null ? e($money($o['est_value'], $o['currency'])) : '—' ?></td><td class="date"><?= $o['expected_close'] ? e(fmt_date($o['expected_close'])) : '—' ?></td><td><?= $o['next_action_type'] ? e(crm_action_label((string)$o['next_action_type'])) . ' · ' . ($o['overdue'] > 0 ? pill('bad', fmt_date($o['next_action_at'])) : e(fmt_date($o['next_action_at']))) : pill('gold', t('pp.none_short')) ?></td><td class="hint"><?= e((string)$o['owner_name']) ?></td><td><?= crm_status_pill($o) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  <?php if ($oldOpps): ?><details style="margin-top:8px;"><summary class="hint" style="cursor:pointer;"><?= e(t('crm.acc_old_opps', ['n' => count($oldOpps)])) ?></summary><div class="table-scroll" style="margin-top:6px;"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach ($oldOpps as $o): ?><tr><td><a class="mono" href="<?= url('crm_opp', ['id' => (int)$o['id']]) ?>"><?= e($o['opp_no']) ?></a></td><td><?= e($o['title']) ?></td><td class="num"><?= $o['est_value'] !== null ? e($money($o['est_value'], $o['currency'])) : '—' ?></td><td><?= crm_status_pill($o) ?><?= $o['lost_reason'] ? ' <span class="hint">' . e(crm_lost_label((string)$o['lost_reason'])) . '</span>' : '' ?></td></tr><?php endforeach; ?></tbody></table></div></details><?php endif; ?>
</div>

<div class="card" id="acc-offers">
  <div class="card-head"><h2>€ <?= tt('crm.acc_offers') ?> <span class="count"><?= count($openOffers) ?></span></h2><a class="btn btn--ghost btn--sm" href="<?= url('offers', $A['customer_id'] ? ['customer' => (int)$A['customer_id']] : []) ?>"><?= tt('nav.offers') ?> →</a></div>
  <?php if (!$openOffers): ?><div class="empty"><?= tt('crm.acc_no_offers') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--compact tbl--wrap"><thead><tr><th><?= tt('crm.c_offer') ?></th><th><?= tt('crm.f_title') ?></th><th><?= tt('th.vessel') ?></th><th class="num"><?= tt('crm.c_amount') ?></th><th><?= tt('crm.c_sent') ?></th><th><?= tt('crm.f_next') ?></th><th><?= tt('th.status') ?></th></tr></thead><tbody>
  <?php foreach ($openOffers as $f_): ?><tr><td><a class="mono" href="<?= url('offer', ['id' => (int)$f_['id']]) ?>"><b><?= e(trim($f_['offer_no'] . ' ' . $f_['revision'])) ?></b></a></td><td><?= e((string)$f_['title']) ?></td><td><?= e((string)($f_['vessel'] ?: '—')) ?></td><td class="num"><?= e($money($f_['amount'], $f_['currency'] ?: 'EUR')) ?></td><td class="date"><?= $f_['sent_at'] ? e(fmt_date($f_['sent_at'])) : '—' ?></td><td><?= $f_['next_action_at'] ? ($f_['next_action_at'] < date('Y-m-d') ? pill('bad', fmt_date($f_['next_action_at'])) : e(fmt_date($f_['next_action_at']))) : pill('gold', t('pp.none_short')) ?></td><td><?= function_exists('of_status_pill') ? of_status_pill((string)$f_['status']) : e((string)$f_['status']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  <?php $decided = array_values(array_filter($A['offers'], fn($f) => in_array(function_exists('of_status_behaves') ? of_status_behaves((string)$f['status']) : '', ['approved', 'closed_won', 'closed_lost'], true))); if ($decided): ?>
  <details style="margin-top:8px;"><summary class="hint" style="cursor:pointer;"><?= e(t('crm.acc_decided', ['n' => count($decided)])) ?></summary><div class="table-scroll" style="margin-top:6px;"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach (array_slice($decided, 0, 60) as $f_): ?><tr><td><a class="mono" href="<?= url('offer', ['id' => (int)$f_['id']]) ?>"><?= e(trim($f_['offer_no'] . ' ' . $f_['revision'])) ?></a></td><td><?= e((string)$f_['title']) ?></td><td><?= e((string)($f_['vessel'] ?: '')) ?></td><td class="num"><?= e($money($f_['amount'], $f_['currency'] ?: 'EUR')) ?></td><td><?= function_exists('of_status_pill') ? of_status_pill((string)$f_['status']) : e((string)$f_['status']) ?></td></tr><?php endforeach; ?></tbody></table></div></details><?php endif; ?>
</div>

<div class="grid grid-2">
  <div class="card" style="min-width:0;">
    <div class="card-head"><h2>▦ <?= tt('crm.acc_projects') ?> <span class="count"><?= count($openProj) ?></span></h2></div>
    <?php if (!$openProj): ?><div class="empty"><?= tt('crm.acc_none') ?></div><?php else: ?><div class="table-scroll" style="max-height:300px;overflow:auto;"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach ($openProj as $p_): ?><tr><td><?= pr_link((int)$p_['id'], $p_['project_code'], $p_['name']) ?></td><td><?= e((string)$p_['name']) ?><?= $p_['vessel'] ? '<br><span class="hint">⚓ ' . e((string)$p_['vessel']) . '</span>' : '' ?></td><td class="hint"><?= e((string)$p_['pm_name']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  </div>
  <div class="card" style="min-width:0;">
    <div class="card-head"><h2>🎫 <?= tt('crm.acc_tickets') ?> <span class="count"><?= count($openTk) ?></span></h2></div>
    <?php if (!$openTk): ?><div class="empty"><?= tt('crm.acc_none') ?></div><?php else: ?><div class="table-scroll" style="max-height:300px;overflow:auto;"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach ($openTk as $t_): ?><tr><td><a class="mono" href="<?= url('ticket', ['id' => (int)$t_['id']]) ?>"><?= e((string)$t_['ticket_no']) ?></a></td><td><?= e((string)$t_['title']) ?><?= $t_['vessel'] ? '<br><span class="hint">⚓ ' . e((string)$t_['vessel']) . '</span>' : '' ?></td><td class="date hint"><?= e(fmt_date(substr((string)$t_['created_at'], 0, 10))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  </div>
</div>

<?php if ($A['reports'] || $A['agreements'] || $A['subs']): ?>
<div class="grid grid-2">
  <div class="card" style="min-width:0;">
    <div class="card-head"><h2>📋 <?= tt('crm.acc_reports') ?> <span class="count"><?= count($A['reports']) ?></span></h2></div>
    <?php if (!$A['reports']): ?><div class="empty"><?= tt('crm.acc_none') ?></div><?php else: ?><div class="table-scroll" style="max-height:300px;overflow:auto;"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach ($A['reports'] as $r_): ?><tr><td><a class="mono" href="<?= url('fsr', ['id' => (int)$r_['id']]) ?>"><?= e((string)$r_['report_no']) ?></a></td><td><?= e((string)$r_['vessel_name']) ?></td><td class="date hint"><?= $r_['report_date'] ? e(fmt_date((string)$r_['report_date'])) : '' ?></td><td><?= function_exists('doc_status_pill') ? doc_status_pill((string)$r_['status']) : e((string)$r_['status']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  </div>
  <div class="card" style="min-width:0;">
    <div class="card-head"><h2>🗓 <?= tt('crm.acc_agreements') ?> <span class="count"><?= count($A['agreements']) + count($A['subs']) ?></span></h2></div>
    <?php if (!$A['agreements'] && !$A['subs']): ?><div class="empty"><?= tt('crm.acc_none') ?></div><?php else: ?><div class="table-scroll" style="max-height:300px;overflow:auto;"><table class="tbl tbl--compact tbl--wrap"><tbody>
      <?php foreach ($A['agreements'] as $g_): ?><tr><td><a href="<?= url('equipment_view', ['id' => (int)$g_['equipment_id']]) ?>#eqs"><?= e((string)$g_['title']) ?></a><br><span class="hint mono"><?= e((string)$g_['serial_no']) ?></span></td><td><?= e((string)$g_['vessel']) ?></td><td class="date hint"><?= $g_['end_date'] ? e(fmt_date((string)$g_['end_date'])) : '' ?></td><td><?= function_exists('eqs_pill') ? eqs_pill((string)$g_['status']) : e((string)$g_['status']) ?></td></tr><?php endforeach; ?>
      <?php foreach ($A['subs'] as $s_): ?><tr><td><a href="<?= url('rs', ['id' => (int)$s_['id']]) ?>"><?= e((string)($s_['title'] ?: $s_['product'])) ?></a><br><span class="hint mono"><?= e((string)$s_['contract_no']) ?></span></td><td><?= e((string)$s_['vessel']) ?></td><td class="date hint"><?= $s_['end_date'] ? e(fmt_date((string)$s_['end_date'])) : '' ?></td><td><?= pill('mute', (string)$s_['status']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php foreach (function_exists('crm_account_cards') ? crm_account_cards() : [] as $card_) { $crmAcc = $A; require __DIR__ . '/' . $card_; }   // satisfaction, complaints, agreed terms … (later parts of the module) ?>

<?php $crmCtx = ['company' => $id]; $crmBack = ['crm_account', $id]; $crmLinks = ['company_id' => $id]; $crmPeople = $A['people']; require __DIR__ . '/_crm_card.php'; ?>
<?php layout_foot(); ?>
