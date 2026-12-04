<?php
/** The reports of one incident to the customer and the button to make the next one.   GAS-CP-R97-346
 *  Set $hsrSrc ('qhsinc' | 'sf') and $hsrId before requiring. Shown only to those who may report the incident. */
if (!function_exists('hsr_has') || !hsr_has()) return;
$hsS_ = hsr_source((string)$hsrSrc, (int)$hsrId); if (!$hsS_) return; $hsL_ = hsr_of_source((string)$hsrSrc, (int)$hsrId);
?>
<div class="card" id="hsr">
  <div class="card-head"><h2>📣 <?= tt('hsr.card_title') ?> <span class="count"><?= count($hsL_) ?></span></h2>
    <div class="btn-row"><?php if ($hsS_['customer_id']): ?><a class="btn btn--gold btn--sm" href="<?= url('hsr_list', ['src' => $hsrSrc, 'sid' => (int)$hsrId]) ?>">📣 <?= tt('hsr.report_btn') ?></a><?php endif; ?></div></div>
  <?php if (!$hsS_['customer_id']): ?><p class="hint">⚠ <?= tt('hsr.e_customer') ?></p><?php else: ?><p class="hint"><?= e(t('hsr.card_hint', ['c' => $hsS_['customer']])) ?></p><?php endif; ?>
  <?php if ($hsL_): ?><div class="table-scroll"><table class="tbl" data-nosort><thead><tr><th><?= tt('hsr.c_report') ?></th><th><?= tt('hsr.c_stage') ?></th><th><?= tt('acd.c_made') ?></th><th><?= tt('th.status') ?></th></tr></thead><tbody>
    <?php foreach ($hsL_ as $x_): ?><tr><td><a href="<?= url('hsr_doc', ['id' => (int)$x_['id']]) ?>"><b class="mono"><?= e((string)$x_['doc_no']) ?></b></a></td><td><?= tt('hsr.st_' . $x_['stage']) ?></td><td class="hint"><?= e(fmt_date((string)$x_['created_at'])) ?> · <?= e((string)$x_['created_name']) ?></td>
      <td><?= hsr_pill((string)$x_['status']) ?><?= $x_['decided_at'] ? ' <span class="hint">' . e((string)$x_['decided_name']) . ' · ' . e(fmt_date((string)$x_['decided_at'])) . '</span>' : '' ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>
