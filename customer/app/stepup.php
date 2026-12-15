<?php
/**
 * Step-up lock for the pages that hold secrets.                                             GAS-CP-R97-383
 * Such a page shows nothing and changes nothing until the signed-in person types the 6-digit code of the authenticator
 * app (two-step verification). It then locks by itself after SU_IDLE seconds without activity, in any case SU_MAX
 * seconds after the code, with the button Lock now and at sign-out. A code opens a page once; SU_TRIES wrong codes
 * give a pause of SU_WAIT seconds for the account. Accounts without two-step verification cannot open these pages.
 * A page is one «area»: its page, the right needed, and the actions that are refused while it is locked.
 * In a view:   if (!su_gate('ai')) { layout_foot(); return; }  ...  echo su_bar('ai');
 */
const SU_IDLE = 120; const SU_MAX = 1800; const SU_TRIES = 5; const SU_WAIT = 900;
function su_areas(): array {
    return [
        'erg'  => ['page' => 'ergani', 'args' => ['tab' => 'conn'], 'can' => fn() => function_exists('erg_can') && erg_can(), 'actions' => ['erg_conn', 'erg_test'], 'name' => 'stp.a_erg'],
        'ai'   => ['page' => 'admin_ai', 'args' => [], 'can' => fn() => is_cp_admin(), 'actions' => ['ai_settings_save', 'ai_test'], 'name' => 'stp.a_ai'],
        'web'  => ['page' => 'admin_website', 'args' => [], 'can' => fn() => is_cp_admin(), 'actions' => ['web_settings_save', 'web_kyma_key', 'web_mail_test', 'em_send_toggle', 'kym_auto_save', 'ws_settings_save'], 'name' => 'stp.a_web'],
        'ctp'  => ['page' => 'contacts', 'args' => [], 'can' => fn() => function_exists('ct_lock_sees') && ct_lock_sees(), 'actions' => [], 'name' => 'stp.a_ctp'],   // R97-410: a private contact; its own actions are checked in ct_lock_guard()
        'supn' => ['page' => 'sup_notes', 'args' => [], 'can' => fn() => function_exists('supn_can') && supn_can(), 'actions' => ['supn_save', 'supn_delete', 'supn_import'], 'name' => 'stp.a_supn'],
    ];
}
function su_has2fa(): bool { $u = current_user(); return $u && !empty($u['totp_enabled']) && !empty($u['totp_secret']); }
function su_open(string $area): bool {
    $u = current_user(); $s = $_SESSION['su'][$area] ?? null;
    return $u && is_array($s) && su_has2fa() && (int)$s['until'] > time() && time() - (int)$s['seen'] <= SU_IDLE && (int)$s['uid'] === (int)$u['id'];
}
function su_lock(string $area): void { unset($_SESSION['su'][$area]); }
/** Activity on an open page moves the idle time on. False = locked (and what was left of the opening is dropped). */
function su_touch(string $area): bool { if (!su_open($area)) { su_lock($area); return false; } $_SESSION['su'][$area]['seen'] = time(); return true; }
function su_record(bool $ok): void { $u = current_user(); if ($u && function_exists('login_log')) { try { login_log((int)$u['id'], (string)($u['email'] ?? ''), $ok ? 'stepup' : 'stepup_failed'); } catch (Throwable $e) {} } }
function su_unlock(string $area, string $code): void {
    $areas = su_areas(); $u = current_user(); if (!$u || !isset($areas[$area]) || !($areas[$area]['can'])()) throw new RuntimeException(t('err.noaccess'));
    if (!su_has2fa()) throw new RuntimeException(t('stp.need2fa'));
    $uid = (int)$u['id']; [$n, $at] = array_map('intval', explode('|', (string) cp_setting('su_fail_' . $uid, '0|0')) + [0, 0]);
    if ($n >= SU_TRIES && time() - $at < SU_WAIT) throw new RuntimeException(t('stp.wait', ['m' => (int) ceil((SU_WAIT - (time() - $at)) / 60)]));
    if ($n >= SU_TRIES) $n = 0;
    $code = preg_replace('/\D/', '', $code); $mark = hash('sha256', $uid . '|' . $area . '|' . $code . '|' . intdiv(time(), 90));
    $ok = strlen($code) === 6 && totp_verify((string)$u['totp_secret'], $code) && !hash_equals((string) cp_setting('su_used_' . $uid . '_' . $area, ''), $mark);   // a code opens a page once
    if (!$ok) { cp_setting_set('su_fail_' . $uid, ($n + 1) . '|' . time()); su_record(false); if ($area === 'erg' && function_exists('erg_log')) erg_log('unlock', 0, 0, false, 'wrong code (' . ($n + 1) . ')'); throw new RuntimeException(t('stp.bad')); }
    if ($n) cp_setting_set('su_fail_' . $uid, '0|0'); cp_setting_set('su_used_' . $uid . '_' . $area, $mark);
    $_SESSION['su'][$area] = ['until' => time() + SU_MAX, 'seen' => time(), 'uid' => $uid]; su_record(true); if ($area === 'erg' && function_exists('erg_log')) erg_log('unlock', 0, 0, true, null);
}
/** Actions of a locked page are refused before any handler sees them. Called first in the dispatch of index.php. */
function su_guard_action(string $action): void {
    foreach (su_areas() as $k => $a) if (in_array($action, $a['actions'], true) && !su_touch($k)) { flash('bad', t('stp.first')); redirect($a['page'], $a['args']); }
}
/** R97-410: an area whose page differs per record (a private contact) says where to go back to: «page:id», from a short list. */
function su_back(string $area, array $a): array {
    if ($area === 'ctp' && preg_match('/^(contact|contact_edit):(\d{1,10})$/', (string)($_POST['su_back'] ?? ''), $m)) return [$m[1], ['id' => (int)$m[2]]];
    return [$a['page'], $a['args']];
}
function su_handle_action(string $action): bool {
    if (!in_array($action, ['su_unlock', 'su_lock', 'su_touch'], true)) return false;
    $area = (string)($_POST['area'] ?? ''); $areas = su_areas(); if (!isset($areas[$area]) || !current_user()) throw new RuntimeException(t('err.noaccess'));
    $a = $areas[$area];
    if ($action === 'su_touch') { http_response_code(su_touch($area) ? 204 : 423); exit; }   // activity seen by the page; 423 = locked
    [$bp, $ba] = su_back($area, $a);
    if ($action === 'su_lock') { su_lock($area); flash('good', t('stp.locked')); redirect($area === 'ctp' ? 'contacts' : $bp, $area === 'ctp' ? [] : $ba); }
    try { su_unlock($area, (string)($_POST['totp'] ?? '')); flash('good', t('stp.opened', ['i' => intdiv(SU_IDLE, 60)])); } catch (RuntimeException $e) { flash('bad', $e->getMessage()); }
    redirect($bp, $ba);
}
/** In a view, after layout_head(): true = open (and the idle time moved on); false = the locked card was printed. */
function su_gate(string $area, string $back = ''): bool {
    if (su_touch($area)) return true;
    $a = su_areas()[$area]; ?>
<div class="card" style="border-left:4px solid var(--gold, #C9A227);max-width:640px;">
  <h2 style="margin-top:0;">🔒 <?= e(t($a['name'])) ?> — <?= tt('stp.title') ?></h2>
  <?php if (!su_has2fa()): ?>
  <p><?= tt('stp.need2fa') ?></p><p><a class="btn" href="<?= url('account') ?>"><?= tt('stp.goto') ?></a></p>
  <?php else: ?>
  <p class="hint"><?= tt('stp.hint', ['i' => intdiv(SU_IDLE, 60)]) ?></p>
  <form method="post" action="<?= url($a['page'], $a['args']) ?>" data-lock autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="su_unlock"><input type="hidden" name="area" value="<?= e($area) ?>"><?php if ($back !== ''): ?><input type="hidden" name="su_back" value="<?= e($back) ?>"><?php endif; ?>
    <div class="field" style="max-width:220px;"><label for="su-totp"><?= tt('stp.code') ?></label><input id="su-totp" type="text" name="totp" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required autofocus></div>
    <div class="btn-row" style="margin-top:10px;"><button class="btn" type="submit"><?= tt('stp.btn') ?></button></div></form>
  <?php endif; ?>
</div>
<?php return false;
}
/** The bar of an open page: time left, Lock now, and the script that locks the page after SU_IDLE seconds without mouse or keyboard. */
function su_bar(string $area): string {
    $a = su_areas()[$area]; ob_start(); ?>
<div class="card su-bar" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;padding-top:10px;padding-bottom:10px;"><span>🔓 <?= tt('stp.idle', ['i' => intdiv(SU_IDLE, 60)]) ?> <strong id="su-left" aria-live="off"></strong></span>
  <form method="post" action="<?= url($a['page'], $a['args']) ?>" class="inline" id="su-lock-form"><?= csrf_field() ?><input type="hidden" name="action" value="su_lock"><input type="hidden" name="area" value="<?= e($area) ?>"><button class="btn btn--ghost btn--sm" type="submit"><?= tt('stp.now') ?></button></form></div>
<script nonce="<?= csp_nonce() ?>">
(function () {
  var idle = <?= (int) SU_IDLE ?>, last = Date.now(), told = Date.now(), done = false, left = document.getElementById('su-left'), f = document.getElementById('su-lock-form');
  function lock() { if (done) return; done = true; f.submit(); }
  ['mousemove', 'mousedown', 'keydown', 'input', 'scroll', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, function () { last = Date.now(); }, { passive: true }); });
  function tell() { told = Date.now(); var d = new FormData(); d.append('_csrf', f.querySelector('[name=_csrf]').value); d.append('action', 'su_touch'); d.append('area', <?= json_encode($area) ?>);
    fetch(f.getAttribute('action'), { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { if (r.status === 423) { done = true; location.reload(); } }).catch(function () {}); }
  setInterval(function () { if (done) return; var s = idle - Math.floor((Date.now() - last) / 1000); if (s <= 0) { lock(); return; }
    left.textContent = Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); if (last > told && Date.now() - told > 20000) tell(); }, 1000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden && Date.now() - last >= idle * 1000) lock(); });
})();
</script>
<?php return (string) ob_get_clean();
}
