<?php
/** Settings › System › Website (GAS-CP-R90-001): the statistics feed key for goldenas.com.gr and a preview of the four numbers it serves. */
require __DIR__ . '/_layout.php';
$u = require_cp_admin();
$key = (string)cp_setting('web_site_key', ''); $last = (string)cp_setting('web_last_pull', '');
$counts = function_exists('web_has') && web_has() ? web_counts() : [];
layout_head(t('web.title'), 'admin_website');
?>
<?php settings_tabs('admin_website'); ?>
<?php if (function_exists('su_gate')) { if (!su_gate('web')) { layout_foot(); return; } echo su_bar('web'); }   /* R97-383 */ ?>
<div class="card"><h2>✉ <?= tt('web.mail') ?></h2>
  <?php $tr = function_exists('cp_mail_transport') ? cp_mail_transport() : 'mail'; ?>
  <p><?= $tr === 'graph' ? pill('green', t('web.mail_graph', ['from' => (string)cfg('graph.from')])) : ($tr === 'smtp' ? pill('green', t('web.mail_smtp', ['host' => (string)cfg('smtp.host'), 'user' => (string)cfg('smtp.user')])) : pill('gold', t('web.mail_phpmail'))) ?></p>
  <p class="hint"><?= tt('web.mail_hint') ?></p>
  <?php if (isset($_SESSION['mail_test'])): $mt = $_SESSION['mail_test']; unset($_SESSION['mail_test']); ?><p class="flash flash--<?= $mt['ok'] ? 'good' : 'bad' ?>" style="margin:8px 0;"><?= e($mt['ok'] ? t('web.mail_test_ok', ['to' => $mt['to']]) : t('web.mail_test_fail')) ?></p><?php endif; ?>
  <form method="post" class="btn-row" style="margin-top:8px;" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="web_mail_test"><button class="btn btn--sm" type="submit">✉ <?= e(t('web.mail_test_btn', ['to' => (string)(current_user()['email'] ?? '')])) ?></button><span class="hint"><?= tt('web.mail_test_hint') ?></span></form>
  <?php if ($tr === 'graph' && function_exists('em_send_on')): $emOn = em_send_on(); ?>
  <hr style="margin:14px 0;border:0;border-top:1px solid var(--line);">
  <h3 style="margin:0 0 6px;">➤ <?= tt('em.adm_title') ?> <?= pill($emOn ? 'green' : 'mute', t($emOn ? 'em.adm_on' : 'em.adm_off')) ?></h3>
  <p class="hint"><?= tt('em.adm_hint') ?></p>
  <form method="post" class="btn-row" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="em_send_toggle"><input type="hidden" name="on" value="<?= $emOn ? '0' : '1' ?>"><button class="btn btn--sm<?= $emOn ? ' btn--ghost' : '' ?>" type="submit"><?= tt($emOn ? 'em.adm_switch_off' : 'em.adm_switch_on') ?></button></form>
  <?php $emRows = function_exists('em_sent_has') && em_sent_has() ? all('SELECT s.*, u.full_name FROM em_sent s LEFT JOIN customer_users u ON u.id = s.user_id ORDER BY s.id DESC LIMIT 25') : []; if ($emRows): ?>
  <div class="table-scroll" style="margin-top:10px;"><table class="tbl" data-nosort><thead><tr><th class="date"><?= tt('em.adm_when') ?></th><th><?= tt('em.adm_who') ?></th><th><?= tt('em.to') ?></th><th><?= tt('em.subject') ?></th><th class="num">📎</th><th></th></tr></thead><tbody>
  <?php foreach ($emRows as $r): ?><tr><td class="date hint"><?= e(fmt_datetime((string)$r['created_at'])) ?></td><td><?= e((string)($r['full_name'] ?: $r['mailbox'])) ?></td><td class="hint"><?= e(mb_strimwidth((string)$r['to_list'], 0, 90, '…')) ?></td><td><?= e((string)$r['subject']) ?></td><td class="num"><?= (int)$r['n_atts'] ?></td><td><?= (int)$r['ok'] ? pill('green', t((string)$r['note'] === 'draft' ? 'em.adm_draft' : 'em.adm_sent')) : pill('red', t('em.adm_failed')) . ' <span class="hint">' . e((string)$r['note']) . '</span>' ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
  <?php endif; ?>
</div>
<h2 class="settings-h"><?= tt('web.title') ?></h2>
<div class="card">
  <h2>🌐 <?= tt('web.feed') ?></h2>
  <p class="hint"><?= tt('web.feed_hint') ?></p>
  <?php if ($counts): ?>
  <div class="kpi kpi--4" style="margin:12px 0;">
    <div class="stat"><b><?= (int)$counts['vessels_year'] ?></b><span class="s"><?= e(t('act.fleet_year', ['y' => $counts['year']])) ?></span></div>
    <div class="stat"><b><?= (int)$counts['vessels_30d'] ?></b><span class="s"><?= tt('act.fleet_month') ?></span></div>
    <div class="stat"><b><?= (int)$counts['new_vessels_year'] ?></b><span class="s"><?= e(t('act.new_vessels', ['y' => $counts['year']])) ?></span></div>
    <div class="stat"><b><?= (int)$counts['active_vessels'] ?></b><span class="s"><?= tt('act.vessels_total') ?></span></div>
  </div>
  <?php endif; ?>
  <form method="post" action="<?= url('admin_website') ?>" class="form-grid" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="web_settings_save">
    <?php $once = (string)($_SESSION['web_key_once'] ?? ''); unset($_SESSION['web_key_once']); if ($once !== '' && hash_equals($key, $once)): ?><label class="span2"><?= tt('web.key') ?> — <b><?= tt('rc.key_once') ?></b><input value="<?= e($once) ?>" readonly class="mono" style="user-select:all"><span class="hint"><?= tt('rc.key_once_hint') ?></span></label>
    <?php else: ?><label><?= tt('web.key') ?><input value="<?= $key ? e(substr($key, 0, 6)) . '…' . e(substr($key, -4)) : tt('rc.key_none') ?>" readonly><span class="hint"><?= tt('web.key_hint') ?></span></label><?php endif; ?>
    <label><?= tt('web.last_pull') ?><input value="<?= $last ? e($last) : '—' ?>" readonly></label>
    <label class="check span2"><input type="checkbox" name="web_rotate_key" value="1"> <?= $key ? tt('web.key_rotate') : tt('web.key_create') ?></label>
    <?php if ($key): ?><label class="check span2"><input type="checkbox" name="web_disable" value="1"> <?= tt('web.disable') ?></label><?php endif; ?>
    <p class="hint span2"><?= tt('web.url') ?>: <code><?= e(rtrim((string)cfg('app.url', ''), '/')) ?>/customer/web_feed.php</code> · <code>X-Site-Key</code></p>
    <div class="btn-row span2"><button class="btn btn--gold"><?= tt('btn.save') ?></button></div>
  </form>
</div>
<?php if (function_exists('kym_has') && kym_has()): $kk = (string)cp_setting('web_site_key_kyma', ''); $konce = (string)($_SESSION['web_key_once_kyma'] ?? ''); unset($_SESSION['web_key_once_kyma']); ?>
<h2 class="settings-h" id="kyma"><?= tt('kym.set_title') ?></h2>
<?php if (kym_has()): $kac = kym_auto_count(); ?>
<div class="card"><h2>🏷 <?= tt('kym.auto_title') ?> <?= pill(kym_auto_on() ? 'green' : 'mute', t(kym_auto_on() ? 'kym.auto_s_on' : 'kym.auto_s_off')) ?></h2>
  <p class="hint"><?= tt('kym.auto_hint') ?></p>
  <form method="post" action="<?= url('admin_website') ?>#kyma" class="form-grid" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="kym_auto_save">
    <label class="check span2"><input type="checkbox" name="kym_auto" value="1"<?= kym_auto_on() ? ' checked' : '' ?>> <?= tt('kym.auto_on') ?></label>
    <p class="span2"><?= e(t('kym.auto_wait', ['o' => $kac['co'], 'c' => $kac['ct']])) ?></p>
    <div class="span2 btn-row"><button class="btn btn--gold btn--sm" type="submit">✓ <?= tt('btn.save') ?></button><button class="btn btn--sm" type="submit" name="run" value="1">▶ <?= tt('kym.auto_run') ?></button></div>
  </form>
</div>
<?php endif; ?>
<div class="card"><h2>🔑 <?= tt('kym.key_title') ?> <?= pill($kk !== '' ? 'green' : 'mute', t($kk !== '' ? 'kym.connected' : 'kym.not_connected')) ?></h2>
  <p class="hint"><?= tt('kym.key_hint') ?></p>
  <form method="post" action="<?= url('admin_website') ?>#kyma" class="form-grid" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="web_kyma_key">
    <?php if ($konce !== '' && hash_equals($kk, $konce)): ?><label class="span2"><?= tt('web.key') ?> — <b><?= tt('rc.key_once') ?></b><input value="<?= e($konce) ?>" readonly class="mono" style="user-select:all"><span class="hint"><?= tt('kym.key_once_hint') ?></span></label>
    <?php else: ?><label><?= tt('web.key') ?><input value="<?= $kk ? e(substr($kk, 0, 6)) . '…' . e(substr($kk, -4)) : tt('rc.key_none') ?>" readonly></label><?php endif; ?>
    <label class="check span2"><input type="checkbox" name="rotate" value="1"> <?= $kk ? tt('web.key_rotate') : tt('web.key_create') ?></label>
    <?php if ($kk): ?><label class="check span2"><input type="checkbox" name="disable" value="1"> <?= tt('kym.key_disable') ?></label><?php endif; ?>
    <p class="hint span2"><?= tt('web.url') ?>: <code><?= e(rtrim((string)cfg('app.url', ''), '/')) ?>/customer/web_feed.php</code> · <code>X-Site-Key</code> · <code>X-Site: kyma</code></p>
    <div class="btn-row span2"><button class="btn btn--gold"><?= tt('btn.save') ?></button></div>
  </form>
</div>
<div class="card"><h2>📈 <?= tt('kym.ws_title') ?> <?= pill(ws_configured('kyma') ? 'green' : 'mute', t(ws_configured('kyma') ? 'kym.connected' : 'kym.not_connected')) ?></h2>
  <p class="hint"><?= tt('kym.ws_hint') ?></p>
  <?php $kwk = ws_key('kyma'); $kwl = (string)cp_setting('ws_last_pull_kyma', ''); $kwe = (string)cp_setting('ws_last_error_kyma', ''); ?>
  <form method="post" action="<?= url('admin_website') ?>#kyma" class="form-grid" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="ws_settings_save"><input type="hidden" name="site" value="kyma">
    <label><?= tt('ws.feed_url') ?><input name="ws_feed_url" value="<?= e((string)cp_setting('ws_feed_url_kyma', '')) ?>" placeholder="https://kyma-marinepower.eu/api/stats-feed.php"></label>
    <label><?= tt('ws.feed_key') ?><input name="ws_feed_key" value="" placeholder="<?= $kwk ? e(substr($kwk, 0, 6)) . '…' . e(substr($kwk, -4)) : tt('rc.key_none') ?>" autocomplete="off"><span class="hint"><?= tt('ws.feed_key_hint') ?></span></label>
    <label><?= tt('ws.last_pull') ?><input value="<?= $kwl ? e(fmt_datetime($kwl)) : '—' ?>" readonly></label>
    <label><?= tt('ws.last_error') ?><input value="<?= $kwe ? e($kwe) : '—' ?>" readonly></label>
    <?php if ($kwk): ?><label class="check span2"><input type="checkbox" name="ws_clear_key" value="1"> <?= tt('ws.clear_key') ?></label><?php endif; ?>
    <div class="btn-row span2"><button class="btn btn--gold"><?= tt('btn.save') ?></button><?php if ($kwk): ?><a class="btn" href="<?= url('web_stats', ['site' => 'kyma']) ?>"><?= tt('ws.open') ?> →</a><?php endif; ?></div>
  </form>
  <p class="hint" style="margin-top:10px;"><?= tt('kym.nl_where') ?></p>
</div>
<?php endif; ?>
<div class="card"><h2>📈 <?= tt('ws.title') ?></h2>
  <p class="hint"><?= tt('ws.settings_hint') ?></p>
  <?php $wsk = function_exists('ws_key') ? ws_key() : ''; $wsl = (string)cp_setting('ws_last_pull', ''); $wse = (string)cp_setting('ws_last_error', ''); ?>
  <form method="post" action="<?= url('admin_website') ?>" class="form-grid" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="ws_settings_save">
    <label><?= tt('ws.feed_url') ?><input name="ws_feed_url" value="<?= e((string)cp_setting('ws_feed_url', '')) ?>" placeholder="https://www.goldenas.com.gr/api/stats-feed.php"></label>
    <label><?= tt('ws.feed_key') ?><input name="ws_feed_key" value="" placeholder="<?= $wsk ? e(substr($wsk, 0, 6)) . '…' . e(substr($wsk, -4)) : tt('rc.key_none') ?>" autocomplete="off"><span class="hint"><?= tt('ws.feed_key_hint') ?></span></label>
    <label><?= tt('ws.last_pull') ?><input value="<?= $wsl ? e(fmt_datetime($wsl)) : '—' ?>" readonly></label>
    <label><?= tt('ws.last_error') ?><input value="<?= $wse ? e($wse) : '—' ?>" readonly></label>
    <?php if ($wsk): ?><label class="check span2"><input type="checkbox" name="ws_clear_key" value="1"> <?= tt('ws.clear_key') ?></label><?php endif; ?>
    <div class="btn-row span2"><button class="btn btn--gold"><?= tt('btn.save') ?></button><?php if ($wsk): ?><a class="btn" href="<?= url('web_stats') ?>"><?= tt('ws.open') ?> →</a><?php endif; ?></div>
  </form>
</div>
<?php layout_foot(); ?>
