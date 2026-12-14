<?php
/** Commercial › CRM (GAS-CP-R97-403): opportunities before the offer, activities and accounts — one tab each; later parts of the module add theirs.
 *   ?p=crm[&tab=opps|acts|accounts|settings|…]  — filters per tab, see the partials _crm_<tab>.php */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('crm_can') || !crm_can()) { http_response_code(403); layout_head(t('err.noaccess'), 'crm'); echo '<h1>' . tt('err.noaccess') . '</h1>'; layout_foot(); return; }
$tabs = ['opps' => ['🎯', 'crm.tab_opps'], 'acts' => ['🗒', 'crm.tab_acts'], 'accounts' => ['🏛', 'crm.tab_accounts']];
foreach (function_exists('crm_extra_tabs') ? crm_extra_tabs() : [] as $k => $v) $tabs[$k] = $v;   // win / loss, satisfaction, events … (later parts)
if (crm_manage()) $tabs['settings'] = ['⚙', 'crm.tab_settings'];
$tab = (string)($_GET['tab'] ?? 'opps'); if (!isset($tabs[$tab])) $tab = 'opps';
$sel = fn($a, $b) => (string)$a === (string)$b ? ' selected' : '';
$money = fn($v, $c = 'EUR') => of_money((float)$v, (string)$c);
$staffList = function_exists('mt_staff') ? mt_staff() : [];
layout_head(t('crm.title'), 'crm');
?>
<div class="page-head">
  <div><h1>🤝 <?= tt('crm.title') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('crm.lede') ?></p></div>
  <div class="btn-row"><a class="btn btn--ghost btn--sm" href="<?= url('pipeline') ?>">🎯 <?= tt('pp.title') ?></a><?php if (function_exists('sl_can') && sl_can()): ?><a class="btn btn--ghost btn--sm" href="<?= url('sales') ?>">📈 <?= tt('sl.title') ?></a><?php endif; ?><a class="btn btn--ghost btn--sm" href="<?= url('contacts') ?>">☎ <?= tt('nav.contacts') ?></a></div>
</div>
<nav class="tabs" aria-label="<?= tt('crm.title') ?>"><?php foreach ($tabs as $k => [$ic, $lb]): ?><a<?= $tab === $k ? ' class="is-on"' : '' ?> href="<?= url('crm', $k === 'opps' ? [] : ['tab' => $k]) ?>"><?= $ic ?> <?= tt($lb) ?></a><?php endforeach; ?></nav>
<?php
$part = __DIR__ . '/_crm_' . $tab . '.php';
if (is_file($part)) require $part; else echo '<div class="card"><div class="empty">' . tt('err.notfound') . '</div></div>';
layout_foot();
