<?php
/** The CRM card of a page (GAS-CP-R97-403): log an activity and read the timeline of an organisation, a person, a vessel or an opportunity.
 *  The including page sets $crmCtx = ['company' => id] | ['contact' => id] | ['vessel' => id] | ['opp' => id], and
 *  $crmBack = [page, id] (where the forms return). Optional: $crmPeople (people offered in the form), $crmLinks (hidden links of the form). */
if (!function_exists('crm_can') || !crm_can()) return;
$crmCtx = $crmCtx ?? []; $crmBack = $crmBack ?? ['crm', 0]; $crmLinks = $crmLinks ?? []; $crmPeople = $crmPeople ?? [];
$crmTl_ = crm_timeline($crmCtx, 80); $crmStaff_ = function_exists('mt_staff') ? mt_staff() : []; $crmMe_ = crm_me();
$crmShow_ = 12; $crmN_ = count($crmTl_);
$crmRow_ = function (array $x) use ($crmBack, $crmMe_): string {
    $h = '<li><span class="hint">' . e(fmt_datetime($x['at'], false)) . ' · ' . e($x['who'] ?: '—') . '</span><br>' . crm_kind_icon((string)$x['kind']) . ' <b>' . ($x['url'] ? '<a href="' . e($x['url']) . '">' . e($x['title']) . '</a>' : e($x['title'])) . '</b>';
    if ($x['type'] === 'act') $h .= ' ' . pill('mute', crm_kind_label((string)$x['kind']));
    foreach ($x['ctx'] as $k => $v) $h .= ' <span class="hint">· ' . ($k === 'vessel' ? '⚓ ' : ($k === 'contact' ? '👤 ' : '')) . e((string)$v) . '</span>';
    if ((string)$x['body'] !== '') $h .= '<div style="margin-top:2px;">' . (function_exists('rt_html') ? rt_html((string)$x['body']) : nl2br(e((string)$x['body']))) . '</div>';
    if ($x['type'] === 'act') {
        $form = fn(string $act, string $label, string $cls = 'btn--ghost') => '<form method="post" action="' . url('crm') . '" class="inline" data-lock>' . csrf_field() . '<input type="hidden" name="action" value="' . $act . '"><input type="hidden" name="id" value="' . (int)$x['id'] . '"><input type="hidden" name="back" value="' . e((string)$crmBack[0]) . '"><input type="hidden" name="back_id" value="' . (int)$crmBack[1] . '"><button class="btn ' . $cls . ' btn--sm" type="submit">' . $label . '</button></form>';
        $mine = crm_manage() || (int)$x['user_id'] === $crmMe_; $b = '';
        if ($x['due_at'] && !$x['done_at']) { $late = $x['due_at'] < date('Y-m-d'); $h .= '<div style="margin-top:3px;">' . pill($late ? 'bad' : 'gold', t('crm.tl_due', ['d' => fmt_date($x['due_at'])])) . ' <span class="hint">' . e((string)$x['due_name']) . '</span></div>'; if ($mine || (int)$x['due_user_id'] === $crmMe_) $b .= $form('crm_act_done', '✓ ' . tt('crm.mark_done'), 'btn--navy'); }
        elseif ($x['due_at'] && $x['done_at']) $h .= ' ' . pill('green', t('crm.tl_done', ['d' => fmt_date(substr((string)$x['done_at'], 0, 10))]));
        if ($mine) $b .= ' ' . $form('crm_act_delete', '🗑 ' . tt('btn.delete'));
        if ($b !== '') $h .= '<div class="btn-row" style="margin-top:4px;">' . $b . '</div>';
    }
    return $h . '</li>';
};
?>
<div class="card" id="crm-tl">
  <div class="card-head"><h2>🗒 <?= tt('crm.tl_title') ?> <span class="count"><?= $crmN_ ?></span></h2></div>
  <details<?= isset($_GET['log']) ? ' open' : '' ?>><summary class="btn btn--gold btn--sm" style="display:inline-block;cursor:pointer;">+ <?= tt('crm.act_new') ?></summary>
  <form method="post" action="<?= url('crm') ?>" data-lock style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_act_save"><input type="hidden" name="back" value="<?= e((string)$crmBack[0]) ?>"><input type="hidden" name="back_id" value="<?= (int)$crmBack[1] ?>">
    <?php foreach ($crmLinks as $k_ => $v_): if ($v_): ?><input type="hidden" name="<?= e($k_) ?>" value="<?= (int)$v_ ?>"><?php endif; endforeach; ?>
    <div class="form-grid">
      <label><?= tt('crm.a_kind') ?><select name="kind" data-nosearch><?php foreach (CRM_ACT_KINDS as $k_): ?><option value="<?= $k_ ?>"><?= crm_kind_icon($k_) ?> <?= e(crm_kind_label($k_)) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('crm.a_when') ?><span style="display:flex;gap:6px;"><input type="date" name="act_date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" style="flex:1;"><input type="time" name="act_time" value="<?= date('H:i') ?>" style="width:110px;"></span></label>
      <?php if ($crmPeople && empty($crmLinks['contact_id'])): ?><label class="span2"><?= tt('crm.a_person') ?><select name="contact_id"><option value="">—</option><?php foreach ($crmPeople as $p_): ?><option value="<?= (int)$p_['id'] ?>"><?= e($p_['full_name']) ?><?= !empty($p_['position']) ? ' — ' . e((string)$p_['position']) : '' ?></option><?php endforeach; ?></select></label><?php endif; ?>
      <label class="span2"><?= tt('crm.a_subject') ?><input name="subject" maxlength="200" placeholder="<?= tt('crm.a_subject_ph') ?>"></label>
      <label class="span2"><?= tt('crm.a_body') ?><textarea name="body" rows="5" maxlength="8000"></textarea></label>
      <label><?= tt('crm.a_due') ?><input type="date" name="due_at" min="<?= date('Y-m-d') ?>"></label>
      <label><?= tt('crm.a_due_who') ?><select name="due_user_id"><?php foreach ($crmStaff_ as $s_): ?><option value="<?= (int)$s_['id'] ?>"<?= (int)$s_['id'] === $crmMe_ ? ' selected' : '' ?>><?= e($s_['name']) ?></option><?php endforeach; ?></select></label>
    </div>
    <p class="hint"><?= tt('crm.a_hint') ?></p>
    <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.save') ?></button></div>
  </form></details>
  <?php if (!$crmTl_): ?><div class="empty" style="margin-top:10px;"><?= tt('crm.tl_none') ?></div><?php else: ?>
  <ul class="timeline" style="margin-top:14px;"><?php foreach (array_slice($crmTl_, 0, $crmShow_) as $x_) echo $crmRow_($x_); ?></ul>
  <?php if ($crmN_ > $crmShow_): ?><details><summary class="hint" style="cursor:pointer;"><?= e(t('crm.tl_older', ['n' => $crmN_ - $crmShow_])) ?></summary><ul class="timeline" style="margin-top:8px;"><?php foreach (array_slice($crmTl_, $crmShow_) as $x_) echo $crmRow_($x_); ?></ul></details><?php endif; ?>
  <?php endif; ?>
  <p class="hint"><?= tt('crm.tl_hint') ?></p>
</div>
