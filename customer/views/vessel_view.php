<?php
/**
 * Vessel page — the technical history: summary tiles, projects, tickets,
 * who attended (disciplines / technicians), services and parts in order,
 * and the full timeline. PDF / Word report buttons.          GAS-CP-R14-001
 *   ?p=vessel&id=ID[&tab=overview|history|services|parts|people|tickets]
 */
require __DIR__ . '/_layout.php';
$u = require_login();
$id = (int)($_GET['id'] ?? 0);
$pid = (int)($_GET['project'] ?? 0) ?: null;
$h = vessel_history($id, $pid);
if ($h && $pid && empty($h['only_project'])) { $pid = null; $h = vessel_history($id); }
$allProjects = $h ? all('SELECT id, project_code, name FROM projects WHERE vessel_id = ? ORDER BY project_code, name', [$id]) : [];
if (!$h) { http_response_code(404); layout_head(t('err.notfound'), 'vessels'); echo '<h1>' . tt('err.notfound') . '</h1>'; layout_foot(); return; }
if (!empty($_GET['vdoc']) && function_exists('vd_doc_send')) { vd_doc_send($id, (int)$_GET['vdoc']); exit; }   // R97-431: a paper of the vessel
$v = $h['vessel']; $s = $h['stats']; $staff = is_staff();
$tab = (string)($_GET['tab'] ?? 'overview');
if (!in_array($tab, ['overview', 'history', 'services', 'parts', 'people', 'tickets', 'equipment', 'invoicing', 'documents'], true)) $tab = 'overview';
$vdF = ['project' => $pid, 'group' => (string)($_GET['g'] ?? ''), 'q' => trim((string)($_GET['q'] ?? '')), 'year' => (int)($_GET['year'] ?? 0)];
$vd = function_exists('vd_collect') ? vd_collect($id, $staff, $vdF) : ['items' => [], 'groups' => [], 'years' => [], 'total' => 0]; $vdTotal = (int)$vd['total'];
$eqUnits = function_exists('eq_has') && eq_has() ? eq_list(['vessel' => $id, 'status' => 'all']) : [];
$tabs = [['overview', t('vh.tab_overview'), null], ['history', t('vh.tab_history'), count($h['timeline'])], ['services', t('vh.tab_services'), $s['services']], ['parts', t('vh.tab_parts'), $s['parts']], ['people', t('vh.tab_people'), $s['technicians']], ['tickets', t('tk.title'), $s['tickets']], ['equipment', t('eq.title'), count($eqUnits)], ['documents', t('vd.title'), $vdTotal]];   // R93-005 documents
if ($staff && function_exists('iv_vessel_has') && iv_vessel_has() && fin_visible()) $tabs[] = ['invoicing', t('iv.title'), iv_count('vessel', $id)];   // R43-002
$vhH_ = function_exists('staff_view') ? staff_view() : $staff;   // R97-454: hours added up per discipline / technician are shown to Golden A/S only
$tabUrl = fn($x) => url('vessel', array_filter(['id' => $id, 'tab' => $x, 'project' => $pid]));
$rq = array_filter(['id' => $id, 'project' => $pid]);
$kindIcon = ['project' => '📁', 'ticket' => '🎫', 'jo' => '🛠', 'fsr' => '📋', 'approval' => '✅'];
$kindUrl = function (array $e) use ($h) {
    switch ($e['kind']) {
        case 'ticket': foreach ($h['tickets'] as $t) if ($t['ticket_no'] === $e['ref']) return url('ticket', ['id' => $t['id']]); break;
        case 'jo': foreach ($h['jos'] as $j) if ($j['jo_no'] === $e['ref']) return url('jo', ['id' => $j['id']]); break;
        case 'fsr': foreach ($h['fsrs'] as $f) if ($f['report_no'] === $e['ref']) return url('fsr', ['id' => $f['id']]); break;
        case 'approval': foreach ($h['approvals'] as $o) if ($o['doc_no'] === $e['ref']) return url('approval', ['id' => $o['id']]); break;
        case 'project': foreach ($h['projects'] as $p) if (($p['project_code'] ?: $p['name']) === $e['ref']) return url('projects', ['project' => $p['id']]); break;
    }
    return '';
};
layout_head($v['name'], 'vessels');
?>
<p class="eyebrow"><a href="<?= url('vessels') ?>"><?= tt('nav.vessels') ?></a> › <?= e($v['name']) ?></p>
<div class="page-head">
  <div>
    <h1>⚓ <?= e($v['name']) ?></h1>
    <p class="lede" style="margin-bottom:0;"><?php if (!function_exists('vm_ident')): ?><?= $v['imo'] ? 'IMO ' . e($v['imo']) . ' · ' : '' ?><?= $v['yard'] ? e($v['yard']) . ' · ' : '' ?><?= !empty($v['class_society']) ? e(t('v.class') . ' ' . $v['class_society']) . ' · ' : '' ?><?= !empty($v['flag']) ? e(t('v.flag') . ' ' . $v['flag']) . ' · ' : '' ?><?php endif; /* R97-447: these are in the ID card below */ ?><?= $staff ? e($v['customer_name'] ?: t('v.unassigned')) : tt('vh.lede') ?></p>
    <?php if ($staff && function_exists('vm_url_block')) echo vm_url_block($v, true);   // R97-016 / R97-017: preview of the vessel's web link ?>
  </div>
  <div class="btn-row">
    <?php if ($staff && function_exists('pjb_has')): /* R97-350 */ ?><a class="btn btn--gold btn--sm" href="<?= url('project_dash', ['vessel' => $id]) ?>">▦ <?= tt('pjb.title') ?></a><?php endif; ?>
    <form method="get" action="index.php" class="inline" style="display:inline-flex;align-items:center;gap:6px;">
      <input type="hidden" name="p" value="vessel"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>">
      <select name="project" class="js-autosubmit" data-js-submit="1" title="<?= tt('vh.per_project') ?>" style="min-width:200px;">
        <option value=""><?= tt('vh.all_projects') ?></option>
        <?php foreach ($allProjects as $pp): ?><option value="<?= $pp['id'] ?>"<?= $pid === (int)$pp['id'] ? ' selected' : '' ?>><?= e($pp['project_code'] && !str_starts_with($pp['name'], $pp['project_code']) ? $pp['project_code'] . ' ' . $pp['name'] : $pp['name']) ?></option><?php endforeach; ?>
      </select>
    </form>
    <a class="btn btn--ghost btn--sm" href="<?= url('weekly_vessel', array_filter(['vessel' => $id, 'project' => $pid])) ?>">📅 <?= tt('wv.title') ?></a>
    <?php if (is_staff()): /* R97-100 */ ?><a class="btn btn--gold btn--sm" href="<?= url('report_vessel', $rq + ['copy' => 'owner']) ?>" target="_blank" title="<?= tt('wv.owner_copy_hint') ?>">⤓ <?= tt('wv.owner_copy') ?> PDF</a>
    <a class="btn btn--gold btn--sm" href="<?= url('report_vessel', $rq + ['format' => 'docx', 'copy' => 'owner']) ?>" title="<?= tt('wv.owner_copy_hint') ?>">⤓ <?= tt('wv.owner_copy') ?> Word</a>
    <a class="btn btn--ghost btn--sm" href="<?= url('report_vessel', $rq) ?>" target="_blank" title="<?= tt('wv.int_copy_hint') ?>">⤓ <?= tt('wv.int_copy') ?> PDF</a>
    <a class="btn btn--ghost btn--sm" href="<?= url('report_vessel', $rq + ['format' => 'docx']) ?>" title="<?= tt('wv.int_copy_hint') ?>">⤓ <?= tt('wv.int_copy') ?> Word</a>
    <?php else: ?><a class="btn btn--ghost btn--sm" href="<?= url('report_vessel', $rq) ?>" target="_blank">⤓ <?= tt('vh.report_pdf') ?></a>
    <a class="btn btn--ghost btn--sm" href="<?= url('report_vessel', $rq + ['format' => 'docx']) ?>">⤓ <?= tt('vh.report_docx') ?></a><?php endif; ?>
    <a class="btn btn--gold btn--sm" href="<?= url('ticket_edit', array_filter(['vessel' => $id, 'project' => $pid])) ?>">+ <?= tt('tk.new') ?></a>
    <?php if ($staff): ?><a class="btn btn--gold btn--sm" href="<?= url('fsr_edit', array_filter(['vessel' => $id, 'project' => $pid])) ?>" title="<?= tt('fsr.service_call_hint') ?>">+ <?= tt('fsr.one') ?></a><?php if (function_exists('fsr_ext_has') && fsr_ext_has()): ?><a class="btn btn--ghost btn--sm" href="<?= url('fsr_ext', array_filter(['vessel' => $id, 'project' => $pid])) ?>">📎 <?= tt('fsr.ext_new') ?></a><?php endif; ?><?php endif; ?>
    <?php if ($staff): ?><a class="btn btn--ghost btn--sm" href="<?= url('vessel_edit', ['id' => $id]) ?>">✎ <?= tt('btn.edit') ?></a><?php endif; ?>
  </div>
</div>
<?php if (function_exists('vm_ident')): $vid_ = vm_ident($v); /* R97-447: the identification of the vessel, always in the same order */ ?>
<div class="card v-id" id="v-id">
  <div class="v-id-h"><span class="v-id-t">ID</span><span class="hint"><?= tt('v.id_title') ?></span><?php if (function_exists('vm_use_pill') && !empty($v['use_type'])): /* R97-453 */ ?><?= vm_use_pill((string)$v['use_type']) ?><?php endif; ?><?php if (function_exists('vid_has') && vid_has()): $vidSt_ = vid_state($v)['state']; /* R97-451 */ ?><span class="v-id-s"><?= $staff ? '<a href="#v-idc" style="text-decoration:none;">' . vid_pill($vidSt_) . '</a>' : (in_array($vidSt_, ['confirmed', 'manual'], true) ? vid_pill('confirmed') : '') ?></span><?php endif; ?></div>
  <div class="v-id-g"><?php foreach ($vid_ as $ik => [$il, $iv]): ?><div class="v-id-c"><span class="v-id-l"><?= e($il) ?></span><span class="v-id-v<?= $iv === '' ? ' is-empty' : '' ?>"><?= $iv === '' ? '—' : ($ik === 'flag' && function_exists('flag_img') ? flag_img($iv, 16) : '') . e($iv) ?></span></div><?php endforeach; ?></div>
</div>
<style>.v-id{padding:12px 16px}.v-id-h{display:flex;align-items:center;gap:10px;margin-bottom:8px}.v-id-t{font-weight:800;letter-spacing:.08em;background:var(--navy,#1F3A5F);color:#fff;border-radius:6px;padding:2px 10px;border-bottom:2px solid var(--gold,#C9A227)}.v-id-e{margin-left:auto}.v-id-s{margin-left:auto}.v-id-g{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px}.v-id-c{display:flex;flex-direction:column;gap:2px;border-left:3px solid var(--gold,#C9A227);padding:2px 0 2px 10px;min-width:0}.v-id-l{font-size:.72em;letter-spacing:.08em;text-transform:uppercase;color:var(--muted,#6b7280)}.v-id-v{font-weight:700;font-size:1.05em;overflow-wrap:anywhere}.v-id-v.is-empty{color:var(--muted,#9aa3af);font-weight:400}@media (max-width:820px){.v-id-g{grid-template-columns:repeat(2,minmax(0,1fr))}}@media print{.v-id-e{display:none}}</style>
<?php endif; ?>
<?php if ($staff && $tab === 'overview') require __DIR__ . '/_vessel_idc.php';   /* R97-451: confirmation of the identification - on the first tab of the page */ ?>

<div class="kpi kpi--6" style="margin-bottom:16px;">
  <a class="stat" href="<?= url('projects', ['vessel' => $id]) ?>"><b><?= $s['projects'] ?><span class="sub">/ <?= $s['subs'] ?></span></b><?= tt('vh.k_projects') ?></a>
  <a class="stat" href="<?= $tabUrl('people') ?>"><b><?= $s['disciplines'] ?></b><?= tt('vh.k_disciplines') ?></a>
  <a class="stat" href="<?= $tabUrl('people') ?>"><b><?= $s['technicians'] ?></b><?= tt('vh.k_technicians') ?></a>
  <a class="stat" href="<?= $tabUrl('services') ?>"><b><?= $s['services'] ?></b><?= tt('vh.k_services') ?></a>
  <a class="stat" href="<?= $tabUrl('parts') ?>"><b><?= $s['parts'] ?></b><?= tt('vh.k_parts') ?></a>
  <a class="stat<?= $s['open_tickets'] ? ' gold' : '' ?>" href="<?= $tabUrl('tickets') ?>"><b><?= $s['tickets'] ?><?= $s['open_tickets'] ? '<span class="sub">' . $s['open_tickets'] . ' ' . tt('tk.st_open_all') . '</span>' : '' ?></b><?= tt('vh.k_tickets') ?></a>
</div>

<?php if ($pid): ?><div class="flash flash--info" style="margin:0 0 4px;"><?= e(t('vh.scoped', ['p' => $h['only_project']['project_code'] && !str_starts_with($h['only_project']['name'], $h['only_project']['project_code']) ? $h['only_project']['project_code'] . ' ' . $h['only_project']['name'] : $h['only_project']['name']])) ?> <a href="<?= url('vessel', ['id' => $id, 'tab' => $tab]) ?>"><?= tt('vh.all_projects') ?></a></div><?php endif; ?>
<nav class="tabs" aria-label="<?= e($v['name']) ?>">
  <?php foreach ($tabs as [$slug, $label, $n]): ?><a class="<?= $tab === $slug ? 'is-on' : '' ?>" href="<?= $tabUrl($slug) ?>"><?= e($label) ?><?= $n !== null ? ' <span class="n">' . (int)$n . '</span>' : '' ?></a><?php endforeach; ?>
</nav>

<?php if ($tab === 'overview'): ?>
<div class="cols vh-cols">
  <div class="card">
    <h2><?= tt('vh.t_projects') ?></h2>
    <?php if (!$h['projects']): ?><div class="empty"><?= tt('vh.none') ?></div><?php else: ?>
    <div class="table-scroll"><table>
      <thead><tr><th><?= tt('th.code') ?></th><th><?= tt('pr.one') ?></th><th><?= tt('sys.one') ?></th><th><?= tt('th.status') ?></th><th class="num"><?= tt('vh.progress') ?></th></tr></thead>
      <tbody><?php foreach ($h['projects'] as $p): ?>
        <tr style="background:var(--cp-gold-dim);"><td class="ref"><a href="<?= url('projects', ['project' => $p['id']]) ?>"><?= e($p['project_code'] ?: '—') ?></a></td><td><b><?= e($p['name']) ?></b></td><td></td><td><?= pill(pm_status_tone($p['status']), t('pr.' . $p['status'])) ?></td><td></td></tr>
        <?php foreach ($h['subs'] as $sp): if ((int)$sp['project_id'] !== (int)$p['id']) continue; ?>
        <tr><td class="ref" style="padding-left:22px;"><a href="<?= url('subproject', ['id' => $sp['id']]) ?>"><?= e($sp['code'] ?: '—') ?></a></td><td><?= e($sp['name']) ?></td><td><?= e(trim(($sp['system_abbr'] ? $sp['system_abbr'] . ' ' : '') . ($sp['system_name'] ?? ''))) ?: '<span class="hint">—</span>' ?></td><td><?= pill(pm_status_tone($sp['status']), t('pr.' . $sp['status'])) ?></td><td class="num"><?= vh_sub_pct($sp) ?> %</td></tr>
        <?php endforeach; endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
  <div class="card">
    <h2><?= tt('vh.t_disciplines') ?></h2>
    <?php if ($vhH_): ?><p class="hint"><?= tt('vh.people_hint') ?></p><?php endif; ?>
    <?php if (!$h['disciplines']): ?><div class="empty"><?= tt('vh.none') ?></div><?php else: ?>
    <div class="table-scroll"><table>
      <thead><tr><th><?= tt('disc.one') ?></th><th><?= tt('vh.technicians') ?></th><?php if ($vhH_): ?><th class="num"><?= tt('vh.hours_fsr') ?></th><?php endif; ?></tr></thead>
      <tbody><?php foreach ($h['disciplines'] as $d): ?><tr><td><b><?= e($d['discipline']) ?></b></td><td><?= e(implode(', ', array_unique($d['people']))) ?></td><?php if ($vhH_): ?><td class="num"><?= vh_fmt_h($d['hours']) ?></td><?php endif; ?></tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
    <h2 style="margin-top:18px;"><?= tt('vh.recent') ?></h2>
    <?php $recent = array_slice(array_reverse($h['timeline']), 0, 8); if (!$recent): ?><div class="empty"><?= tt('vh.none') ?></div><?php else: foreach ($recent as $e): $lnk = $kindUrl($e); ?>
      <div class="rowitem"><span class="ico"><?= $kindIcon[$e['kind']] ?? '•' ?></span><span class="tx"><b><?= $lnk ? '<a href="' . $lnk . '">' . e($e['ref']) . '</a>' : e($e['ref']) ?></b><span><?= e($e['text']) ?></span></span><span class="date hint"><?= e(fmt_date($e['date'])) ?></span></div>
    <?php endforeach; endif; ?>
  </div>
</div>
<?php if (function_exists('ob_for_vessel') && of_has() && of_visible()): $vOffers = ob_for_vessel($id); if ($vOffers || ($staff && function_exists('ob_can') && ob_can())): ?>
<div class="card" id="v-offers"><div class="card-head"><h2>€ <?= tt('of.title') ?> <span class="count"><?= count($vOffers) ?></span></h2><?php if ($staff && function_exists('ob_can') && ob_can()): ?><a class="btn btn--ghost btn--sm" href="<?= url('offer_edit', ['vessel' => $id]) ?>">+ <?= tt('of.new') ?></a><?php endif; ?></div>
  <?php if (!$vOffers): ?><p class="hint"><?= tt('ob.no_offers_vessel') ?></p><?php else: $otRows = array_slice($vOffers, 0, 8); $otShowSub = true; $otNewUrl = null; require __DIR__ . '/_offers_table.php'; endif; ?>
</div>
<?php endif; endif; ?>
<?php if ($staff && function_exists('ct_has') && ct_has()): ?>
<div class="card"><?php $cvVesselId = $id; require __DIR__ . '/_contacts_vessel.php'; ?></div>
<?php endif; ?>
<?php if (function_exists('wf_has') && wf_has()): $wfDecks = wf_decks($id); $wfAreas = wf_areas($id); ?>
<div class="card" id="wf-vessel">
  <div class="card-head"><h2>🗺 <?= tt('wf.decks_title') ?> <span class="count"><?= count($wfAreas) ?></span></h2><div class="btn-row"><a class="btn btn--ghost btn--sm" href="<?= url('vessel_decks', ['id' => $id]) ?>"><?= $staff && wf_can_edit($id) ? '✎ ' . tt('wf.decks_edit') : tt('wf.decks_open') ?> →</a></div></div>
  <?php if (!$wfDecks && !$wfAreas): ?><p class="hint"><?= tt('wf.no_decks_vessel') ?></p><?php else: ?><p class="hint"><?= e(implode(' · ', array_map(fn($d) => $d['name'] . ' (' . count(array_filter($wfAreas, fn($a) => (int)$a['deck_id'] === (int)$d['id'])) . ')', $wfDecks))) ?><?= count(array_filter($wfAreas, fn($a) => !$a['deck_id'])) ? ' · ' . e(t('wf.n_list_only', ['n' => count(array_filter($wfAreas, fn($a) => !$a['deck_id']))])) : '' ?></p><?php endif; ?>
</div>
<?php endif; ?>
<?php if (function_exists('rs_has') && rs_has()): $rsAll = rs_list(['vessel' => $id]); $rsLive = array_values(array_filter($rsAll, fn($c) => in_array($c['status'], ['active', 'suspended'], true))); ?>
<div class="card" id="rs-vessel">
  <div class="card-head"><h2>🛡 <?= tt('rs.title') ?> <span class="count"><?= count($rsAll) ?></span></h2><div class="btn-row"><?php if ($staff): ?><a class="btn btn--ghost btn--sm" href="<?= url('rs_edit', ['vessel' => $id]) ?>">+ <?= tt('rs.new') ?></a><?php endif; ?><a class="btn btn--ghost btn--sm" href="<?= url('cyber', ['vessel' => $id]) ?>"><?= tt('cy.title') ?> →</a></div></div>
  <?php if (!$rsAll): ?><p class="hint"><?= tt('rs.none_vessel') ?></p><?php else: foreach (($rsLive ?: array_slice($rsAll, 0, 2)) as $c) { echo rs_card_html($c); } endif; ?>
</div>
<?php endif; ?>
<?php if ($staff && function_exists('vo_has') && vo_has()): $vos = vo_list($id); $voCan = vo_can(); $voOrgs = $voCan && function_exists('co_all') ? co_all() : []; ?>
<div class="card" id="vo-owners">
  <div class="card-head"><h2>🧭 <?= tt('vo.title') ?> <span class="count"><?= count($vos) ?></span></h2></div>
  <p class="hint"><?= tt('vo.hint') ?></p>
  <?php if ($vos): ?><table class="tbl" data-nosort><thead><tr><th><?= tt('vo.owner') ?></th><th><?= tt('vo.from') ?></th><th><?= tt('vo.to') ?></th><th><?= tt('th.remarks') ?></th><th></th></tr></thead><tbody>
    <?php foreach ($vos as $k => $o): ?><tr><td><?php if (!empty($o['company_id'])): ?><a href="<?= url('companies', ['edit' => (int)$o['company_id']]) ?>"><b><?= e((string)$o['owner_name']) ?></b></a><?php else: ?><b><?= e((string)($o['owner_name'] ?: '—')) ?></b><?php endif; ?> <?= $o['date_to'] === null ? pill('green', t('vo.current')) : pill('mute', t('vo.former')) ?></td>
      <td class="date"><?= $o['date_from'] ? e(fmt_date((string)$o['date_from'])) : '<span class="hint">' . tt('vo.unknown') . '</span>' ?></td><td class="date"><?= $o['date_to'] ? e(fmt_date((string)$o['date_to'])) : '—' ?></td>
      <td class="hint"><?= e((string)($o['note'] ?? '')) ?><?= !empty($o['by_name']) ? ($o['note'] ? ' · ' : '') . e((string)$o['by_name']) : '' ?></td>
      <td style="text-align:right;"><?php if ($k === 0 && $o['date_to'] === null && count($vos) > 1 && is_cp_admin()): ?><form method="post" action="<?= url('vessel', ['id' => $id]) ?>" class="inline" data-confirm="<?= tt('vo.delete_confirm') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="vo_delete"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit" title="<?= tt('vo.delete') ?>">×</button></form><?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table><?php else: ?><p class="hint"><?= tt('vo.none') ?></p><?php endif; ?>
  <?php if ($voCan): ?><details style="margin-top:10px;"><summary class="btn btn--ghost btn--sm"><?= tt('vo.change') ?></summary>
  <form method="post" action="<?= url('vessel', ['id' => $id]) ?>" class="grid grid-4" style="align-items:end;margin-top:10px;" data-confirm="<?= tt('vo.change_confirm') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="vo_change"><input type="hidden" name="vessel_id" value="<?= $id ?>">
    <div class="field" style="margin:0;"><label><?= tt('vo.new_owner') ?></label><select name="company_id" required><option value=""><?= tt('vm.choose') ?></option><?php foreach ($voOrgs as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field" style="margin:0;"><label><?= tt('vo.from') ?></label><input type="date" name="date_from" value="<?= e(date('Y-m-d')) ?>" required></div>
    <div class="field" style="margin:0;"><label><?= tt('th.remarks') ?></label><input name="note" maxlength="255" placeholder="<?= tt('vo.note_ph') ?>"></div>
    <div class="btn-row"><button class="btn btn--sm" type="submit"><?= tt('vo.change_btn') ?></button></div>
  </form></details><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($staff && function_exists('vm_has') && vm_has()): $rel = vm_related($id); $als = vm_aliases($id); $vmOrgs = function_exists('vm_orgs_has') && vm_orgs_has(); $allCust = $vmOrgs ? co_all() : all('SELECT id, name FROM customers WHERE is_active = 1 ORDER BY name'); ?>
<div class="card" id="vm-related">
  <div class="card-head"><h2><?= tt('vm.related') ?> <span class="count"><?= count($rel) ?></span></h2></div>
  <p class="hint"><?= tt('vm.related_hint') ?></p>
  <?php if ($rel): ?><table class="tbl" data-nosort><thead><tr><th><?= tt('vm.company') ?></th><th><?= tt('vm.role') ?></th><th><?= tt('th.remarks') ?></th><th></th></tr></thead><tbody>
    <?php foreach ($rel as $r): ?><tr><td><?php if ($vmOrgs && !empty($r['company_id'])): ?><a href="<?= url('companies', ['edit' => (int)$r['company_id']]) ?>"><b><?= e($r['name']) ?></b></a> <?= co_role_pills(['id' => (int)$r['company_id'], 'kind' => $r['kind'], 'roles' => $r['roles'], 'is_supplier' => $r['is_supplier'], 'customer_id' => $r['org_customer_id']]) ?><?= $r['email'] ? '<br><a class="hint" href="mailto:' . e($r['email']) . '">' . e($r['email']) . '</a>' : '' ?><?php else: ?><a href="<?= url('admin_customers', ['q' => $r['name']]) ?>"><?= e($r['name']) ?></a><?php endif; ?></td><td><?= pill($r['role'] === 'owner' ? 'gold' : 'navy', vm_role_label($r['role'])) ?></td><td class="hint"><?= e($r['note'] ?? '') ?></td>
      <td style="text-align:right;"><form method="post" action="<?= url('vessel', ['id' => $id]) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="vm_related_remove"><input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="vessel_id" value="<?= $id ?>"><button class="btn btn--ghost btn--sm" type="submit">×</button></form></td></tr><?php endforeach; ?>
  </tbody></table><?php endif; ?>
  <form method="post" action="<?= url('vessel', ['id' => $id]) ?>" class="grid grid-4" style="align-items:end;margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="vm_related_set"><input type="hidden" name="vessel_id" value="<?= $id ?>">
    <div class="field" style="margin:0;"><label><?= tt('vm.company') ?></label><select name="<?= $vmOrgs ? 'company_id' : 'customer_id' ?>" required><option value=""><?= tt('vm.choose') ?></option><?php foreach ($allCust as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field" style="margin:0;"><label><?= tt('vm.role') ?></label><select name="role"><?php foreach (VM_ROLES as $r): ?><option value="<?= $r ?>"<?= $r === 'manager' ? ' selected' : '' ?>><?= e(vm_role_label($r)) ?></option><?php endforeach; ?></select></div>
    <div class="field" style="margin:0;"><label><?= tt('th.remarks') ?></label><input name="note" maxlength="255"></div>
    <div class="btn-row"><button class="btn btn--sm" type="submit">+ <?= tt('vm.add') ?></button></div>
  </form>
  <?php if ($als || !empty($v['former_names'])): ?><p class="hint" style="margin-top:12px;"><?php if (!empty($v['former_names'])): ?><b><?= tt('vm.former_names') ?>:</b> <?= e($v['former_names']) ?> · <?php endif; ?><?php if ($als): ?><b><?= tt('vm.aliases') ?>:</b> <?= e(implode(' · ', array_column($als, 'alias'))) ?><?php endif; ?></p><?php endif; ?>
</div>
<?php endif; ?>

<?php elseif ($tab === 'history'): ?>
<?php if ($staff && function_exists('crm_can') && crm_can()) { $crmHist = ['vessel' => $id]; require __DIR__ . '/_crm_hist.php'; $crmCtx = ['vessel' => $id]; $crmBack = ['vessel', $id]; $crmLinks = ['vessel_id' => $id]; $crmPeople = []; require __DIR__ . '/_crm_card.php'; }   // R97-403: activities recorded for this vessel ?>
<div class="card">
  <h2><?= tt('vh.t_timeline') ?></h2><p class="hint"><?= tt('vh.timeline_hint') ?></p>
  <?php if (!$h['timeline']): ?><div class="empty"><?= tt('vh.none') ?></div><?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr><th><?= tt('th.date') ?></th><th><?= tt('pr.one') ?></th><th><?= tt('vh.kind') ?></th><th><?= tt('th.ref') ?></th><th><?= tt('tk.one') ?></th><th><?= tt('vh.what') ?></th></tr></thead>
    <tbody><?php foreach ($h['timeline'] as $e): $lnk = $kindUrl($e); ?><tr><td class="date"><?= e(fmt_date($e['date'])) ?></td><td class="ref"><?= e($e['project'] ?: '—') ?></td><td><?= $kindIcon[$e['kind']] ?? '' ?> <?= e(vh_kind_label($e['kind'])) ?></td><td class="ref"><?= $lnk ? '<a href="' . $lnk . '">' . e($e['ref']) . '</a>' : e($e['ref']) ?></td><td class="ref"><?= $e['ticket'] ? e($e['ticket']) : '<span class="hint">—</span>' ?></td><td><?= e($e['text']) ?></td></tr><?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>

<?php elseif ($tab === 'services'): ?>
<div class="card">
  <h2><?= tt('vh.t_services') ?></h2><p class="hint"><?= tt('vh.services_hint') ?></p>
  <?php if (!$h['services']): ?><div class="empty"><?= tt('vh.none') ?></div><?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr><th><?= tt('th.date') ?></th><th><?= tt('pr.one') ?></th><th><?= tt('fsr.one') ?></th><th><?= tt('tk.one') ?></th><th><?= tt('vh.service') ?></th><th><?= tt('fsr.open_issues') ?></th></tr></thead>
    <tbody><?php foreach ($h['services'] as $x): ?><tr><td class="date"><?= e(fmt_date($x['date'])) ?></td><td class="ref"><?= e(trim($x['project'] . ' ' . $x['sub'])) ?: '—' ?></td><td class="ref"><a href="<?= url('fsr', ['id' => $x['fsr_pk']]) ?>"><?= e($x['ref']) ?></a></td><td class="ref"><?= $x['ticket'] ? '<a href="' . url('ticket', ['id' => $x['ticket_pk']]) . '">' . e($x['ticket']) . '</a>' : '<span class="hint">—</span>' ?></td><td><?= rt_html($x['what']) ?></td><td><?= $x['issues'] ? rt_html($x['issues']) : '<span class="hint">—</span>' ?></td></tr><?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>

<?php elseif ($tab === 'parts'): ?>
<div class="card">
  <h2><?= tt('vh.t_parts') ?></h2><p class="hint"><?= tt('vh.parts_hint') ?></p>
  <?php if (!$h['parts']): ?><div class="empty"><?= tt('vh.none') ?></div><?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr><th><?= tt('th.date') ?></th><th><?= tt('pr.one') ?></th><th><?= tt('fsr.one') ?></th><th><?= tt('tk.one') ?></th><th><?= tt('vh.part') ?></th><th><?= tt('fsr.pt') ?></th></tr></thead>
    <tbody><?php foreach ($h['parts'] as $x): ?><tr><td class="date"><?= e(fmt_date($x['date'])) ?></td><td class="ref"><?= e(trim($x['project'] . ' ' . $x['sub'])) ?: '—' ?></td><td class="ref"><a href="<?= url('fsr', ['id' => $x['fsr_pk']]) ?>"><?= e($x['ref']) ?></a></td><td class="ref"><?= $x['ticket'] ? '<a href="' . url('ticket', ['id' => $x['ticket_pk']]) . '">' . e($x['ticket']) . '</a>' : '<span class="hint">—</span>' ?></td><td><?= e($x['part']) ?></td><td><?= pill($x['type'] === 'W' ? 'green' : ($x['type'] === 'G' ? 'gold' : 'blue'), vh_part_type($x['type'])) ?></td></tr><?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>

<?php elseif ($tab === 'people'): ?>
<div class="cols vh-cols">
  <div class="card">
    <h2><?= tt('vh.t_technicians') ?></h2><?php if ($vhH_): ?><p class="hint"><?= tt('vh.people_hint') ?></p><?php endif; ?>
    <?php if (!$h['technicians']): ?><div class="empty"><?= tt('vh.none') ?></div><?php else: ?>
    <div class="table-scroll"><table>
      <thead><tr><th><?= tt('vh.technician') ?></th><th><?= tt('disc.one') ?></th><th class="num"><?= tt('vh.visits') ?></th><?php if ($vhH_): ?><th class="num"><?= tt('vh.hours_fsr') ?></th><?php endif; ?><th><?= tt('vh.first') ?></th><th><?= tt('vh.last') ?></th></tr></thead>
      <tbody><?php foreach ($h['technicians'] as $x): ?><tr><td><b><?= e($x['name']) ?></b></td><td><?= e($x['discipline']) ?></td><td class="num"><?= (int)$x['visits'] ?></td><?php if ($vhH_): ?><td class="num"><?= vh_fmt_h($x['hours']) ?></td><?php endif; ?><td class="date"><?= e(fmt_date($x['first'])) ?></td><td class="date"><?= e(fmt_date($x['last'])) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
  <div class="card">
    <h2><?= tt('vh.t_disciplines') ?></h2>
    <?php if (!$h['disciplines']): ?><div class="empty"><?= tt('vh.none') ?></div><?php else: ?>
    <div class="table-scroll"><table>
      <thead><tr><th><?= tt('disc.one') ?></th><th><?= tt('vh.technicians') ?></th><?php if ($vhH_): ?><th class="num"><?= tt('vh.hours_fsr') ?></th><?php endif; ?></tr></thead>
      <tbody><?php foreach ($h['disciplines'] as $d): ?><tr><td><b><?= e($d['discipline']) ?></b></td><td><?= e(implode(', ', array_unique($d['people']))) ?></td><?php if ($vhH_): ?><td class="num"><?= vh_fmt_h($d['hours']) ?></td><?php endif; ?></tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
    <?php if ($staff && !empty($h['timesheets']['discipline'])): ?>
      <h2 style="margin-top:18px;"><?= tt('vh.t_timesheets') ?> <?= pill('navy', t('tk.internal')) ?></h2>
      <div class="table-scroll"><table>
        <thead><tr><th><?= tt('disc.one') ?></th><th class="num"><?= tt('ts.normal') ?></th><th class="num"><?= tt('ts.overtime') ?></th><th class="num"><?= tt('ts.holiday') ?></th><th class="num"><?= tt('ts.total') ?></th></tr></thead>
        <tbody><?php foreach ($h['timesheets']['discipline'] as $r): ?><tr><td><?= e($r['label']) ?></td><td class="num"><?= ts_fmt((float)$r['normal']) ?></td><td class="num"><?= ts_fmt((float)$r['overtime']) ?></td><td class="num"><?= ts_fmt((float)$r['holiday']) ?></td><td class="num"><b><?= ts_fmt((float)$r['total']) ?></b></td></tr><?php endforeach; ?></tbody>
      </table></div>
      <p class="hint"><a href="<?= url('manhours', ['vessel' => $id]) ?>"><?= tt('mh.title') ?> →</a></p>
    <?php endif; ?>
  </div>
</div>

<?php elseif (!in_array($tab, ['equipment', 'invoicing', 'documents'], true)): ?>
<div class="card">
  <div class="page-head" style="margin-bottom:8px;"><h2 style="margin:0;"><?= tt('tk.title') ?></h2><a class="btn btn--gold btn--sm" href="<?= url('ticket_edit', ['vessel' => $id]) ?>">+ <?= tt('tk.new') ?></a></div>
  <?php if (!$h['tickets']): ?><div class="empty"><?= tt('tk.empty') ?></div><?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr><th><?= tt('tk.no') ?></th><th><?= tt('th.date') ?></th><th><?= tt('tk.title_f') ?></th><th><?= tt('pr.one') ?></th><th><?= tt('tk.category') ?></th><th><?= tt('th.status') ?></th><th><?= tt('tk.resolution') ?></th></tr></thead>
    <tbody><?php foreach (array_reverse($h['tickets']) as $t): ?><tr><td class="ref"><a href="<?= url('ticket', ['id' => $t['id']]) ?>"><?= e($t['ticket_no']) ?></a></td><td class="date"><?= e(fmt_date(substr((string)$t['created_at'], 0, 10))) ?></td><td><b><?= e($t['title']) ?></b> <?= tk_priority_pill($t['priority']) ?></td><td class="ref"><?= e($t['project_code'] ?: '—') ?></td><td><?= e(tk_categories()[$t['category']] ?? '') ?></td><td><?= tk_status_pill($t['status']) ?></td><td><?= e(mb_substr((string)$t['resolution'], 0, 120)) ?></td></tr><?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php if (ar_has() && $staff && !in_array($tab, ['equipment', 'invoicing', 'documents'], true)) { $arPid = (int)($h['only_project']['id'] ?? 0) ?: ar_vessel_project($id); if ($arPid) { echo ar_issued_html(vh_doc_no($h['vessel'], $h['only_project'] ?? null), $arPid, ['kind' => 'vessel', 'id' => $id, 'project' => $pid], url('vessel', $rq), '<select name="copy" data-nosearch title="' . tt('wv.copy_hint') . '" style="max-width:230px;margin-right:6px;"><option value="owner">' . tt('wv.copy_owner_opt') . '</option><option value="internal">' . tt('wv.copy_int_opt') . '</option></select>'); $arInt = ar_issued(vh_doc_no($h['vessel'], $h['only_project'] ?? null) . '-INT', $arPid); if ($arInt) { echo '<p class="hint" style="margin:4px 0 10px;">' . tt('wv.int_filed') . ' '; foreach ($arInt as $r) foreach ($r['files'] as $ext => $fid) echo '<a class="btn btn--ghost btn--sm" href="' . url('file', ['id' => $fid]) . '">' . e($r['revision']) . ' ' . strtoupper($ext) . '</a> '; echo '</p>'; } } } ?>
<?php if ($tab === 'invoicing' && $staff && function_exists('iv_vessel_has') && iv_vessel_has() && fin_visible()): ?>
<div class="card"><p class="hint" style="margin-top:0;"><?= tt('iv.vessel_lede') ?></p><?php iv_section('vessel', $id, url('vessel', ['id' => $id, 'tab' => 'invoicing']), (int)($_GET['iv'] ?? 0)); ?></div>
<?php endif; ?>
<?php if ($tab === 'equipment'): ?>
<div class="card">
  <div class="page-head" style="margin-bottom:8px;"><div><h2 style="margin:0;"><?= tt('eq.title') ?></h2><p class="hint"><?= tt('eq.vessel_lede') ?></p></div><?php if ($staff): ?><a class="btn btn--gold btn--sm" href="<?= url('equipment_edit', ['vessel' => $id]) ?>">+ <?= tt('eq.new') ?></a><?php endif; ?></div>
  <?php if (!$eqUnits): ?><div class="empty"><?= tt('eq.none_vessel') ?></div><?php else: ?>
  <div class="table-scroll"><table><thead><tr><th><?= tt('eq.sn') ?></th><th><?= tt('eq.maker') ?></th><th><?= tt('eq.model') ?></th><th><?= tt('eq.warranty') ?></th><th><?= tt('eq.last_service') ?></th><th class="num"><?= tt('eq.records') ?></th><th><?= tt('th.status') ?></th><th></th></tr></thead><tbody>
    <?php foreach ($eqUnits as $e): ?><tr><td class="ref"><a href="<?= url('equipment_view', ['id' => (int)$e['id']]) ?>"><b><?= e($e['serial_no']) ?></b></a></td><td><?= e(trim($e['maker'] . ' ' . ($e['family'] ?? ''))) ?></td><td><?= e($e['model'] ?: '—') ?></td><td class="date"><?= $e['warranty_until'] ? ($e['warranty_until'] >= date('Y-m-d') ? pill('gold', fmt_date($e['warranty_until'])) : e(fmt_date($e['warranty_until']))) : '—' ?></td><td class="date"><?= $e['last_service'] ? e(fmt_date($e['last_service'])) : '—' ?></td><td class="num"><?= (int)$e['n_hist'] ?></td><td><?= $e['retired'] ? pill('mute', t('eq.st_retired')) : pill('green', t('eq.st_active')) ?></td><td class="row-actions"><a class="btn btn--ghost btn--sm" href="<?= url('equipment_view', ['id' => (int)$e['id']]) ?>"><?= tt('fsr.open') ?></a></td></tr><?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($tab === 'documents'): /* R93-005 — every document of the vessel, grouped */ ?>
<div class="card">
  <div class="page-head" style="margin-bottom:8px;"><div><h2 style="margin:0;"><?= tt('vd.title') ?></h2><p class="hint"><?= tt($staff ? 'vd.lede_staff' : 'vd.lede') ?></p></div>
    <form method="get" action="index.php" class="btn-row" style="gap:8px;align-items:flex-end;flex-wrap:wrap;"><input type="hidden" name="p" value="vessel"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tab" value="documents"><?php if ($pid): ?><input type="hidden" name="project" value="<?= $pid ?>"><?php endif; ?>
      <div class="field" style="margin:0;"><label><?= tt('vd.year') ?></label><select name="year" data-nosearch data-js-submit="1"><option value=""><?= tt('vd.all_years') ?></option><?php foreach ($vd['years'] as $y => $n): ?><option value="<?= $y ?>"<?= $vdF['year'] === (int)$y ? ' selected' : '' ?>><?= $y ?> (<?= $n ?>)</option><?php endforeach; ?></select></div>
      <div class="field" style="margin:0;"><label><?= tt('vd.search') ?></label><input name="q" value="<?= e($vdF['q']) ?>" placeholder="<?= tt('vd.search_ph') ?>" style="min-width:220px;"></div>
      <button class="btn btn--sm"><?= tt('btn.apply') ?></button></form></div>
  <?php if ($staff && function_exists('vd_can_edit') && vd_can_edit() && vd_docs_has()): /* R97-431 */ ?>
  <details id="vdoc-new" style="margin:0 0 12px;border:1px dashed #C9A227;border-radius:8px;padding:8px 12px;"<?= isset($_GET['add']) ? ' open' : '' ?>><summary style="cursor:pointer;font-weight:600;">+ <?= tt('vd.add') ?></summary><p class="hint" style="margin:6px 0;"><?= tt('vd.add_hint') ?></p>
    <form method="post" action="<?= url('vessel', ['id' => $id, 'tab' => 'documents']) ?>" enctype="multipart/form-data" data-lock autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="vdoc_add"><input type="hidden" name="vessel_id" value="<?= $id ?>">
      <div class="form-grid" style="display:grid;gap:10px 14px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));">
        <div class="field"><label><?= tt('vd.kind') ?> *</label><select name="kind" required data-nosearch><option value="">—</option><?php foreach (VD_KINDS as $k_): ?><option value="<?= $k_ ?>"><?= tt('vd.k_' . $k_) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label><?= tt('vd.f_title') ?></label><input name="title" maxlength="190" placeholder="<?= tt('vd.f_title_ph') ?>"></div>
        <div class="field"><label><?= tt('vd.f_no') ?></label><input name="doc_no" maxlength="80"></div>
        <div class="field"><label><?= tt('vd.f_file') ?> *</label><input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx"></div>
        <div class="field"><label><?= tt('vd.f_issued') ?></label><input type="date" name="issued_on" max="2100-12-31"></div>
        <div class="field"><label><?= tt('vd.f_expires') ?></label><input type="date" name="expires_on" max="2100-12-31"></div>
        <div class="field"><label><?= tt('vis.label') ?></label><select name="visibility" data-nosearch><option value="internal"><?= tt('vis.internal') ?></option><option value="external"><?= tt('vis.external') ?></option></select></div>
        <div class="field"><label><?= tt('vd.f_note') ?></label><input name="note" maxlength="255"></div>
      </div>
      <div class="btn-row" style="margin-top:8px;"><button class="btn btn--gold btn--sm" type="submit">⤒ <?= tt('vd.add_btn') ?></button></div>
    </form>
  </details>
  <?php endif; ?>
  <div class="chips" style="display:flex;flex-wrap:wrap;gap:6px;margin:4px 0 12px;">
    <a class="pill <?= $vdF['group'] === '' ? 'pill--navy' : 'pill--mute' ?>" href="<?= url('vessel', array_filter(['id' => $id, 'tab' => 'documents', 'project' => $pid, 'q' => $vdF['q'], 'year' => $vdF['year'] ?: null])) ?>"><?= tt('vd.all') ?> <?= $vd['total'] ?></a>
    <?php foreach (VD_GROUPS as $g): if (empty($vd['groups'][$g])) continue; ?><a class="pill <?= $vdF['group'] === $g ? 'pill--navy' : 'pill--mute' ?>" href="<?= url('vessel', array_filter(['id' => $id, 'tab' => 'documents', 'project' => $pid, 'g' => $g, 'q' => $vdF['q'], 'year' => $vdF['year'] ?: null])) ?>"><?= vd_group_icon($g) ?> <?= e(vd_group_label($g)) ?> <?= $vd['groups'][$g] ?></a><?php endforeach; ?>
  </div>
  <?php if (!$vd['items']): ?><div class="empty"><?= tt($staff && function_exists('vd_docs_has') && vd_docs_has() && !$vdTotal ? 'vd.none_add' : 'vd.none') ?></div><?php else:
    $byGroup = []; foreach ($vd['items'] as $it) $byGroup[$it['group']][] = $it;
    foreach (VD_GROUPS as $g): if (empty($byGroup[$g])) continue; $list = $byGroup[$g]; ?>
    <details class="vd-group" open style="margin-bottom:10px;"><summary style="cursor:pointer;font-weight:600;padding:6px 0;"><?= vd_group_icon($g) ?> <?= e(vd_group_label($g)) ?> <span class="count"><?= count($list) ?></span></summary>
    <div class="table-scroll"><table class="tbl">
      <thead><tr><th><?= tt('vd.document') ?></th><th><?= tt('vd.doc_no') ?></th><th><?= tt('vd.kind') ?></th><th><?= tt('vd.project') ?></th><th><?= tt('th.date') ?></th><th><?= tt('th.by') ?></th><?= $staff ? '<th>' . tt('vis.label') . '</th>' : '' ?></tr></thead>
      <tbody><?php foreach ($list as $it): ?>
        <tr><td><a href="<?= e($it['url']) ?>" target="_blank" rel="noopener"><b><?= e($it['title']) ?></b></a><?php if (!empty($it['exp_state'])): ?> <?= pill(['expired' => 'bad', 'soon' => 'gold', 'valid' => 'green'][$it['exp_state']], t('vd.exp_' . $it['exp_state'], ['d' => fmt_date($it['expires'])])) ?><?php endif; ?><?= $it['file'] !== '' && $it['file'] !== $it['title'] ? '<br><span class="hint">' . e($it['file']) . ($it['size'] ? ' · ' . number_format($it['size'] / 1024) . ' KB' : '') . '</span>' : ($it['size'] ? '<br><span class="hint">' . number_format($it['size'] / 1024) . ' KB</span>' : '') ?></td>
          <td class="mono"><?= e($it['doc_no'] ?: '—') ?><?= $it['ctx'] ? ' <a class="hint" href="' . e($it['ctx']) . '" title="' . tt('vd.open_source') . '">↗</a>' : '' ?></td>
          <td><?= e($it['kind']) ?></td><td><?= e($it['project']) ?><?= $it['sub'] !== '' ? '<br><span class="hint">' . e($it['sub']) . '</span>' : '' ?></td>
          <td class="date"><?= e(fmt_date(substr($it['date'], 0, 10))) ?></td><td><?= e($it['by'] ?: '—') ?></td>
          <?php if ($staff): ?><td><span class="vis-tag <?= e($it['visibility']) ?>"><?= tt('vis.' . $it['visibility']) ?></span><?php if (!empty($it['vdoc']) && vd_can_edit()): ?> <form method="post" action="<?= url('vessel', ['id' => $id, 'tab' => 'documents']) ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="vdoc_del"><input type="hidden" name="vessel_id" value="<?= $id ?>"><input type="hidden" name="id" value="<?= (int)$it['vdoc'] ?>"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="<?= tt('vd.del_confirm') ?>" title="<?= tt('btn.delete') ?>">🗑</button></form><?php endif; ?></td><?php endif; ?></tr>
      <?php endforeach; ?></tbody></table></div></details>
  <?php endforeach; endif; ?>
</div>
<?php endif; ?>
<?php if ($staff && function_exists('ism_marine_card')) ism_marine_card(['vessel' => $id]);   // R97-081: marine cyber safety products on this vessel ?>
<?php layout_foot(); ?>
