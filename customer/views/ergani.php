<?php
/**
 * Accounting › ERGANI — console of the link with ERGANI II.                         GAS-CP-R97-379
 *   ?p=ergani[&tab=card|people|sites|conn|log|services]
 * Everything is in tabs; a further service of the interface of ERGANI becomes a further tab (ERG_TABS in app/erg.php).
 */
require __DIR__ . '/_layout.php';
$u = require_erg();
$tab = (string)($_GET['tab'] ?? 'card'); if (!isset(ERG_TABS[$tab])) $tab = 'card';
$on = erg_on(); $env = erg_env(); $miss = erg_ready(); $cnt = erg_counts();
$dmy = fn($d) => $d ? date('d/m/Y', (int) strtotime((string)$d)) : '—'; $dt = fn($d) => $d ? date('d/m/Y H:i', (int) strtotime((string)$d)) : '—';
$stPill = fn(string $s) => pill(['sent' => 'green', 'wait' => 'navy', 'error' => 'bad', 'hold' => 'gold', 'skip' => 'mute'][$s] ?? 'mute', t('erg.s_' . $s));
layout_head(t('erg.title'), 'ergani');
?>
<div class="page-head"><h1>🪪 <?= tt('erg.title') ?></h1>
  <div class="btn-row"><?= pill($env === 'prod' ? 'green' : 'gold', t('erg.env_' . $env)) ?> <?= pill($on ? 'green' : 'mute', t($on ? 'erg.is_on' : 'erg.is_off')) ?></div></div>
<p class="hint" style="margin:0 0 6px;"><?= tt('erg.lede') ?></p>
<nav class="tabs" style="margin:6px 0 12px;" aria-label="<?= tt('erg.title') ?>"><?php foreach (ERG_TABS as $k => $lk): ?><a href="<?= url('ergani', ['tab' => $k]) ?>"<?= $k === $tab ? ' class="is-on"' : '' ?>><?= tt($lk) ?><?php if ($k === 'card' && ($cnt['error'] + $cnt['hold'])): ?> <span class="count"><?= $cnt['error'] + $cnt['hold'] ?></span><?php endif; ?></a><?php endforeach; ?></nav>
<?php if (!$on && $tab !== 'conn'): ?><div class="card" style="border-left:4px solid var(--gold, #C9A227);"><p style="margin:0;"><?= tt('erg.off_note') ?> <a href="<?= url('ergani', ['tab' => 'conn']) ?>"><?= tt('erg.t_conn') ?> →</a></p></div><?php endif; ?>

<?php if ($tab === 'card'):
  $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : date('Y-m-d', strtotime('-6 days'));
  $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : date('Y-m-d'); if ($to < $from) $to = $from;
  $fu = (int)($_GET['u'] ?? 0); $st = (string)($_GET['st'] ?? ''); if (!in_array($st, ['', 'wait', 'sent', 'error', 'hold', 'none', 'odd'], true)) $st = '';
  $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['day'] ?? '')) ? (string)$_GET['day'] : '';
  $people = erg_people(); $page = max(1, (int)($_GET['page'] ?? 1)); $per = 50;
  [$rows, $total] = erg_card(['from' => $from, 'to' => $to, 'user' => $day ? 0 : $fu, 'st' => $st], $page, $per);
  $keep = ['tab' => 'card', 'from' => $from, 'to' => $to, 'u' => $day ? 0 : $fu, 'st' => $st]; ?>
<div class="stat-row" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:12px;">
  <?php foreach ([['sent', 'green', $cnt['sent']], ['wait', 'navy', $cnt['wait']], ['hold', 'gold', $cnt['hold']], ['error', 'bad', $cnt['error']]] as [$k, $tone, $n]): ?>
  <a class="card" style="margin:0;text-decoration:none;text-align:center;" href="<?= url('ergani', ['tab' => 'card', 'st' => $k, 'from' => date('Y-m-d', strtotime('-30 days')), 'to' => date('Y-m-d')]) ?>"><div style="font-size:1.6rem;font-weight:700;"><?= (int)$n ?></div><div><?= pill($tone, t('erg.s_' . $k)) ?></div></a>
  <?php endforeach; ?>
  <div class="card" style="margin:0;text-align:center;"><div style="font-size:1.6rem;font-weight:700;"><?= (int)$cnt['late'] ?></div><div class="hint"><?= tt('erg.c_late') ?></div></div>
</div>
<p class="hint" style="margin:-4px 0 10px;"><?= tt('erg.c_hint') ?></p>
<?php if ($day && $fu && isset($people[$fu])): $evs = erg_day_events($fu, $day); ?>
<div class="card" id="day">
  <div class="card-head"><h2><?= e($people[$fu]['name']) ?> · <?= e($dmy($day)) ?></h2><a class="btn btn--ghost btn--sm" href="<?= url('ergani', $keep) ?>">← <?= tt('erg.back') ?></a></div>
  <?php if (!$evs): ?><p class="hint"><?= tt('erg.day_none') ?></p><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th><?= tt('erg.h_kind') ?></th><th><?= tt('erg.h_time') ?></th><th><?= tt('erg.h_branch') ?></th><th><?= tt('erg.h_status') ?></th><th><?= tt('erg.h_protocol') ?></th><th><?= tt('erg.h_sent_at') ?></th><th><?= tt('erg.h_reason') ?></th><th><?= tt('erg.h_tries') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($evs as $v): $open = in_array($v['status'], ['wait', 'error', 'hold'], true); ?>
    <tr><td><?= tt((int)$v['kind'] ? 'erg.k_out' : 'erg.k_in') ?></td><td><?= e($dt($v['at_local'])) ?><?= (int)$v['late_sync'] ? ' <span class="hint">· ' . tt('erg.offline_punch') . '</span>' : '' ?></td><td><?= e($v['branch']) ?></td>
      <td><?= $stPill((string)$v['status']) ?> <?= $v['env'] ? '<span class="hint">' . tt('erg.env_' . ($v['env'] === 'prod' ? 'prod' : 'trial')) . '</span>' : '' ?><?php if ($v['err'] && $v['status'] !== 'sent'): ?><div class="hint" style="max-width:340px;"><?= e($v['err']) ?></div><?php endif; ?></td>
      <td><?= e($v['protocol'] ?? '—') ?></td><td><?= e($dt($v['submitted_at'])) ?></td><td><?= $v['reason'] ? e($v['reason'] . ' · ' . t('erg.r_' . $v['reason'])) : '—' ?></td><td><?= (int)$v['tries'] ?></td>
      <td><?php if ($open): ?><form method="post" action="<?= url('ergani', ['tab' => 'card']) ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="erg_event"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
        <?php if ($v['status'] === 'hold'): ?><select name="reason" aria-label="<?= tt('erg.h_reason') ?>"><?php foreach (ERG_REASONS as $r): ?><option value="<?= $r ?>"<?= erg_set('reason', '002') === $r ? ' selected' : '' ?>><?= e($r . ' · ' . t('erg.r_' . $r)) ?></option><?php endforeach; ?></select><?php endif; ?>
        <button class="btn btn--sm" type="submit" name="do" value="send"><?= tt($v['status'] === 'hold' ? 'erg.b_send_late' : 'erg.b_send') ?></button>
        <button class="btn btn--ghost btn--sm" type="submit" name="do" value="skip" data-confirm="<?= e(t('erg.q_skip')) ?>"><?= tt('erg.b_skip') ?></button></form><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
<?php endif; ?>
<div class="card">
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));margin-bottom:10px;"><input type="hidden" name="p" value="ergani"><input type="hidden" name="tab" value="card">
    <div class="field"><label><?= tt('erg.f_from') ?></label><input type="date" name="from" value="<?= e($from) ?>"></div>
    <div class="field"><label><?= tt('erg.f_to') ?></label><input type="date" name="to" value="<?= e($to) ?>"></div>
    <div class="field"><label><?= tt('erg.f_person') ?></label><select name="u"><option value="0"><?= tt('erg.f_all') ?></option><?php foreach ($people as $p) if ($p['send']): ?><option value="<?= (int)$p['user_id'] ?>"<?= !$day && $fu === (int)$p['user_id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endif; ?></select></div>
    <div class="field"><label><?= tt('erg.h_status') ?></label><select name="st"><option value=""><?= tt('erg.f_all') ?></option><?php foreach (['sent', 'wait', 'hold', 'error'] as $k): ?><option value="<?= $k ?>"<?= $st === $k ? ' selected' : '' ?>><?= tt('erg.s_' . $k) ?></option><?php endforeach; ?><option value="none"<?= $st === 'none' ? ' selected' : '' ?>><?= tt('erg.s_none') ?></option><option value="odd"<?= $st === 'odd' ? ' selected' : '' ?>><?= tt('erg.s_odd') ?></option></select></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit"><?= tt('erg.b_filter') ?></button></div></form>
  <?php if (!$rows): ?><p class="hint"><?= tt('erg.card_none') ?></p><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th><?= tt('erg.h_day') ?></th><th><?= tt('erg.f_person') ?></th><th><?= tt('erg.h_first_in') ?></th><th><?= tt('erg.h_last_out') ?></th><th><?= tt('erg.h_punches') ?></th><th><?= tt('erg.h_ergani') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): $uid = (int)$r['user_id']; $odd = ((int)$r['punches'] % 2) === 1 && $r['local_day'] < date('Y-m-d'); ?>
    <tr><td><?= e($dmy($r['local_day'])) ?></td><td><?= e($people[$uid]['name'] ?? ('#' . $uid)) ?></td><td><?= e($r['first_in'] ? substr($r['first_in'], 0, 5) : '—') ?></td><td><?= e($r['last_out'] ? substr($r['last_out'], 0, 5) : '—') ?></td>
      <td><?= (int)$r['punches'] ?><?= $odd ? ' ' . pill('gold', t('erg.s_odd')) : '' ?></td>
      <td><?php if (!(int)$r['n_ev']): ?><?= pill('mute', t('erg.s_none')) ?><?php else: foreach (['sent' => 'n_sent', 'wait' => 'n_wait', 'hold' => 'n_hold', 'error' => 'n_err', 'skip' => 'n_skip'] as $k => $c) if ((int)$r[$c]): ?><?= $stPill($k) ?><span class="hint"> <?= (int)$r[$c] ?></span> <?php endif; if ((int)$r['n_late']): ?><span class="hint">· <?= tt('erg.c_late') ?> <?= (int)$r['n_late'] ?></span><?php endif; endif; ?></td>
      <td><a class="btn btn--ghost btn--sm" href="<?= url('ergani', ['day' => $r['local_day'], 'u' => $uid] + $keep) ?>#day"><?= tt('erg.b_open') ?></a></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?= pager_html('ergani', $page, $total, $per, $keep) ?><?php endif; ?>
</div>

<?php elseif ($tab === 'people'):
  $q = mb_strtolower(trim((string)($_GET['q'] ?? ''))); $only = (string)($_GET['only'] ?? ''); $all = array_values(erg_people());
  if ($q !== '') $all = array_values(array_filter($all, fn($p) => str_contains(mb_strtolower($p['name'] . ' ' . $p['name_el'] . ' ' . $p['department']), $q)));
  if ($only === 'on') $all = array_values(array_filter($all, fn($p) => $p['send'])); elseif ($only === 'off') $all = array_values(array_filter($all, fn($p) => !$p['send'])); elseif ($only === 'miss') $all = array_values(array_filter($all, fn($p) => !erg_person_ok($p)));
  $per = 50; $pp = max(1, (int)($_GET['pp'] ?? 1)); $total = count($all); $rows = array_slice($all, ($pp - 1) * $per, $per); ?>
<div class="card">
  <p class="hint"><?= tt('erg.p_hint') ?></p>
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));margin-bottom:10px;"><input type="hidden" name="p" value="ergani"><input type="hidden" name="tab" value="people">
    <div class="field"><label><?= tt('erg.p_search') ?></label><input type="search" name="q" value="<?= e($q) ?>"></div>
    <div class="field"><label><?= tt('erg.p_show') ?></label><select name="only"><option value=""><?= tt('erg.f_all') ?></option><option value="on"<?= $only === 'on' ? ' selected' : '' ?>><?= tt('erg.p_on') ?></option><option value="off"<?= $only === 'off' ? ' selected' : '' ?>><?= tt('erg.p_off') ?></option><option value="miss"<?= $only === 'miss' ? ' selected' : '' ?>><?= tt('erg.p_miss') ?></option></select></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit"><?= tt('erg.b_filter') ?></button></div></form>
  <?php if (!$rows): ?><p class="hint"><?= tt('erg.p_none') ?></p><?php else: ?>
  <form method="post" action="<?= url('ergani', ['tab' => 'people']) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="erg_people"><input type="hidden" name="pp" value="<?= $pp ?>">
  <div class="table-wrap"><table class="table"><thead><tr><th><?= tt('erg.f_person') ?></th><th><?= tt('erg.p_dept') ?></th><th><?= tt('erg.p_afm') ?></th><th><?= tt('erg.p_last') ?></th><th><?= tt('erg.p_first') ?></th><th><?= tt('erg.p_send') ?></th></tr></thead><tbody>
  <?php foreach ($rows as $p): $id = (int)$p['user_id']; ?>
    <tr><td><?= e($p['name']) ?><?= $p['name_el'] !== '' ? '<div class="hint">' . e($p['name_el']) . '</div>' : '' ?></td><td><?= e($p['department']) ?></td>
      <td><?= $p['afm_ok'] ? e(hr_mask($p['afm'])) : pill('bad', t('erg.p_afm_miss')) ?></td>
      <td><input type="text" name="p[<?= $id ?>][last_name]" value="<?= e($p['last_name']) ?>" maxlength="80" aria-label="<?= tt('erg.p_last') ?>"></td>
      <td><input type="text" name="p[<?= $id ?>][first_name]" value="<?= e($p['first_name']) ?>" maxlength="80" aria-label="<?= tt('erg.p_first') ?>"></td>
      <td><input type="hidden" name="p[<?= $id ?>][x]" value="1"><label class="check"><input type="checkbox" name="p[<?= $id ?>][send]" value="1"<?= $p['send'] ? ' checked' : '' ?><?= $p['afm_ok'] ? '' : ' disabled' ?>> <?= tt('erg.p_send_tick') ?></label></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <div class="btn-row" style="margin-top:10px;"><button class="btn" type="submit"><?= tt('erg.b_save') ?></button></div></form>
  <?= pager_html('ergani', $pp, $total, $per, ['tab' => 'people', 'q' => $q, 'only' => $only], 'pp') ?><?php endif; ?>
</div>

<?php elseif ($tab === 'sites'): $sites = function_exists('io_sites') ? io_sites(false) : []; ?>
<div class="card">
  <p class="hint"><?= tt('erg.b_hint') ?></p>
  <form method="post" action="<?= url('ergani', ['tab' => 'sites']) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="erg_sites">
  <div class="field"><label><?= tt('erg.b_default') ?></label><input type="text" name="branch" value="<?= e(erg_set('branch', '0')) ?>" inputmode="numeric" pattern="\d{1,6}" maxlength="6" style="max-width:120px;" required></div>
  <div class="table-wrap" style="margin-top:10px;"><table class="table"><thead><tr><th><?= tt('erg.b_site') ?></th><th><?= tt('erg.b_active') ?></th><th><?= tt('erg.h_branch') ?></th></tr></thead><tbody>
  <?php foreach ($sites as $s): ?><tr><td><?= e($s['name']) ?></td><td><?= pill((int)$s['is_active'] ? 'green' : 'mute', t((int)$s['is_active'] ? 'erg.yes' : 'erg.no')) ?></td><td><input type="text" name="b[<?= (int)$s['id'] ?>]" value="<?= e((string)($s['erg_branch'] ?? '')) ?>" inputmode="numeric" pattern="\d{0,6}" maxlength="6" style="max-width:120px;" placeholder="<?= e(erg_set('branch', '0')) ?>" aria-label="<?= tt('erg.h_branch') ?>"></td></tr><?php endforeach; ?>
  <?php if (!$sites): ?><tr><td colspan="3" class="hint"><?= tt('erg.b_none') ?></td></tr><?php endif; ?></tbody></table></div>
  <div class="btn-row" style="margin-top:10px;"><button class="btn" type="submit"><?= tt('erg.b_save') ?></button></div></form>
</div>

<?php elseif ($tab === 'conn' && !erg_touch()): ?>
<div class="card" style="border-left:4px solid var(--gold, #C9A227);max-width:640px;">
  <h2 style="margin-top:0;">🔒 <?= tt('erg.lock_title') ?></h2>
  <?php if (!erg_2fa_has()): ?>
  <p><?= tt('erg.lock_need2fa') ?></p><p><a class="btn" href="<?= url('account') ?>"><?= tt('erg.lock_goto') ?></a></p>
  <?php else: ?>
  <p class="hint"><?= tt('erg.lock_hint2', ['i' => intdiv(ERG_LOCK_IDLE, 60)]) ?></p>
  <form method="post" action="<?= url('ergani', ['tab' => 'conn']) ?>" data-lock autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="erg_unlock">
    <div class="field" style="max-width:220px;"><label for="erg-totp"><?= tt('erg.lock_code') ?></label><input id="erg-totp" type="text" name="totp" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required autofocus></div>
    <div class="btn-row" style="margin-top:10px;"><button class="btn" type="submit"><?= tt('erg.lock_btn') ?></button></div></form>
  <?php endif; ?>
</div>
<?php elseif ($tab === 'conn'): $hasCred = erg_set('user_enc') !== '' && erg_set('pass_enc') !== ''; $lt = json_decode(erg_set('test'), true); ?>
<div class="card" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;padding-top:10px;padding-bottom:10px;"><span>🔓 <?= tt('erg.lock_idle', ['i' => intdiv(ERG_LOCK_IDLE, 60)]) ?> <strong id="erg-left" aria-live="off"></strong></span>
  <form method="post" action="<?= url('ergani', ['tab' => 'conn']) ?>" class="inline" id="erg-lock-form"><?= csrf_field() ?><input type="hidden" name="action" value="erg_lock"><button class="btn btn--ghost btn--sm" type="submit"><?= tt('erg.lock_now') ?></button></form></div>
<script nonce="<?= csp_nonce() ?>">
(function () {   /* R97-381: the tab locks by itself after two minutes without mouse or keyboard */
  var idle = <?= (int) ERG_LOCK_IDLE ?>, last = Date.now(), told = Date.now(), done = false, left = document.getElementById('erg-left'), f = document.getElementById('erg-lock-form');
  function lock() { if (done) return; done = true; f.submit(); }
  function seen() { last = Date.now(); }
  ['mousemove', 'mousedown', 'keydown', 'input', 'scroll', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, seen, { passive: true }); });
  function tell() { told = Date.now(); var d = new FormData(); d.append('_csrf', f.querySelector('[name=_csrf]').value); d.append('action', 'erg_touch');
    fetch(f.getAttribute('action'), { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { if (r.status === 423) { done = true; location.reload(); } }).catch(function () {}); }
  setInterval(function () { if (done) return; var s = idle - Math.floor((Date.now() - last) / 1000); if (s <= 0) { lock(); return; }
    left.textContent = Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); if (last > told && Date.now() - told > 20000) tell(); }, 1000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden && Date.now() - last >= idle * 1000) lock(); });
})();
</script>
<div class="card" style="border-left:4px solid var(--<?= $miss ? 'gold, #C9A227' : 'green, #2E7D32' ?>);">
  <h2 style="margin-top:0;"><?= tt('erg.cn_state') ?></h2>
  <ul style="margin:0 0 6px 18px;">
    <li><?= tt('erg.cn_env') ?>: <strong><?= tt('erg.env_' . $env) ?></strong> — <?= e(erg_base() ?: '—') ?></li>
    <li><?= tt('erg.cn_cred') ?>: <?= pill($hasCred ? 'green' : 'gold', t($hasCred ? 'erg.cn_stored' : 'erg.cn_not_stored')) ?></li>
    <li><?= tt('erg.cn_sending') ?>: <?= pill($on ? 'green' : 'mute', t($on ? 'erg.is_on' : 'erg.is_off')) ?></li>
    <li><?= tt('erg.cn_last_test') ?>: <?= is_array($lt) ? e($dt($lt['at'] ?? null)) . ' · ' . tt('erg.env_' . (($lt['env'] ?? '') === 'prod' ? 'prod' : 'trial')) : '—' ?></li>
  </ul>
  <?php if ($miss): ?><p style="margin:6px 0 0;"><strong><?= tt('erg.cn_missing') ?></strong> <?= e(implode(' · ', array_map(fn($m) => t('erg.miss_' . $m), $miss))) ?></p><?php endif; ?>
  <form method="post" action="<?= url('ergani', ['tab' => 'conn']) ?>" class="inline" data-lock style="margin-top:8px;"><?= csrf_field() ?><input type="hidden" name="action" value="erg_test"><button class="btn btn--sm" type="submit"<?= $miss ? ' disabled' : '' ?>>🔌 <?= tt('erg.b_test') ?></button> <span class="hint"><?= tt('erg.test_hint') ?></span></form>
</div>
<div class="card">
  <form method="post" action="<?= url('ergani', ['tab' => 'conn']) ?>" data-lock autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="erg_conn">
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;">
    <div class="field"><label><?= tt('erg.cn_env') ?></label><select name="env"><option value="trial"<?= $env === 'trial' ? ' selected' : '' ?>><?= tt('erg.env_trial') ?></option><option value="prod"<?= $env === 'prod' ? ' selected' : '' ?>><?= tt('erg.env_prod') ?></option></select></div>
    <div class="field"><label><?= tt('erg.cn_afm') ?></label><input type="text" name="afm" value="<?= e(erg_set('afm')) ?>" inputmode="numeric" pattern="\d{9}" maxlength="9"></div>
    <div class="field"><label><?= tt('erg.cn_url_trial') ?></label><input type="url" name="url_trial" value="<?= e(erg_set('url_trial', ERG_TRIAL_URL)) ?>" maxlength="200"></div>
    <div class="field"><label><?= tt('erg.cn_url_prod') ?></label><input type="url" name="url_prod" value="<?= e(erg_set('url_prod')) ?>" maxlength="200" placeholder="https://"></div>
    <div class="field"><label><?= tt('erg.cn_user') ?></label><input type="text" name="erg_user" value="" maxlength="120" autocomplete="off" placeholder="<?= e(t($hasCred ? 'erg.cn_keep' : 'erg.cn_not_stored')) ?>"></div>
    <div class="field"><label><?= tt('erg.cn_pass') ?></label><input type="password" name="erg_pass" value="" maxlength="200" autocomplete="new-password" placeholder="<?= e(t($hasCred ? 'erg.cn_keep' : 'erg.cn_not_stored')) ?>"></div>
    <div class="field"><label><?= tt('erg.cn_usertype') ?></label><select name="usertype"><option value="02"<?= erg_set('usertype', '02') !== '01' ? ' selected' : '' ?>>02 · <?= tt('erg.ut_02') ?></option><option value="01"<?= erg_set('usertype', '02') === '01' ? ' selected' : '' ?>>01 · <?= tt('erg.ut_01') ?></option></select></div>
    <div class="field"><label><?= tt('erg.cn_mode') ?></label><select name="mode"><option value="first"<?= erg_mode() === 'first' ? ' selected' : '' ?>><?= tt('erg.mode_first') ?></option><option value="all"<?= erg_mode() === 'all' ? ' selected' : '' ?>><?= tt('erg.mode_all') ?></option></select></div>
    <div class="field"><label><?= tt('erg.cn_offline') ?></label><select name="offline"><option value="hold"<?= erg_set('offline', 'hold') !== 'late' ? ' selected' : '' ?>><?= tt('erg.off_hold') ?></option><option value="late"<?= erg_set('offline', 'hold') === 'late' ? ' selected' : '' ?>><?= tt('erg.off_late') ?></option></select></div>
    <div class="field"><label><?= tt('erg.cn_reason') ?></label><select name="reason"><?php foreach (ERG_REASONS as $r): ?><option value="<?= $r ?>"<?= erg_set('reason', '002') === $r ? ' selected' : '' ?>><?= e($r . ' · ' . t('erg.r_' . $r)) ?></option><?php endforeach; ?></select></div>
  </div>
  <p class="hint" style="margin:10px 0;"><?= tt('erg.cn_secret') ?></p>
  <p><label class="check"><input type="checkbox" name="on" value="1"<?= $on ? ' checked' : '' ?>> <strong><?= tt('erg.cn_on') ?></strong></label><br><span class="hint"><?= tt('erg.cn_on_hint') ?></span></p>
  <p><label class="check"><input type="checkbox" name="forget" value="1"> <?= tt('erg.cn_forget') ?></label></p>
  <div class="btn-row"><button class="btn" type="submit"><?= tt('erg.b_save') ?></button></div></form>
</div>
<div class="card"><h2 style="margin-top:0;"><?= tt('erg.chk_title') ?></h2><ol style="margin:0 0 0 18px;"><?php foreach (['chk_1', 'chk_2', 'chk_3', 'chk_4', 'chk_5', 'chk_6', 'chk_7'] as $k): ?><li><?= tt('erg.' . $k) ?></li><?php endforeach; ?></ol></div>

<?php elseif ($tab === 'log'):
  $only = (string)($_GET['only'] ?? ''); $w = $only === 'bad' ? ' WHERE l.ok = 0' : ($only === 'card' ? " WHERE l.kind = 'card'" : ''); $per = 50; $page = max(1, (int)($_GET['page'] ?? 1));
  $total = (int) scalar('SELECT COUNT(*) FROM erg_log l' . $w); $rows = all('SELECT l.*, cu.full_name FROM erg_log l LEFT JOIN customer_users cu ON cu.id = l.by_user' . $w . ' ORDER BY l.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per)); ?>
<div class="card">
  <div class="card-head"><h2><?= tt('erg.t_log') ?> <span class="count"><?= $total ?></span></h2>
    <div class="btn-row"><?php foreach (['' => 'erg.f_all', 'bad' => 'erg.l_bad', 'card' => 'erg.l_card'] as $k => $lk): ?><a class="btn btn--ghost btn--sm<?= $only === $k ? ' is-on' : '' ?>" href="<?= url('ergani', ['tab' => 'log', 'only' => $k]) ?>"><?= tt($lk) ?></a><?php endforeach; ?></div></div>
  <p class="hint"><?= tt('erg.l_hint') ?></p>
  <?php if (!$rows): ?><p class="hint"><?= tt('erg.l_none') ?></p><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th><?= tt('erg.h_time') ?></th><th><?= tt('erg.l_kind') ?></th><th><?= tt('erg.cn_env') ?></th><th>HTTP</th><th>ms</th><th><?= tt('erg.l_result') ?></th><th><?= tt('erg.l_by') ?></th><th><?= tt('erg.l_msg') ?></th></tr></thead><tbody>
  <?php foreach ($rows as $l): ?><tr><td><?= e($dt($l['at'])) ?></td><td><?= tt('erg.lk_' . (in_array($l['kind'], ['auth', 'card', 'services', 'switch', 'skip', 'unlock'], true) ? $l['kind'] : 'other')) ?></td><td><?= tt('erg.env_' . ($l['env'] === 'prod' ? 'prod' : 'trial')) ?></td><td><?= (int)$l['http'] ?: '—' ?></td><td><?= (int)$l['ms'] ?: '—' ?></td><td><?= pill((int)$l['ok'] ? 'green' : 'bad', t((int)$l['ok'] ? 'erg.l_ok' : 'erg.l_fail')) ?></td><td><?= e($l['full_name'] ?? t('erg.l_job')) ?></td><td><?= e((string)($l['msg'] ?? '')) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?= pager_html('ergani', $page, $total, $per, ['tab' => 'log', 'only' => $only]) ?><?php endif; ?>
  <form method="post" action="<?= url('ergani', ['tab' => 'log']) ?>" class="inline" data-lock style="margin-top:8px;"><?= csrf_field() ?><input type="hidden" name="action" value="erg_log_clear"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="<?= e(t('erg.l_clear_q')) ?>"><?= tt('erg.l_clear') ?></button></form>
</div>

<?php else: $sv = erg_services(); ?>
<div class="card">
  <h2 style="margin-top:0;"><?= tt('erg.sv_built') ?></h2>
  <div class="table-wrap"><table class="table"><thead><tr><th><?= tt('erg.sv_service') ?></th><th><?= tt('erg.sv_code') ?></th><th><?= tt('erg.h_status') ?></th></tr></thead><tbody>
    <tr><td><?= tt('erg.sv_card') ?></td><td>WRKCardSE</td><td><?= pill('green', t('erg.sv_ready')) ?></td></tr>
    <?php foreach (['WTODaily' => 'sv_wto_d', 'WTOWeek' => 'sv_wto_w', 'OvTime' => 'sv_ot'] as $c => $k): ?><tr><td><?= tt('erg.' . $k) ?></td><td><?= e($c) ?></td><td><?= pill('mute', t('erg.sv_later')) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <p class="hint"><?= tt('erg.sv_hint') ?></p>
</div>
<div class="card">
  <div class="card-head"><h2><?= tt('erg.sv_list') ?> <span class="count"><?= count($sv['list'] ?? []) ?></span></h2><span class="hint"><?= !empty($sv['at']) ? e($dt($sv['at'])) . ' · ' . tt('erg.env_' . (($sv['env'] ?? '') === 'prod' ? 'prod' : 'trial')) : '' ?></span></div>
  <?php if (empty($sv['list'])): ?><p class="hint"><?= tt('erg.sv_none') ?></p><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th><?= tt('erg.sv_code') ?></th><th><?= tt('erg.sv_service') ?></th></tr></thead><tbody><?php foreach ($sv['list'] as [$c, $n]): ?><tr><td><?= e($c) ?></td><td><?= e($n) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
<?php endif; ?>
<?php layout_foot();
