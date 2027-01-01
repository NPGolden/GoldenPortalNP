<?php
/** Companies master list (owners, management, yards, class, suppliers…) — administrators edit, staff read.   GAS-CP-R17-002
 *   ?p=companies[&edit=ID][&q=&kind=]
 *  R97-467: the list takes the whole width; an organisation opens on its own page with a summary header and tabs (details, contacts, vessels, invoicing details). */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!co_has()) { layout_head(t('co.title'), 'contacts'); echo '<h1>' . tt('co.title') . '</h1><div class="flash flash--warn">' . tt('co.need_r17b') . '</div>'; layout_foot(); return; }
$admin = ct_manage();   // R75-005
$q = trim((string)($_GET['q'] ?? '')); $fk = (string)($_GET['kind'] ?? ''); $editId = (int)($_GET['edit'] ?? 0); $kb = function_exists('kym_has') && kym_has(); $fb = $kb && in_array($_GET['brand'] ?? '', ['golden', 'kyma'], true) ? (string)$_GET['brand'] : '';   // R97-050: brand filter
$edit = $editId ? co_load($editId) : null;
$coOpen = $admin && isset($_GET['edit']) && ($edit || !$editId);   // R97-467: one organisation (or a new one) on its own page
$w = []; $b = [];
if ($q !== '') { $l = '%' . $q . '%'; $w[] = '(co.name LIKE ? OR co.country LIKE ? OR co.city LIKE ? OR c.name LIKE ?)'; array_push($b, $l, $l, $l, $l); }
if ($fk === 'is_supplier' && function_exists('sup_flag_has') && sup_flag_has()) $w[] = 'co.is_supplier = 1'; elseif ($fk === 'customer' && co_roles_has()) $w[] = "FIND_IN_SET('customer', co.roles)"; elseif ($fk !== '' && isset(co_kinds()[$fk])) { if (co_roles_has()) { $w[] = '(co.kind = ? OR FIND_IN_SET(?, co.roles))'; $b[] = $fk; $b[] = $fk; } else { $w[] = 'co.kind = ?'; $b[] = $fk; } }   // R84-003 / R85-002 roles
if ($fb !== '') { $w[] = 'FIND_IN_SET(?, co.brands)'; $b[] = $fb; }
$rows = $coOpen ? [] : all('SELECT co.*, c.name AS customer_name, (SELECT COUNT(*) FROM contacts ct WHERE ct.company_id = co.id' . ct_lock_sql('ct') . ') AS n_contacts FROM companies co LEFT JOIN customers c ON c.id = co.customer_id ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY co.is_active DESC, co.name', $b);
$customers = all('SELECT id, name FROM customers WHERE is_active = 1 ORDER BY name');
$sel = fn($a, $b) => (string)$a === (string)$b ? ' selected' : '';
$v = fn(string $k, $d = '') => e((string)($edit[$k] ?? $d));
if ($coOpen && $edit) {
    $coVessels = function_exists('vm_orgs_has') && vm_orgs_has() ? all('SELECT vc.role, v.id, v.name, v.imo FROM vessel_companies vc JOIN vessels v ON v.id = vc.vessel_id WHERE vc.company_id = ? AND v.is_active = 1 ORDER BY v.name', [(int)$edit['id']]) : [];
    $coOwn = function_exists('vm_orgs_has') && vm_orgs_has() && $edit['customer_id'] ? all('SELECT id, name, imo FROM vessels WHERE customer_id = ? AND is_active = 1 ORDER BY name', [(int)$edit['customer_id']]) : [];
    $coPeople = all('SELECT ct.id, ct.full_name, ct.position, ct.email, ct.mobile, ct.phone, ct.is_active' . (ct_lock_has() ? ', ct.is_locked' : '') . ' FROM contacts ct WHERE ct.company_id = ?' . ct_lock_sql('ct') . ' ORDER BY ct.is_active DESC, ct.full_name', [(int)$edit['id']]);
    $coNIv = function_exists('iv_count') ? (int)iv_count('company', (int)$edit['id']) : 0; $coIv = function_exists('iv_section');
    $coSelf = url('companies', array_filter(['edit' => $edit['id'], 'q' => $q, 'kind' => $fk]));
}
layout_head($coOpen && $edit ? $edit['name'] : t('co.title'), 'contacts');
?>
<?php if (!$coOpen): ?>
<p class="eyebrow"><a href="<?= url('contacts') ?>"><?= tt('ct.title') ?></a></p>
<div class="page-head">
  <div><h1><?= tt('co.title') ?></h1><p class="lede"><?= tt('co.lede') ?></p></div>
  <?php if ($admin): ?><div class="btn-row"><?php if (function_exists('yd_can') && yd_can()): ?><a class="btn btn--ghost" href="<?= url('companies_yards') ?>">⚓ <?= tt('yd.title') ?></a><?php endif; ?><a class="btn btn--ghost" href="<?= url('settings', ['tab' => 'import']) ?>#companies">⤒ <?= tt('im.title') ?></a><?php if (export_people_can()): ?><a class="btn btn--ghost" href="<?= url('companies_export', array_filter(['q' => $q, 'kind' => $fk, 'brand' => $fb])) ?>">⤓ <?= tt('ct.export') ?></a><?php endif; ?><a class="btn btn--gold" href="<?= url('companies', ['edit' => 0]) ?>#form">+ <?= tt('co.new') ?></a></div><?php endif; ?>
</div>

<div class="card">
    <form method="get" action="index.php" class="fltbar" style="grid-template-columns: 2fr 1fr auto;">
      <input type="hidden" name="p" value="companies">
      <div class="field"><label for="q"><?= tt('pr.search') ?></label><input id="q" name="q" value="<?= e($q) ?>"></div>
      <div class="field"><label for="kind"><?= tt('co.kind') ?></label><select id="kind" name="kind"><option value=""><?= tt('flt.any') ?></option><?php foreach (co_kinds() as $k => $lab): ?><option value="<?= $k ?>"<?= $sel($k, $fk) ?>><?= e($lab) ?></option><?php endforeach; ?><?php if (co_roles_has()): ?><option value="customer"<?= $fk === 'customer' ? ' selected' : '' ?>>★ <?= tt('co.role_customer') ?></option><?php endif; ?><?php if (function_exists('sup_flag_has') && sup_flag_has()): ?><option value="is_supplier"<?= $fk === 'is_supplier' ? ' selected' : '' ?>>★ <?= tt('co.suppliers_all') ?></option><?php endif; ?></select></div>
      <?php if ($kb): ?><div class="field"><label for="brand"><?= tt('kym.brand') ?></label><select id="brand" name="brand"><option value=""><?= tt('flt.any') ?></option><?php foreach (KYM_SITES as $bk => $bl): ?><option value="<?= $bk ?>"<?= $sel($bk, $fb) ?>><?= e($bl) ?></option><?php endforeach; ?></select></div><?php endif; ?>
      <div class="fltbar-actions"><button class="btn" type="submit"><?= tt('btn.apply') ?></button><a class="btn btn--ghost" href="<?= url('companies', ['reset' => 1, 'reset' => 1]) ?>"><?= tt('btn.clear') ?></a></div>
    </form>
</div>
  <div class="card">
    <h2><?= tt('co.list') ?> <span class="hint" style="display:inline;margin-left:8px;"><?= count($rows) ?></span></h2>
    <?php if (!$rows): ?><div class="empty"><?= tt('co.none') ?></div><?php else: ?>
    <div class="table-scroll"><table>
      <thead><tr><th><?= tt('co.one') ?></th><th><?= tt('co.kind') ?></th><th><?= tt('rp.customer') ?></th><th><?= tt('co.place') ?></th><th><?= tt('ct.reach') ?></th><th class="num"><?= tt('ct.title') ?></th><?php if ($admin): ?><th></th><?php endif; ?></tr></thead>
      <tbody><?php [$pageRows, $pager] = page_list($rows, 'companies', ['q' => $q, 'kind' => $fk]); foreach ($pageRows as $r): ?>
        <tr<?= $r['is_active'] ? '' : ' class="is-retired"' ?>>
          <td><a href="<?= url('contacts', ['company' => $r['id'], 'status' => 'all']) ?>"><b><?= e($r['name']) ?></b></a><?php if (function_exists('crm_can') && crm_can()): ?> <a class="hint" href="<?= url('crm_account', ['id' => (int)$r['id']]) ?>" title="<?= tt('crm.account_btn') ?>">🏛</a><?php endif; ?><?= $r['website'] ? '<br><a class="hint" href="' . e(preg_match('#^https?://#', $r['website']) ? $r['website'] : 'https://' . $r['website']) . '" target="_blank" rel="noopener">' . e($r['website']) . '</a>' : '' ?></td>
          <td><?= co_role_pills($r) ?><?= $kb ? kym_brand_pills($r) : '' ?></td>
          <td><?= $r['customer_name'] ? e($r['customer_name']) : '<span class="hint">—</span>' ?></td>
          <td><?= e(implode(', ', array_filter([$r['city'], $r['country']]))) ?: '<span class="hint">—</span>' ?></td>
          <td class="ct-reach"><?= $r['email'] ? '<a href="mailto:' . e($r['email']) . '">' . e($r['email']) . '</a><br>' : '' ?><?= e($r['phone'] ?? '') ?></td>
          <td class="num"><?= (int)$r['n_contacts'] ?></td>
          <?php if ($admin): ?><td class="row-actions"><a class="btn btn--ghost btn--sm" href="<?= url('companies', ['edit' => $r['id'], 'q' => $q, 'kind' => $fk]) ?>#form"><?= tt('btn.edit') ?></a>
            <?php if (!(int)$r['n_contacts']): ?><form method="post" action="<?= url('companies') ?>" data-confirm="<?= e(t('co.delete_confirm', ['name' => $r['name']])) ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-ok="<?= tt('btn.delete') ?>" data-confirm-cancel="<?= tt('btn.cancel') ?>" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="co_delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit"><?= tt('btn.delete') ?></button></form><?php endif; ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?= $pager ?? '' ?>
    <?php endif; ?>
  </div>
<?php else: ?>
<p class="eyebrow"><a href="<?= url('contacts') ?>"><?= tt('ct.title') ?></a> › <a href="<?= url('companies', array_filter(['q' => $q, 'kind' => $fk])) ?>"><?= tt('co.title') ?></a></p>
<div class="page-head pt-head">
  <div style="display:flex;align-items:center;gap:14px;">
    <span class="ava ava--txt" style="width:56px;height:56px;font-size:20px;">🏢</span>
    <div><h1 style="margin:0;"><?= $edit ? e($edit['name']) : tt('co.new') ?><?php if ($edit): ?> <?= $edit['is_active'] ? '' : pill('mute', t('ct.inactive')) ?> <?= co_role_pills($edit) ?><?= $kb ? kym_brand_pills($edit) : '' ?><?php endif; ?></h1>
      <?php if ($edit): ?><p class="lede" style="margin:4px 0 0;"><?= e(implode(' · ', array_filter([$edit['customer_name'] ?? '', implode(', ', array_filter([$edit['city'], $edit['country']]))]))) ?><?= $edit['email'] ? ' · <a href="mailto:' . e($edit['email']) . '">' . e($edit['email']) . '</a>' : '' ?><?= $edit['phone'] ? ' · <a href="tel:' . e(preg_replace('/[^+\d]/', '', (string)$edit['phone'])) . '">' . e($edit['phone']) . '</a>' : '' ?><?= $edit['website'] ? ' · <a href="' . e(preg_match('#^https?://#', $edit['website']) ? $edit['website'] : 'https://' . $edit['website']) . '" target="_blank" rel="noopener">' . e($edit['website']) . '</a>' : '' ?></p><?php endif; ?></div>
  </div>
  <div class="btn-row">
    <?php if ($edit && function_exists('crm_can') && crm_can()): ?><a class="btn btn--ghost" href="<?= url('crm_account', ['id' => (int)$edit['id']]) ?>">🏛 <?= tt('crm.account_btn') ?></a><?php endif; ?>
    <a class="btn btn--ghost" href="<?= url('companies', array_filter(['q' => $q, 'kind' => $fk])) ?>">‹ <?= tt('pt.back_list') ?></a>
  </div>
</div>
<?php if ($edit): $coTabs = ['details' => [t('ct.details'), null], 'people' => [t('ct.title'), count($coPeople)], 'vessels' => [t('nav.vessels'), count($coVessels) + count($coOwn)]]; if ($coIv) $coTabs['invoicing'] = [t('iv.title'), $coNIv]; ?>
<nav class="tabs pt-tabs" data-pt="company-<?= (int)$edit['id'] ?>" data-pt-default="<?= isset($_GET['iv']) && $coIv ? 'invoicing' : (isset($_GET['page']) ? 'people' : '') ?>" aria-label="<?= tt('pt.tabs_label') ?>">
  <?php foreach ($coTabs as $k_ => $t_): ?><a href="#pt-<?= $k_ ?>" data-pt-tab="<?= $k_ ?>"<?= $k_ === 'details' ? ' class="is-on"' : '' ?>><?= e($t_[0]) ?><?= $t_[1] !== null ? ' <span class="n">' . (int)$t_[1] . '</span>' : '' ?></a><?php endforeach; ?>
</nav>
<?php endif; ?>

<section class="pt-panel" id="pt-details" data-pt-panel="details">
  <div class="card pt-form" id="form">
    <h2><?= $edit ? tt('ct.details') : tt('co.new') ?></h2>
    <form method="post" action="<?= url('companies') ?>" data-lock>
      <?= csrf_field() ?><input type="hidden" name="action" value="co_save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="field"><label for="name"><?= tt('co.one') ?> *</label><input id="name" name="name" required maxlength="160" value="<?= $v('name') ?>"></div>
      <?php if ($kb): $curBr = $edit ? kym_brands($edit) : ['golden']; ?><div class="field"><label><?= tt('kym.brands') ?></label><input type="hidden" name="brands_form" value="1"><div style="display:flex;flex-wrap:wrap;gap:4px 16px;"><?php foreach (KYM_SITES as $bk => $bl): ?><label class="chk" style="margin:0;"><input type="checkbox" name="brands[]" value="<?= $bk ?>"<?= in_array($bk, $curBr, true) ? ' checked' : '' ?>> <?= e($bl) ?></label><?php endforeach; ?></div></div><?php endif; ?>
      <div class="grid grid-2">
        <?php if (co_roles_has()): $cur = $edit ? co_roles($edit) : (isset($_GET['role']) ? [(string)$_GET['role']] : []); ?><div class="field field--full"><label><?= tt('co.roles') ?></label><div style="display:flex; flex-wrap:wrap; gap:4px 14px;"><?php foreach (co_role_list() as $k => $lab): ?><label class="chk" style="margin:0;"><input type="checkbox" name="roles[]" value="<?= $k ?>"<?= in_array($k, $cur, true) ? ' checked' : '' ?>> <?= $k === 'customer' ? '★ ' : '' ?><?= e($lab) ?></label><?php endforeach; ?></div><p class="hint" style="margin:4px 0 0;"><?= tt('co.roles_hint') ?></p></div>
        <?php else: ?>        <div class="field"><label for="kind_f"><?= tt('co.kind') ?></label><select id="kind_f" name="kind"><?php foreach (co_kinds() as $k => $lab): ?><option value="<?= $k ?>"<?= $sel($k, $edit['kind'] ?? 'other') ?>><?= e($lab) ?></option><?php endforeach; ?></select></div><?php endif; ?>
        <div class="field"><label for="customer_id"><?= tt('rp.customer') ?></label><select id="customer_id" name="customer_id"><option value=""><?= tt('ct.no_customer') ?></option><?php foreach ($customers as $c): ?><option value="<?= $c['id'] ?>"<?= $sel($c['id'], $edit['customer_id'] ?? 0) ?>><?= e($c['name']) ?></option><?php endforeach; ?></select><p class="hint"><?= tt('co.customer_hint') ?> <a href="<?= url('admin_customers') ?>"><?= tt('cu.manage') ?> ›</a></p></div>
        <?php if (co_roles_has()): ?><div class="field"><label for="vat_no"><?= tt('sup.vat') ?></label><input id="vat_no" name="vat_no" maxlength="40" value="<?= $v('vat_no') ?>"></div>
        <div class="field"><label for="erp_code"><?= tt('co.erp_cust') ?></label><input id="erp_code" name="erp_code" maxlength="40" value="<?= $v('erp_code') ?>" style="font-family:var(--mono);"><p class="hint"><?= tt('co.erp_cust_hint') ?></p></div>
        <div class="field"><label for="sup_erp_code"><?= tt('co.erp_sup') ?></label><input id="sup_erp_code" name="sup_erp_code" maxlength="40" value="<?= e((string)(!empty($edit['id']) ? (scalar('SELECT erp_code FROM supplier_details WHERE company_id = ?', [(int)$edit['id']]) ?: '') : '')) ?>" style="font-family:var(--mono);"><p class="hint"><?= tt('co.erp_sup_hint') ?></p></div>
        <div class="field"><label for="address"><?= tt('iv.address') ?></label><input id="address" name="address" maxlength="200" value="<?= $v('address') ?>"></div>
        <div class="field"><label for="postal_code"><?= tt('iv.postal_code') ?></label><input id="postal_code" name="postal_code" maxlength="20" value="<?= $v('postal_code') ?>"></div><?php endif; ?>
        <div class="field"><label for="country"><?= tt('co.country') ?></label><input id="country" name="country" maxlength="80" value="<?= $v('country') ?>"></div>
        <div class="field"><label for="city"><?= tt('co.city') ?></label><input id="city" name="city" maxlength="80" value="<?= $v('city') ?>"></div>
        <div class="field"><label for="website"><?= tt('co.website') ?></label><input id="website" name="website" maxlength="190" value="<?= $v('website') ?>" placeholder="www.example.com"></div>
        <div class="field"><label for="email"><?= tt('au.email') ?></label><input id="email" name="email" type="email" maxlength="190" value="<?= $v('email') ?>"></div>
        <div class="field"><label for="phone"><?= tt('ct.phone') ?></label><input id="phone" name="phone" maxlength="60" value="<?= $v('phone') ?>"></div>
      </div>
      <div class="field"><label for="notes"><?= tt('ct.notes') ?></label><textarea id="notes" name="notes" rows="3"><?= $v('notes') ?></textarea></div>
      <?php if (!co_roles_has() && function_exists('sup_flag_has') && sup_flag_has()): ?><label class="chk"><input type="checkbox" name="is_supplier" value="1"<?= !empty($edit['is_supplier']) ? ' checked' : '' ?>> <?= tt('co.also_supplier') ?></label><?php endif; ?>
      <?php if (!$edit): ?><label class="chk" title="<?= tt('org.force_new_hint') ?>"><input type="checkbox" name="force_new" value="1"<?= !empty($_POST['force_new']) ? ' checked' : '' ?>> <?= tt('org.force_new') ?></label><?php endif; ?>
      <?php if ($edit): ?><label class="chk"><input type="checkbox" name="is_active" value="1"<?= $edit['is_active'] ? ' checked' : '' ?>> <?= tt('au.active') ?></label><?php endif; ?>
      <div class="btn-row"><button class="btn btn--gold" type="submit"><?= $edit ? tt('btn.save') : tt('co.create') ?></button><?php if ($edit): ?><a class="btn btn--ghost" href="<?= url('companies', array_filter(['q' => $q, 'kind' => $fk])) ?>"><?= tt('btn.cancel') ?></a><?php endif; ?></div>
    </form>
  </div>
</section>

<?php if ($edit): ?>
<section class="pt-panel" id="pt-people" data-pt-panel="people">
  <div class="card">
    <div class="pt-card-head"><h2><?= tt('ct.title') ?> <span class="hint" style="display:inline;margin-left:6px;"><?= count($coPeople) ?></span></h2><a class="btn btn--ghost btn--sm" href="<?= url('contacts', ['company' => (int)$edit['id'], 'status' => 'all']) ?>"><?= tt('pt.open_in_contacts') ?> ›</a></div>
    <?php if (!$coPeople): ?><div class="empty"><?= tt('pt.no_people') ?></div><?php else: [$ppl_, $pplPager_] = page_list($coPeople, 'companies', ['edit' => (int)$edit['id'], 'q' => $q, 'kind' => $fk]); ?>
    <div class="table-scroll"><table>
      <thead><tr><th><?= tt('au.name') ?></th><th><?= tt('ct.position') ?></th><th><?= tt('ct.reach') ?></th></tr></thead>
      <tbody><?php foreach ($ppl_ as $pp): ?>
        <tr<?= $pp['is_active'] ? '' : ' class="is-retired"' ?>><td><a href="<?= url('contact', ['id' => (int)$pp['id']]) ?>"><b><?= e($pp['full_name']) ?></b></a><?= !empty($pp['is_locked']) ? ' <span title="' . tt('ct.lock_pill') . '">🔒</span>' : '' ?></td><td><?= e($pp['position'] ?: '—') ?></td>
          <td class="ct-reach"><?php if (!empty($pp['is_locked']) && function_exists('su_open') && !su_open('ctp')): /* R97-410 */ ?><span class="hint">🔒 <?= tt('ct.lock_masked') ?></span><?php else: ?><?= $pp['email'] ? '<a href="mailto:' . e($pp['email']) . '">' . e($pp['email']) . '</a><br>' : '' ?><?= e(implode(' · ', array_filter([$pp['mobile'], $pp['phone']]))) ?><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?= $pplPager_ ?>
    <?php endif; ?>
  </div>
</section>

<section class="pt-panel" id="pt-vessels" data-pt-panel="vessels">
  <div class="card"><div class="card-head"><h2>⚓ <?= tt('nav.vessels') ?> <span class="count"><?= count($coVessels) + count($coOwn) ?></span></h2></div>
  <?php if (!$coVessels && !$coOwn): ?><div class="empty"><?= tt('pt.no_vessels') ?></div><?php else: ?><table class="tbl tbl--wrap"><tbody>
    <?php foreach ($coOwn as $vv): ?><tr><td><a href="<?= url('vessel', ['id' => (int)$vv['id']]) ?>"><b><?= e($vv['name']) ?></b></a><?= $vv['imo'] ? ' <span class="hint">IMO ' . e($vv['imo']) . '</span>' : '' ?></td><td><?= pill('gold', t('vm.role_owner')) ?> <span class="hint">(<?= tt('rp.customer') ?>)</span></td></tr><?php endforeach; ?>
    <?php foreach ($coVessels as $vv): ?><tr><td><a href="<?= url('vessel', ['id' => (int)$vv['id']]) ?>"><b><?= e($vv['name']) ?></b></a><?= $vv['imo'] ? ' <span class="hint">IMO ' . e($vv['imo']) . '</span>' : '' ?></td><td><?= pill($vv['role'] === 'owner' ? 'gold' : 'navy', vm_role_label($vv['role'])) ?></td></tr><?php endforeach; ?>
  </tbody></table><?php endif; ?></div>
</section>

<?php if ($coIv): ?><section class="pt-panel" id="pt-invoicing" data-pt-panel="invoicing">
  <?php iv_section('company', (int)$edit['id'], $coSelf, (int)($_GET['iv'] ?? 0)); ?>
</section><?php endif; ?>
<?php endif; ?>
<?php endif; ?>
<?php layout_foot(); ?>
