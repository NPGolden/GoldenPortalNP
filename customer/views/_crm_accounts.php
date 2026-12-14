<?php
/** CRM › Accounts (GAS-CP-R97-403): the organisations we do business with — owner, class, last contact, open value.
 *   &q= &owner=<id>|none &tier=A|B|C|none &quiet=<days> &open=1 &all=1 &page= */
$f = ['q' => trim((string)($_GET['q'] ?? '')), 'owner' => (string)($_GET['owner'] ?? ''), 'tier' => (string)($_GET['tier'] ?? ''), 'quiet' => (int)($_GET['quiet'] ?? 0), 'open' => !empty($_GET['open']) ? 1 : 0, 'all' => !empty($_GET['all']) ? 1 : 0];
if ($f['owner'] !== 'none') $f['owner'] = (int)$f['owner'] ?: ''; if (!in_array($f['quiet'], [0, 30, 90, 180, 365], true)) $f['quiet'] = 0;
$pg = max(1, (int)($_GET['page'] ?? 1)); $total = 0; $rows = crm_accounts($f, CRM_PER_PAGE, ($pg - 1) * CRM_PER_PAGE, $total); $keep = ['tab' => 'accounts'] + array_filter($f, fn($v) => $v !== '' && $v !== 0);
$tierTone = ['A' => 'gold', 'B' => 'navy', 'C' => 'mute']; $today = date('Y-m-d');
?>
<form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1.6fr 1fr 1fr 1fr 1fr auto;">
  <input type="hidden" name="p" value="crm"><input type="hidden" name="tab" value="accounts">
  <div class="field"><label><?= tt('pr.search') ?></label><input name="q" value="<?= e($f['q']) ?>" placeholder="<?= tt('crm.acc_search_ph') ?>"></div>
  <div class="field"><label><?= tt('crm.acc_owner') ?></label><select name="owner"><option value=""><?= tt('flt.any') ?></option><option value="none"<?= $sel($f['owner'], 'none') ?>><?= tt('crm.acc_no_owner') ?></option><?php foreach ($staffList as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $sel($f['owner'], $x['id']) ?>><?= e($x['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('crm.tier') ?></label><select name="tier" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php foreach (CRM_TIERS as $t_): ?><option value="<?= $t_ ?>"<?= $sel($f['tier'], $t_) ?>><?= $t_ ?></option><?php endforeach; ?><option value="none"<?= $sel($f['tier'], 'none') ?>><?= tt('crm.tier_none') ?></option></select></div>
  <div class="field"><label><?= tt('crm.acc_quiet') ?></label><select name="quiet" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php foreach ([30, 90, 180, 365] as $d): ?><option value="<?= $d ?>"<?= $sel($f['quiet'], $d) ?>><?= e(t('crm.acc_quiet_n', ['n' => $d])) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('crm.acc_show') ?></label><select name="open" data-nosearch><option value=""><?= tt('flt.all') ?></option><option value="1"<?= $sel($f['open'], 1) ?>><?= tt('crm.acc_with_open') ?></option></select></div>
  <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.filter') ?></button><a class="btn btn--ghost" href="<?= url('crm', ['tab' => 'accounts']) ?>"><?= tt('btn.clear') ?></a></div>
</form>
<div class="card">
  <div class="card-head"><h2><?= tt('crm.tab_accounts') ?> <span class="count"><?= $total ?></span></h2><a class="btn btn--ghost btn--sm" href="<?= url('crm', ['tab' => 'accounts'] + ($f['all'] ? [] : ['all' => 1])) ?>"><?= tt($f['all'] ? 'crm.acc_only' : 'crm.acc_all') ?></a></div>
  <p class="hint"><?= tt('crm.acc_hint') ?></p>
  <?php if (!$rows): ?><div class="empty"><?= tt('crm.acc_none_list') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--wrap" data-nosort><thead><tr><th><?= tt('crm.f_company') ?></th><th><?= tt('crm.tier') ?></th><th><?= tt('crm.acc_owner') ?></th><th class="num"><?= tt('crm.ak_offers') ?></th><th class="num"><?= tt('crm.ak_opps') ?></th><th><?= tt('crm.ak_last') ?></th></tr></thead><tbody>
  <?php foreach ($rows as $r): $q_ = $r['last_contact'] ? (int) floor((strtotime($today) - strtotime((string)$r['last_contact'])) / 86400) : null; ?><tr>
    <td><a href="<?= url('crm_account', ['id' => (int)$r['id']]) ?>"><b><?= e($r['name']) ?></b></a> <?= function_exists('co_role_pills') ? co_role_pills($r) : '' ?><br><span class="hint"><?= e(implode(', ', array_filter([(string)$r['city'], (string)$r['country']]))) ?></span></td>
    <td><?= $r['tier'] ? pill($tierTone[$r['tier']] ?? 'mute', (string)$r['tier']) : '<span class="hint">—</span>' ?></td>
    <td><?= $r['owner_name'] ? e((string)$r['owner_name']) : '<span class="hint">—</span>' ?></td>
    <td class="num"><?= (float)$r['open_value'] > 0 ? e($money($r['open_value'])) : '—' ?></td>
    <td class="num"><?= (int)$r['opp_n'] ?: '—' ?></td>
    <td><?= $r['last_contact'] ? e(fmt_date((string)$r['last_contact'])) . ' ' . ($q_ > 90 ? pill('bad', t('crm.ak_days', ['n' => $q_])) : '<span class="hint">' . e(t('crm.ak_days', ['n' => $q_])) . '</span>') : '<span class="hint">' . tt('crm.acc_never') . '</span>' ?></td>
  </tr><?php endforeach; ?></tbody></table></div>
  <?= pager_html('crm', $pg, $total, CRM_PER_PAGE, $keep) ?>
  <?php endif; ?>
</div>
