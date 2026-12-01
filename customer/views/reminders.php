<?php
/** My reminders (GAS-CP-R97-310): the personal reminders of the signed-in member of staff — add one with a timer or a clock time, see what is open, answer or remove it. Nobody else sees them. */
require __DIR__ . '/_layout.php';
$u = require_staff(); $ok = function_exists('rem_can') && rem_can(); $uid = (int)$u['id'];
$L = $ok ? rem_list($uid) : ['open' => [], 'done' => []]; $st = $ok ? rem_state($uid) : ['today' => 0]; $now = time();
$when = function (int $ts): string { $d = (new DateTime('@' . $ts))->setTimezone(rem_tz()); return $d->format('Y-m-d') === (new DateTime('now', rem_tz()))->format('Y-m-d') ? $d->format('H:i') : fmt_date($d->format('Y-m-d')) . ' ' . $d->format('H:i'); };
layout_head(t('rem.title'), 'dashboard');
?>
<div class="page-head"><div><h1>⏰ <?= tt('rem.title') ?></h1><p class="lede" style="margin-bottom:0;"><?= e(t('rem.lede', ['n' => REM_MAX_DAY])) ?></p></div></div>
<?php if (!$ok): ?><div class="flash flash--warn"><?= tt('rem.need_db') ?></div><?php else: ?>
<div class="card" style="border-left:4px solid var(--cp-gold,#C9A227);">
  <h2>＋ <?= tt('rem.new_h') ?> <span class="hint" style="font-weight:400;"><?= e(t('rem.today_n', ['n' => (int)$st['today'], 'm' => REM_MAX_DAY])) ?></span></h2>
  <form method="post" action="<?= url('reminders') ?>" data-lock id="rem-new"><?= csrf_field() ?><input type="hidden" name="action" value="rem_add"><input type="hidden" name="tz_off" id="rem-tz" value="">
    <div class="grid grid-3">
      <div class="field" style="grid-column: span 3;"><label><?= tt('rem.f_text') ?></label><input name="body" maxlength="<?= REM_TEXT ?>" required autocomplete="off" placeholder="<?= tt('rem.f_text_ph') ?>"></div>
      <div class="field"><label><?= tt('rem.f_minutes') ?></label><input type="number" name="minutes" id="rem-min" min="1" max="1440" step="1" inputmode="numeric" placeholder="15">
        <div class="btn-row" style="margin-top:6px;gap:4px;"><?php foreach ([5, 10, 15, 30, 45, 60, 90, 120] as $m_): ?><button type="button" class="btn btn--ghost btn--sm rem-quick" data-m="<?= $m_ ?>"><?= $m_ < 60 ? $m_ . '′' : ($m_ / 60) . ' h' ?></button><?php endforeach; ?></div></div>
      <div class="field"><label><?= tt('rem.f_at') ?></label><input type="time" name="at" id="rem-at"></div>
      <div class="field"><label><?= tt('rem.f_date') ?></label><input type="date" name="date" id="rem-date" min="<?= e(rem_day($now)) ?>" max="<?= e(rem_day($now + REM_MAX_AHEAD * 86400)) ?>"></div>
    </div>
    <p class="hint"><?= tt('rem.new_hint') ?></p>
    <div class="btn-row"><button class="btn btn--gold" type="submit">⏰ <?= tt('rem.add_btn') ?></button></div>
  </form>
</div>
<div class="card">
  <h2><?= tt('rem.open_h') ?> <span class="count"><?= count($L['open']) ?></span></h2>
  <?php if (!$L['open']): ?><div class="empty"><?= tt('rem.none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--wrap" data-nosort><thead><tr><th style="width:150px;"><?= tt('rem.c_when') ?></th><th><?= tt('rem.f_text') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($L['open'] as $r): $due = (int)$r['due_ts']; $late = $due <= $now; ?>
    <tr><td><b class="mono"><?= e($when($due)) ?></b><br><span class="hint rem-left" data-due="<?= $due ?>"><?= $late ? e(t('rem.due_now')) : '' ?></span><?= (int)$r['snoozes'] ? ' <span class="hint">💤 ' . (int)$r['snoozes'] . '</span>' : '' ?></td>
      <td><?= e($r['body']) ?></td>
      <td class="row-actions" style="white-space:nowrap;text-align:right;">
        <form method="post" action="<?= url('reminders') ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="rem_done"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn--gold btn--sm" type="submit">✔ <?= tt('rem.ok') ?></button></form>
        <form method="post" action="<?= url('reminders') ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="rem_snooze"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><select name="min" data-nosearch aria-label="<?= tt('rem.snooze') ?>" style="width:auto;display:inline-block;"><?php foreach (REM_SNOOZE as $m_): ?><option value="<?= $m_ ?>"<?= $m_ === 10 ? ' selected' : '' ?>><?= $m_ < 60 ? $m_ . '′' : '1 h' ?></option><?php endforeach; ?></select> <button class="btn btn--ghost btn--sm" type="submit">💤 <?= tt('rem.snooze') ?></button></form>
        <form method="post" action="<?= url('reminders') ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="rem_delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn--ghost btn--sm btn--danger-ghost" type="submit" aria-label="<?= tt('btn.delete') ?>">✕</button></form>
      </td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
<?php if ($L['done']): ?>
<details class="card"><summary style="cursor:pointer;font-weight:700;"><?= tt('rem.done_h') ?> <span class="count"><?= count($L['done']) ?></span></summary>
  <table class="tbl tbl--compact tbl--wrap" data-nosort style="margin-top:8px;"><tbody><?php foreach ($L['done'] as $r): ?><tr><td class="hint mono" style="width:150px;"><?= e($when((int)$r['due_ts'])) ?></td><td><?= e($r['body']) ?></td></tr><?php endforeach; ?></tbody></table>
</details>
<?php endif; ?>
<p class="hint">🔒 <?= tt('rem.private') ?></p>
<script nonce="<?= csp_nonce() ?>">
(function () {
  var tz = document.getElementById('rem-tz'); if (tz) tz.value = new Date().getTimezoneOffset();
  var mi = document.getElementById('rem-min'), at = document.getElementById('rem-at'), da = document.getElementById('rem-date');
  document.querySelectorAll('.rem-quick').forEach(function (b) { b.addEventListener('click', function () { mi.value = b.dataset.m; at.value = ''; da.value = ''; }); });
  if (mi) mi.addEventListener('input', function () { if (mi.value) { at.value = ''; da.value = ''; } }); if (at) at.addEventListener('input', function () { if (at.value) mi.value = ''; });
  var off = <?= (int)$now ?> * 1000 - Date.now(), late = <?= json_encode(t('rem.due_now'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  function paint() { document.querySelectorAll('.rem-left').forEach(function (e) { var s = Math.round((+e.dataset.due * 1000 - (Date.now() + off)) / 1000); if (s <= 0) { e.textContent = late; return; } var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = s % 60; e.textContent = (h ? h + ' h ' : '') + (h || m ? m + '′ ' : '') + (h ? '' : x + '″'); }); }
  paint(); setInterval(paint, 1000);
})();
</script>
<?php endif; ?>
<?php layout_foot(); ?>
