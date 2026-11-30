<?php
/** Card: reports of staff about equipment they hold that is not registered in their name (GAS-CP-R97-300). Needs $eqrBack ('hr' | 'inv'). Shown to IT, the warehouse and administrators. */
$eqrRows = function_exists('eqr_open') ? eqr_open() : []; if ($eqrRows): ?>
<div class="card" id="eq-reports" style="border-left:4px solid var(--cp-gold,#C9A227);">
  <h2>📨 <?= tt('eqr.inbox_h') ?> <span class="count"><?= count($eqrRows) ?></span></h2>
  <p class="hint"><?= tt('eqr.inbox_hint') ?></p>
  <div class="table-scroll"><table class="tbl tbl--wrap" data-nosort><thead><tr><th><?= tt('th.date') ?></th><th><?= tt('eqr.c_person') ?></th><th><?= tt('hre.category') ?></th><th><?= tt('hre.description') ?></th><th><?= tt('hre.serial') ?> / <?= tt('hre.tag') ?></th><th style="min-width:300px;"><?= tt('eqr.c_answer') ?></th></tr></thead><tbody>
  <?php foreach ($eqrRows as $x): ?><tr>
    <td style="white-space:nowrap;"><?= e(fmt_date(substr((string)$x['created_at'], 0, 10))) ?></td>
    <td><?php if (function_exists('hre_reg_can') && hre_reg_can()): ?><a href="<?= url('hr_person', ['id' => (int)$x['person_id'], 'tab' => 'eq']) ?>"><b><?= e($x['person']) ?></b></a><?php else: ?><b><?= e($x['person']) ?></b><?php endif; ?></td>
    <td><?= e(hre_cat_icon((string)$x['category']) . ' ' . hre_cat_label((string)$x['category'])) ?></td>
    <td><b><?= e($x['description']) ?></b><?= $x['since_on'] ? '<br><span class="hint">' . e(t('eqr.since') . ' ' . fmt_date($x['since_on'])) . '</span>' : '' ?><?= (string)$x['note'] !== '' ? '<br><span class="hint">' . e($x['note']) . '</span>' : '' ?></td>
    <td class="mono"><?= e(trim((string)$x['serial_no'] . ((string)$x['asset_tag'] !== '' ? ' / ' . $x['asset_tag'] : ''), ' /')) ?: '<span class="hint">—</span>' ?><?php if ((string)$x['asset_tag'] !== '' || (string)$x['serial_no'] !== ''): if (function_exists('eqp_can_view') && eqp_can_view()): ?><br><a class="hint" href="<?= url('inv_equipment', ['q' => (string)($x['asset_tag'] ?: $x['serial_no'])]) ?>">🔎 <?= tt('eqp.title') ?></a><?php endif; endif; ?></td>
    <td><form method="post" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="hre_report_close"><input type="hidden" name="report_id" value="<?= (int)$x['id'] ?>"><input type="hidden" name="back" value="<?= e($eqrBack ?? 'inv') ?>">
      <input name="answer" maxlength="500" placeholder="<?= tt('eqr.answer_ph') ?>" style="width:100%;margin-bottom:4px;">
      <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit" name="outcome" value="done">✔ <?= tt('eqr.btn_done') ?></button><button class="btn btn--ghost btn--sm" type="submit" name="outcome" value="rejected">✕ <?= tt('eqr.btn_reject') ?></button></div></form></td>
  </tr><?php endforeach; ?>
  </tbody></table></div>
</div>
<?php endif; ?>
