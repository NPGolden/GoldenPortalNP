<?php
/** Equipment › one unit › Annual service (GAS-CP-R97-311): the service agreements of the unit, their visits and the free manhours. Included by equipment_view.php for Golden A/S staff. Expects $e (the unit) and $id. */
if (!function_exists('eqs_can') || !eqs_can()) return;
$eqsP = eqs_plans($id); $eqsEdit = eqs_can_edit(); $eqsMoney = eqs_money(); $eqsStaff = $eqsEdit ? eqs_staff() : []; $eqsE = (int)($_GET['eqs'] ?? 0); $eqsNew = isset($_GET['eqs_new']) || (!$eqsP && $eqsEdit && isset($_GET['eqs_open']));
$eqsH = fn($v) => rtrim(rtrim(number_format((float)$v, 1, '.', ''), '0'), '.');
$eqsForm = function (?array $p) use ($id, $eqsMoney, $eqsStaff, $e) { $v = fn(string $k, $d = '') => e((string)($p[$k] ?? $d)); $selU = fn(string $k) => function ($uid) use ($p, $k) { return (int)($p[$k] ?? 0) === (int)$uid ? ' selected' : ''; }; ?>
  <form method="post" action="<?= url('equipment_view', ['id' => $id]) ?>" data-lock class="eqs-form" style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="eqs_plan_save"><input type="hidden" name="equipment_id" value="<?= $id ?>"><input type="hidden" name="plan_id" value="<?= (int)($p['id'] ?? 0) ?>">
    <div class="grid grid-3">
      <div class="field" style="grid-column: span 2;"><label><?= tt('eqs.f_title') ?></label><input name="title" maxlength="160" value="<?= $v('title', t('eqs.def_title')) ?>" required></div>
      <div class="field"><label><?= tt('th.status') ?></label><select name="status" data-nosearch><?php foreach (EQS_STATUS as $s_): ?><option value="<?= $s_ ?>"<?= ($p['status'] ?? 'offered') === $s_ ? ' selected' : '' ?>><?= tt('eqs.st_' . $s_) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('eqs.f_start') ?></label><input type="date" name="start_date" value="<?= $v('start_date', date('Y-m-d')) ?>" required></div>
      <div class="field"><label><?= tt('eqs.f_end') ?></label><input type="date" name="end_date" value="<?= $v('end_date') ?>"></div>
      <div class="field"><label><?= tt('eqs.f_interval') ?></label><input type="number" name="interval_months" min="1" max="60" step="1" value="<?= $v('interval_months', '12') ?>" required></div>
      <div class="field"><label><?= tt('eqs.f_first') ?></label><input type="date" name="first_due" value=""></div>
      <div class="field"><label><?= tt('eqs.f_offer') ?></label><input name="offer_ref" maxlength="80" autocomplete="off" value="<?= $v('offer_ref') ?>" placeholder="<?= tt('eqs.f_offer_ph') ?>"></div>
      <?php if ($eqsMoney): ?><div class="field"><label><?= tt('eqs.f_price') ?> (EUR)</label><input name="price" inputmode="decimal" maxlength="14" value="<?= isset($p['price']) && $p['price'] !== null ? e(number_format((float)$p['price'], 2, '.', '')) : '' ?>"></div><?php endif; ?>
      <div class="field"><label><?= tt('eqs.f_free') ?></label><input name="free_hours" inputmode="decimal" maxlength="7" value="<?= isset($p['free_hours']) ? e(rtrim(rtrim(number_format((float)$p['free_hours'], 1, '.', ''), '0'), '.')) : '0' ?>"></div>
      <div class="field"><label><?= tt('eqs.f_pm') ?></label><select name="pm_user_id"><option value="">—</option><?php foreach ($eqsStaff as $s_): ?><option value="<?= (int)$s_['id'] ?>"<?= $selU('pm_user_id')($s_['id']) ?>><?= e($s_['full_name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('eqs.f_sales') ?></label><select name="sales_user_id"><option value="">—</option><?php foreach ($eqsStaff as $s_): ?><option value="<?= (int)$s_['id'] ?>"<?= $selU('sales_user_id')($s_['id']) ?>><?= e($s_['full_name']) ?></option><?php endforeach; ?></select></div>
      <div class="field" style="grid-column: span 3;"><label><?= tt('eqs.f_scope') ?></label><textarea name="scope" rows="2" maxlength="2000" placeholder="<?= tt('eqs.f_scope_ph') ?>"><?= $v('scope') ?></textarea></div>
      <div class="field" style="grid-column: span 3;"><label><?= tt('eqs.f_notes') ?></label><textarea name="notes" rows="2" maxlength="2000"><?= $v('notes') ?></textarea></div>
    </div>
    <p class="hint"><?= tt('eqs.form_hint') ?></p>
    <div class="btn-row"><button class="btn btn--gold" type="submit"><?= tt('btn.save') ?></button><a class="btn btn--ghost" href="<?= url('equipment_view', ['id' => $id]) ?>#eqs"><?= tt('btn.cancel') ?></a></div>
  </form>
<?php }; ?>
<div class="card" id="eqs" style="border-left:4px solid var(--cp-gold,#C9A227);">
  <div class="page-head" style="margin-bottom:6px;"><h2 style="margin:0;">🗓 <?= tt('eqs.card_h') ?> <span class="count"><?= count($eqsP) ?></span></h2><div class="btn-row"><a class="btn btn--ghost btn--sm" href="<?= url('eq_services') ?>"><?= tt('eqs.all') ?></a><?php if ($eqsEdit && !$eqsNew): ?><a class="btn btn--gold btn--sm" href="<?= url('equipment_view', ['id' => $id, 'eqs_new' => 1]) ?>#eqs">＋ <?= tt('eqs.new') ?></a><?php endif; ?></div></div>
  <?php if (!$eqsP && !$eqsNew): ?><div class="empty"><?= tt('eqs.card_none') ?></div><?php endif; ?>
  <?php if ($eqsNew && $eqsEdit): ?><h3 style="margin-top:6px;"><?= tt('eqs.new') ?></h3><?php $eqsForm(null); endif; ?>
  <?php foreach ($eqsP as $p): $pid_ = (int)$p['id']; $fr = eqs_free($p); $vis = eqs_visits($pid_); $hrs = eqs_hours($pid_); $open = null; foreach ($vis as $x_) if (in_array($x_['status'], ['due', 'planned'], true)) $open = $x_; ?>
  <div class="eqs-plan" style="border-top:1px solid var(--line,#E3E7EE);padding-top:10px;margin-top:10px;">
    <div class="page-head" style="margin-bottom:4px;"><h3 style="margin:0;"><?= e($p['title']) ?> <?= eqs_pill((string)$p['status']) ?></h3><?php if ($eqsEdit): ?><div class="btn-row"><a class="btn btn--ghost btn--sm" href="<?= url('equipment_view', ['id' => $id, 'eqs' => $pid_]) ?>#eqs">✎ <?= tt('btn.edit') ?></a></div><?php endif; ?></div>
    <?php if ($eqsE === $pid_ && $eqsEdit): $eqsForm($p); ?>
      <?php if (is_cp_admin() || (function_exists('mgmt_can') && mgmt_can())): ?><form method="post" action="<?= url('equipment_view', ['id' => $id]) ?>" data-lock data-confirm="<?= tt('eqs.delete_confirm') ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-ok="<?= tt('btn.delete') ?>" data-confirm-cancel="<?= tt('btn.cancel') ?>" data-confirm-danger style="margin-top:6px;"><?= csrf_field() ?><input type="hidden" name="action" value="eqs_plan_delete"><input type="hidden" name="equipment_id" value="<?= $id ?>"><input type="hidden" name="plan_id" value="<?= $pid_ ?>"><button class="btn btn--ghost btn--sm btn--danger-ghost" type="submit">✕ <?= tt('btn.delete') ?></button></form><?php endif; ?>
    <?php else: ?>
    <table class="kv"><tbody>
      <tr><th><?= tt('eqs.c_agreement') ?></th><td><?= e(t('eqs.every', ['n' => (int)$p['interval_months']])) ?> · <?= e(fmt_date($p['start_date'])) ?><?= $p['end_date'] ? ' → ' . e(fmt_date($p['end_date'])) : ' → ' . tt('eqs.until_cancel') ?></td></tr>
      <tr><th><?= tt('eqs.c_offer') ?></th><td><?php if ($p['offer_ref']): ?><?= $p['offer_id'] && $eqsMoney ? '<a class="mono" href="' . url('offer', ['id' => (int)$p['offer_id']]) . '">' . e($p['offer_ref']) . '</a>' : '<span class="mono">' . e($p['offer_ref']) . '</span>' ?><?= $p['o_status'] ? ' ' . pill('navy', function_exists('of_status_label') ? of_status_label((string)$p['o_status']) : (string)$p['o_status']) : ' <span class="hint">' . tt('eqs.offer_free') . '</span>' ?><?= $p['o_valid'] ? ' <span class="hint">' . e(t('eqs.offer_valid', ['d' => fmt_date($p['o_valid'])])) . '</span>' : '' ?><?php else: ?>—<?php endif; ?><?php if ($eqsMoney && $p['price'] !== null): ?> · <b><?= e(number_format((float)$p['price'], 2, '.', ',')) ?> <?= e($p['currency']) ?></b> <span class="hint"><?= tt('eqs.per_service') ?></span><?php endif; ?></td></tr>
      <tr><th><?= tt('eqs.f_free') ?></th><td><?php if ($fr['given'] > 0): ?><b<?= $fr['left'] < 0 ? ' style="color:#B3261E;"' : '' ?>><?= e($eqsH($fr['used'])) ?> / <?= e($eqsH($fr['given'])) ?> h</b> · <?= e(t('eqs.free_left', ['n' => $eqsH(max(0, $fr['left']))])) ?> <span class="hint"><?= e(t('eqs.free_year', ['a' => fmt_date($fr['from']), 'b' => fmt_date($fr['to'])])) ?></span><?= $fr['left'] < 0 ? ' ' . pill('bad', t('eqs.free_over', ['n' => $eqsH(-$fr['left'])])) : '' ?><?php else: ?><span class="hint"><?= tt('eqs.free_none') ?></span><?php endif; ?></td></tr>
      <tr><th><?= tt('eqs.c_people') ?></th><td><?= e(implode(' · ', array_filter([$p['pm_name'] ? t('eqs.f_pm') . ': ' . $p['pm_name'] : '', $p['sales_name'] ? t('eqs.f_sales') . ': ' . $p['sales_name'] : '']))) ?: '—' ?></td></tr>
      <?php if ($p['scope']): ?><tr><th><?= tt('eqs.f_scope') ?></th><td style="white-space:pre-line;"><?= e($p['scope']) ?></td></tr><?php endif; ?>
      <?php if ($p['notes']): ?><tr><th><?= tt('eqs.f_notes') ?></th><td style="white-space:pre-line;"><?= e($p['notes']) ?></td></tr><?php endif; ?>
    </tbody></table>
    <?php endif; ?>
    <h4 style="margin:12px 0 4px;"><?= tt('eqs.visits_h') ?></h4>
    <?php if (!$vis): ?><p class="hint"><?= tt($p['status'] === 'active' ? 'eqs.visits_none' : 'eqs.visits_inactive') ?></p><?php else: ?>
    <div class="table-scroll"><table class="tbl tbl--compact tbl--wrap" data-nosort><thead><tr><th><?= tt('eqs.c_due') ?></th><th><?= tt('eqs.c_planned') ?></th><th><?= tt('eqs.c_done') ?></th><th><?= tt('eqs.c_offer') ?></th><?php if ($eqsMoney): ?><th class="num"><?= tt('eqs.c_value') ?></th><?php endif; ?><th><?= tt('eqs.c_note') ?></th><th><?= tt('th.status') ?></th><th></th></tr></thead><tbody>
    <?php foreach ($vis as $x_): ?><tr><td class="date"><?= e(fmt_date($x_['due_date'])) ?></td><td><?= $x_['planned_date'] ? e(fmt_date($x_['planned_date'])) . ($x_['engineer'] ? '<br><span class="hint">' . e($x_['engineer']) . '</span>' : '') : '—' ?></td><td><?= $x_['done_date'] ? e(fmt_date($x_['done_date'])) . ($x_['report_no'] ? '<br><span class="hint mono">' . e($x_['report_no']) . '</span>' : '') : '—' ?></td><td class="mono hint"><?= e((string)($x_['offer_ref'] ?: '—')) ?></td><?php if ($eqsMoney): ?><td class="num"><?= $x_['amount'] !== null ? e(number_format((float)$x_['amount'], 2, '.', ',')) : '—' ?></td><?php endif; ?><td class="hint"><?= e((string)$x_['note']) ?></td><td><?= eqs_vpill($x_) ?></td>
      <td style="text-align:right;"><?php if ($eqsEdit && in_array($x_['status'], ['done', 'skipped'], true) && $x_ === $vis[0 + (int)($open !== null)]): ?><form method="post" action="<?= url('equipment_view', ['id' => $id]) ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="eqs_visit"><input type="hidden" name="equipment_id" value="<?= $id ?>"><input type="hidden" name="visit_id" value="<?= (int)$x_['id'] ?>"><input type="hidden" name="do" value="reopen"><button class="btn btn--ghost btn--sm" type="submit">↺ <?= tt('eqs.reopen') ?></button></form><?php endif; ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
    <?php if ($eqsEdit && $open): $oid_ = (int)$open['id']; ?>
    <details style="margin-top:8px;"<?= isset($_GET['eqs_v']) && (int)$_GET['eqs_v'] === $oid_ ? ' open' : '' ?>><summary class="btn btn--navy btn--sm" style="display:inline-block;cursor:pointer;">🗓 <?= e(t('eqs.visit_btn', ['d' => fmt_date($open['due_date'])])) ?></summary>
      <div class="grid grid-2" style="margin-top:8px;">
        <form method="post" action="<?= url('equipment_view', ['id' => $id]) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="eqs_visit"><input type="hidden" name="equipment_id" value="<?= $id ?>"><input type="hidden" name="visit_id" value="<?= $oid_ ?>"><input type="hidden" name="do" value="plan">
          <h4 style="margin:0 0 6px;">📅 <?= tt('eqs.do_plan') ?></h4>
          <div class="field"><label><?= tt('eqs.c_planned') ?></label><input type="date" name="planned_date" value="<?= e((string)($open['planned_date'] ?: $open['due_date'])) ?>" required></div>
          <div class="field"><label><?= tt('eqs.f_engineer') ?></label><select name="engineer_id"><option value="">—</option><?php foreach ($eqsStaff as $s_): ?><option value="<?= (int)$s_['id'] ?>"<?= (int)$open['engineer_id'] === (int)$s_['id'] ? ' selected' : '' ?>><?= e($s_['full_name']) ?></option><?php endforeach; ?></select></div>
          <div class="field"><label><?= tt('eqs.f_offer_visit') ?></label><input name="offer_ref" maxlength="80" value="<?= e((string)$open['offer_ref']) ?>"></div>
          <?php if ($eqsMoney): ?><div class="field"><label><?= tt('eqs.c_value') ?> (EUR)</label><input name="amount" inputmode="decimal" maxlength="14" value="<?= $open['amount'] !== null ? e(number_format((float)$open['amount'], 2, '.', '')) : '' ?>"></div><?php endif; ?>
          <div class="field"><label><?= tt('eqs.c_note') ?></label><input name="note" maxlength="500" value="<?= e((string)$open['note']) ?>"></div>
          <button class="btn btn--navy btn--sm" type="submit"><?= tt('eqs.do_plan') ?></button>
        </form>
        <div>
          <form method="post" action="<?= url('equipment_view', ['id' => $id]) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="eqs_visit"><input type="hidden" name="equipment_id" value="<?= $id ?>"><input type="hidden" name="visit_id" value="<?= $oid_ ?>"><input type="hidden" name="do" value="done">
            <h4 style="margin:0 0 6px;">✔ <?= tt('eqs.do_done') ?></h4>
            <div class="field"><label><?= tt('eqs.c_done') ?></label><input type="date" name="done_date" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
            <div class="field"><label><?= tt('eqs.f_report') ?></label><input name="report_no" maxlength="60" autocomplete="off"></div>
            <?php if ($eqsMoney): ?><div class="field"><label><?= tt('eqs.c_value') ?> (EUR)</label><input name="amount" inputmode="decimal" maxlength="14" value="<?= $open['amount'] !== null ? e(number_format((float)$open['amount'], 2, '.', '')) : '' ?>"></div><?php endif; ?>
            <div class="field"><label><?= tt('eqs.c_note') ?></label><input name="note" maxlength="500" value="<?= e((string)$open['note']) ?>"></div>
            <button class="btn btn--gold btn--sm" type="submit"><?= tt('eqs.do_done') ?></button>
          </form>
          <form method="post" action="<?= url('equipment_view', ['id' => $id]) ?>" data-lock class="btn-row" style="margin-top:12px;"><?= csrf_field() ?><input type="hidden" name="action" value="eqs_visit"><input type="hidden" name="equipment_id" value="<?= $id ?>"><input type="hidden" name="visit_id" value="<?= $oid_ ?>"><input type="hidden" name="do" value="skip"><input name="note" maxlength="500" required placeholder="<?= tt('eqs.skip_ph') ?>" style="flex:1;min-width:160px;"><button class="btn btn--ghost btn--sm" type="submit"><?= tt('eqs.do_skip') ?></button></form>
          <form method="post" action="<?= url('equipment_view', ['id' => $id]) ?>" data-lock class="btn-row" style="margin-top:8px;"><?= csrf_field() ?><input type="hidden" name="action" value="eqs_visit"><input type="hidden" name="equipment_id" value="<?= $id ?>"><input type="hidden" name="visit_id" value="<?= $oid_ ?>"><input type="hidden" name="do" value="due"><input type="date" name="due_date" value="<?= e((string)$open['due_date']) ?>" required style="width:auto;"><button class="btn btn--ghost btn--sm" type="submit"><?= tt('eqs.do_due') ?></button></form>
        </div>
      </div>
      <p class="hint"><?= tt('eqs.visit_hint') ?></p>
    </details>
    <?php endif; ?>
    <?php if ((float)$p['free_hours'] > 0 || $hrs): ?>
    <h4 style="margin:14px 0 4px;"><?= tt('eqs.hours_h') ?></h4>
    <?php if ($hrs): ?><div class="table-scroll"><table class="tbl tbl--compact tbl--wrap" data-nosort><thead><tr><th><?= tt('th.date') ?></th><th class="num"><?= tt('eqs.c_hours') ?></th><th><?= tt('eqs.c_note') ?></th><th><?= tt('eqs.f_report') ?></th><th><?= tt('eqs.c_by') ?></th><th></th></tr></thead><tbody>
    <?php foreach (array_slice($hrs, 0, 30) as $h_): $in_ = $h_['work_date'] >= $fr['from'] && $h_['work_date'] <= $fr['to']; ?><tr<?= $in_ ? '' : ' style="opacity:.6;"' ?>><td class="date"><?= e(fmt_date($h_['work_date'])) ?></td><td class="num"><b><?= e($eqsH($h_['hours'])) ?></b></td><td><?= e((string)$h_['note']) ?></td><td class="mono hint"><?= e((string)$h_['report_no']) ?></td><td class="hint"><?= e((string)$h_['by_name']) ?></td>
      <td style="text-align:right;"><?php if ($eqsEdit): ?><form method="post" action="<?= url('equipment_view', ['id' => $id]) ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="eqs_hours"><input type="hidden" name="equipment_id" value="<?= $id ?>"><input type="hidden" name="plan_id" value="<?= $pid_ ?>"><input type="hidden" name="delete_id" value="<?= (int)$h_['id'] ?>"><button class="btn btn--ghost btn--sm btn--danger-ghost" type="submit" aria-label="<?= tt('btn.delete') ?>">✕</button></form><?php endif; ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php else: ?><p class="hint"><?= tt('eqs.hours_none') ?></p><?php endif; ?>
    <?php if ($eqsEdit): ?><form method="post" action="<?= url('equipment_view', ['id' => $id]) ?>" data-lock class="btn-row" style="margin-top:6px;align-items:flex-end;"><?= csrf_field() ?><input type="hidden" name="action" value="eqs_hours"><input type="hidden" name="equipment_id" value="<?= $id ?>"><input type="hidden" name="plan_id" value="<?= $pid_ ?>">
      <input type="date" name="work_date" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required style="width:auto;" aria-label="<?= tt('th.date') ?>"><input name="hours" inputmode="decimal" maxlength="6" required placeholder="<?= tt('eqs.c_hours') ?>" style="width:90px;" aria-label="<?= tt('eqs.c_hours') ?>"><input name="note" maxlength="300" placeholder="<?= tt('eqs.hours_ph') ?>" style="flex:1;min-width:160px;"><input name="report_no" maxlength="60" placeholder="<?= tt('eqs.f_report') ?>" style="width:150px;"><button class="btn btn--navy btn--sm" type="submit">＋ <?= tt('eqs.hours_add') ?></button></form><?php endif; ?>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
</div>
