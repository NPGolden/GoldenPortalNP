<?php
/** General purpose transport — a request without purchase order or delivery note, by the people the Management named.   GAS-CP-R97-411
 *  ?p=transport_request[&page=]   The request goes to «To be programmed» of Transport & drivers; the person follows it here. */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('drv_gp_can') || !drv_gp_can()) { http_response_code(403); layout_head(t('drv.gp_title'), 'transport_request'); echo '<div class="card"><div class="empty">' . tt(function_exists('drv_has') && !drv_has() ? 'drv.need_db' : 'drv.gp_noaccess') . '</div></div>'; layout_foot(); return; }
layout_head(t('drv.gp_title'), 'transport_request');
$rows = drv_gp_mine(); [$pageRows, $bar] = page_list($rows, 'transport_request', []); $left = max(0, DRV_GP_PER_DAY - drv_gp_today());
?>
<div class="page-head"><div><h1>🚚 <?= tt('drv.gp_title') ?></h1><p class="lede"><?= tt('drv.gp_lede') ?></p></div>
  <?php if (drv_can()): ?><div class="btn-row"><a class="btn btn--ghost" href="<?= url('drivers') ?>"><?= tt('drv.title') ?> ›</a></div><?php endif; ?></div>
<div class="card"><h2><?= tt('drv.gp_new') ?></h2>
  <form method="post" action="<?= url('transport_request') ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="drv_gp_new">
    <div class="form-grid">
      <div class="field" style="grid-column:1/-1;"><label><?= tt('drv.f_title') ?> *</label><input name="title" maxlength="200" required placeholder="<?= tt('drv.gp_title_ph') ?>"></div>
      <div><div class="field"><label>📦 <?= tt('drv.f_from') ?> *</label><input name="from_name" maxlength="160" required></div>
        <div class="field"><label><?= tt('drv.f_addr') ?></label><input name="from_addr" maxlength="255"></div>
        <div class="field"><label><?= tt('drv.f_contact') ?></label><input name="from_contact" maxlength="160"></div></div>
      <div><div class="field"><label>🏁 <?= tt('drv.f_to') ?> *</label><input name="to_name" maxlength="160" required></div>
        <div class="field"><label><?= tt('drv.f_addr') ?></label><input name="to_addr" maxlength="255"></div>
        <div class="field"><label><?= tt('drv.f_contact') ?></label><input name="to_contact" maxlength="160"></div></div>
      <div class="field"><label><?= tt('drv.gp_when') ?></label><input type="date" name="ready_date" min="<?= e(drv_today()) ?>"></div>
      <div class="field"><label><?= tt('drv.f_window') ?></label><div style="display:flex;gap:8px;"><input type="time" name="win_from" aria-label="<?= tt('drv.f_window') ?>"><input type="time" name="win_to" aria-label="<?= tt('drv.f_window') ?>"></div></div>
      <div class="field" style="grid-column:1/-1;"><label><?= tt('drv.gp_note') ?></label><textarea name="note" rows="2" maxlength="600" data-plain></textarea></div>
    </div>
    <div class="btn-row"><button class="btn btn--gold" type="submit"<?= $left ? '' : ' disabled' ?>><?= tt('drv.gp_send') ?></button> <span class="hint" style="display:inline;"><?= e(t('drv.gp_left', ['n' => $left, 'm' => DRV_GP_PER_DAY])) ?></span></div>
  </form></div>
<div class="card"><h2><?= tt('drv.gp_mine') ?> <span class="hint">(<?= count($rows) ?>)</span></h2>
  <?php if (!$rows): ?><div class="empty"><?= tt('drv.gp_none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl"><caption class="hint" style="caption-side:bottom;text-align:left;padding-top:6px;"><?= tt('drv.gp_tbl') ?></caption>
    <thead><tr><th><?= tt('drv.gp_c_no') ?></th><th><?= tt('drv.f_title') ?></th><th><?= tt('drv.f_from') ?></th><th><?= tt('drv.f_to') ?></th><th><?= tt('drv.gp_c_plan') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($pageRows as $j): ?><tr>
    <td><span style="font-family:var(--mono);"><?= e((string)$j['job_no']) ?></span><br><?= drv_pill((string)$j['status']) ?></td>
    <td><?= e((string)$j['title']) ?><br><span class="hint"><?= e(fmt_datetime((string)$j['created_at'])) ?></span></td>
    <td><?= e((string)$j['from_name']) ?><br><span class="hint"><?= e((string)$j['from_addr']) ?></span></td>
    <td><?= e((string)$j['to_name']) ?><br><span class="hint"><?= e((string)$j['to_addr']) ?></span></td>
    <td><?= $j['driver_name'] !== '' ? e((string)$j['driver_name']) . '<br><span class="hint">' . e(drv_when($j)) . '</span>' : '<span class="hint">' . tt('drv.gp_wait') . '</span>' ?><?= $j['status'] === 'cancelled' || $j['status'] === 'failed' ? '<br><span class="hint">' . e((string)($j['fail_note'] ?? '')) . '</span>' : '' ?></td>
    <td class="num"><?php if ($j['status'] === 'pool'): ?><form method="post" action="<?= url('transport_request') ?>" data-lock style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="drv_gp_cancel"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><button class="btn btn--sm btn--ghost" type="submit"><?= tt('drv.gp_cancel') ?></button></form><?php endif; ?></td>
  </tr><?php endforeach; ?></tbody></table></div><?= $bar ?><?php endif; ?>
</div>
<?php layout_foot();
