<?php
/** History cards (GAS-CP-R97-406). On the page of a person ($crmHist = ['contact' => id]): where he worked, with dates. On the page of a vessel
 *  ($crmHist = ['vessel' => id]): the organisations that were related to the vessel before (manager, owner's representative …). */
if (!function_exists('crm_hist_has') || !crm_hist_has() || !crm_can()) return;
if (!empty($crmHist['vessel'])) { $vr_ = crm_vessel_roles_past((int)$crmHist['vessel']); if (!$vr_) return; ?>
<div class="card" id="crm-vroles"><h2>🕘 <?= tt('crm.hi_vessel') ?> <span class="count"><?= count($vr_) ?></span></h2>
  <div class="table-scroll"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach ($vr_ as $x_): ?><tr><td><a href="<?= url('crm_account', ['id' => (int)$x_['company_id']]) ?>"><?= e((string)$x_['company_name']) ?></a></td><td><?= e(function_exists('vm_role_label') ? vm_role_label((string)$x_['role']) : (string)$x_['role']) ?></td><td class="date"><?= $x_['date_from'] ? e(fmt_date((string)$x_['date_from'])) : '…' ?> – <?= e(fmt_date((string)$x_['date_to'])) ?></td><td class="hint"><?= e((string)$x_['note']) ?></td></tr><?php endforeach; ?></tbody></table></div>
  <p class="hint"><?= tt('crm.hi_vessel_hint') ?></p></div>
<?php return; }
$hc_ = (int)($crmHist['contact'] ?? 0); if (!$hc_) return; $hr_ = crm_ct_history($hc_); $cos_ = function_exists('co_all') ? co_all(false) : []; ?>
<div class="card" id="crm-hist"><h2>🕘 <?= tt('crm.hi_person') ?> <span class="count"><?= count($hr_) ?></span></h2>
  <?php if (!$hr_): ?><div class="empty"><?= tt('crm.hi_none') ?></div><?php else: ?><div class="table-scroll"><table class="tbl tbl--compact tbl--wrap"><tbody><?php foreach ($hr_ as $x_): ?><tr>
    <td><?= $x_['company_id'] ? '<a href="' . url('crm_account', ['id' => (int)$x_['company_id']]) . '">' . e((string)($x_['co_now'] ?: $x_['company_name'])) . '</a>' : e((string)$x_['company_name']) ?><?= $x_['position'] !== '' ? '<br><span class="hint">' . e((string)$x_['position']) . '</span>' : '' ?></td>
    <td class="date"><?= $x_['date_from'] ? e(fmt_date((string)$x_['date_from'])) : '…' ?> – <?= $x_['date_to'] ? e(fmt_date((string)$x_['date_to'])) : pill('green', t('crm.hi_now')) ?></td><td class="hint"><?= e((string)$x_['note']) ?></td>
    <td style="width:40px;"><?php if (crm_manage() && $x_['date_to']): ?><form method="post" action="<?= url('contact', ['id' => $hc_]) ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_hist_delete"><input type="hidden" name="id" value="<?= (int)$x_['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="<?= tt('crm.hi_del_q') ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-danger>🗑</button></form><?php endif; ?></td>
  </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  <details style="margin-top:10px;"><summary class="btn btn--ghost btn--sm" style="display:inline-block;cursor:pointer;">+ <?= tt('crm.hi_add') ?></summary>
  <form method="post" action="<?= url('contact', ['id' => $hc_]) ?>" data-lock style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_hist_add"><input type="hidden" name="id" value="<?= $hc_ ?>">
    <div class="form-grid">
      <label><?= tt('crm.f_company') ?><select name="hist_company_id"><option value="">—</option><?php foreach ($cos_ as $c_): ?><option value="<?= (int)$c_['id'] ?>"><?= e($c_['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('crm.hi_other_org') ?><input name="hist_company" maxlength="160"></label>
      <label><?= tt('crm.hi_position') ?><input name="position" maxlength="120"></label>
      <label><?= tt('crm.hi_note') ?><input name="note" maxlength="255"></label>
      <label><?= tt('crm.tm_from') ?><input type="date" name="date_from"></label>
      <label><?= tt('crm.hi_until') ?> *<input type="date" name="date_to" required></label>
    </div>
    <div class="btn-row"><button class="btn btn--navy btn--sm" type="submit"><?= tt('btn.save') ?></button></div>
  </form></details>
  <p class="hint"><?= tt('crm.hi_person_hint') ?></p></div>
