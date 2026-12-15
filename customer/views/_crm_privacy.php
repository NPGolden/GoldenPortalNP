<?php
/** CRM › Personal data (GAS-CP-R97-407): people held without any contact for the retention period; copy of one person's data; erasure; the register.
 *   &person=<contact> — the card of one person · &page= */
if (!function_exists('crm_gdpr_has') || !crm_gdpr_has() || !crm_manage()) { echo '<div class="card"><div class="empty">' . tt('err.noaccess') . '</div></div>'; return; }
$can = crm_gdpr_can(); $m = crm_retention_months(); $pg = max(1, (int)($_GET['page'] ?? 1)); $total = (int) crm_gdpr_stale(1, 0, true); $rows = crm_gdpr_stale(CRM_PER_PAGE, ($pg - 1) * CRM_PER_PAGE); $reg = crm_gdpr_register(100);
$pid = (int)($_GET['person'] ?? 0); $P = $pid ? one('SELECT ct.id, ct.full_name, ct.email, ct.user_id, COALESCE(co.name, ct.company) AS company_name FROM contacts ct LEFT JOIN companies co ON co.id = ct.company_id WHERE ct.id = ?' . ct_lock_sql('ct') . '', [$pid]) : null; $cnt = $P ? crm_gdpr_counts($pid) : [];
$er = 0; $ex = 0; foreach ($reg as $r) { if ($r['kind'] === 'erase') $er++; else $ex++; }
?>
<div class="kpi kpi--4" style="margin-bottom:16px;">
  <div class="stat<?= $total ? ' gold' : '' ?>"><b><?= $total ?></b><?= e(t('crm.gd_k_stale', ['m' => $m])) ?></div>
  <div class="stat"><b><?= $m ?></b><?= tt('crm.gd_k_months') ?></div>
  <div class="stat"><b><?= $ex ?></b><?= tt('crm.gd_k_copies') ?></div>
  <div class="stat"><b><?= $er ?></b><?= tt('crm.gd_k_erased') ?></div>
</div>
<?php if ($P): ?>
<div class="card" id="gd-one" style="border-left:4px solid var(--cp-gold,#C89B3C);">
  <div class="card-head"><h2>🔒 <?= e((string)$P['full_name']) ?> <span class="hint" style="font-weight:400;"><?= e((string)$P['email']) ?><?= $P['company_name'] ? ' · ' . e((string)$P['company_name']) : '' ?></span></h2><a class="btn btn--ghost btn--sm" href="<?= url('crm', ['tab' => 'privacy']) ?>">✕</a></div>
  <p><?= tt('crm.gd_holds') ?> <?php if (!$cnt): ?><span class="hint"><?= tt('crm.gd_holds_none') ?></span><?php else: foreach ($cnt as $t_ => $n_): ?><?= pill('mute', $t_ . ' · ' . $n_) ?> <?php endforeach; endif; ?></p>
  <?php if (!$can): ?><div class="flash flash--warn"><?= tt('crm.gd_only') ?></div>
  <?php else: ?><div class="grid grid-2">
    <form method="post" action="<?= url('crm', ['tab' => 'privacy', 'person' => $pid]) ?>" style="min-width:0;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_gdpr_export"><input type="hidden" name="id" value="<?= $pid ?>">
      <h3>⬇ <?= tt('crm.gd_copy') ?></h3><p class="hint"><?= tt('crm.gd_copy_hint') ?></p>
      <div class="field"><label><?= tt('crm.gd_ref') ?></label><input name="ref" maxlength="200" placeholder="<?= tt('crm.gd_ref_ph') ?>"></div>
      <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('crm.gd_copy_btn') ?></button></div>
    </form>
    <form method="post" action="<?= url('crm', ['tab' => 'privacy', 'person' => $pid]) ?>" data-lock style="min-width:0;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_gdpr_erase"><input type="hidden" name="id" value="<?= $pid ?>">
      <h3>🗑 <?= tt('crm.gd_erase') ?></h3><p class="hint"><?= (int)$P['user_id'] ? tt('crm.gd_is_user') : tt('crm.gd_erase_hint') ?></p>
      <?php if (!(int)$P['user_id']): ?><div class="form-grid"><label><?= tt('crm.gd_ref') ?><input name="ref" maxlength="200" required placeholder="<?= tt('crm.gd_ref_ph') ?>"></label><label><?= e(t('crm.gd_confirm', ['n' => $pid])) ?><input name="confirm" inputmode="numeric" maxlength="10" required autocomplete="off"></label></div>
      <div class="btn-row"><button class="btn btn--ghost" type="submit" data-confirm="<?= tt('crm.gd_erase_q') ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-danger><?= tt('crm.gd_erase_btn') ?></button></div><?php endif; ?>
    </form>
  </div><?php endif; ?>
</div>
<?php endif; ?>
<div class="card">
  <h2><?= e(t('crm.gd_stale', ['m' => $m])) ?> <span class="count"><?= $total ?></span></h2><p class="hint"><?= tt('crm.gd_stale_hint') ?></p>
  <?php if (!$rows): ?><div class="empty"><?= tt('crm.gd_stale_none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--compact tbl--wrap" data-nosort><thead><tr><th><?= tt('crm.a_person') ?></th><th><?= tt('crm.f_company') ?></th><th><?= tt('crm.gd_since') ?></th><th><?= tt('crm.gd_touched') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><a href="<?= url('contact', ['id' => (int)$r['id']]) ?>"><b><?= e((string)$r['full_name']) ?></b></a><br><span class="hint"><?= e((string)$r['email']) ?></span></td><td><?= e((string)$r['company_name']) ?><?= $r['position'] ? '<br><span class="hint">' . e((string)$r['position']) . '</span>' : '' ?></td><td class="date"><?= e(fmt_date(substr((string)$r['created_at'], 0, 10))) ?></td><td class="date"><?= e(fmt_date(substr((string)$r['touched'], 0, 10))) ?></td><td style="width:120px;text-align:right;"><a class="btn btn--ghost btn--sm" href="<?= url('crm', ['tab' => 'privacy', 'person' => (int)$r['id']]) ?>#gd-one">🔒 <?= tt('crm.gd_open') ?></a></td></tr><?php endforeach; ?>
  </tbody></table></div><?= pager_html('crm', $pg, $total, CRM_PER_PAGE, ['tab' => 'privacy']) ?><?php endif; ?>
</div>
<div class="card" id="gd-reg">
  <h2><?= tt('crm.gd_register') ?> <span class="count"><?= count($reg) ?></span></h2><p class="hint"><?= tt('crm.gd_register_hint') ?></p>
  <?php if (!$reg): ?><div class="empty"><?= tt('crm.gd_register_none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--compact tbl--wrap" data-nosort><thead><tr><th><?= tt('th.date') ?></th><th><?= tt('crm.gd_what') ?></th><th><?= tt('crm.gd_contact_no') ?></th><th><?= tt('crm.gd_ref') ?></th><th><?= tt('crm.gd_by') ?></th><th class="num"><?= tt('crm.gd_rows') ?></th></tr></thead><tbody>
  <?php foreach ($reg as $r): $c_ = json_decode((string)$r['counts'], true) ?: []; ?><tr><td class="date"><?= e(fmt_datetime((string)$r['at'], false)) ?></td><td><?= pill($r['kind'] === 'erase' ? 'bad' : 'blue', t('crm.gd_kind_' . ($r['kind'] === 'erase' ? 'erase' : 'export'))) ?></td><td class="mono">#<?= (int)$r['contact_id'] ?></td><td><?= e((string)$r['ref']) ?></td><td><?= e((string)$r['by_name']) ?></td><td class="num"><?= array_sum(array_map('intval', $c_)) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>
