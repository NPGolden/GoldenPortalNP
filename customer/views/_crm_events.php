<?php
/** CRM › Events (GAS-CP-R97-406): boat shows, conferences, shipyard visits — dates, place, owner; the people met and the opportunities opened there.
 *   &when=upcoming|past|all &year= &q= · &id=<event> · &edit=<event> · &new */
if (!function_exists('crm_ev_has') || !crm_ev_has()) { echo '<div class="card"><div class="empty">' . tt('err.notfound') . '</div></div>'; return; }
$f = ['when' => (string)($_GET['when'] ?? 'all'), 'year' => (string)($_GET['year'] ?? ''), 'q' => trim((string)($_GET['q'] ?? ''))]; if (!in_array($f['when'], ['upcoming', 'past', 'all'], true)) $f['when'] = 'all';
$rows = crm_events($f); $one = (int)($_GET['id'] ?? 0); $E = $one ? crm_ev_get($one) : null; $edit = (int)($_GET['edit'] ?? 0); $ED = $edit ? crm_ev_get($edit) : null; if ($ED && !crm_ev_can_edit($ED)) $ED = null;
$up = 0; $oppN = 0; $oppV = 0.0; $conv = 0; foreach (crm_events(['year' => date('Y')]) as $r) { if ($r['date_to'] >= date('Y-m-d') && $r['status'] !== 'cancelled') $up++; $oppN += (int)$r['opp_n']; $oppV += (float)$r['opp_v']; $conv += (int)$r['opp_conv']; }
$span = fn($r) => fmt_date((string)$r['date_from']) . ($r['date_to'] !== $r['date_from'] ? ' – ' . fmt_date((string)$r['date_to']) : ''); $stPill = fn($r) => pill(['planned' => 'blue', 'done' => 'green', 'cancelled' => 'mute'][$r['status']] ?? 'mute', t('crm.evt_s_' . $r['status']));
$form = function (?array $x) use ($sel, $staffList): string { ob_start(); ?>
  <form method="post" action="<?= url('crm', ['tab' => 'events']) ?>" data-lock style="margin-top:12px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_ev_save"><input type="hidden" name="id" value="<?= (int)($x['id'] ?? 0) ?>">
    <div class="form-grid">
      <label class="span2"><?= tt('crm.evt_name') ?> *<input name="name" maxlength="200" required value="<?= e((string)($x['name'] ?? '')) ?>"></label>
      <label><?= tt('crm.evt_kind') ?><select name="kind" data-nosearch><?php foreach (CRM_EV_KINDS as $k): ?><option value="<?= $k ?>"<?= $sel($x['kind'] ?? 'boat_show', $k) ?>><?= tt('crm.evt_k_' . $k) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('th.status') ?><select name="status" data-nosearch><?php foreach (CRM_EV_STATUS as $k): ?><option value="<?= $k ?>"<?= $sel($x['status'] ?? 'planned', $k) ?>><?= tt('crm.evt_s_' . $k) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('crm.evt_from') ?> *<input type="date" name="date_from" required value="<?= e((string)($x['date_from'] ?? '')) ?>"></label>
      <label><?= tt('crm.evt_to') ?><input type="date" name="date_to" value="<?= e((string)($x['date_to'] ?? '')) ?>"></label>
      <label><?= tt('crm.evt_place') ?><input name="place" maxlength="160" value="<?= e((string)($x['place'] ?? '')) ?>"></label>
      <label><?= tt('crm.evt_country') ?><input name="country" maxlength="80" value="<?= e((string)($x['country'] ?? '')) ?>"></label>
      <label><?= tt('crm.f_owner') ?><select name="owner_id"><?php foreach ($staffList as $s_): ?><option value="<?= (int)$s_['id'] ?>"<?= $sel($x['owner_id'] ?? crm_me(), $s_['id']) ?>><?= e($s_['name']) ?></option><?php endforeach; ?></select></label><span></span>
      <label class="span2"><?= tt('crm.evt_notes') ?><textarea name="notes" rows="3" data-plain maxlength="8000"><?= e((string)($x['notes'] ?? '')) ?></textarea></label>
    </div>
    <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.save') ?></button></div>
  </form><?php return (string) ob_get_clean(); };
?>
<div class="kpi kpi--4" style="margin-bottom:16px;">
  <a class="stat" href="<?= url('crm', ['tab' => 'events', 'when' => 'upcoming']) ?>"><b><?= $up ?></b><?= tt('crm.evt_k_up') ?></a>
  <div class="stat gold"><b><?= $oppN ?></b><?= e(t('crm.evt_k_opps', ['y' => date('Y')])) ?></div>
  <div class="stat"><b><?= e($money($oppV)) ?></b><?= tt('crm.evt_k_value') ?></div>
  <div class="stat green"><b><?= $conv ?></b><?= tt('crm.evt_k_conv') ?></div>
</div>
<?php if ($E): $opps = crm_opps(['event' => $one, 'status' => 'all'], 200); $acts = all('SELECT a.*, ct.full_name AS contact_name, co.name AS company_name, u.full_name AS user_name FROM crm_acts a LEFT JOIN contacts ct ON ct.id = a.contact_id LEFT JOIN companies co ON co.id = a.company_id LEFT JOIN customer_users u ON u.id = a.user_id WHERE a.event_id = ?' . crm_act_lock() . ' ORDER BY a.id DESC LIMIT 300', [$one]); $companies = function_exists('co_all') ? co_all() : []; $people = all('SELECT ct.id, ct.full_name, COALESCE(co.name, ct.company) AS org FROM contacts ct LEFT JOIN companies co ON co.id = ct.company_id WHERE ct.is_active = 1 ORDER BY ct.full_name LIMIT 4000'); ?>
<div class="card" id="ev-one" style="border-left:4px solid var(--cp-gold,#C89B3C);">
  <div class="card-head"><h2>🎪 <?= e((string)$E['name']) ?> <?= $stPill($E) ?></h2><span class="btn-row"><?php if (crm_ev_can_edit($E)): ?><a class="btn btn--ghost btn--sm" href="<?= url('crm', ['tab' => 'events', 'edit' => $one]) ?>#ev-form">✎ <?= tt('btn.edit') ?></a><?php endif; ?><a class="btn btn--ghost btn--sm" href="<?= url('crm', ['tab' => 'events']) ?>">✕</a></span></div>
  <p class="hint"><?= tt('crm.evt_k_' . $E['kind']) ?> · <?= e($span($E)) ?><?= $E['place'] ? ' · ' . e((string)$E['place']) : '' ?><?= $E['country'] ? ', ' . e((string)$E['country']) : '' ?><?= $E['owner_name'] ? ' · ' . e((string)$E['owner_name']) : '' ?></p>
  <?php if ((string)$E['notes'] !== ''): ?><p style="white-space:pre-wrap;"><?= e((string)$E['notes']) ?></p><?php endif; ?>
  <div class="grid grid-2">
    <div style="min-width:0;"><h3><?= tt('crm.evt_opps') ?> <span class="count"><?= count($opps) ?></span></h3>
      <?php if (!$opps): ?><div class="empty"><?= tt('crm.evt_no_opps') ?></div><?php else: ?><div class="table-scroll" style="max-height:340px;overflow:auto;"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach ($opps as $o): ?><tr><td><a class="mono" href="<?= url('crm_opp', ['id' => (int)$o['id']]) ?>"><?= e((string)$o['opp_no']) ?></a><br><?= e((string)$o['title']) ?></td><td><?= e((string)($o['company_name'] ?? '')) ?></td><td class="num"><?= $o['est_value'] !== null ? e($money($o['est_value'])) : '—' ?></td><td><?= $o['status'] === 'open' ? pill('blue', crm_stage_label((string)$o['stage'])) : pill($o['status'] === 'converted' ? 'green' : 'mute', t('crm.s_' . $o['status'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
    <div style="min-width:0;"><h3><?= tt('crm.evt_people') ?> <span class="count"><?= count($acts) ?></span></h3>
      <?php if (!$acts): ?><div class="empty"><?= tt('crm.evt_no_people') ?></div><?php else: ?><div class="table-scroll" style="max-height:340px;overflow:auto;"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach ($acts as $a): ?><tr><td><?= $a['contact_id'] ? '<a href="' . url('contact', ['id' => (int)$a['contact_id']]) . '">👤 ' . e((string)$a['contact_name']) . '</a>' : '' ?><?= $a['company_id'] ? '<br><a class="hint" href="' . url('crm_account', ['id' => (int)$a['company_id']]) . '">' . e((string)$a['company_name']) . '</a>' : '' ?></td><td><?= e(mb_substr(rt_plain((string)$a['body']), 0, 160)) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
  </div>
  <details style="margin-top:12px;"<?= isset($_GET['met']) ? ' open' : '' ?>><summary class="btn btn--gold btn--sm" style="display:inline-block;cursor:pointer;">+ <?= tt('crm.evt_met') ?></summary>
  <form method="post" action="<?= url('crm', ['tab' => 'events']) ?>" data-lock style="margin-top:12px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_ev_met"><input type="hidden" name="id" value="<?= $one ?>">
    <div class="form-grid">
      <label><?= tt('crm.a_person') ?><select name="contact_id"><option value="">—</option><?php foreach ($people as $p_): ?><option value="<?= (int)$p_['id'] ?>"><?= e($p_['full_name']) ?><?= $p_['org'] ? ' — ' . e((string)$p_['org']) : '' ?></option><?php endforeach; ?></select></label>
      <label><?= tt('crm.f_company') ?><select name="company_id"><option value="">—</option><?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
      <label class="span2"><?= tt('crm.evt_met_notes') ?><textarea name="notes" rows="3" data-plain maxlength="8000"></textarea></label>
      <label><?= tt('crm.evt_met_opp') ?><input name="opp_title" maxlength="200" placeholder="<?= tt('crm.f_title_ph') ?>"></label>
      <label><?= tt('crm.f_value') ?><input name="est_value" inputmode="decimal" maxlength="16"></label>
    </div>
    <p class="hint"><?= tt('crm.evt_met_hint') ?></p>
    <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.save') ?></button></div>
  </form></details>
  <?php if (crm_manage()): ?><form method="post" action="<?= url('crm', ['tab' => 'events']) ?>" class="inline" data-lock style="margin-top:8px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_ev_delete"><input type="hidden" name="id" value="<?= $one ?>"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="<?= tt('crm.evt_del_q') ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-danger>🗑 <?= tt('btn.delete') ?></button></form><?php endif; ?>
</div>
<?php endif; ?>
<div class="card card--tight" id="ev-form">
  <?php if ($ED): ?><h2>✎ <?= e((string)$ED['name']) ?></h2><?= $form($ED) ?><?php else: ?><details<?= isset($_GET['new']) ? ' open' : '' ?>><summary class="btn btn--gold btn--sm" style="display:inline-block;cursor:pointer;">+ <?= tt('crm.evt_new') ?></summary><?= $form(null) ?></details><?php endif; ?>
</div>
<form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1.6fr 1fr 1fr auto;">
  <input type="hidden" name="p" value="crm"><input type="hidden" name="tab" value="events">
  <div class="field"><label><?= tt('pr.search') ?></label><input name="q" value="<?= e($f['q']) ?>"></div>
  <div class="field"><label><?= tt('crm.evt_when') ?></label><select name="when" data-nosearch><?php foreach (['all', 'upcoming', 'past'] as $k): ?><option value="<?= $k ?>"<?= $sel($f['when'], $k) ?>><?= tt('crm.evt_w_' . $k) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('crm.tg_year') ?></label><select name="year" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php for ($y_ = (int) date('Y') + 1; $y_ >= (int) date('Y') - 3; $y_--): ?><option value="<?= $y_ ?>"<?= $sel($f['year'], $y_) ?>><?= $y_ ?></option><?php endfor; ?></select></div>
  <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.filter') ?></button><a class="btn btn--ghost" href="<?= url('crm', ['tab' => 'events']) ?>"><?= tt('btn.clear') ?></a></div>
</form>
<div class="card">
  <h2><?= tt('crm.tab_events') ?> <span class="count"><?= count($rows) ?></span></h2>
  <?php if (!$rows): ?><div class="empty"><?= tt('crm.evt_none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--wrap" data-nosort><thead><tr><th><?= tt('crm.evt_name') ?></th><th><?= tt('th.date') ?></th><th><?= tt('crm.evt_place') ?></th><th><?= tt('crm.f_owner') ?></th><th class="num"><?= tt('crm.evt_people') ?></th><th class="num"><?= tt('crm.tab_opps') ?></th><th class="num"><?= tt('crm.f_value') ?></th><th><?= tt('th.status') ?></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr>
    <td><a href="<?= url('crm', ['tab' => 'events', 'id' => (int)$r['id']]) ?>#ev-one"><b><?= e((string)$r['name']) ?></b></a><br><span class="hint"><?= tt('crm.evt_k_' . $r['kind']) ?></span></td>
    <td class="date"><?= e($span($r)) ?></td><td><?= e(trim($r['place'] . ($r['country'] ? ', ' . $r['country'] : ''), ', ')) ?></td><td><?= e((string)$r['owner_name']) ?></td>
    <td class="num"><?= (int)$r['act_n'] ?></td><td class="num"><?= (int)$r['opp_n'] ?><?= (int)$r['opp_conv'] ? ' <span class="hint">(' . (int)$r['opp_conv'] . ' ✓)</span>' : '' ?></td><td class="num"><?= (float)$r['opp_v'] ? e($money($r['opp_v'])) : '—' ?></td><td><?= $stPill($r) ?></td>
  </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  <p class="hint"><?= tt('crm.evt_list_hint') ?></p>
</div>
