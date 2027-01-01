<?php
/** One contact: details, vessels, dates, notes.                 GAS-CP-R17-001   ?p=contact&id=ID
 *  R97-467: summary header, one menu for the rarely used buttons, and the blocks of the page in tabs. */
require __DIR__ . '/_layout.php';
$u = require_staff();
$id = (int)($_GET['id'] ?? 0);
$c = ct_load($id);
if (!$c) { http_response_code(404); layout_head(t('err.notfound'), 'contacts'); echo '<h1>' . tt('err.notfound') . '</h1>'; layout_foot(); return; }
$vessels = all('SELECT v.id, v.name, cu.name AS customer FROM vessels v LEFT JOIN customers cu ON cu.id = v.customer_id ORDER BY cu.name, v.name');
$linked = array_column($c['vessels'], 'vessel_id');
$nb = $c['birthday'] ? ct_next(substr($c['birthday'], 5)) : null; $nn = ct_next($c['nameday_md']); $age = ct_age($c['birthday']);
$ctClosed = !empty($c['is_locked']) && function_exists('su_gate');   // R97-410: a private contact opens with the authenticator code
$ctNIv = function_exists('iv_count') ? (int)iv_count('contact', $id) : 0; $ctIv = function_exists('iv_section') && (is_cp_admin() || $ctNIv); $ctCrm = function_exists('crm_can') && crm_can(); $ctGrt = function_exists('grt_has') && grt_has() && is_staff();
$ctTel = fn(string $v): string => '<a href="tel:' . e(preg_replace('/[^+\d]/', '', $v)) . '">' . e($v) . '</a>';
layout_head($ctClosed && !su_open('ctp') ? t('ct.lock_label') : $c['full_name'], 'contacts');
if ($ctClosed) { if (!su_gate('ctp', 'contact:' . $id)) { layout_foot(); return; } echo su_bar('ctp'); }
?>
<p class="eyebrow"><a href="<?= url('contacts') ?>"><?= tt('ct.title') ?></a><?= $c['customer_name'] ? ' › ' . e($c['customer_name']) : '' ?></p>
<div class="page-head pt-head">
  <div style="display:flex;align-items:center;gap:14px;">
    <span class="ava ava--txt" style="width:56px;height:56px;font-size:20px;"><?= e(initials($c['full_name'])) ?></span>
    <div><h1 style="margin:0;"><?= e($c['full_name']) ?> <?= $c['is_active'] ? '' : pill('mute', t('ct.inactive')) ?><?= !empty($c['is_locked']) ? ' ' . pill('navy', '🔒 ' . t('ct.lock_pill')) : '' ?><?= function_exists('kym_brand_pills') ? kym_brand_pills($c) : '' ?><?= ($c['origin'] ?? '') === 'kyma_website' ? ' ' . pill('mute', t('kym.origin')) : '' ?></h1>
      <p class="lede" style="margin:4px 0 0;"><?= e(implode(' · ', array_filter([$c['position'], $c['company_name'] ?: $c['customer_name']]))) ?> <?= ct_cat_pill($c['category']) ?><?= $c['email'] ? ' · <a href="mailto:' . e($c['email']) . '">' . e($c['email']) . '</a>' : '' ?><?= $c['mobile'] ? ' · ' . $ctTel($c['mobile']) : ($c['phone'] ? ' · ' . $ctTel($c['phone']) : '') ?></p><?php if (!empty($c['is_locked'])): ?><p class="hint" style="margin:4px 0 0;"><?= tt('ct.lock_hint') ?><?= !empty($c['locked_at']) ? ' ' . e(t('ct.lock_set', ['n' => (string)($c['locked_by_name'] ?? ''), 'd' => fmt_datetime((string)$c['locked_at'])])) : '' ?></p><?php endif; ?></div>
  </div>
  <div class="btn-row">
    <a class="btn btn--gold" href="<?= url('contact_edit', ['id' => $id]) ?>">✎ <?= tt('btn.edit') ?></a>
    <?php if ($ctCrm): ?><a class="btn btn--ghost" href="<?= url('crm', ['new_contact' => $id]) ?>#crm-new">🎯 <?= tt('crm.opp_new') ?></a><?php endif; ?>
    <?php ob_start(); ?>
    <?php if (function_exists('ct_lock_has') && ct_lock_has() && ct_lock_sees()): /* R97-409 */ ?><form method="post" action="<?= url('contact', ['id' => $id]) ?>" style="display:inline;" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="ct_lock"><input type="hidden" name="id" value="<?= $id ?>"><?php if (empty($c['is_locked'])): ?><input type="hidden" name="on" value="1"><button class="btn btn--ghost" type="submit" title="<?= tt('ct.lock_hint') ?>">🔒 <?= tt('ct.lock_btn') ?></button><?php else: ?><button class="btn btn--ghost" type="submit">🔓 <?= tt('ct.unlock_btn') ?></button><?php endif; ?></form><?php endif; ?>
    <?php if ($ctCrm): ?><?php if (!empty($c['company_id'])): ?><a class="btn btn--ghost" href="<?= url('crm_account', ['id' => (int)$c['company_id']]) ?>">🏛 <?= tt('crm.account_btn') ?></a><?php endif; ?><?php if (function_exists('crm_gdpr_has') && crm_gdpr_has() && crm_manage()): /* R97-407 */ ?><a class="btn btn--ghost" href="<?= url('crm', ['tab' => 'privacy', 'person' => $id]) ?>#gd-one">🔒 <?= tt('crm.tab_privacy') ?></a><?php endif; ?><?php endif; ?>
    <?php if (is_cp_admin()): ?><form method="post" action="<?= url('contact', ['id' => $id]) ?>" data-confirm="<?= e(t('ct.delete_confirm', ['name' => $c['full_name']])) ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-ok="<?= tt('btn.delete') ?>" data-confirm-cancel="<?= tt('btn.cancel') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="ct_delete"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn--ghost btn--danger-ghost" type="submit"><?= tt('btn.delete') ?></button></form><?php endif; ?>
    <?php $ctMore = trim(ob_get_clean()); if ($ctMore !== ''): ?><details class="pt-more"><summary class="btn btn--ghost"><?= tt('pt.more') ?> ▾</summary><div class="pt-more-pop"><?= $ctMore ?></div></details><?php endif; ?>
  </div>
</div>

<?php $orgs = function_exists('ct_companies') ? ct_companies((int)$c['id']) : [];
$ctEmpty = (int)!$c['customer_name'] + (int)!($orgs || $c['company_name']) + (int)!$c['position'] + (int)!($c['email'] || !empty($c['points']['email'])) + (int)!($c['mobile'] || !empty($c['points']['mobile'])) + (int)!($c['phone'] || !empty($c['points']['phone'])) + (int)!$c['user_name'];
$ctTabs = ['overview' => [t('pt.overview'), null], 'notes' => [t('ct.notes'), count($c['notes'])], 'vessels' => [t('nav.vessels'), count($c['vessels'])]];
if ($ctIv) $ctTabs['invoicing'] = [t('iv.title'), $ctNIv];
if (co_has() || $ctGrt) $ctTabs['wishes'] = [t('pt.wishes'), null];
if ($ctCrm) $ctTabs['activities'] = [t('crm.tab_acts'), null]; ?>
<nav class="tabs pt-tabs" data-pt="contact-<?= $id ?>" data-pt-default="<?= isset($_GET['iv']) && $ctIv ? 'invoicing' : '' ?>" aria-label="<?= tt('pt.tabs_label') ?>">
  <?php foreach ($ctTabs as $k_ => $t_): ?><a href="#pt-<?= $k_ ?>" data-pt-tab="<?= $k_ ?>"<?= $k_ === 'overview' ? ' class="is-on"' : '' ?>><?= e($t_[0]) ?><?= $t_[1] !== null ? ' <span class="n">' . (int)$t_[1] . '</span>' : '' ?></a><?php endforeach; ?>
</nav>

<section class="pt-panel" id="pt-overview" data-pt-panel="overview">
<div class="cols ct-cols">
<div>
  <div class="card">
    <div class="pt-card-head"><h2><?= tt('ct.details') ?></h2><?php if ($ctEmpty): ?><button type="button" class="linkbtn" data-empty-toggle="ct-facts" data-show="<?= e(t('pt.show_empty', ['n' => $ctEmpty])) ?>" data-hide="<?= tt('pt.hide_empty') ?>"><?= e(t('pt.show_empty', ['n' => $ctEmpty])) ?></button><?php endif; ?></div>
    <div class="oa-facts ct-facts pt-facts pt-hide-empty" id="ct-facts">
      <div<?= $c['customer_name'] ? '' : ' data-empty' ?>><span><?= tt('rp.customer') ?></span><b><?= e($c['customer_name'] ?: '—') ?></b></div>
      <div<?= ($orgs || $c['company_name']) ? '' : ' data-empty' ?>><span><?= tt('co.one') ?></span><b><?php if ($orgs): foreach ($orgs as $i => $o): ?><?= $i ? '<br>' : '' ?><a href="<?= url('companies', ['edit' => (int)$o['id']]) ?>"><?= e($o['name']) ?></a> <?= co_role_pills($o) ?><?= $o['position'] && $o['position'] !== $c['position'] ? ' <span class="hint">' . e($o['position']) . '</span>' : '' ?><?php endforeach; else: ?><?= $c['company_name'] ? e($c['company_name']) . ' ' . ($c['company_kind'] ? co_kind_pill($c['company_kind']) : '') : '—' ?><?php endif; ?></b></div>
      <div<?= $c['position'] ? '' : ' data-empty' ?>><span><?= tt('ct.position') ?></span><b><?= e($c['position'] ?: '—') ?></b></div>
      <div><span><?= tt('ct.category') ?></span><b><?= ct_cat_pill($c['category']) ?></b></div>
      <div<?= ($c['email'] || !empty($c['points']['email'])) ? '' : ' data-empty' ?>><span><?= tt('au.email') ?></span><b><?= $c['email'] ? '<a href="mailto:' . e($c['email']) . '">' . e($c['email']) . '</a>' : '—' ?><?php foreach (function_exists('ctp_lines') ? ctp_lines($c['points']['email'] ?? []) : [] as $pv_): /* R97-463 */ ?><br><?= '<a href="mailto:' . e($pv_['value']) . '">' . e($pv_['value']) . '</a>' ?><?= $pv_['label'] !== '' ? ' <span style="display:inline;font-weight:400;font-size:.85em;color:#6b7280;">' . e($pv_['label']) . '</span>' : '' ?><?php foreach ($pv_['marks'] as $pm_): ?> <?= pill('gold', $pm_) ?><?php endforeach; ?><?php endforeach; ?></b></div>
      <div<?= ($c['mobile'] || !empty($c['points']['mobile'])) ? '' : ' data-empty' ?>><span><?= tt('ct.mobile') ?></span><b><?= $c['mobile'] ? '<a href="tel:' . e(preg_replace('/[^+\d]/', '', $c['mobile'])) . '">' . e($c['mobile']) . '</a>' : '—' ?><?php foreach (function_exists('ctp_lines') ? ctp_lines($c['points']['mobile'] ?? []) : [] as $pv_): /* R97-463 */ ?><br><?= '<a href="tel:' . e(preg_replace('/[^+\d]/', '', $pv_['value'])) . '">' . e($pv_['value']) . '</a>' ?><?= $pv_['label'] !== '' ? ' <span style="display:inline;font-weight:400;font-size:.85em;color:#6b7280;">' . e($pv_['label']) . '</span>' : '' ?><?php foreach ($pv_['marks'] as $pm_): ?> <?= pill('gold', $pm_) ?><?php endforeach; ?><?php endforeach; ?></b></div>
      <div<?= ($c['phone'] || !empty($c['points']['phone'])) ? '' : ' data-empty' ?>><span><?= tt('ct.phone') ?></span><b><?= $c['phone'] ? '<a href="tel:' . e(preg_replace('/[^+\d]/', '', $c['phone'])) . '">' . e($c['phone']) . '</a>' : '—' ?><?php foreach (function_exists('ctp_lines') ? ctp_lines($c['points']['phone'] ?? []) : [] as $pv_): /* R97-463 */ ?><br><?= '<a href="tel:' . e(preg_replace('/[^+\d]/', '', $pv_['value'])) . '">' . e($pv_['value']) . '</a>' ?><?= $pv_['label'] !== '' ? ' <span style="display:inline;font-weight:400;font-size:.85em;color:#6b7280;">' . e($pv_['label']) . '</span>' : '' ?><?php foreach ($pv_['marks'] as $pm_): ?> <?= pill('gold', $pm_) ?><?php endforeach; ?><?php endforeach; ?></b></div>
      <div<?= $c['user_name'] ? '' : ' data-empty' ?>><span><?= tt('ct.portal_account') ?></span><b><?= $c['user_name'] ? e($c['user_name']) . ' <span class="hint">' . e($c['user_email']) . '</span>' : '—' ?></b></div>
      <?php if (!empty($c['company_id']) && function_exists('iv_count') && ($nIv = iv_count('company', (int)$c['company_id']))): ?><div><span><?= tt('iv.title') ?></span><b><a href="<?= url('companies', ['edit' => $c['company_id']]) ?>#invoicing"><?= e(t('iv.of_company', ['n' => $nIv, 'c' => $c['company_name']])) ?></a></b></div><?php endif; ?>
    </div>
    <?php if ($c['interests']): ?><h3 class="ed-h" style="margin-top:18px;"><?= tt('ct.interests') ?></h3><p class="ct-text"><?= rt_html($c['interests']) ?></p><?php endif; ?>
  </div>
</div>
<div>
  <div class="card card--flat">
    <?php if (function_exists('spc_for_contact') && ($spcs = spc_for_contact($id))): ?><h3 class="ed-h"><?= tt('spc.on_contact') ?> <span class="hint"><?= count($spcs) ?></span></h3>
    <ul class="eq-ct"><?php foreach ($spcs as $x): ?><li><a href="<?= url('subproject', ['id' => (int)$x['id'], 'tab' => 'contacts']) ?>"><b><?= e(trim(($x['project_code'] ?: $x['project_name']) . ' › ' . $x['code'] . ' ' . $x['name'])) ?></b></a><?= $x['role'] ? ' · ' . e($x['role']) : '' ?></li><?php endforeach; ?></ul><?php endif; ?>
    <h3 class="ed-h"><?= tt('ct.dates') ?></h3>
    <div class="ct-dates">
      <div><span>🎂 <?= tt('ct.birthday') ?></span><b><?= e(ct_fmt_birthday($c['birthday'])) ?><?= $age !== null ? ' <span class="hint">(' . e(t('ct.age', ['n' => $age])) . ')</span>' : '' ?></b><?= $nb ? '<em>' . ($nb['days'] === 0 ? tt('dash.today') . '!' : e(t('ct.in_days', ['n' => $nb['days']]))) . '</em>' : '' ?></div>
      <div><span>🎉 <?= tt('ct.nameday') ?></span><b><?= e(ct_fmt_md($c['nameday_md'])) ?></b><?= $nn ? '<em>' . ($nn['days'] === 0 ? tt('dash.today') . '!' : e(t('ct.in_days', ['n' => $nn['days']]))) . '</em>' : '' ?></div>
    </div>
  </div>
  <div class="card">
    <div class="pt-card-head"><h2><?= tt('pt.latest_note') ?></h2><?php if ($c['notes']): ?><a class="linkbtn" href="#pt-notes" data-pt-go="notes"><?= e(t('pt.all_notes', ['n' => count($c['notes'])])) ?></a><?php endif; ?></div>
    <?php if (!$c['notes']): ?><div class="empty"><?= tt('ct.no_notes') ?></div><?php else: $n = $c['notes'][0]; ?>
    <div class="msg"><div class="who"><?= avatar_html((int)$n['author_id'], (string)($n['author'] ?: '?'), 24, 'ava--inline') ?> <b><?= e($n['author'] ?: '—') ?></b> <span class="hint"><?= e(fmt_datetime($n['created_at'])) ?></span></div><div class="body pt-clip"><?= mt_html($n['body']) ?></div></div>
    <?php endif; ?>
    <p style="margin:12px 0 0;"><a class="btn btn--ghost btn--sm" href="#pt-notes" data-pt-go="notes" data-pt-focus="ct-note-body">+ <?= tt('ct.add_note') ?></a></p>
  </div>
</div>
</div>
</section>

<section class="pt-panel" id="pt-notes" data-pt-panel="notes">
  <div class="card">
    <h2><?= tt('ct.notes') ?> <span class="hint" style="display:inline;margin-left:6px;"><?= count($c['notes']) ?></span></h2>
    <form method="post" action="<?= url('contact', ['id' => $id]) ?>" data-lock>
      <?= csrf_field() ?><input type="hidden" name="action" value="ct_note"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="field"><textarea data-mt id="ct-note-body" name="body" rows="3" required placeholder="<?= tt('ct.note_ph') ?>"></textarea></div>
      <button class="btn btn--gold btn--sm" type="submit"><?= tt('ct.add_note') ?></button>
    </form>
    <?php if (!$c['notes']): ?><div class="empty" style="margin-top:12px;"><?= tt('ct.no_notes') ?></div><?php else: ?>
    <div class="ct-notes">
      <?php foreach ($c['notes'] as $n): ?>
      <div class="msg">
        <div class="who"><?= avatar_html((int)$n['author_id'], (string)($n['author'] ?: '?'), 24, 'ava--inline') ?> <b><?= e($n['author'] ?: '—') ?></b> <span class="hint"><?= e(fmt_datetime($n['created_at'])) ?></span>
          <?php if ((int)$n['author_id'] === (int)$u['id'] || is_cp_admin()): ?><form method="post" action="<?= url('contact', ['id' => $id]) ?>" style="display:inline;margin-left:auto;" data-confirm="<?= tt('ct.note_delete_confirm') ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-ok="<?= tt('btn.delete') ?>" data-confirm-cancel="<?= tt('btn.cancel') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="ct_note_delete"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="note_id" value="<?= (int)$n['id'] ?>"><button class="linkbtn linkbtn--danger" type="submit">✕</button></form><?php endif; ?></div>
        <div class="body"><?= mt_html($n['body']) ?></div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<section class="pt-panel" id="pt-vessels" data-pt-panel="vessels">
  <div class="card">
    <div class="page-head" style="margin-bottom:8px;"><h2 style="margin:0;"><?= tt('nav.vessels') ?> <span class="hint" style="display:inline;margin-left:6px;"><?= count($c['vessels']) ?></span></h2></div>
    <?php if (!$c['vessels']): ?><div class="empty"><?= tt('ct.no_vessel') ?></div><?php else: ?>
    <div class="table-scroll"><table>
      <thead><tr><th><?= tt('v.one') ?></th><th><?= tt('rp.customer') ?></th><th><?= tt('ct.role_on_vessel') ?></th><th></th></tr></thead>
      <tbody><?php foreach ($c['vessels'] as $v): ?>
        <tr><td><a href="<?= url('vessel', ['id' => $v['vessel_id']]) ?>"><b><?= e($v['name']) ?></b></a> <?= $v['is_primary'] ? pill('gold', t('ct.primary')) : '' ?></td><td><?= e($v['customer_name'] ?: '—') ?></td><td><?= e($v['role'] ?: '—') ?></td>
          <td class="row-actions"><form method="post" action="<?= url('contact', ['id' => $id]) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="ct_vessel_unlink"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="vessel_id" value="<?= (int)$v['vessel_id'] ?>"><button class="btn btn--ghost btn--sm" type="submit"><?= tt('ct.unlink') ?></button></form></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
    <form method="post" action="<?= url('contact', ['id' => $id]) ?>" class="fltbar" style="grid-template-columns: 2fr 1.4fr auto; margin-top:12px;">
      <?= csrf_field() ?><input type="hidden" name="action" value="ct_vessel_link"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="field"><label for="vessel_id"><?= tt('ct.add_vessel') ?></label><select id="vessel_id" name="vessel_id" required><option value=""><?= tt('tk.choose') ?></option><?php foreach ($vessels as $v): if (in_array((int)$v['id'], $linked, true)) continue; ?><option value="<?= $v['id'] ?>"><?= e($v['name'] . ($v['customer'] ? ' · ' . $v['customer'] : '')) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="role"><?= tt('ct.role_on_vessel') ?></label><input id="role" name="role" maxlength="80" placeholder="<?= tt('ct.role_ph') ?>"></div>
      <div class="fltbar-actions"><button class="btn btn--ghost" type="submit">+ <?= tt('ct.link') ?></button></div>
    </form>
  </div>
</section>

<?php if ($ctIv): ?><section class="pt-panel" id="pt-invoicing" data-pt-panel="invoicing">
  <?php iv_section('contact', $id, url('contact', ['id' => $id]), (int)($_GET['iv'] ?? 0)); ?>
</section><?php endif; ?>

<?php if (co_has() || $ctGrt): ?><section class="pt-panel" id="pt-wishes" data-pt-panel="wishes">
  <div class="card">
    <h2><?= tt('pt.wishes') ?></h2>
    <?php if (co_has()): ?><div class="oa-facts ct-facts pt-facts">
      <div><span><?= tt('ct.channels') ?></span><b><?= ct_set_pills($c['channels'] ?? null, ct_channels(), 'mute') ?></b></div>
      <div><span><?= tt('ct.subscriptions') ?></span><b><?= ct_set_pills($c['subscriptions'] ?? null, ct_subscriptions(), 'green') ?></b></div>
    </div><?php endif; ?>
    <?php if ($ctGrt): /* R97-399: one press when the person asks not to be written to; who and when stays on the contact */ ?>
    <?php if (!empty($c['no_greet'])): ?><p style="margin-top:12px;"><?= pill('mute', t('grt.no_greet')) ?> <span class="hint" style="display:inline;"><?= !empty($c['no_greet_at']) ? e(t('grt.ng_set', ['n' => (string)($c['no_greet_by_name'] ?? ''), 'd' => fmt_datetime((string)$c['no_greet_at'])])) . (!empty($c['no_greet_why']) ? ' · ' . e((string)$c['no_greet_why']) : '') : '' ?></span></p>
    <?php else: ?><form method="post" action="<?= url('contact', ['id' => $id]) ?>" style="margin-top:12px;" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="grt_no_greet"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn--sm" type="submit"><?= tt('grt.ng_btn') ?></button> <span class="hint" style="display:inline;"><?= tt('grt.ng_hint') ?></span></form><?php endif; ?>
    <?php endif; ?>
  </div>
</section><?php endif; ?>

<?php if ($ctCrm): ?><section class="pt-panel" id="pt-activities" data-pt-panel="activities">
<?php $crmHist = ['contact' => $id]; require __DIR__ . '/_crm_hist.php'; $crmCtx = ['contact' => $id]; $crmBack = ['contact', $id]; $crmLinks = ['contact_id' => $id, 'company_id' => (int)($c['company_id'] ?? 0)]; $crmPeople = []; require __DIR__ . '/_crm_card.php';   // R97-403: activities with this person ?>
</section><?php endif; ?>
<?php layout_foot(); ?>
