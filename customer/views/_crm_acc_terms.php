<?php
/** Account page › agreed terms of the customer and people who moved on (GAS-CP-R97-406). Included by crm_account.php with $crmAcc and $id (the organisation). */
if (!function_exists('crm_terms_has') || !crm_terms_has()) return;
$tms_ = crm_terms($id); $mg_ = crm_manage(); $fp_ = crm_co_former_people($id); $et_ = (int)($_GET['term'] ?? 0); $ET_ = null; foreach ($tms_ as $x_) if ((int)$x_['id'] === $et_) $ET_ = $x_;
$tp_ = ['valid' => 'green', 'ending' => 'gold', 'future' => 'blue', 'ended' => 'mute']; $s_ = fn($a, $b) => (string)$a === (string)$b ? ' selected' : '';
?>
<div class="grid grid-2" id="acc-terms">
  <div class="card" style="min-width:0;">
    <h2>🤝 <?= tt('crm.tm_title') ?> <span class="count"><?= count($tms_) ?></span></h2>
    <?php if (!$tms_): ?><div class="empty"><?= tt('crm.tm_none') ?></div><?php else: ?><div class="table-scroll" style="max-height:320px;overflow:auto;"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach ($tms_ as $x_): $st_ = crm_term_state($x_); ?><tr<?= $st_ === 'ended' ? ' style="opacity:.6;"' : '' ?>>
      <td><b><?= e((string)$x_['title']) ?></b><?= $x_['value'] ? ' — <b>' . e((string)$x_['value']) . '</b>' : '' ?><br><span class="hint"><?= tt('crm.tm_k_' . $x_['kind']) ?><?= $x_['doc_ref'] ? ' · ' . e((string)$x_['doc_ref']) : '' ?><?= (string)$x_['details'] !== '' ? ' · ' . e(mb_substr((string)$x_['details'], 0, 200)) : '' ?></span></td>
      <td class="date"><?= $x_['valid_from'] ? e(fmt_date((string)$x_['valid_from'])) : '…' ?> – <?= $x_['valid_to'] ? e(fmt_date((string)$x_['valid_to'])) : '…' ?><br><?= pill($tp_[$st_], t('crm.tm_s_' . $st_)) ?></td>
      <?php if ($mg_): ?><td style="width:40px;"><a class="btn btn--ghost btn--sm" href="<?= url('crm_account', ['id' => $id, 'term' => (int)$x_['id']]) ?>#acc-terms">✎</a></td><?php endif; ?>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <?php if ($mg_): ?><details<?= $ET_ ? ' open' : '' ?> style="margin-top:10px;"><summary class="btn btn--ghost btn--sm" style="display:inline-block;cursor:pointer;"><?= $ET_ ? '✎ ' . e((string)$ET_['title']) : '+ ' . tt('crm.tm_new') ?></summary>
    <form method="post" action="<?= url('crm_account', ['id' => $id]) ?>" data-lock style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_term_save"><input type="hidden" name="id" value="<?= (int)($ET_['id'] ?? 0) ?>"><input type="hidden" name="company_id" value="<?= $id ?>">
      <div class="form-grid">
        <label class="span2"><?= tt('crm.f_title') ?> *<input name="title" maxlength="200" required value="<?= e((string)($ET_['title'] ?? '')) ?>" placeholder="<?= tt('crm.tm_title_ph') ?>"></label>
        <label><?= tt('crm.tm_kind') ?><select name="kind" data-nosearch><?php foreach (CRM_TERM_KINDS as $k_): ?><option value="<?= $k_ ?>"<?= $s_($ET_['kind'] ?? 'rate', $k_) ?>><?= tt('crm.tm_k_' . $k_) ?></option><?php endforeach; ?></select></label>
        <label><?= tt('crm.tm_value') ?><input name="value" maxlength="120" value="<?= e((string)($ET_['value'] ?? '')) ?>" placeholder="<?= tt('crm.tm_value_ph') ?>"></label>
        <label><?= tt('crm.tm_from') ?><input type="date" name="valid_from" value="<?= e((string)($ET_['valid_from'] ?? '')) ?>"></label>
        <label><?= tt('crm.tm_to') ?><input type="date" name="valid_to" value="<?= e((string)($ET_['valid_to'] ?? '')) ?>"></label>
        <label class="span2"><?= tt('crm.tm_doc') ?><input name="doc_ref" maxlength="120" value="<?= e((string)($ET_['doc_ref'] ?? '')) ?>"></label>
        <label class="span2"><?= tt('crm.tm_details') ?><textarea name="details" rows="3" data-plain maxlength="6000"><?= e((string)($ET_['details'] ?? '')) ?></textarea></label>
      </div>
      <div class="btn-row"><button class="btn btn--navy btn--sm" type="submit"><?= tt('btn.save') ?></button></div>
    </form>
    <?php if ($ET_): ?><form method="post" action="<?= url('crm_account', ['id' => $id]) ?>" class="inline" data-lock style="margin-top:6px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_term_delete"><input type="hidden" name="id" value="<?= (int)$ET_['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="<?= tt('crm.tm_del_q') ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-danger>🗑 <?= tt('btn.delete') ?></button></form><?php endif; ?>
    </details><?php endif; ?>
    <p class="hint"><?= tt('crm.tm_hint') ?></p>
  </div>
  <div class="card" style="min-width:0;">
    <h2>🚪 <?= tt('crm.hi_former') ?> <span class="count"><?= count($fp_) ?></span></h2>
    <?php if (!$fp_): ?><div class="empty"><?= tt('crm.hi_former_none') ?></div><?php else: ?><div class="table-scroll" style="max-height:320px;overflow:auto;"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach ($fp_ as $x_): ?><tr><td><a href="<?= url('contact', ['id' => (int)$x_['contact_id']]) ?>#crm-hist">👤 <?= e((string)$x_['full_name']) ?></a><?= $x_['position'] !== '' ? '<br><span class="hint">' . e((string)$x_['position']) . '</span>' : '' ?></td><td class="date hint"><?= $x_['date_from'] ? e(fmt_date((string)$x_['date_from'])) : '…' ?> – <?= e(fmt_date((string)$x_['date_to'])) ?></td><td><?= $x_['now_company'] ? '→ ' . e((string)$x_['now_company']) : '' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <p class="hint"><?= tt('crm.hi_former_hint') ?></p>
  </div>
</div>
