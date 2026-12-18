<?php
/** Transport & drivers — programming of collections from suppliers and of deliveries by our own people.   GAS-CP-R97-358
 *  ?p=drivers[&date=&driver=&q=&st=&pp=&hp=]   ·   &id=N = one job (change, history)   ·   &new=1 = a free job */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('drv_can') || !drv_can()) { http_response_code(403); layout_head(t('drv.title'), 'drivers'); echo '<div class="card"><div class="empty">' . tt('err.noaccess') . '</div></div>'; layout_foot(); return; }
layout_head(t('drv.title'), 'drivers');
$F = drv_filter(); $keep = array_filter(['date' => $F['date'] !== drv_today() ? $F['date'] : '', 'driver' => $F['driver'] ?: '', 'q' => $F['q'], 'st' => $F['st'], 'project' => $F['project'] ?: ''], fn($x) => $x !== '');
$id = (int)($_GET['id'] ?? 0); $J = $id ? drv_load($id) : null; $new = ($_GET['new'] ?? '') === '1';
$whs = function_exists('stk_warehouses') ? stk_warehouses() : [];
$projects = []; try { $projects = all("SELECT p.id, p.project_code, p.name, v.name AS vessel FROM projects p LEFT JOIN vessels v ON v.id = p.vessel_id ORDER BY p.id DESC LIMIT 400"); } catch (Throwable $e) {}
$dx = function_exists('drv_x_has') && drv_x_has(); $vsl = $dx ? drv_vessels() : [];   // R97-385
$form = function (?array $j) use ($whs, $projects, $F, $dx, $vsl) { $v = fn(string $k) => e((string)($j[$k] ?? '')); $open = !$j || !in_array($j['status'], ['delivered', 'cancelled'], true); ob_start(); ?>
  <form method="post" action="<?= url('drivers') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="drv_save"><?php if ($j): ?><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><?php endif; ?>
    <div class="form-grid">
      <div class="field" style="grid-column:1/-1;"><label><?= tt('drv.f_title') ?></label><input name="title" maxlength="200" required value="<?= $v('title') ?>"></div>
      <div class="field"><label>📦 <?= tt('drv.f_from') ?></label><input name="from_name" maxlength="160"<?= $dx ? '' : ' required' ?> value="<?= $v('from_name') ?>"<?= $dx ? ' placeholder="' . tt('drv.f_from_ph') . '"' : '' ?>></div>
      <div class="field"><label><?= tt('drv.f_addr') ?></label><input name="from_addr" maxlength="255" value="<?= $v('from_addr') ?>"></div>
      <div class="field"><label><?= tt('drv.f_contact') ?></label><input name="from_contact" maxlength="160" value="<?= $v('from_contact') ?>"></div>
      <div class="field"><label><?= tt('drv.f_ready') ?></label><input type="date" name="ready_date" value="<?= $v('ready_date') ?>"></div>
      <?php if ($dx): $vopt = function (int $sel) use ($vsl) { $h = '<option value="">—</option>'; foreach ($vsl as $x) $h .= '<option value="' . (int)$x['id'] . '"' . ($sel === (int)$x['id'] ? ' selected' : '') . '>' . e((string)$x['name']) . '</option>'; return $h; }; ?>
      <div class="field"><label><?= tt('drv.f_from_kind') ?></label><select name="from_kind" data-nosearch><?php foreach (DRV_FROM as $k): ?><option value="<?= $k ?>"<?= ($j['from_kind'] ?? 'other') === $k ? ' selected' : '' ?>><?= tt('drv.fk_' . $k) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>⛵ <?= tt('drv.f_from_vessel') ?></label><select name="from_vessel_id"><?= $vopt((int)($j['from_vessel_id'] ?? 0)) ?></select></div>
      <div class="field"><label><?= tt('drv.f_from_wh') ?></label><select name="from_wh"><option value="">—</option><?php foreach ($whs as $w): ?><option value="<?= (int)$w['id'] ?>"><?= e(trim((string)$w['code'] . ' ' . (string)$w['name'])) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>🔖 <?= tt('drv.f_ref') ?></label><input name="ref_no" maxlength="60" value="<?= $v('ref_no') ?>"></div>
      <div class="field"><label>💶 <?= tt('drv.f_pay') ?></label><select name="pay_mode" data-nosearch><?php foreach (DRV_PAY as $k): ?><option value="<?= $k ?>"<?= ($j['pay_mode'] ?? 'none') === $k ? ' selected' : '' ?>><?= tt('drv.pay_' . $k) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('drv.f_pay_amount') ?></label><input name="pay_amount" inputmode="decimal" maxlength="14" style="text-align:right;" value="<?= isset($j['pay_amount']) && $j['pay_amount'] !== null ? e(number_format((float)$j['pay_amount'], 2, ',', '.')) : '' ?>"></div>
      <div class="field" style="grid-column:1/-1;margin:0;"><span class="hint"><?= tt('drv.x_hint') ?></span></div>
      <?php endif; ?>
      <div class="field"><label>🏁 <?= tt('drv.f_to_kind') ?></label><select name="to_kind" data-nosearch><?php foreach (DRV_TO as $k): ?><option value="<?= $k ?>"<?= ($j['to_kind'] ?? 'warehouse') === $k ? ' selected' : '' ?>><?= tt('drv.to_' . $k) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('drv.f_to') ?></label><input name="to_name" maxlength="160" value="<?= $v('to_name') ?>" placeholder="<?= tt('drv.f_to_ph') ?>"></div>
      <div class="field"><label><?= tt('drv.f_addr') ?></label><input name="to_addr" maxlength="255" value="<?= $v('to_addr') ?>"></div>
      <div class="field"><label><?= tt('drv.f_contact') ?></label><input name="to_contact" maxlength="160" value="<?= $v('to_contact') ?>"></div>
      <?php if ($dx): ?><div class="field"><label>⛵ <?= tt('drv.f_to_vessel') ?></label><select name="to_vessel_id"><?= $vopt((int)($j['to_vessel_id'] ?? 0)) ?></select></div><?php endif; ?>
      <div class="field"><label><?= tt('drv.to_warehouse') ?></label><select name="warehouse_id"><option value="">—</option><?php foreach ($whs as $w): ?><option value="<?= (int)$w['id'] ?>"<?= (int)($j['warehouse_id'] ?? 0) === (int)$w['id'] ? ' selected' : '' ?>><?= e(trim((string)$w['code'] . ' ' . (string)$w['name'])) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('drv.to_project') ?></label><select name="project_id"><option value="">—</option><?php foreach ($projects as $p): ?><option value="<?= (int)$p['id'] ?>"<?= (int)($j['project_id'] ?? 0) === (int)$p['id'] ? ' selected' : '' ?>><?= e(trim((string)$p['project_code'] . ' ' . (string)($p['vessel'] ?? '') . ' ' . (string)$p['name'])) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>🚚 <?= tt('drv.f_driver') ?></label><select name="driver_id"><?= drv_people_options((int)($j['driver_id'] ?? 0)) ?></select></div>
      <div class="field"><label><?= tt('drv.f_day') ?></label><input type="date" name="plan_date" value="<?= $v('plan_date') ?>"></div>
      <div class="field"><label><?= tt('drv.f_window') ?></label><span style="display:flex;gap:6px;"><input type="time" name="win_from" value="<?= e(substr((string)($j['win_from'] ?? ''), 0, 5)) ?>"><input type="time" name="win_to" value="<?= e(substr((string)($j['win_to'] ?? ''), 0, 5)) ?>"></span></div>
      <div class="field"><label><?= tt('drv.f_vehicle') ?></label><?= drv_vehicle_field((string)($j['vehicle'] ?? ''), false) ?></div>
      <div class="field" style="grid-column:1/-1;"><label><?= tt('drv.f_note') ?></label><input name="note" maxlength="600" value="<?= $v('note') ?>"></div>
    </div>
    <?php if ($dx && !$j): ?><h3 style="margin:14px 0 2px;">⛓ <?= tt('drv.legs_title') ?></h3><p class="hint" style="margin:0 0 6px;"><?= tt('drv.legs_hint') ?></p>
    <div class="table-wrap"><table class="table"><thead><tr><th></th><th><?= tt('drv.f_to_kind') ?></th><th><?= tt('drv.to_warehouse') ?></th><th><?= tt('drv.to_vessel') ?></th><th><?= tt('drv.f_to') ?></th><th><?= tt('drv.f_addr') ?></th><th><?= tt('drv.f_contact') ?></th><th><?= tt('drv.leg_what') ?></th></tr></thead><tbody>
    <?php for ($i = 0; $i < DRV_MAX_LEGS; $i++): ?><tr><td class="hint" style="white-space:nowrap;"><?= e(t('drv.leg_n', ['n' => $i + 2])) ?></td>
      <td><select name="leg_kind[<?= $i ?>]" data-nosearch aria-label="<?= tt('drv.f_to_kind') ?>"><option value="">—</option><?php foreach (['warehouse', 'vessel', 'other'] as $k): ?><option value="<?= $k ?>"><?= tt('drv.to_' . $k) ?></option><?php endforeach; ?></select></td>
      <td><select name="leg_wh[<?= $i ?>]" aria-label="<?= tt('drv.to_warehouse') ?>"><option value="">—</option><?php foreach ($whs as $w): ?><option value="<?= (int)$w['id'] ?>"><?= e(trim((string)$w['code'] . ' ' . (string)$w['name'])) ?></option><?php endforeach; ?></select></td>
      <td><select name="leg_vessel[<?= $i ?>]" aria-label="<?= tt('drv.to_vessel') ?>"><?= $vopt(0) ?></select></td>
      <td><input name="leg_name[<?= $i ?>]" maxlength="160" aria-label="<?= tt('drv.f_to') ?>" placeholder="<?= tt('drv.f_to_ph') ?>"></td><td><input name="leg_addr[<?= $i ?>]" maxlength="255" aria-label="<?= tt('drv.f_addr') ?>"></td><td><input name="leg_contact[<?= $i ?>]" maxlength="160" aria-label="<?= tt('drv.f_contact') ?>"></td><td><input name="leg_title[<?= $i ?>]" maxlength="200" aria-label="<?= tt('drv.leg_what') ?>"></td></tr><?php endfor; ?>
    </tbody></table></div><?php endif; ?>
    <?php if ($open): ?><div class="btn-row" style="margin-top:8px;"><button class="btn btn--gold" type="submit"><?= tt('btn.save') ?></button> <span class="hint"><?= tt('drv.form_hint') ?></span></div><?php endif; ?>
  </form><?php return ob_get_clean(); };
?>
<?= drv_css_once() ?>
<div class="page-head"><div><h1>🚚 <?= tt('drv.title') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('drv.lede') ?></p></div>
  <div class="btn-row"><a class="btn btn--gold" href="<?= url('drivers', ['new' => 1]) ?>#new">＋ <?= tt('drv.new') ?></a><?php if (drv_mine_open()): ?><a class="btn btn--ghost" href="<?= url('my_run') ?>">🧭 <?= tt('drv.mine') ?> (<?= drv_mine_open() ?>)</a><?php endif; ?><?php if ($J || $new): ?><a class="btn btn--ghost" href="<?= url('drivers', $keep) ?>">← <?= tt('drv.board') ?></a><?php endif; ?></div></div>
<?php if ($id && !$J): ?><div class="card"><div class="empty"><?= tt('err.notfound') ?></div></div><?php layout_foot(); return; endif; ?>
<?php if ($J): $lines = drv_lines($J); $lg = drv_logs((int)$J['id']); ?>
<div class="card" id="job">
  <h2><span style="font-family:var(--mono);"><?= e((string)$J['job_no']) ?></span> <?= drv_pill((string)$J['status']) ?><?= $dx ? drv_extra_html($J) : '' ?> <?php $psJ = !empty($J['ps_id']) && function_exists('psa_row') ? psa_row((int)$J['ps_id']) : null; if ($psJ): /* R97-367 */ ?><a class="btn btn--ghost btn--sm" href="<?= url('production_order', ['id' => (int)$psJ['order_id']]) ?>#subs">🏭 <?= e((string)$psJ['order_no']) ?></a> <?php endif; ?><?php if ($J['po_id']): ?><a class="btn btn--ghost btn--sm" href="<?= url('purchase_order', ['id' => (int)$J['po_id']]) ?>#drv">🛒 <?= e((string)$J['po_no']) ?></a><?php endif; ?><?php if ($J['dn_id']): ?><a class="btn btn--ghost btn--sm" href="<?= url('delivery_note', ['id' => (int)$J['dn_id']]) ?>#drv">📦 <?= e((string)$J['dn_no']) ?></a><?php endif; ?></h2>
  <p><?php foreach ([['from', '📦'], ['to', '🏁']] as [$s_, $ic_]): $m_ = drv_map_url(drv_point($J, $s_)); ?><?= $ic_ ?> <b><?= e((string)$J[$s_ . '_name']) ?></b> <?= e((string)$J[$s_ . '_addr']) ?> <?php if ($m_ !== ''): ?><a href="<?= e($m_) ?>" target="_blank" rel="noopener noreferrer">📍 <?= tt('drv.map') ?></a><?php endif; ?><br><?php endforeach; ?>
    <?php if ($J['collected_at']): ?><?= tt('drv.s_collected') ?>: <?= drv_stamp($J, 'c') ?><br><?php endif; ?><?php if ($J['delivered_at']): ?><?= tt('drv.s_delivered') ?>: <?= drv_stamp($J, 'd') ?><?= $J['received_by'] ? ' · ' . e((string)$J['received_by']) : '' ?><br><?php endif; ?>
    <?php if ($J['fail_note']): ?><span class="pill pill--bad"><?= e((string)$J['fail_note']) ?></span><?php endif; ?></p>
  <?= $form($J) ?>
  <?php if (!in_array($J['status'], ['delivered', 'cancelled'], true)): ?>
  <div class="btn-row" style="margin-top:10px;border-top:1px solid var(--line,#E3E7EE);padding-top:10px;">
    <?php if ($J['status'] === 'planned' || $J['status'] === 'collected'): ?><form method="post" action="<?= url('drivers') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="drv_mark"><input type="hidden" name="id" value="<?= (int)$J['id'] ?>"><input type="hidden" name="back" value="job"><input type="hidden" name="what" value="<?= $J['status'] === 'planned' ? 'collected' : 'delivered' ?>"><button class="btn btn--sm" type="submit" title="<?= tt('drv.for_driver') ?>">✔ <?= tt($J['status'] === 'planned' ? 'drv.b_collected' : 'drv.b_delivered') ?></button></form><?php endif; ?>
    <?php if ($J['status'] !== 'collected' && $J['status'] !== 'pool'): ?><form method="post" action="<?= url('drivers') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="drv_state"><input type="hidden" name="id" value="<?= (int)$J['id'] ?>"><input type="hidden" name="to" value="pool"><button class="btn btn--ghost btn--sm" type="submit">↩ <?= tt('drv.b_pool') ?></button></form><?php endif; ?>
    <form method="post" action="<?= url('drivers') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="drv_state"><input type="hidden" name="id" value="<?= (int)$J['id'] ?>"><input type="hidden" name="to" value="cancelled"><input name="note" maxlength="300" required placeholder="<?= tt('drv.reason') ?>" style="max-width:220px;"> <button class="btn btn--ghost btn--sm" type="submit">✖ <?= tt('drv.b_cancel') ?></button></form>
  </div><?php endif; ?>
  <?php if ($lines): ?><details style="margin-top:10px;"><summary><b><?= tt('drv.lines') ?></b> (<?= count($lines) ?>)</summary><table class="tbl tbl--wrap" data-nosort><tbody><?php foreach ($lines as $l): ?><tr><td><?= e($l['description']) ?></td><td class="num"><?= e($l['qty'] . ' ' . $l['unit']) ?></td></tr><?php endforeach; ?></tbody></table></details><?php endif; ?>
  <?php if ($lg): ?><details style="margin-top:10px;"><summary><b><?= tt('prq.log') ?></b> (<?= count($lg) ?>)</summary><table class="tbl tbl--wrap" data-nosort><tbody><?php foreach ($lg as $x): ?><tr><td class="hint" style="white-space:nowrap;"><?= e(fmt_datetime((string)$x['at'])) ?></td><td><?= e((string)$x['user_name']) ?></td><td><?= tt('drv.ev_' . (in_array($x['event'], ['create', 'edit', 'assign', 'order', 'pool', 'cancel', 'collected', 'delivered', 'failed'], true) ? $x['event'] : 'edit')) ?></td><td><?= e((string)($x['note'] ?? '')) ?></td></tr><?php endforeach; ?></tbody></table></details><?php endif; ?>
</div>
<?php layout_foot(); return; endif; ?>
<?php if ($new): $pick_ = drv_po_pick($F['project']); ?><div class="card" id="new" style="border-left:4px solid var(--cp-gold,#C9A227);"><h2>＋ <?= tt('drv.new') ?></h2>
  <h3 style="margin:4px 0;">🛒 <?= tt('drv.new_po') ?></h3><p class="hint"><?= tt('drv.new_po_hint') ?></p>
  <?php if (!$pick_): ?><div class="empty"><?= tt('drv.po_list_empty') ?></div><?php else: ?>
  <form method="post" action="<?= url('drivers') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="drv_po_add">
    <div class="field"><label><?= tt('drv.new_po_pick') ?></label><select name="po[]" multiple size="<?= min(10, max(4, array_sum(array_map('count', $pick_)) + count($pick_))) ?>" required style="width:100%;height:auto;" data-nosearch><?php foreach ($pick_ as $g_ => $os_): ?><optgroup label="<?= e($g_) ?>"><?php foreach ($os_ as [$oid_, $ol_]): ?><option value="<?= $oid_ ?>"><?= e($ol_) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></div>
    <div class="btn-row drv-prog" style="margin-top:8px;"><select name="driver_id" title="<?= tt('drv.f_driver') ?>"><?= drv_people_options() ?></select> <input type="date" name="plan_date" value="<?= e($F['date']) ?>" title="<?= tt('drv.f_day') ?>"> <?= drv_vehicle_field() ?> <button class="btn btn--gold btn--sm" type="submit">🚚 <?= tt('drv.new_po_go') ?></button> <span class="hint"><?= tt('drv.po_add_hint') ?></span></div>
  </form><?php endif; ?>
  <h3 id="quick" style="margin:16px 0 4px;border-top:1px solid var(--line,#E3E7EE);padding-top:12px;">⚡ <?= tt('drv.q_title') ?></h3><p class="hint"><?= tt('drv.q_hint') ?></p>
  <form method="post" action="<?= url('drivers') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="drv_quick">
    <?php $plIc_ = ['place' => '📒', 'warehouse' => '🏬', 'vessel' => '⛵', 'customer' => '🏢', 'company' => '🏭']; ?>
    <datalist id="drv-places"><?php foreach (drv_quick_places() as $pl_): ?><option value="<?= e($pl_[2]) ?>" data-addr="<?= e($pl_[3]) ?>"><?= $plIc_[$pl_[0]] ?? '' ?><?= $pl_[3] !== '' ? ' ' . e(mb_strimwidth($pl_[3], 0, 60, '…')) : '' ?></option><?php endforeach; ?></datalist>
    <div class="form-grid" id="drv-quick" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));">
      <div class="field"><label>📦 <?= tt('drv.q_from') ?></label><input name="q_from" maxlength="160" required list="drv-places" autocomplete="off" placeholder="<?= tt('drv.q_ph') ?>" data-addr-to="q_from_addr"></div>
      <div class="field"><label>📍 <?= tt('drv.q_from_addr') ?></label><input name="q_from_addr" maxlength="255" autocomplete="off" placeholder="<?= tt('drv.q_addr_ph') ?>"></div>
      <div class="field"><label>🚚 <?= tt('drv.f_driver') ?></label><select name="driver_id" required><?= drv_people_options() ?></select></div>
      <div class="field"><label>🏁 <?= tt('drv.q_to') ?></label><input name="q_to" maxlength="160" required list="drv-places" autocomplete="off" placeholder="<?= tt('drv.q_ph') ?>" data-addr-to="q_to_addr"></div>
      <div class="field"><label>📍 <?= tt('drv.q_to_addr') ?></label><input name="q_to_addr" maxlength="255" autocomplete="off" placeholder="<?= tt('drv.q_addr_ph') ?>"></div>
      <div class="field"><label><?= tt('drv.f_day') ?></label><input type="date" name="plan_date" required min="<?= e(drv_today()) ?>" value="<?= e(max($F['date'], drv_today())) ?>"></div>
      <div class="field"><label>🕒 <?= tt('drv.q_start') ?></label><input type="time" name="q_start" required></div>
      <div class="field"><label>&nbsp;</label><?php if (function_exists('drv_places_has') && drv_places_has()): ?><label style="display:flex;gap:8px;align-items:center;font-weight:400;min-height:44px;cursor:pointer;"><input type="checkbox" name="q_keep" value="1" checked style="width:16px;height:16px;flex:none;"> <span>📒 <?= tt('drv.q_keep') ?></span></label><?php endif; ?></div>
      <div class="field"><label>&nbsp;</label><button class="btn btn--gold" type="submit">🚚 <?= tt('drv.q_go') ?></button></div>
    </div>
  </form>
  <script nonce="<?= csp_nonce() ?>">(function(){ var g=document.getElementById('drv-quick'), dl=document.getElementById('drv-places'); if(!g||!dl) return; var M={}; Array.prototype.forEach.call(dl.options,function(o){ M[o.value.toLowerCase()]=o.getAttribute('data-addr')||''; });
    g.querySelectorAll('input[data-addr-to]').forEach(function(i){ var a=g.querySelector('input[name="'+i.getAttribute('data-addr-to')+'"]'); if(!a) return; function fill(){ var k=i.value.trim().toLowerCase(), has=Object.prototype.hasOwnProperty.call(M,k); if(has&&M[k]&&(a.value===''||a.dataset.auto==='1')){ a.value=M[k]; a.dataset.auto='1'; } else if(!has&&a.dataset.auto==='1'){ a.value=''; a.dataset.auto=''; } }
      i.addEventListener('change',fill); i.addEventListener('input',fill); a.addEventListener('input',function(){ a.dataset.auto=''; }); }); })();</script>
  <h3 style="margin:16px 0 4px;border-top:1px solid var(--line,#E3E7EE);padding-top:12px;">✍ <?= tt('drv.new_free') ?></h3><p class="hint"><?= tt('drv.new_hint') ?></p><?= $form(null) ?></div><?php endif; ?>
<form method="get" action="<?= url('drivers') ?>" class="card card--tight filter-bar" style="margin-bottom:12px;"><input type="hidden" name="p" value="drivers">
  <div class="btn-row"><label class="hint"><?= tt('drv.f_day') ?> <input type="date" name="date" value="<?= e($F['date']) ?>"></label>
    <label class="hint">🚚 <select name="driver"><option value=""><?= tt('drv.all_people') ?></option><?php foreach (drv_people() as $pid => $pp): ?><option value="<?= $pid ?>"<?= $F['driver'] === $pid ? ' selected' : '' ?>><?= e($pp['name']) ?></option><?php endforeach; ?></select></label>
    <label class="hint">📁 <select name="project"><option value=""><?= tt('drv.all_projects') ?></option><?php foreach ($projects as $p): ?><option value="<?= (int)$p['id'] ?>"<?= $F['project'] === (int)$p['id'] ? ' selected' : '' ?>><?= e(trim((string)$p['project_code'] . ' ' . (string)($p['vessel'] ?? ''))) ?></option><?php endforeach; ?></select></label>
    <input type="search" name="q" value="<?= e($F['q']) ?>" placeholder="<?= tt('drv.search') ?>" maxlength="80">
    <button class="btn btn--sm" type="submit"><?= tt('btn.filter') ?></button> <a class="btn btn--ghost btn--sm" href="<?= url('drivers') ?>"><?= tt('drv.today') ?></a></div></form>
<?php $day = drv_day($F); foreach ($day as $k_ => $j_) if (in_array($j_['status'], DRV_OPEN, true) && drv_geo_fill($j_)) $day[$k_] = drv_load((int)$j_['id']) ?: $j_;   /* R97-359: stops still without coordinates, two look-ups a page */
$pos = drv_positions(); $runs = []; foreach ($day as $j) $runs[(int)$j['driver_id']][] = $j; ?>

<div class="card" id="runs">
  <h2>🧭 <?= tt('drv.runs') ?> — <?= e(fmt_date($F['date'])) ?> <span class="hint" style="font-weight:400;">(<?= count($day) ?>)</span></h2>
  <?php if (!$runs): ?><div class="empty"><?= tt('drv.no_runs') ?></div><?php endif; ?>
  <?php foreach ($runs as $did => $jobs): $open = array_values(array_filter($jobs, fn($j) => in_array($j['status'], DRV_OPEN, true))); $done = count($jobs) - count($open); $route = drv_route_url($open); $ps = $pos[$did] ?? null; $n_ = 0; ?>
  <div style="border:1px solid var(--line,#E3E7EE);border-radius:10px;padding:10px 12px;margin-top:10px;">
    <div class="btn-row" style="justify-content:space-between;"><div><b>🚚 <?= e((string)$jobs[0]['driver_name']) ?></b> <?php $vh_ = implode(', ', array_unique(array_filter(array_map(fn($j) => (string)$j['vehicle'], $jobs), 'strlen'))); if ($vh_ !== ''): ?><span class="hint">· <?= e($vh_) ?></span><?php endif; ?> <span class="pill pill--<?= $open ? 'navy' : 'green' ?>"><?= $done ?> / <?= count($jobs) ?></span></div>
      <div class="hint"><?php if ($ps): ?>📍 <a href="<?= e(drv_pos_url($ps['lat'], $ps['lng'])) ?>" target="_blank" rel="noopener noreferrer"><?= tt('drv.last_pos') ?></a> <?= e(fmt_datetime((string)$ps['at'])) ?><?php else: ?><?= tt('drv.no_pos') ?><?php endif; ?><?php if ($route !== ''): ?> · <a href="<?= e($route) ?>" target="_blank" rel="noopener noreferrer">🗺 <?= tt('drv.route') ?></a><?php endif; ?></div></div>
    <?= drv_line_html($jobs, $ps) ?>
    <details style="margin-top:6px;"<?= count($runs) <= 2 ? ' open' : '' ?>><summary class="hint"><?= tt('drv.line_list') ?> (<?= count($jobs) ?>)</summary>
    <table class="tbl tbl--wrap" data-nosort style="margin-top:6px;"><tbody>
    <?php foreach ($jobs as $j): $isOpen = in_array($j['status'], DRV_OPEN, true); if ($isOpen) $n_++; $late = $isOpen && (string)$j['plan_date'] < $F['date']; ?>
      <tr><td style="width:34px;" class="hint"><?= $isOpen ? $n_ : '✓' ?></td>
        <td><a href="<?= url('drivers', ['id' => (int)$j['id']]) ?>" style="font-family:var(--mono);"><?= e((string)$j['job_no']) ?></a> <?= drv_pill((string)$j['status']) ?><?= $late ? ' ' . pill('bad', t('drv.late')) : '' ?><br><?= e((string)$j['title']) ?><?= $dx && ($x_ = drv_extra_html($j)) !== '' ? '<br>' . $x_ : '' ?></td>
        <td>📦 <?= e((string)$j['from_name']) ?><?= $j['collected_at'] ? '<br><span class="hint">' . drv_stamp($j, 'c') . '</span>' : '' ?></td>
        <td>🏁 <?= e((string)$j['to_name']) ?><?= $j['delivered_at'] ? '<br><span class="hint">' . drv_stamp($j, 'd') . '</span>' : '' ?></td>
        <td class="hint"><?= e(trim(substr((string)($j['win_from'] ?? ''), 0, 5) . ((string)($j['win_from'] ?? '') . (string)($j['win_to'] ?? '') !== '' ? '–' : '') . substr((string)($j['win_to'] ?? ''), 0, 5))) ?></td>
        <td style="white-space:nowrap;"><?php if ($isOpen): foreach (['up' => '↑', 'down' => '↓'] as $dir_ => $ar_): ?><form method="post" action="<?= url('drivers') ?>" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="drv_move"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><input type="hidden" name="dir" value="<?= $dir_ ?>"><input type="hidden" name="date" value="<?= e($F['date']) ?>"><input type="hidden" name="f_driver" value="<?= (int)$F['driver'] ?>"><button class="btn btn--ghost btn--sm" type="submit" title="<?= tt('drv.order') ?>"><?= $ar_ ?></button></form><?php endforeach; endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></details></div>
  <?php endforeach; ?>
  <p class="hint" style="margin-top:8px;">🔒 <?= tt('drv.pos_hint') ?> <?= tt('drv.line_hint') ?></p>
  <?php if ($runs && $F['date'] === drv_today()): ?><script nonce="<?= csp_nonce() ?>">setInterval(function () { var a = document.activeElement; if (document.visibilityState !== 'visible' || (a && /^(INPUT|SELECT|TEXTAREA)$/.test(a.tagName)) || document.querySelector('details#people[open], #pool input:checked')) return; location.reload(); }, 60000);</script><?php endif; ?>
</div>
<?php $per = 25; $op = max(1, (int)($_GET['op'] ?? 1)); $pos_ = drv_po_open($F['q'], $per, ($op - 1) * $per, $posN, $F['project']); ?>
<div class="card" id="pos">
  <h2>🛒 <?= tt('drv.po_list') ?> <span class="hint" style="font-weight:400;">(<?= (int)$posN ?>)</span></h2><p class="hint"><?= tt('drv.po_list_hint') ?></p>
  <?php if (!$pos_): ?><div class="empty"><?= tt('drv.po_list_empty') ?></div><?php else: ?>
  <form method="post" action="<?= url('drivers') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="drv_po_add">
    <table class="tbl tbl--wrap" data-nosort><thead><tr><th style="width:28px;"></th><th><?= tt('po.one') ?></th><th>📦 <?= tt('sup.one') ?></th><th>🏁 <?= tt('drv.f_to') ?></th><th><?= tt('drv.po_due') ?></th><th class="num"><?= tt('drv.po_open') ?></th></tr></thead><tbody>
    <?php foreach ($pos_ as $o): $late_ = $o['due'] && (string)$o['due'] < drv_today(); ?><tr><td><input type="checkbox" name="po[]" value="<?= (int)$o['id'] ?>"></td>
      <td><a href="<?= url('purchase_order', ['id' => (int)$o['id']]) ?>" style="font-family:var(--mono);"><?= e((string)$o['po_no']) ?></a> <?= po_pill((string)$o['status']) ?><br><?= e((string)($o['title'] ?? '')) ?></td>
      <td><?= e((string)$o['supplier']) ?><br><span class="hint"><?= e(trim((string)($o['city'] ?? '') . ' ' . (string)($o['incoterms'] ?? ''))) ?></span></td>
      <td><?= e(trim((string)($o['wh_code'] ?? '') ?: trim((string)($o['vessel'] ?? '') . ' ' . (string)($o['project_code'] ?? '')))) ?></td>
      <td><?= $o['due'] ? e(fmt_date((string)$o['due'])) . ($late_ ? ' ' . pill('bad', t('drv.late')) : '') : '<span class="hint">—</span>' ?></td><td class="num"><?= (int)$o['n_open'] ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <div class="btn-row drv-prog" style="margin-top:8px;"><select name="driver_id" title="<?= tt('drv.f_driver') ?>"><?= drv_people_options() ?></select> <input type="date" name="plan_date" value="<?= e($F['date']) ?>" title="<?= tt('drv.f_day') ?>"> <?= drv_vehicle_field() ?> <button class="btn btn--gold btn--sm" type="submit">🚚 <?= tt('drv.po_add') ?></button> <span class="hint"><?= tt('drv.po_add_hint') ?></span></div>
  </form><?= pager_html('drivers', $op, (int)$posN, $per, $keep, 'op') ?><?php endif; ?>
</div>
<?php $dp = max(1, (int)($_GET['dp'] ?? 1)); $dns_ = drv_dn_ready($F['q'], $per, ($dp - 1) * $per, $dnsN); if (function_exists('dns_has') && dns_has()): ?>
<div class="card" id="dns">
  <h2>📦 <?= tt('drv.dn_list') ?> <span class="hint" style="font-weight:400;">(<?= (int)$dnsN ?>)</span></h2><p class="hint"><?= tt('drv.dn_list_hint') ?></p>
  <?php if (!$dns_): ?><div class="empty"><?= tt('drv.dn_list_empty') ?></div><?php else: ?>
  <form method="post" action="<?= url('drivers') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="drv_dn_add">
    <table class="tbl tbl--wrap" data-nosort><thead><tr><th style="width:28px;"></th><th><?= tt('dn.no') ?></th><th>📦 <?= tt('drv.f_from') ?></th><th>🏁 <?= tt('drv.f_to') ?></th><th><?= tt('dn.issued_at') ?></th><th class="num"><?= tt('prq.lines') ?></th></tr></thead><tbody>
    <?php foreach ($dns_ as $o): ?><tr><td><input type="checkbox" name="dn[]" value="<?= (int)$o['id'] ?>"></td>
      <td><a href="<?= url('delivery_note', ['id' => (int)$o['id']]) ?>#dispatch" style="font-family:var(--mono);"><?= e((string)$o['dn_no']) ?></a><br><span class="hint"><?= tt('dn.k_' . $o['kind']) ?></span></td>
      <td><?= e((string)($o['wh_code'] ?? '')) ?></td>
      <td><?= e(trim((string)($o['to_wh_code'] ?? '') . ' ' . (string)($o['to_wh_name'] ?? '')) ?: trim((string)($o['vessel'] ?? '') ?: (string)($o['company'] ?? ''))) ?><br><span class="hint"><?= e(trim((string)($o['project_code'] ?? '') . ' ' . (string)($o['address'] ?? ''))) ?></span></td>
      <td><?= e(fmt_date((string)$o['issued_at'])) ?></td><td class="num"><?= (int)$o['n_lines'] ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <div class="btn-row drv-prog" style="margin-top:8px;"><select name="driver_id" title="<?= tt('drv.f_driver') ?>"><?= drv_people_options() ?></select> <input type="date" name="plan_date" value="<?= e($F['date']) ?>" title="<?= tt('drv.f_day') ?>"> <?= drv_vehicle_field() ?> <button class="btn btn--gold btn--sm" type="submit">🚚 <?= tt('drv.dn_add') ?></button> <span class="hint"><?= tt('drv.po_add_hint') ?></span></div>
  </form><?= pager_html('drivers', $dp, (int)$dnsN, $per, $keep, 'dp') ?><?php endif; ?>
</div>
<?php endif; ?>
<?php $pp = max(1, (int)($_GET['pp'] ?? 1)); $pool = drv_pool($F['q'], $per, ($pp - 1) * $per, $poolN); ?>
<div class="card" id="pool">
  <h2>📥 <?= tt('drv.pool') ?> <span class="hint" style="font-weight:400;">(<?= (int)$poolN ?>)</span></h2><p class="hint"><?= tt('drv.pool_hint') ?></p>
  <?php if (!$pool): ?><div class="empty"><?= tt('drv.pool_empty') ?></div><?php else: ?>
  <form method="post" action="<?= url('drivers') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="drv_assign">
    <table class="tbl tbl--wrap" data-nosort><thead><tr><th style="width:28px;"></th><th><?= tt('drv.c_job') ?></th><th>📦 <?= tt('drv.f_from') ?></th><th>🏁 <?= tt('drv.f_to') ?></th><th><?= tt('drv.f_ready') ?></th></tr></thead><tbody>
    <?php foreach ($pool as $j): ?><tr><td><input type="checkbox" name="ids[]" value="<?= (int)$j['id'] ?>"></td>
      <td><a href="<?= url('drivers', ['id' => (int)$j['id']]) ?>" style="font-family:var(--mono);"><?= e((string)$j['job_no']) ?></a> <?= drv_pill((string)$j['status']) ?><br><?= e((string)$j['title']) ?><?= $j['status'] === 'failed' ? '<br><span class="hint">' . e((string)$j['driver_name'] . ' — ' . (string)$j['fail_note']) . '</span>' : '' ?></td>
      <td><?= e((string)$j['from_name']) ?><br><span class="hint"><?= e((string)$j['from_addr']) ?></span></td><td><?= e((string)$j['to_name']) ?><br><span class="hint"><?= tt('drv.to_' . $j['to_kind']) ?></span></td><td><?= $j['ready_date'] ? e(fmt_date((string)$j['ready_date'])) : '<span class="hint">—</span>' ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <div class="btn-row drv-prog" style="margin-top:8px;"><select name="driver_id" required title="<?= tt('drv.f_driver') ?>"><?= drv_people_options() ?></select> <input type="date" name="plan_date" required value="<?= e($F['date']) ?>" title="<?= tt('drv.f_day') ?>"> <?= drv_vehicle_field() ?> <button class="btn btn--gold btn--sm" type="submit">🚚 <?= tt('drv.b_assign') ?></button></div>
  </form><?= pager_html('drivers', $pp, (int)$poolN, $per, $keep, 'pp') ?><?php endif; ?>
</div>
<?php $hp = max(1, (int)($_GET['hp'] ?? 1)); $hist = drv_history($F, $per, ($hp - 1) * $per, $histN); ?>
<div class="card" id="all">
  <h2>🗂 <?= tt('drv.all') ?> <span class="hint" style="font-weight:400;">(<?= (int)$histN ?>)</span></h2>
  <div class="btn-row" style="margin-bottom:6px;"><?php foreach (array_merge(['all'], DRV_ST) as $s_): ?><a class="btn btn--sm <?= ($F['st'] ?: 'all') === $s_ ? 'btn--gold' : 'btn--ghost' ?>" href="<?= url('drivers', array_merge($keep, ['st' => $s_ === 'all' ? '' : $s_])) ?>#all"><?= $s_ === 'all' ? tt('drv.st_all') : tt('drv.s_' . $s_) ?></a><?php endforeach; ?></div>
  <?php if (!$hist): ?><div class="empty"><?= tt('drv.none') ?></div><?php else: ?>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('drv.c_job') ?></th><th>🚚 <?= tt('drv.f_driver') ?></th><th>📦 <?= tt('drv.f_from') ?></th><th>🏁 <?= tt('drv.f_to') ?></th><th><?= tt('drv.s_collected') ?></th><th><?= tt('drv.s_delivered') ?></th></tr></thead><tbody>
  <?php foreach ($hist as $j): ?><tr><td><a href="<?= url('drivers', ['id' => (int)$j['id']]) ?>" style="font-family:var(--mono);"><?= e((string)$j['job_no']) ?></a> <?= drv_pill((string)$j['status']) ?><br><?= e((string)$j['title']) ?></td><td><?= e((string)$j['driver_name']) ?><br><span class="hint"><?= e(drv_when($j)) ?></span></td><td><?= e((string)$j['from_name']) ?></td><td><?= e((string)$j['to_name']) ?></td><td><?= drv_stamp($j, 'c') ?></td><td><?= drv_stamp($j, 'd') ?><?= $j['received_by'] ? '<br><span class="hint">' . e((string)$j['received_by']) . '</span>' : '' ?></td></tr><?php endforeach; ?>
  </tbody></table><?= pager_html('drivers', $hp, (int)$histN, $per, $keep, 'hp') ?><?php endif; ?>
</div>
<details class="card" id="people"><summary><b>👥 <?= tt('drv.regular') ?></b> <span class="hint">(<?= count(drv_regular()) ?>)</span></summary><p class="hint"><?= tt('drv.regular_hint') ?></p>
  <form method="post" action="<?= url('drivers') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="drv_regular"><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:4px 12px;"><?php foreach (drv_people() as $pid => $pp_): ?><label><input type="checkbox" name="ids[]" value="<?= $pid ?>"<?= $pp_['regular'] ? ' checked' : '' ?>> <?= e($pp_['name']) ?></label><?php endforeach; ?></div><div class="btn-row" style="margin-top:8px;"><button class="btn btn--sm" type="submit"><?= tt('btn.save') ?></button></div></form>
  <form method="post" action="<?= url('drivers') ?>" data-lock style="margin-top:12px;border-top:1px solid var(--line,#E3E7EE);padding-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="drv_notify"><b>🔔 <?= tt('drv.nf_title') ?></b><p class="hint"><?= tt('drv.nf_hint') ?></p>
    <label><input type="checkbox" name="follow" value="1"<?= cp_setting('drv_nf_follow', '0') === '1' ? ' checked' : '' ?>> <?= tt('drv.nf_follow') ?></label> <button class="btn btn--sm" type="submit"><?= tt('btn.save') ?></button></form></details>
<?php if (function_exists('drv_places_has') && drv_places_has() && drv_can()): $abQ_ = is_string($_GET['abq'] ?? null) ? mb_substr(trim($_GET['abq']), 0, 80) : ''; $abPer_ = 20; $abP_ = max(1, (int)($_GET['abp'] ?? 1)); $abN_ = 0; $abR_ = drv_places_list($abQ_, $abPer_, ($abP_ - 1) * $abPer_, $abN_); /* R97-425 */ ?>
<details class="card" id="ab"<?= (($_GET['ab'] ?? '') === '1' || $abQ_ !== '' || isset($_GET['abp'])) ? ' open' : '' ?>><summary><b>📒 <?= tt('drv.ab_title') ?></b> <span class="hint">(<?= (int)$abN_ ?>)</span></summary><p class="hint"><?= tt('drv.ab_hint') ?></p>
  <form method="post" action="<?= url('drivers') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="drv_place_save">
    <div class="form-grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));"><div class="field"><label><?= tt('drv.ab_name') ?> *</label><input name="name" maxlength="160" required></div><div class="field"><label>📍 <?= tt('drv.ab_addr') ?> *</label><input name="address" maxlength="255" required></div><div class="field"><label>&nbsp;</label><button class="btn btn--sm" type="submit"><?= tt('drv.ab_add') ?></button></div></div></form>
  <form method="get" action="<?= url('drivers') ?>" class="btn-row" style="margin:12px 0 6px;"><input type="hidden" name="p" value="drivers"><input type="hidden" name="ab" value="1"><input type="text" name="abq" value="<?= e($abQ_) ?>" maxlength="80" placeholder="<?= tt('drv.ab_search') ?>" style="max-width:320px;"><button class="btn btn--ghost btn--sm" type="submit"><?= tt('btn.filter') ?></button><?php if ($abQ_ !== ''): ?><a class="btn btn--ghost btn--sm" href="<?= url('drivers', ['ab' => 1]) ?>#ab"><?= tt('btn.clear') ?></a><?php endif; ?></form>
  <?php if (!$abR_): ?><div class="empty"><?= tt($abQ_ !== '' ? 'drv.ab_none_q' : 'drv.ab_none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--compact" data-nosort><thead><tr><th><?= tt('drv.ab_name') ?></th><th><?= tt('drv.ab_addr') ?></th><th><?= tt('drv.ab_by') ?></th><th></th></tr></thead><tbody>
    <?php foreach ($abR_ as $r_): ?><tr><td><b><?= e((string)$r_['name']) ?></b></td><td><?= e((string)$r_['address']) ?></td><td class="hint"><?= e((string)($r_['created_name'] ?? '')) ?> · <?= e(fmt_date((string)$r_['created_at'])) ?></td><td><form method="post" action="<?= url('drivers') ?>" data-lock style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="drv_place_del"><input type="hidden" name="id" value="<?= (int)$r_['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit" title="<?= tt('drv.ab_remove') ?>" aria-label="<?= tt('drv.ab_remove') ?>">✕</button></form></td></tr><?php endforeach; ?>
  </tbody></table></div><?= pager_html('drivers', $abP_, (int)$abN_, $abPer_, ['ab' => 1] + ($abQ_ !== '' ? ['abq' => $abQ_] : []), 'abp') ?><?php endif; ?>
</details>
<?php endif; ?>
<?php if (function_exists('drv_gp_admin') && drv_gp_admin()): $gpIds = drv_gp_ids(); /* R97-411 */ ?>
<details class="card" id="gp"<?= ($_GET['gp'] ?? '') === '1' ? ' open' : '' ?>><summary><b>🙋 <?= tt('drv.gp_set') ?></b> <span class="hint">(<?= count($gpIds) ?>)</span></summary><p class="hint"><?= tt('drv.gp_set_hint') ?></p>
  <form method="post" action="<?= url('drivers') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="drv_gp_save"><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:4px 12px;"><?php foreach (drv_people() as $pid => $pp_): ?><label><input type="checkbox" name="ids[]" value="<?= $pid ?>"<?= in_array($pid, $gpIds, true) ? ' checked' : '' ?>> <?= e($pp_['name']) ?></label><?php endforeach; ?></div><div class="btn-row" style="margin-top:8px;"><button class="btn btn--sm" type="submit"><?= tt('btn.save') ?></button></div></form></details>
<?php endif; ?>
<?php layout_foot();
