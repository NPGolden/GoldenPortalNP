<?php
/** My transport — the collections and deliveries given to the signed-in person, in the order of the run.   GAS-CP-R97-358
 *  «Collected» and «Delivered» keep the time and, when the browser gives it, the position. No prices. */
require __DIR__ . '/_layout.php';
$u = require_staff();
layout_head(t('drv.mine'), 'my_run');
$jobs = function_exists('drv_mine') ? drv_mine() : []; $open = array_values(array_filter($jobs, fn($j) => in_array($j['status'], DRV_OPEN, true))); $route = $open ? drv_route_url(array_values(array_filter($open, fn($j) => (string)$j['plan_date'] <= drv_today()))) : '';
?>
<div class="page-head"><div><h1>🧭 <?= tt('drv.mine') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('drv.mine_lede') ?></p></div>
  <div class="btn-row"><?php if ($route !== ''): ?><a class="btn btn--gold" href="<?= e($route) ?>" target="_blank" rel="noopener noreferrer">🗺 <?= tt('drv.route') ?></a><?php endif; ?><?php if (drv_can()): ?><a class="btn btn--ghost" href="<?= url('drivers') ?>">🚚 <?= tt('drv.title') ?></a><?php endif; ?></div></div>
<?php if (!$jobs): ?><div class="card"><div class="empty"><?= tt('drv.mine_none') ?></div></div><?php endif; ?>
<?php $n_ = 0; foreach ($jobs as $j): $isOpen = in_array($j['status'], DRV_OPEN, true); if ($isOpen) $n_++; $lines = drv_lines($j); $next = $j['status'] === 'planned' ? 'collected' : 'delivered'; ?>
<div class="card" style="border-left:4px solid <?= $j['status'] === 'delivered' ? '#2E7D32' : ($j['status'] === 'collected' ? '#1F3A5F' : '#C9A227') ?>;">
  <h2 style="margin-bottom:4px;"><?= $isOpen ? $n_ . '. ' : '' ?><?= e((string)$j['title']) ?> <?= drv_pill((string)$j['status']) ?></h2>
  <p class="hint" style="margin:0 0 6px;"><span style="font-family:var(--mono);"><?= e((string)$j['job_no']) ?></span> · <?= e(drv_when($j)) ?><?= (string)$j['vehicle'] !== '' ? ' · ' . e((string)$j['vehicle']) : '' ?><?= $isOpen && (string)$j['plan_date'] < drv_today() ? ' ' . pill('bad', t('drv.late')) : '' ?></p>
  <?php foreach ([['from', '📦', 'drv.f_from'], ['to', '🏁', 'drv.f_to']] as [$s_, $ic_, $lb_]): $m_ = drv_map_url(drv_point($j, $s_)); ?>
  <p style="margin:4px 0;"><?= $ic_ ?> <span class="hint"><?= tt($lb_) ?></span> <b><?= e((string)$j[$s_ . '_name']) ?></b><br><?= e((string)$j[$s_ . '_addr']) ?><?= (string)$j[$s_ . '_contact'] !== '' ? ' · ' . e((string)$j[$s_ . '_contact']) : '' ?> <?php if ($m_ !== ''): ?><a href="<?= e($m_) ?>" target="_blank" rel="noopener noreferrer">📍 <?= tt('drv.map') ?></a><?php endif; ?></p><?php endforeach; ?>
  <?php if (function_exists('drv_x_has') && drv_x_has()): if (($j['pay_mode'] ?? 'none') === 'driver'): ?><p style="margin:6px 0;padding:8px 10px;border-radius:8px;background:#FDECEC;border:1px solid #E7A9A9;font-weight:700;">💶 <?= e(drv_pay_text($j)) ?></p><?php elseif (($j['pay_mode'] ?? 'none') === 'paid'): ?><p style="margin:6px 0;">💶 <?= pill('green', drv_pay_text($j)) ?></p><?php endif; if ((string)($j['ref_no'] ?? '') !== ''): ?><p style="margin:4px 0;">🔖 <span class="hint"><?= tt('drv.f_ref') ?></span> <b style="font-family:var(--mono);"><?= e((string)$j['ref_no']) ?></b></p><?php endif; endif;   /* R97-385 */ ?>
  <?php if ((string)$j['note'] !== ''): ?><p class="note"><?= e((string)$j['note']) ?></p><?php endif; ?>
  <?php if ($lines): ?><details><summary><?= tt('drv.lines') ?> (<?= count($lines) ?>)</summary><table class="tbl tbl--wrap" data-nosort><tbody><?php foreach ($lines as $l): ?><tr><td><?= e($l['description']) ?></td><td class="num"><?= e($l['qty'] . ' ' . $l['unit']) ?></td></tr><?php endforeach; ?></tbody></table></details><?php endif; ?>
  <?php if ($j['collected_at']): ?><p class="hint" style="margin:4px 0;">✔ <?= tt('drv.s_collected') ?> <?= drv_stamp($j, 'c') ?><?= $j['delivered_at'] ? ' · ✔ ' . tt('drv.s_delivered') . ' ' . drv_stamp($j, 'd') : '' ?></p><?php endif; ?>
  <?php if ($isOpen): ?>
  <form method="post" action="<?= url('my_run') ?>" data-lock data-drv-geo class="btn-row" style="margin-top:8px;"><?= csrf_field() ?><input type="hidden" name="action" value="drv_mark"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><input type="hidden" name="what" value="<?= $next ?>"><input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="acc">
    <?php if ($next === 'delivered'): ?><input name="received_by" maxlength="120" placeholder="<?= tt('drv.received_by') ?>" style="max-width:220px;"><?php endif; ?>
    <button class="btn btn--gold" type="submit">✔ <?= tt($next === 'collected' ? 'drv.b_collected' : 'drv.b_delivered') ?></button></form>
  <details style="margin-top:6px;"><summary class="hint"><?= tt('drv.b_failed') ?></summary><form method="post" action="<?= url('my_run') ?>" data-lock class="btn-row"><?= csrf_field() ?><input type="hidden" name="action" value="drv_mark"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><input type="hidden" name="what" value="failed"><input name="note" maxlength="300" required placeholder="<?= tt('drv.reason') ?>"> <button class="btn btn--ghost btn--sm" type="submit"><?= tt('drv.b_failed') ?></button></form></details>
  <?php endif; ?>
</div>
<?php endforeach; ?>
<p class="hint">🔒 <?= tt('drv.mine_privacy') ?></p>
<script nonce="<?= csp_nonce() ?>">document.querySelectorAll('form[data-drv-geo]').forEach(function (f) { var sent = false; f.addEventListener('submit', function (ev) { if (sent || !navigator.geolocation) return; ev.preventDefault(); ev.stopImmediatePropagation(); var go = function () { if (sent) return; sent = true; f.submit(); };
  var t = setTimeout(go, 7000); navigator.geolocation.getCurrentPosition(function (p) { clearTimeout(t); f.elements.lat.value = p.coords.latitude; f.elements.lng.value = p.coords.longitude; f.elements.acc.value = Math.round(p.coords.accuracy || 0); go(); }, function () { clearTimeout(t); go(); }, { enableHighAccuracy: true, timeout: 6000, maximumAge: 30000 }); }, true); });</script>
<?php layout_foot();
